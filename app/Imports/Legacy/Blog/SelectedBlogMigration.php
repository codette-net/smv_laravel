<?php

namespace App\Imports\Legacy\Blog;

use App\Enums\BlogPostStatus;
use App\Enums\CategoryType;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\User;
use App\Support\Blog\SyncBlogPostTaxonomy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\MediaLibrary\Support\FileRemover\FileRemoverFactory;
use Throwable;

final class SelectedBlogMigration
{
    private const SOURCE = 'selected-wordpress-blogs-v1';

    public function __construct(private readonly WordPressBlogContent $content) {}

    public function plan(array $input, ?string $uploadsDirectory = null): array
    {
        if (! Schema::hasColumn('blog_posts', 'legacy_wp_id') || ! Schema::hasColumn('blog_posts', 'legacy_import_metadata')) {
            throw new InvalidArgumentException('Voer eerst de nieuwe databasemigratie uit; de blogimportvelden ontbreken.');
        }
        if ($uploadsDirectory !== null && (! is_dir($uploadsDirectory) || ! is_readable($uploadsDirectory))) {
            throw new InvalidArgumentException('--uploads-dir moet een leesbare lokale WordPress-uploadmap zijn.');
        }
        $slugMap = array_column($input['specs'], 'slug', 'slug');
        foreach (require database_path('seeders/data/blog-posts.php') as $article) {
            $slugMap[$article['slug']] = $article['slug'];
        }
        foreach ([
            'new-business-vs-relatiebeheer-waar-ligt-de-echte-energie-qua-sales' => 'new-business-vs-relatiebeheer',
            'specialisatie-in-marketing-remarketing-en-retargeting-uitgelegd' => 'remarketing-en-retargeting-uitgelegd',
            'socialmediamarketing-of-e-mailmarketing-waar-bereik-je-meer-mee' => 'socialmediamarketing-of-e-mailmarketing',
            'doorgroeien-in-sales-7-tips-voor-de-volgende-stap' => 'doorgroeien-in-sales-7-tips',
            'waarom-je-bij-je-sollicitatie-er-met-kop-en-schouders-bovenuit-moet-springen-en-hoe-jij-blijft-hangen-bij-een-recruiter' => 'opvallen-bij-je-sollicitatie',
            'waarom-churn-nooit-zomaar-ontstaat-en-welke-eerste-stappen-je-vandaag-als-eerst-kunt-zetten-om-het-te-verbeteren' => 'waarom-churn-nooit-zomaar-ontstaat',
        ] as $old => $new) {
            $slugMap[$old] = $new;
        }
        $existing = BlogPost::withTrashed()->get();
        $report = ['source' => self::SOURCE, 'mode' => 'dry-run', 'ready' => true, 'workflow' => 'draft_first',
            'csv_sha256' => $input['csv_sha256'], 'manifest_sha256' => $input['manifest_sha256'],
            'counts' => ['create' => 0, 'skip' => 0, 'blocked' => 0], 'rows' => [], 'errors' => []];
        foreach ($input['rows'] as $id => $row) {
            $spec = $input['specs'][$id];
            $post = $existing->firstWhere('legacy_wp_id', (string) $id);
            $entry = ['legacy_wp_id' => (string) $id, 'slug' => $row['slug'], 'action' => 'create',
                'blog_post_id' => $post?->id, 'categories' => $spec['categories'], 'tags' => $spec['tags'],
                'function_areas' => $spec['function_areas'], 'published_at_utc' => $row['published_utc'],
                'cover' => 'missing', 'warnings' => [], 'errors' => []];
            if ($post !== null) {
                if (data_get($post->legacy_import_metadata, 'source') !== self::SOURCE) {
                    $entry['errors'][] = 'Het WordPress-ID is al gekoppeld buiten deze import; handmatig beoordelen.';
                } else {
                    $entry['action'] = 'skip';
                    $entry['cover'] = 'unchanged';
                    $entry['warnings'][] = 'Bestaande import overgeslagen; handmatige wijzigingen, status en soft delete blijven behouden.';
                }
            } else {
                $collision = $existing->first(fn (BlogPost $other): bool => $other->slug === $row['slug'] || Str::slug($other->title) === Str::slug($row['title']));
                if ($collision !== null) {
                    $entry['errors'][] = 'Slug of titel bestaat al op blog '.$collision->id.'; er wordt niets overgenomen of overschreven.';
                }
                $html = $this->content->normalize($row['content_html'], $slugMap);
                $entry['_attributes'] = ['title' => $row['title'], 'slug' => $row['slug'], 'content' => $html,
                    'excerpt' => $this->content->excerpt($row['excerpt'], $html),
                    'status' => BlogPostStatus::Draft, 'published_at' => $row['published_utc']];
                foreach ([CategoryType::blog_category->value => $spec['categories'], CategoryType::function_area->value => $spec['function_areas']] as $type => $names) {
                    foreach ($names as $name) {
                        $category = Category::withTrashed()->where('type', $type)->where('slug', Str::slug($name))->first();
                        if ($category?->trashed() || ($category === null && $type === CategoryType::function_area->value)) {
                            $entry['errors'][] = 'Taxonomie ontbreekt of is verwijderd: '.$type.' / '.$name.'.';
                        }
                    }
                }
                $entry['_cover_path'] = $this->cover($uploadsDirectory, $row['featured_image_path']);
                if ($entry['_cover_path'] !== null) {
                    $entry['cover'] = 'local_file';
                } else {
                    $entry['warnings'][] = 'Cover niet beschikbaar als geldig lokaal bestand; later uploaden in Filament. Er wordt niets gedownload.';
                }
                if ((int) substr($row['published_at'], 0, 4) < 2026) {
                    $entry['warnings'][] = 'Oud artikel: inhoud en voorbeelden redactioneel actualiseren voor publicatie.';
                }
                $entry['_metadata'] = ['source' => self::SOURCE, 'csv_sha256' => $input['csv_sha256'],
                    'manifest_sha256' => $input['manifest_sha256'], 'original_slug' => $row['slug'],
                    'original_published_at' => $row['published_at'], 'original_updated_at' => $row['updated_at'],
                    'source_timezone' => 'Europe/Amsterdam', 'original_categories' => $row['categories'],
                    'original_tags' => $row['tags'], 'featured_image_guid' => $row['featured_image_guid'],
                    'featured_image_path' => $row['featured_image_path'], 'warnings' => $entry['warnings']];
            }
            if ($entry['errors'] !== []) {
                $entry['action'] = 'blocked';
                $report['ready'] = false;
            }
            $report['counts'][$entry['action']]++;
            $report['rows'][] = $entry;
        }

        return $report;
    }

