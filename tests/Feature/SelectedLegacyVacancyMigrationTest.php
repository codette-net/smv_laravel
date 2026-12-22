<?php

use App\Actions\Placements\ActivatePlacementCredit;
use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\ImportEmployerIdentityType;
use App\Enums\ImportStatus;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Pages\EditVacancy;
use App\Imports\Data\SourcePayload;
use App\Imports\Exceptions\InvalidSourceException;
use App\Imports\Legacy\SelectedLegacyInput;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Imports\SourceContractValidator;
use App\Models\Category;
use App\Models\Company;
use App\Models\Import;
use App\Models\ImportSource;
use App\Models\ImportSourceEmployer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlacementCredit;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\BulkPublicationEligibility;
use App\Support\Vacancies\RelevantVacancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(12, 0));
    $this->legacyFiles = [];
});

afterEach(function (): void {
    foreach ($this->legacyFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    $this->travelBack();
});

function legacyMigrationFixture($test): array
{
    Role::findOrCreate('admin', 'web');
    $actor = User::factory()->create();
    $actor->assignRole('admin');
    $manifest = json_decode(file_get_contents(base_path('docs/data/smv_073a_selection.json')), true, flags: JSON_THROW_ON_ERROR);
    $manifest['review'] = ['actor_id' => $actor->id, 'reviewed_at' => '2026-12-16 12:00:00', 'evidence' => 'Synthetic operator approval for isolated tests.'];
    foreach ($manifest['companies'] as $key => &$company) {
        $company['create'] = true;
        $company['slug'] = 'fixture-'.$key;
        $company['visibility_approved'] = true;
        $company['evidence'] = 'Synthetic company identity and visibility reviewed.';
    }
    unset($company);
    $rows = [];
    foreach ($manifest['records'] as &$entry) {
        $id = $entry['legacy_wp_id'];
        $entry['company_mapping_approved'] = true;
        $entry['publication_approved'] = true;
        $entry['publication_end'] = '2027-01-08';
        $entry['publication_evidence'] = 'Synthetic remaining publication duration approved.';
        $entry['featured_approved'] = in_array($id, SelectedLegacyInput::FEATURED, true);
        $entry['featured_until'] = $entry['featured_approved'] ? '2027-01-08' : null;
        $entry['featured_evidence'] = $entry['featured_approved'] ? 'Synthetic prior invoice and remaining featured duration.' : null;
        $url = 'https://jobs.example.org/vacancies/'.$id.'?utm_source=legacy&utm_campaign=approved#apply';
        $entry['url_review'] = ['verified_url' => $url, 'final_url' => $url, 'verified_at' => '2026-12-16 12:00:00', 'evidence' => 'Synthetic final application form verified.'];
        $row = array_fill_keys(SelectedLegacyInput::HEADERS, 'NULL');
        $row = [...$row, 'legacy_wp_id' => $id, 'title' => 'Synthetic approved vacancy '.$id, 'legacy_slug' => 'legacy-fixture-'.$id,
            'legacy_status' => 'publish', 'legacy_post_date' => '2026-12-01 09:00:00', 'legacy_modified_at' => '2026-12-02 09:00:00',
            'description' => '<p>A published vacancy description with enough meaningful job details to satisfy the existing policy.</p><script>window.secret = "no";</script>',
            'location' => 'Amsterdam', 'legacy_featured' => $entry['featured_approved'] ? '1' : '0', 'apply_url' => $url,
            'expires_raw' => '2027-01-08', 'application_raw' => 'do-not-copy-private@example.invalid', 'legacy_cover_image' => 'https://private.example.invalid/image.jpg'];
        if (($entry['salary_period'] ?? null) !== null) {
            $row['salary_min_raw'] = $id === '60975' ? '80000.00' : '3000';
            $row['salary_max_raw'] = $id === '60975' ? '100000.00' : '4500';
        }
        $rows[$id] = $row;
    }
    unset($entry);
    foreach (SelectedLegacyInput::EXCLUDED as $id) {
        $rows[$id] = [...array_fill_keys(SelectedLegacyInput::HEADERS, ''), 'legacy_wp_id' => $id, 'title' => 'Orange Career excluded synthetic record'];
    }

    return ['manifest' => $manifest, 'rows' => $rows, 'actor' => $actor];
}

function legacyMigrationInput($test, array $fixture): array
{
    $csv = tempnam(storage_path('framework/testing'), 'legacy-csv-');
    $manifestPath = tempnam(storage_path('framework/testing'), 'legacy-manifest-');
    $test->legacyFiles = [...$test->legacyFiles, $csv, $manifestPath];
    $stream = fopen($csv, 'w');
    fputcsv($stream, SelectedLegacyInput::HEADERS, escape: '');
    foreach ($fixture['rows'] as $row) {
        fputcsv($stream, array_values($row), escape: '');
    }
    fclose($stream);
    $manifest = $fixture['manifest'];
    $manifest['csv_sha256'] = hash_file('sha256', $csv);
    file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

    return [app(SelectedLegacyInput::class)->read($csv, $manifestPath), $csv, $manifestPath];
}

test('default dry-run plans exactly eleven drafts without publication evidence or database writes', function () {
    $fixture = legacyMigrationFixture($this);
    unset($fixture['manifest']['review']);
    foreach ($fixture['manifest']['records'] as &$entry) {
        unset($entry['publication_approved'], $entry['publication_end'], $entry['publication_evidence'], $entry['url_review'], $entry['featured_until'], $entry['featured_evidence']);
    }
    unset($entry);
    [$input, $csv, $manifest] = legacyMigrationInput($this, $fixture);
    $path = storage_path('framework/testing/draft-report-'.uniqid().'.json');
    $this->legacyFiles[] = $path;
    $this->artisan('legacy:migrate-selected-vacancies', ['csv' => $csv, '--manifest' => $manifest, '--report' => $path])->assertSuccessful();
    $report = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    expect($report['counts'])->toBe(['create' => 11, 'update' => 0, 'skip' => 0, 'blocked' => 0])
        ->and($report['workflow'])->toBe('draft_first')->and($report['errors'])->toBeEmpty()
        ->and(array_unique(array_column(array_column($report['rows'], 'diagnostics'), 'status')))->toBe(['draft'])
        ->and(file_get_contents($path))->not->toContain('_attributes', '_company', 'window.secret', 'do-not-copy-private')
        ->and(Company::count())->toBe(0)->and(Vacancy::count())->toBe(0)->and(Import::count())->toBe(0)->and(ImportSource::count())->toBe(0);
});

test('execution creates only drafts and non-public ownerless Companies without commercial writes or activation', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    $users = User::count();
    $this->mock(ActivatePlacementCredit::class)->shouldNotReceive('execute');
    $result = app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor']);
    expect($result['ready'])->toBeTrue()->and($result['created'])->toBe(11)
        ->and(Vacancy::where('status', VacancyStatus::Draft)->count())->toBe(11)
        ->and(Company::where('status', CompanyStatus::Draft)->count())->toBe(7)
        ->and(Company::whereNotNull('user_id')->count())->toBe(0)->and(User::count())->toBe($users)
        ->and(ImportSourceEmployer::count())->toBe(7)->and(Vacancy::publiclyVisible()->count())->toBe(0)
        ->and(Company::publiclyVisible()->count())->toBe(0)->and(Vacancy::where('is_featured', true)->count())->toBe(7)
        ->and(Order::count())->toBe(0)->and(Payment::count())->toBe(0)->and(PlacementCredit::count())->toBe(0);
    $vacancy = Vacancy::where('source_reference', '60975')->firstOrFail();
    $this->get(route('vacancies.show', $vacancy))->assertNotFound()->assertDontSee('"@type":"JobPosting"', false);
    expect($vacancy->salary_min)->toBe(80000)->and($vacancy->salary_max)->toBe(100000)
        ->and($vacancy->salary_period->value)->toBe('year')->and($vacancy->hasComparableMonthlySalary())->toBeTrue()
        ->and($vacancy->slug)->toBe('legacy-fixture-60975')->and($vacancy->description)->not->toContain('script', 'window.secret')
        ->and($vacancy->application_url)->toContain('?utm_source=legacy&utm_campaign=approved#apply')
        ->and($vacancy->published_at->format('Y-m-d H:i:s'))->toBe('2026-12-01 08:00:00')
        ->and($vacancy->expires_at->format('Y-m-d H:i:s'))->toBe('2027-01-08 22:59:59')
        ->and($vacancy->placement_package)->toBeNull()->and($vacancy->commercialPriorityComponents()['effective'])->toBe(0);
    $source = ImportSource::firstOrFail();
    expect($source->is_active)->toBeFalse()->and($source->automatic_import_enabled)->toBeFalse()
        ->and(data_get($source->configuration, 'legacy.workflow'))->toBe('draft_first')
        ->and(data_get($source->configuration, 'legacy.records.60975.legacy_featured'))->toBeTrue()
        ->and(json_encode($source->configuration))->not->toContain('do-not-copy-private', 'private.example.invalid');
});

