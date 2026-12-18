<?php

use App\Enums\BlogPostStatus;
use App\Enums\CategoryType;
use App\Imports\Legacy\Blog\SelectedBlogInput;
use App\Imports\Legacy\Blog\SelectedBlogMigration;
use App\Imports\Legacy\Blog\WordPressBlogContent;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->blogFiles = [];
    $this->travelTo(now()->setDate(2026, 12, 18)->setTime(12, 0));
});

afterEach(function (): void {
    foreach ($this->blogFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    $this->travelBack();
});

function selectedBlogFixture($test, ?Closure $change = null): array
{
    $manifest = json_decode(file_get_contents(base_path('docs/data/selected_legacy_blogs.json')), true, flags: JSON_THROW_ON_ERROR);
    $rows = [];
    foreach ($manifest['records'] as $spec) {
        $rows[] = [...array_fill_keys(SelectedBlogInput::HEADERS, ''),
            'legacy_wp_id' => $spec['legacy_wp_id'], 'title' => 'Synthetic blog '.$spec['legacy_wp_id'], 'slug' => $spec['slug'],
            'content_html' => "Eerste alinea met voldoende leesbare uitleg over sales en marketing, geschreven voor de synthetische test.\n\nTweede alinea met <strong>bruikbare tips</strong>.\n\n<h1>Een tussenkop</h1>\nNog meer tekst.<script>alert('unsafe')</script>",
            'published_at' => '2026-07-01 09:00:00', 'updated_at' => '2026-07-02 09:00:00', 'status' => 'publish',
            'categories' => 'Geen categorie', 'tags' => 'NULL',
            'featured_image_guid' => 'https://www.salesenmarketingvacatures.nl/wp-content/uploads/2026/12/wrong.jpg',
            'featured_image_path' => '2026/12/actual.png'];
    }
    if ($change !== null) {
        $change($rows, $manifest);
    }
    $csv = tempnam(sys_get_temp_dir(), 'selected-blogs-');
    $manifestPath = tempnam(sys_get_temp_dir(), 'selected-blogs-manifest-');
    $test->blogFiles = [...$test->blogFiles, $csv, $manifestPath];
    $stream = fopen($csv, 'w');
    fputcsv($stream, SelectedBlogInput::HEADERS, escape: '');
    foreach ($rows as $row) {
        fputcsv($stream, array_values($row), escape: '');
    }
    fclose($stream);
    $manifest['csv_sha256'] = hash_file('sha256', $csv);
    file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

    return [$csv, $manifestPath];
}

function selectedBlogTaxonomy(): void
{
    foreach (['Sales', 'Marketing', 'Business Development', 'Accountmanagement'] as $name) {
        Category::create(['name' => $name, 'slug' => Str::slug($name), 'type' => CategoryType::function_area]);
    }
}

function selectedBlogActor(): User
{
    Role::findOrCreate('admin', 'web');
    $actor = User::factory()->create();
    $actor->assignRole('admin');

    return $actor;
}

test('default blog command only plans ten drafts and never writes content or taxonomy', function () {
    selectedBlogTaxonomy();
    [$csv, $manifest] = selectedBlogFixture($this);
    $reportPath = sys_get_temp_dir().'/blog-report-'.Str::uuid().'.json';
    $this->blogFiles[] = $reportPath;
    $categories = Category::count();
    $this->artisan('legacy:migrate-selected-blogs', ['csv' => $csv, '--manifest' => $manifest, '--report' => $reportPath])->assertSuccessful();
    $report = json_decode(file_get_contents($reportPath), true, flags: JSON_THROW_ON_ERROR);
    expect($report['counts'])->toBe(['create' => 10, 'skip' => 0, 'blocked' => 0])
        ->and($report['workflow'])->toBe('draft_first')
        ->and(BlogPost::count())->toBe(0)->and(Category::count())->toBe($categories)
        ->and(DB::table('tags')->count())->toBe(0)->and(DB::table('media')->count())->toBe(0)
        ->and(file_get_contents($reportPath))->not->toContain('_attributes', 'alert(', 'wrong.jpg', sys_get_temp_dir())
        ->and(fileperms($reportPath) & 0777)->toBe(0600);
});

test('import creates only ten drafts with approved taxonomy UTC dates and durable origin', function () {
    selectedBlogTaxonomy();
    $actor = selectedBlogActor();
    $existing = BlogPost::factory()->published()->create(['title' => 'Existing editorial content']);
    $before = $existing->fresh()->getRawOriginal();
    [$csv, $manifest] = selectedBlogFixture($this);
    $this->artisan('legacy:migrate-selected-blogs', ['csv' => $csv, '--manifest' => $manifest, '--execute' => true, '--actor' => $actor->id])->assertSuccessful();
    $post = BlogPost::where('legacy_wp_id', '61080')->firstOrFail();
    expect(BlogPost::count())->toBe(11)
        ->and(BlogPost::where('status', BlogPostStatus::Draft)->count())->toBe(10)
        ->and($existing->fresh()->getRawOriginal())->toBe($before)
        ->and($post->author_id)->toBe($actor->id)
        ->and($post->published_at->format('Y-m-d H:i:s'))->toBe('2026-07-01 07:00:00')
        ->and($post->legacy_import_metadata['original_updated_at'])->toBe('2026-07-02 09:00:00')
        ->and($post->categories()->where('type', CategoryType::blog_category)->pluck('name')->all())->toBe(['Sales', 'Persoonlijke Ontwikkeling'])
        ->and($post->functionAreas->pluck('name')->all())->toBe(['Sales', 'Accountmanagement'])
        ->and($post->tags->pluck('type')->unique()->all())->toBe(['blog'])
        ->and($post->companies()->count())->toBe(0)->and($post->vacancies()->count())->toBe(0)
        ->and($post->content)->toContain('<p>', '<h2>Een tussenkop</h2>', '<strong>bruikbare tips</strong>')
        ->not->toContain('<h1', '<script', 'unsafe')
        ->and($post->excerpt)->not->toBeEmpty();
    $this->get('/blog/'.$post->slug)->assertNotFound();
});

test('reruns preserve editorial edits renamed slugs publication relations and soft deletes', function () {
    selectedBlogTaxonomy();
    $actor = selectedBlogActor();
    [$csv, $manifest] = selectedBlogFixture($this);
    $input = app(SelectedBlogInput::class)->read($csv, $manifest);
    $migration = app(SelectedBlogMigration::class);
    $migration->execute($input, $actor);
    $post = BlogPost::where('legacy_wp_id', '61080')->firstOrFail();
    $post->update(['title' => 'Handmatig aangepast', 'content' => '<p>Handmatig aangepast.</p>', 'slug' => 'editorial-slug', 'status' => BlogPostStatus::Published]);
    $post->syncTagsWithType(['Handmatig'], 'blog');
    $deleted = BlogPost::where('legacy_wp_id', '61071')->firstOrFail();
    $deleted->delete();
    $deletedBefore = $deleted->fresh()->getRawOriginal();
    $before = $post->fresh()->getRawOriginal();
    $report = $migration->execute($input, $actor);
    expect($report['counts'])->toBe(['create' => 0, 'skip' => 10, 'blocked' => 0])
        ->and(BlogPost::withTrashed()->count())->toBe(10)
        ->and($post->fresh()->getRawOriginal())->toBe($before)
        ->and($deleted->fresh()->getRawOriginal())->toBe($deletedBefore)
        ->and($post->fresh()->tags->pluck('name')->all())->toBe(['Handmatig']);
});

test('slug title and foreign WordPress identity conflicts block the entire import', function (string $conflict) {
    selectedBlogTaxonomy();
    $actor = selectedBlogActor();
    [$csv, $manifest] = selectedBlogFixture($this);
    $attributes = match ($conflict) {
        'slug' => ['slug' => 'beste-verkoper-praten-of-luisteren'],
        'title' => ['title' => 'Synthetic blog 61080'],
        default => [],
    };
    $post = BlogPost::factory()->create($attributes);
    if ($conflict === 'identity') {
        $post->legacy_wp_id = '61080';
        $post->save();
    }
    $before = $post->fresh()->getRawOriginal();
    $report = app(SelectedBlogMigration::class)->execute(app(SelectedBlogInput::class)->read($csv, $manifest), $actor);
    expect($report['ready'])->toBeFalse()->and($report['counts']['blocked'])->toBe(1)
        ->and(BlogPost::count())->toBe(1)->and($post->fresh()->getRawOriginal())->toBe($before);
})->with(['slug', 'title', 'identity']);

test('CSV hash missing duplicate unexpected IDs and invalid source data fail before any writes', function (string $case) {
    [$csv, $manifest] = selectedBlogFixture($this, function (&$rows) use ($case): void {
        match ($case) {
            'missing' => array_pop($rows),
            'duplicate' => $rows[1] = $rows[0],
            'unexpected' => $rows[0]['legacy_wp_id'] = '99999',
            'date' => $rows[0]['published_at'] = '2026-02-31 09:00:00',
            'path' => $rows[0]['featured_image_path'] = '../outside.png',
            'status' => $rows[0]['status'] = 'draft',
            default => null,
        };
    });
    if ($case === 'hash') {
        file_put_contents($csv, "\n", FILE_APPEND);
    }
    $this->artisan('legacy:migrate-selected-blogs', ['csv' => $csv, '--manifest' => $manifest])->assertFailed();
    expect(BlogPost::count())->toBe(0)->and(Category::count())->toBe(0);
})->with(['hash', 'missing', 'duplicate', 'unexpected', 'date', 'path', 'status']);

test('execution requires an administrator and a report path cannot overwrite existing files', function () {
    selectedBlogTaxonomy();
    [$csv, $manifest] = selectedBlogFixture($this);
    $user = User::factory()->create();
    $this->artisan('legacy:migrate-selected-blogs', ['csv' => $csv, '--manifest' => $manifest, '--execute' => true])->assertFailed();
    $this->artisan('legacy:migrate-selected-blogs', ['csv' => $csv, '--manifest' => $manifest, '--execute' => true, '--actor' => $user->id])->assertFailed();
    $before = file_get_contents($manifest);
    $this->artisan('legacy:migrate-selected-blogs', ['csv' => $csv, '--manifest' => $manifest, '--report' => $manifest])->assertFailed();
    expect(file_get_contents($manifest))->toBe($before)->and(BlogPost::count())->toBe(0);
});

test('missing or soft deleted function taxonomy blocks execution without recreating it', function () {
    [$csv, $manifest] = selectedBlogFixture($this);
    $input = app(SelectedBlogInput::class)->read($csv, $manifest);
    expect(app(SelectedBlogMigration::class)->plan($input)['ready'])->toBeFalse();
    selectedBlogTaxonomy();
    Category::where('type', CategoryType::function_area)->where('slug', 'sales')->firstOrFail()->delete();
    $report = app(SelectedBlogMigration::class)->execute($input, selectedBlogActor());
    expect($report['ready'])->toBeFalse()->and(BlogPost::count())->toBe(0);
});

test('local covers use the attachment path rather than GUID preserve originals and do not duplicate on rerun', function () {
    selectedBlogTaxonomy();
    Storage::fake('public');
    Storage::fake('legacy-blog-uploads');
    $disk = Storage::disk('legacy-blog-uploads');
    $disk->put('2026/12/actual.png', UploadedFile::fake()->image('actual.png')->get());
    [$csv, $manifest] = selectedBlogFixture($this);
    $input = app(SelectedBlogInput::class)->read($csv, $manifest);
    $actor = selectedBlogActor();
    $migration = app(SelectedBlogMigration::class);
    $migration->execute($input, $actor, $disk->path(''));
    expect(DB::table('media')->count())->toBe(10);
    $post = BlogPost::where('legacy_wp_id', '61080')->firstOrFail();
    expect($post->getFirstMedia('featured')->file_name)->toBe('actual.png');
    Storage::disk('public')->assertExists($post->getFirstMedia('featured')->getPathRelativeToRoot());
    $disk->assertExists('2026/12/actual.png');
    $migration->execute($input, $actor, $disk->path(''));
    expect(DB::table('media')->count())->toBe(10);
});

test('symlink escapes and non image cover files are never imported', function () {
    selectedBlogTaxonomy();
    Storage::fake('legacy-blog-uploads');
    Storage::fake('public');
    $disk = Storage::disk('legacy-blog-uploads');
    $disk->put('2026/12/actual.png', '<?php echo "not an image";');
    [$csv, $manifest] = selectedBlogFixture($this);
    $input = app(SelectedBlogInput::class)->read($csv, $manifest);
    $report = app(SelectedBlogMigration::class)->plan($input, $disk->path(''));
    expect(array_unique(array_column($report['rows'], 'cover')))->toBe(['missing']);
    $disk->delete('2026/12/actual.png');
    $outside = tempnam(sys_get_temp_dir(), 'outside-cover-');
    $this->blogFiles[] = $outside;
    file_put_contents($outside, UploadedFile::fake()->image('outside.png')->get());
    symlink($outside, $disk->path('2026/12/actual.png'));
    $this->blogFiles[] = $disk->path('2026/12/actual.png');
    $report = app(SelectedBlogMigration::class)->plan($input, $disk->path(''));
    expect(array_unique(array_column($report['rows'], 'cover')))->toBe(['missing']);
});

test('an execution failure rolls back blogs taxonomy and covers already created by this attempt', function () {
    selectedBlogTaxonomy();
    Storage::fake('public');
    Storage::fake('legacy-blog-uploads');
    $disk = Storage::disk('legacy-blog-uploads');
    $disk->put('2026/12/actual.png', UploadedFile::fake()->image('actual.png')->get());
    $actor = selectedBlogActor();
    [$csv, $manifest] = selectedBlogFixture($this);
    $input = app(SelectedBlogInput::class)->read($csv, $manifest);
    $listener = function (BlogPost $post): void {
        if ($post->legacy_wp_id === '61071') {
            throw new RuntimeException('Synthetic persistence failure.');
        }
    };
    $events = BlogPost::getEventDispatcher();
    $original = clone $events;
    $events->listen('eloquent.creating: '.BlogPost::class, $listener);
    try {
        expect(fn () => app(SelectedBlogMigration::class)->execute($input, $actor, $disk->path('')))->toThrow(RuntimeException::class);
    } finally {
        BlogPost::setEventDispatcher($original);
        app()->instance('events', $original);
    }
    expect(BlogPost::count())->toBe(0)->and(DB::table('media')->count())->toBe(0)
        ->and(DB::table('tags')->count())->toBe(0)->and(Category::count())->toBe(4)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('simultaneous executions respect the import lock', function () {
    selectedBlogTaxonomy();
    [$csv, $manifest] = selectedBlogFixture($this);
    $actor = selectedBlogActor();
    $lock = Cache::lock('selected-wordpress-blogs-v1', 600);
    $lock->get();
    try {
        expect(fn () => app(SelectedBlogMigration::class)->execute(app(SelectedBlogInput::class)->read($csv, $manifest), $actor))->toThrow(InvalidArgumentException::class);
    } finally {
        $lock->release();
    }
    expect(BlogPost::count())->toBe(0);
});

test('mixed WordPress content keeps paragraphs headings lists and only rewrites known internal links', function () {
    $html = "Eerste alinea met een heleboel leesbare inhoud om de oorspronkelijke bloginhoud goed te kunnen controleren.\n\nTweede alinea.\n<h1>Tussenkop</h1><div><div>Derde alinea</div><div>Vierde alinea</div></div><ul><li>Een punt</li></ul><!-- wp:paragraph --><a href='https://salesenmarketingvacatures.nl/marketing-manager-worden/'>Marketing Manager</a><a href='https://example.org/marketing-manager-worden/'>Extern</a><a href='javascript:alert(1)' onclick='alert(2)'>Onveilig</a><script>window.secret=1</script>";
    $result = app(WordPressBlogContent::class)->normalize($html, ['marketing-manager-worden' => 'marketing-manager-worden']);
    expect($result)->toContain('<p>Eerste alinea', '<p>Tweede alinea.</p>', '<p>Derde alinea</p>', '<p>Vierde alinea</p>', '<h2>Tussenkop</h2>', '<ul><li>Een punt</li></ul>', 'href="/blog/marketing-manager-worden"', 'href="https://example.org/marketing-manager-worden/"')
        ->not->toContain('<h1', '<div', '<!--', 'javascript:', 'onclick', '<script', 'window.secret');
});