    public function execute(array $input, User $actor, ?string $uploadsDirectory = null): array
    {
        if (! $actor->hasAnyRole(['admin', 'super-admin'])) {
            throw new InvalidArgumentException('Uitvoeren vereist een bestaande admin of super-admin als --actor.');
        }
        $lock = Cache::lock(self::SOURCE, 600);
        if (! $lock->get()) {
            throw new InvalidArgumentException('Een andere geselecteerde blogimport is actief.');
        }
        try {
            $report = $this->plan($input, $uploadsDirectory);
            $report['mode'] = 'execute';
            $report['created'] = 0;
            if (! $report['ready']) {
                return $report;
            }
            // Media files are not transactional; remember only files owned by this attempt.
            $media = [];
            try {
                DB::transaction(function () use ($input, $actor, &$report, &$media): void {
                    foreach ($report['rows'] as &$row) {
                        if ($row['action'] !== 'create') {
                            continue;
                        }
                        $post = new BlogPost([...$row['_attributes'], 'author_id' => $actor->id]);
                        $post->legacy_wp_id = $row['legacy_wp_id'];
                        $post->legacy_import_metadata = [...$row['_metadata'], 'actor_id' => $actor->id, 'imported_at' => now()->toIso8601String()];
                        $post->save();
                        if ($post->slug !== $row['slug']) {
                            throw new InvalidArgumentException('De blogslug is tijdens import bezet geraakt.');
                        }
                        $spec = $input['specs'][$row['legacy_wp_id']];
                        foreach ([CategoryType::blog_category->value => $spec['categories'], CategoryType::function_area->value => $spec['function_areas']] as $type => $names) {
                            $ids = [];
                            foreach ($names as $name) {
                                $query = Category::query()->where('type', $type)->where('slug', Str::slug($name));
                                $category = $type === CategoryType::function_area->value
                                    ? $query->firstOrFail()
                                    : Category::firstOrCreate(['type' => $type, 'slug' => Str::slug($name)], ['name' => $name]);
                                $ids[] = $category->id;
                            }
                            app(SyncBlogPostTaxonomy::class)($post, CategoryType::from($type), $ids);
                        }
                        $post->syncTagsWithType($spec['tags'], 'blog');
                        if ($row['_cover_path'] !== null) {
                            $media[] = $post->addMedia($row['_cover_path'])->preservingOriginal()
                                ->withCustomProperties(['legacy_wp_id' => $row['legacy_wp_id'], 'source' => self::SOURCE])
                                ->toMediaCollection('featured', 'public');
                        }
                        $row['blog_post_id'] = $post->id;
                    }
                    unset($row);
                });
            } catch (Throwable $exception) {
                foreach ($media as $item) {
                    // The transaction has rolled back, so remove filesystem artifacts directly.
                    app(FileRemoverFactory::class)->create($item)->removeAllFiles($item);
                }
                throw $exception;
            }
            $report['created'] = $report['counts']['create'];

            return $report;
        } finally {
            $lock->release();
        }
    }

    private function cover(?string $directory, string $relative): ?string
    {
        if ($directory === null || $relative === '') {
            return null;
        }
        $root = realpath($directory);
        $path = realpath($directory.DIRECTORY_SEPARATOR.$relative);
        if ($root === false || $path === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)
            || ! is_file($path) || ! is_readable($path) || filesize($path) > 5 * 1024 * 1024) {
            return null;
        }
        $image = @getimagesize($path);

        return $image !== false
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
            && in_array($image['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) ? $path : null;
    }
}