test('incomplete location URL Company relationship imagery taxonomy and publication data are warnings', function () {
    $fixture = legacyMigrationFixture($this);
    $fixture['manifest'] = json_decode(file_get_contents(base_path('docs/data/smv_073a_selection.json')), true);
    $fixture['rows']['61018']['location'] = '';
    $fixture['rows']['60989']['location'] = '';
    $fixture['rows']['61010']['apply_url'] = 'https://www.salesenmarketingvacatures.nl/vacature/wrong-role/';
    unset($fixture['manifest']['records'][1]['company_key']);
    [$input] = legacyMigrationInput($this, $fixture);
    $service = app(SelectedLegacyVacancyMigration::class);
    $plan = $service->plan($input);
    expect($plan['ready'])->toBeTrue()->and($plan['counts']['create'])->toBe(11)
        ->and(collect($plan['rows'])->firstWhere('legacy_wp_id', '61018')['warnings'])->toContain('location_missing')
        ->and(collect($plan['rows'])->firstWhere('legacy_wp_id', '61077')['warnings'])->toContain('company_relationship_unconfirmed_private_placeholder');
    expect($service->execute($input, $fixture['actor'])['ready'])->toBeTrue()
        ->and(Vacancy::where('source_reference', '61010')->first()->application_url)->toBeNull()
        ->and(Vacancy::where('source_reference', '61018')->first()->location)->toBeNull()
        ->and(Vacancy::where('source_reference', '61077')->first()->company->name)->toBe('Legacy WordPress vacature 61077')
        ->and(Vacancy::where('source_reference', '61009')->first()->company->name)->toBe('Legacy WordPress vacature 61009')
        ->and(Company::count())->toBe(9)->and(Company::publiclyVisible()->count())->toBe(0);
    $exactpi = Vacancy::whereIn('source_reference', ['60457', '61018', '61010'])->pluck('company_id')->unique();
    expect($exactpi)->toHaveCount(1);
});

test('verified existing private or public Company is reused without profile ownership status or ranking changes', function (CompanyStatus $status) {
    $fixture = legacyMigrationFixture($this);
    $company = Company::factory()->create(['name' => 'Verified YER', 'status' => $status, 'commercial_priority' => 8]);
    $before = $company->fresh()->getAttributes();
    $fixture['manifest']['companies']['yer']['company_id'] = $company->id;
    [$input] = legacyMigrationInput($this, $fixture);
    expect(app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor'])['ready'])->toBeTrue()
        ->and($company->fresh()->getAttributes())->toBe($before)
        ->and(Vacancy::where('source_reference', '61079')->first()->company_id)->toBe($company->id);
})->with([CompanyStatus::Draft, CompanyStatus::Active]);

test('unverified name candidates produce a private placeholder rather than an arbitrary existing Company association', function () {
    $fixture = legacyMigrationFixture($this);
    $existing = Company::factory()->create(['name' => 'YER']);
    [$input] = legacyMigrationInput($this, $fixture);
    expect(app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor'])['ready'])->toBeTrue();
    $vacancy = Vacancy::where('source_reference', '61079')->firstOrFail();
    expect($vacancy->company_id)->not->toBe($existing->id)
        ->and($vacancy->company->name)->toBe('Legacy WordPress bedrijf 15188')
        ->and($vacancy->company->status)->toBe(CompanyStatus::Draft);
});

test('reruns preserve manual Company text URL location categories featured status deletion and original identity', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    $service = app(SelectedLegacyVacancyMigration::class);
    $service->execute($input, $fixture['actor']);
    $vacancy = Vacancy::where('source_reference', '61079')->firstOrFail();
    $replacement = Company::factory()->create(['status' => CompanyStatus::Active]);
    $category = Category::factory()->create(['type' => CategoryType::function_area]);
    $vacancy->update(['company_id' => $replacement->id, 'title' => 'Reviewed title', 'slug' => 'reviewed-slug',
        'description' => '<p>Reviewed text with more than enough useful details about the vacancy and its requirements.</p>',
        'location' => 'Rotterdam', 'application_url' => 'https://example.org/reviewed', 'is_featured' => false, 'status' => VacancyStatus::Archived]);
    $vacancy->categories()->attach($category);
    Vacancy::where('source_reference', '61077')->firstOrFail()->delete();
    $before = $vacancy->fresh()->getAttributes();
    $this->travelTo(now()->addMonths(3));
    $fixture['manifest']['records'][0]['application_url_override'] = 'https://example.org/new-source-value';
    [$changedInput] = legacyMigrationInput($this, $fixture);
    $result = $service->execute($changedInput, $fixture['actor']);
    expect($result['ready'])->toBeTrue()->and($result['created'])->toBe(0)->and($result['counts']['skip'])->toBe(11)
        ->and($vacancy->fresh()->getAttributes())->toBe($before)->and($vacancy->categories()->pluck('categories.id')->all())->toBe([$category->id])
        ->and(Vacancy::withTrashed()->count())->toBe(11)->and(Company::count())->toBe(8)
        ->and(collect($result['redirects'])->firstWhere('legacy_wp_id', '61079')['target_path'])->toBe('/vacatures/reviewed-slug');
});

test('expired legacy listings still create drafts without resetting dates or reactivating records', function () {
    $fixture = legacyMigrationFixture($this);
    $fixture['rows']['61079']['expires_raw'] = '2026-12-05';
    [$input] = legacyMigrationInput($this, $fixture);
    $service = app(SelectedLegacyVacancyMigration::class);
    expect($service->execute($input, $fixture['actor'])['ready'])->toBeTrue();
    $vacancy = Vacancy::where('source_reference', '61079')->firstOrFail();
    expect($vacancy->status)->toBe(VacancyStatus::Draft)->and($vacancy->expires_at->isPast())->toBeTrue();
    $vacancy->update(['status' => VacancyStatus::Expired]);
    $service->execute($input, $fixture['actor']);
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Expired);
});

test('invalid optional salary dates and application destinations are omitted with warnings', function (string $field, string $value) {
    $fixture = legacyMigrationFixture($this);
    $fixture['rows']['61079'][$field] = $value;
    [$input] = legacyMigrationInput($this, $fixture);
    $plan = app(SelectedLegacyVacancyMigration::class)->plan($input);
    expect($plan['ready'])->toBeTrue()->and(collect($plan['rows'])->firstWhere('legacy_wp_id', '61079')['warnings'])->not->toBeEmpty();
})->with([['salary_min_raw', '5.500'], ['salary_min_raw', '0'], ['salary_min_raw', '-100'], ['legacy_post_date', '2026-02-30 09:00:00'],
    ['expires_raw', 'NULL'], ['apply_url', 'javascript:alert(1)'], ['apply_url', 'https://user:pass@example.org/'], ['apply_url', 'http://127.0.0.1/']]);

test('invalid required identity and oversized content still fail structural preflight', function (string $field, string $value) {
    $fixture = legacyMigrationFixture($this);
    $fixture['rows']['61079'][$field] = $value;
    [$input] = legacyMigrationInput($this, $fixture);
    expect(app(SelectedLegacyVacancyMigration::class)->plan($input)['ready'])->toBeFalse();
})->with([['title', ''], ['legacy_slug', '../unsafe'], ['description', '<p>'.str_repeat('Useful job details. ', 4000).'</p>']]);

test('per-row failure rolls back private Company mapping Vacancy provenance and counters and rerun resumes', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    $fail = true;
    Event::listen('eloquent.creating: '.Vacancy::class, function (Vacancy $vacancy) use (&$fail): void {
        if ($fail && $vacancy->source_reference === '61007') {
            throw new RuntimeException('Synthetic persistence failure.');
        }
    });
    $service = app(SelectedLegacyVacancyMigration::class);
    try {
        $result = $service->execute($input, $fixture['actor']);
    } finally {
        $fail = false;
    }
    expect($result['ready'])->toBeFalse()->and($result['failed_wp_id'])->toBe('61007')
        ->and(Vacancy::count())->toBe(2)->and(Company::count())->toBe(2)->and(ImportSourceEmployer::count())->toBe(2)
        ->and(data_get(ImportSource::first()->configuration, 'legacy.records.61007'))->toBeNull()
        ->and(Import::first()->status)->toBe(ImportStatus::Failed)->and(Import::first()->failed_rows)->toBe(1);
    expect($service->execute($input, $fixture['actor'])['ready'])->toBeTrue()->and(Vacancy::count())->toBe(11)->and(Company::count())->toBe(7);
});

test('CLI execute defaults to drafts and requires an administrator but no publication manifest actor', function (bool $flag) {
    $fixture = legacyMigrationFixture($this);
    unset($fixture['manifest']['review']);
    [$input, $csv, $manifest] = legacyMigrationInput($this, $fixture);
    $this->artisan('legacy:migrate-selected-vacancies', ['csv' => $csv, '--manifest' => $manifest, '--execute' => true])->assertFailed();
    $options = ['csv' => $csv, '--manifest' => $manifest, '--execute' => true, '--actor' => $fixture['actor']->id];
    if ($flag) {
        $options['--drafts'] = true;
    }
    $this->artisan('legacy:migrate-selected-vacancies', $options)->assertSuccessful();
    expect(Vacancy::where('status', VacancyStatus::Draft)->count())->toBe(11);
})->with([true, false]);

test('unauthorized actors locks and renamed source identity remain protected', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    $service = app(SelectedLegacyVacancyMigration::class);
    expect(fn () => $service->execute($input, User::factory()->create()))->toThrow(HttpException::class);
    $lock = Cache::lock('imports:legacy-smv-073a', 60);
    $lock->get();
    try {
        expect(fn () => $service->execute($input, $fixture['actor']))->toThrow(InvalidArgumentException::class);
    } finally {
        $lock->release();
    }
    $service->execute($input, $fixture['actor']);
    ImportSource::first()->update(['slug' => 'renamed-source']);
    expect($service->plan($input)['ready'])->toBeFalse()->and(Vacancy::count())->toBe(11);
});

test('generic synchronization cannot overwrite one-time drafts even if the contract and source slug are edited', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor']);
    $source = ImportSource::first();
    $configuration = $source->configuration;
    unset($configuration['source_contract']);
    $source->update(['configuration' => $configuration, 'slug' => 'edited-source']);
    expect(fn () => app(SourceContractValidator::class)->validate($source->fresh(), SourcePayload::fromContents('{}')))
        ->toThrow(InvalidSourceException::class, 'dedicated gated');
    $draft = Vacancy::first();
    expect(app(BulkPublicationEligibility::class)->reason($draft))->not->toBeNull();
});

test('CSV structure duplicate unexpected missing ids headers quoting and hash remain fail closed', function (string $case) {
    $fixture = legacyMigrationFixture($this);
    [$input, $csv, $manifestPath] = legacyMigrationInput($this, $fixture);
    $contents = file_get_contents($csv);
    $contents = match ($case) {
        'duplicate' => str_replace('61077', '61079', $contents), 'unexpected' => str_replace('61077', '99999', $contents),
        'header' => str_replace('legacy_wp_id,title', 'title,title', $contents), 'malformed' => $contents.'"unterminated',
        'columns' => str_replace('NULL,NULL', 'NULL,NULL,extra', $contents),
        'missing' => substr($contents, 0, strrpos(rtrim($contents), "\n") + 1), default => $contents.' ',
    };
    file_put_contents($csv, $contents);
    if ($case !== 'hash') {
        $manifest = json_decode(file_get_contents($manifestPath), true);
        $manifest['csv_sha256'] = hash_file('sha256', $csv);
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
    }
    expect(fn () => app(SelectedLegacyInput::class)->read($csv, $manifestPath))->toThrow(InvalidArgumentException::class);
})->with(['duplicate', 'unexpected', 'header', 'malformed', 'columns', 'missing', 'hash']);

test('selection still excludes Orange Career duplicate and missing approved ids', function (string $case) {
    $fixture = legacyMigrationFixture($this);
    if ($case === 'missing') {
        array_pop($fixture['manifest']['records']);
    } else {
        $fixture['manifest']['records'][0]['legacy_wp_id'] = $case === 'excluded' ? '60367' : '61077';
    }
    expect(fn () => legacyMigrationInput($this, $fixture))->toThrow(InvalidArgumentException::class);
})->with(['missing', 'excluded', 'duplicate']);

test('strict CSV reader preserves a literal trailing backslash in a quoted field', function () {
    $fixture = legacyMigrationFixture($this);
    $fixture['rows']['61079']['description'] = 'A meaningful description ending in a literal backslash \\';
    [$input] = legacyMigrationInput($this, $fixture);
    expect($input['rows']['61079']['description'])->toBe($fixture['rows']['61079']['description']);
});

test('Filament saves an incomplete legacy draft and preserves edited text media categories destination and featured styling on rerun', function () {
    $fixture = legacyMigrationFixture($this);
    $fixture['rows']['61018']['description'] = '';
    $fixture['rows']['61018']['location'] = '';
    $fixture['rows']['61018']['apply_url'] = '';
    [$input] = legacyMigrationInput($this, $fixture);
    $service = app(SelectedLegacyVacancyMigration::class);
    $service->execute($input, $fixture['actor']);
    $vacancy = Vacancy::where('source_reference', '61018')->firstOrFail();
    $this->actingAs($fixture['actor']);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['title' => 'Handmatig aangepast concept', 'description' => '', 'location' => null,
            'application_mode' => ApplicationMode::External->value, 'application_url' => null, 'status' => 'draft'])
        ->call('save')->assertHasNoFormErrors();
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6nAAAAABJRU5ErkJggg==');
    $media = $vacancy->addMedia(UploadedFile::fake()->createWithContent('draft.png', $png))->toMediaCollection('promotional-banner', 'public');
    $category = Category::factory()->create(['type' => CategoryType::function_area]);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['description' => '<p>Handmatig aangevulde vacaturetekst met duidelijke werkzaamheden, functie-eisen en aanbod.</p>',
            'location' => 'Rotterdam', 'application_url' => 'https://jobs.example.org/reviewed', 'is_featured' => true,
            'function_area_categories' => [$category->id]])
        ->call('save')->assertHasNoFormErrors();
    $before = $vacancy->fresh()->getAttributes();
    expect($service->execute($input, $fixture['actor'])['created'])->toBe(0)
        ->and($vacancy->fresh()->getAttributes())->toBe($before)
        ->and($vacancy->fresh()->isEffectivelyFeatured())->toBeTrue()
        ->and($vacancy->media()->pluck('id')->all())->toBe([$media->id])
        ->and($vacancy->categories()->pluck('categories.id')->all())->toBe([$category->id])
        ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Draft);
});

test('an admin individually publishes a completed legacy draft in Filament without new credits or enabling the import source', function () {
    $fixture = legacyMigrationFixture($this);
    $fixture['rows']['61018']['location'] = '';
    $fixture['rows']['61018']['apply_url'] = '';
    [$input] = legacyMigrationInput($this, $fixture);
    $service = app(SelectedLegacyVacancyMigration::class);
    $service->execute($input, $fixture['actor']);
    $vacancy = Vacancy::where('source_reference', '61018')->firstOrFail();
    $this->actingAs($fixture['actor']);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['status' => 'published', 'application_url' => null])->call('save')->assertHasFormErrors(['application_url']);
    $data = [
        'status' => 'published', 'location' => 'Utrecht', 'application_url' => 'https://jobs.example.org/reviewed',
        'workplace_city' => 'Utrecht', 'workplace_country' => 'NL',
    ];
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm($data)->call('save')->assertHasFormErrors(['status']);
    $vacancy->company->update(['status' => CompanyStatus::Active]);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm($data)->call('save')->assertHasNoFormErrors();
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Active)
        ->and(ImportSource::first()->is_active)->toBeFalse()->and(PlacementCredit::count())->toBe(0)
        ->and(Order::count())->toBe(0)->and(Payment::count())->toBe(0);
    $service->execute($input, $fixture['actor']);
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Active);
    $this->get(route('vacancies.show', $vacancy))->assertOk()
        ->assertSee('"@type":"JobPosting"', false)
        ->assertDontSee('"employmentType"', false);
});

test('editors can complete legacy drafts but cannot publish them and admin manual drafts still require credits', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor']);
    $vacancy = Vacancy::firstOrFail();
    $vacancy->company->update(['status' => CompanyStatus::Active]);
    Role::findOrCreate('editor', 'web');
    $editor = User::factory()->create();
    $editor->assignRole('editor');
    $this->actingAs($editor);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['location' => 'Den Haag', 'is_featured' => false])->call('save')->assertHasNoFormErrors();
    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['status' => 'published'])->call('save')->assertHasFormErrors(['status']);
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Draft);
    $this->actingAs($fixture['actor']);
    $manual = Vacancy::factory()->create(['company_id' => $vacancy->company_id, 'status' => VacancyStatus::Draft,
        'application_mode' => ApplicationMode::Internal, 'is_filled' => false]);
    Livewire::test(EditVacancy::class, ['record' => $manual->getRouteKey()])
        ->fillForm(['status' => 'published'])->call('save')->assertHasFormErrors(['status']);
    expect($manual->fresh()->status)->toBe(VacancyStatus::Draft)->and(PlacementCredit::count())->toBe(0);
});

test('Company mapping changes after draft preflight still roll back the affected row', function () {
    $fixture = legacyMigrationFixture($this);
    $approved = Company::factory()->create(['status' => CompanyStatus::Draft]);
    $other = Company::factory()->create(['status' => CompanyStatus::Draft]);
    $fixture['manifest']['companies']['25friday']['company_id'] = $approved->id;
    [$input] = legacyMigrationInput($this, $fixture);
    $armed = true;
    $reads = 0;
    Event::listen('eloquent.retrieved: '.Company::class, function (Company $company) use ($approved, $other, &$armed, &$reads): void {
        if ($armed && $company->id === $approved->id && DB::transactionLevel() > 1 && ++$reads === 2) {
            ImportSourceEmployer::create(['import_source_id' => ImportSource::first()->id, 'identity_type' => ImportEmployerIdentityType::ProviderId,
                'external_employer_id' => 'reviewed-company:25friday', 'company_id' => $other->id, 'is_active' => true]);
            $armed = false;
        }
    });
    try {
        $result = app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor']);
    } finally {
        $armed = false;
    }
    expect($result['ready'])->toBeFalse()->and($result['failed_wp_id'])->toBe('61077')
        ->and(Vacancy::where('source_reference', '61077')->exists())->toBeFalse();
});

test('editorially featured legacy records do not gain a related-list ranking bonus after individual publication', function () {
    $fixture = legacyMigrationFixture($this);
    [$input] = legacyMigrationInput($this, $fixture);
    app(SelectedLegacyVacancyMigration::class)->execute($input, $fixture['actor']);
    $legacy = Vacancy::where('source_reference', '61079')->first();
    $legacy->company->update(['status' => CompanyStatus::Active]);
    $legacy->update(['status' => VacancyStatus::Active]);
    $recent = Vacancy::factory()->create(['company_id' => $legacy->company_id, 'status' => VacancyStatus::Active,
        'published_at' => now(), 'expires_at' => now()->addMonth(), 'deadline_at' => null, 'is_filled' => false, 'is_featured' => false]);
    expect($legacy->fresh()->isEffectivelyFeatured())->toBeTrue()
        ->and(app(RelevantVacancies::class)->forCompany($legacy->company)->first()->id)->toBe($recent->id)
        ->and($legacy->commercialPriorityComponents()['package'])->toBe(0)
        ->and($legacy->commercialPriorityComponents()['vacancy'])->toBe(0);
});
