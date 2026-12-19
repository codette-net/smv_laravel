<?php

use App\Enums\CategoryType;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Imports\VacancyImportRunner;
use App\Models\Category;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyTaxonomyBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 12, 19)->setTime(12, 0));
    $this->backfillFiles = [];
});

afterEach(function (): void {
    foreach ($this->backfillFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    $this->travelBack();
});

function taxonomyBackfillFile($test, ?string $contents = null): string
{
    $path = storage_path('framework/testing/taxonomy-backfill-'.uniqid().'.json');
    $test->backfillFiles[] = $path;
    if ($contents !== null) {
        file_put_contents($path, $contents);
    }

    return $path;
}

function taxonomyBackfillStaff(string $role = 'admin'): User
{
    Role::findOrCreate($role, 'web');
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function taxonomyBackfillFixture($test, bool $legacy = false): array
{
    $company = Company::factory()->create();
    $source = ImportSource::factory()->for($company)->create([
        'name' => 'Synthetic taxonomy feed',
        'slug' => $legacy ? SelectedLegacyVacancyMigration::SOURCE_SLUG : 'synthetic-taxonomy-feed',
        'endpoint_url' => 'https://feed.example.invalid/jobs.xml',
        'credentials' => null,
        'configuration' => [],
    ]);
    $sales = Category::factory()->create(['type' => CategoryType::function_area, 'name' => 'Sales', 'slug' => 'sales']);
    $business = Category::factory()->create(['type' => CategoryType::sector, 'name' => 'Zakelijke dienstverlening', 'slug' => 'zakelijke-dienstverlening']);
    $workplace = Category::factory()->create(['type' => CategoryType::workplace, 'name' => 'Remote', 'slug' => 'remote']);
    $first = Vacancy::factory()->for($company)->create([
        'import_source_id' => $source->id, 'source' => VacancySource::Import,
        'source_reference' => $legacy ? '61079' : 'synthetic-one',
        'source_product_code' => $legacy ? SelectedLegacyVacancyMigration::CONTRACT : null,
        'title' => 'Synthetische commerciële vacature één',
        'description' => '<p>Uitsluitend synthetische vacature-inhoud voor een lokale backfilltest.</p>',
        'status' => VacancyStatus::Active, 'is_filled' => false, 'expires_at' => now()->addMonth(),
    ]);
    $second = Vacancy::factory()->for($company)->create([
        'import_source_id' => $source->id, 'source' => VacancySource::Import,
        'source_reference' => $legacy ? '61077' : 'synthetic-two',
        'source_product_code' => $legacy ? SelectedLegacyVacancyMigration::CONTRACT : null,
        'title' => 'Synthetische recruitmentvacature twee',
        'status' => VacancyStatus::Draft, 'is_filled' => false, 'expires_at' => null,
    ]);
    $first->categories()->attach($workplace);
    $second->categories()->attach($sales);
    $company->categories()->attach($business);
    if ($legacy) {
        $source->update(['configuration' => ['source_contract' => SelectedLegacyVacancyMigration::CONTRACT,
            'legacy' => ['workflow' => 'draft_first', 'records' => [
                '61079' => ['vacancy_id' => $first->id], '61077' => ['vacancy_id' => $second->id],
            ]]]]);
    }
    $manifest = ['schema_version' => 1, 'label' => 'Synthetic taxonomy backfill', 'categories' => [
        ['key' => 'function_area:sales', 'type' => 'function_area', 'name' => 'Sales', 'slug' => 'sales', 'parent_key' => null, 'expected_id' => $sales->id, 'approved' => true],
        ['key' => 'sector:zakelijke-dienstverlening', 'type' => 'sector', 'name' => 'Zakelijke dienstverlening', 'slug' => 'zakelijke-dienstverlening', 'parent_key' => null, 'expected_id' => $business->id, 'approved' => true],
        ['key' => 'sector:industrie-en-techniek', 'type' => 'sector', 'name' => 'Industrie & techniek', 'slug' => 'industrie-en-techniek', 'parent_key' => null, 'expected_id' => null, 'approved' => true],
        ['key' => 'sector:recruitment-en-personeelsdiensten', 'type' => 'sector', 'name' => 'Recruitment & personeelsdiensten', 'slug' => 'recruitment-en-personeelsdiensten', 'parent_key' => 'sector:zakelijke-dienstverlening', 'expected_id' => null, 'approved' => true],
    ], 'records' => []];
    foreach ([$first, $second] as $index => $vacancy) {
        $manifest['records'][] = ['vacancy_id' => $vacancy->id, 'expected' => [
            'company_id' => $company->id, 'source' => 'import', 'import_source_id' => $source->id, 'source_slug' => $source->slug,
            'source_reference' => $vacancy->source_reference,
            'content_sha256' => VacancyTaxonomyBackfill::contentHash($vacancy->title, $vacancy->description),
            'updated_at' => $vacancy->getRawOriginal('updated_at'), 'status' => $vacancy->getRawOriginal('status'),
            'is_filled' => false, 'expires_at' => $vacancy->getRawOriginal('expires_at'),
            'function_area_ids' => $index === 0 ? [] : [$sales->id], 'sector_ids' => [],
        ], 'assignments' => $index === 0
            ? ['function_area' => 'function_area:sales', 'sector' => 'sector:industrie-en-techniek']
            : ['sector' => 'sector:recruitment-en-personeelsdiensten'], 'holds' => []];
    }
    $path = taxonomyBackfillFile($test, json_encode($manifest, JSON_THROW_ON_ERROR));
    $service = app(VacancyTaxonomyBackfill::class);
    $input = $service->read($path);

    return compact('company', 'source', 'sales', 'business', 'workplace', 'first', 'second', 'manifest', 'path', 'service', 'input');
}

function taxonomyBackfillCounts(): array
{
    return collect(['categories', 'categoryables', 'vacancies', 'activity_log', 'imports', 'import_logs', 'orders', 'payments', 'placement_credits', 'commercial_notification_outbox', 'jobs'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
}

test('default CLI dry-run reports every vacancy and category without any database write or cache lock', function () {
    $fixture = taxonomyBackfillFixture($this);
    $before = taxonomyBackfillCounts();
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    Cache::spy();
    $reportPath = taxonomyBackfillFile($this);
    $this->artisan('vacancies:backfill-taxonomies', ['manifest' => $fixture['path'], '--report' => $reportPath])
        ->expectsOutputToContain('DRY-RUN')->expectsOutputToContain('Synthetische commerciële vacature')->assertSuccessful();
    $report = json_decode(file_get_contents($reportPath), true, flags: JSON_THROW_ON_ERROR);
    expect($report['ready'])->toBeTrue()->and($report['counts']['would_update'])->toBe(2)
        ->and($report['counts']['would_attach'])->toBe(3)->and($report['counts']['categories_to_create'])->toBe(2)
        ->and($report['rows'])->toHaveCount(2)->and(taxonomyBackfillCounts())->toBe($before)
        ->and(fileperms($reportPath) & 0777)->toBe(0600);
    expect(array_filter($queries, fn (string $sql) => preg_match('/^\s*(insert|update|delete|replace|create|alter|drop|truncate|begin|commit|savepoint)\b/i', $sql)))->toBe([]);
    Cache::shouldNotHaveReceived('lock');
    expect(file_get_contents($reportPath))->not->toContain($fixture['first']->description);
});

test('authorized execution only adds approved categories and missing type scoped pivots and reruns are noop', function () {
    $f = taxonomyBackfillFixture($this);
    $admin = taxonomyBackfillStaff();
    Mail::fake();
    Notification::fake();
    $vacancyAttributes = [$f['first']->fresh()->getAttributes(), $f['second']->fresh()->getAttributes()];
    $sourceAttributes = $f['source']->fresh()->getAttributes();
    $companyPivots = $f['company']->categories()->pluck('categories.id')->all();
    $before = taxonomyBackfillCounts();
    $plan = $f['service']->plan($f['input']);
    $run = $f['service']->execute($f['input'], $plan, $admin);
    expect($run['categories_created'])->toHaveCount(2)->and($run['relations_attached'])->toHaveCount(3)
        ->and($vacancyAttributes)->toBe([$f['first']->fresh()->getAttributes(), $f['second']->fresh()->getAttributes()])
        ->and($f['source']->fresh()->getAttributes())->toBe($sourceAttributes)
        ->and($f['company']->categories()->pluck('categories.id')->all())->toBe($companyPivots)
        ->and($f['first']->categories()->whereKey($f['workplace'])->exists())->toBeTrue()
        ->and($f['second']->categories()->whereKey($f['sales'])->exists())->toBeTrue();
    $recruitment = Category::where('slug', 'recruitment-en-personeelsdiensten')->sole();
    expect($recruitment->parent_id)->toBe($f['business']->id);
    $audit = Activity::where('log_name', 'vacancy-taxonomy-backfill')->sole();
    expect($audit->causer_id)->toBe($admin->id)->and($audit->properties['added_relations'])->toHaveCount(3);
    foreach ($before as $table => $count) {
        if (! in_array($table, ['categories', 'categoryables', 'activity_log'], true)) {
            expect(DB::table($table)->count())->toBe($count);
        }
    }
    $after = taxonomyBackfillCounts();
    $rerun = $f['service']->execute($f['input'], $plan, $admin);
    expect($rerun['relations_attached'])->toBe([])->and($rerun['categories_created'])->toBe([])
        ->and($rerun['audit_id'])->toBeNull()->and(taxonomyBackfillCounts())->toBe($after)
        ->and($f['service']->plan($f['input'])['counts']['would_attach'])->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
});

test('CLI execution requires an exact reviewed dry-run, an admin, and a new report', function () {
    $f = taxonomyBackfillFixture($this);
    $admin = taxonomyBackfillStaff('super-admin');
    $review = taxonomyBackfillFile($this, json_encode($f['service']->plan($f['input']), JSON_THROW_ON_ERROR));
    $before = taxonomyBackfillCounts();
    $this->artisan('vacancies:backfill-taxonomies', ['manifest' => $f['path'], '--execute' => true])->assertFailed();
    expect(taxonomyBackfillCounts())->toBe($before);
    $reportPath = taxonomyBackfillFile($this);
    $this->artisan('vacancies:backfill-taxonomies', ['manifest' => $f['path'], '--execute' => true, '--approved-plan' => $review, '--actor' => $admin->id, '--report' => $reportPath])->assertSuccessful();
    $report = json_decode(file_get_contents($reportPath), true);
    expect($report['mode'])->toBe('execute')->and($report['relations_attached'])->toHaveCount(3);
});

test('changed content identity lifecycle and existing relations are blocked instead of overwritten', function (string $change) {
    $f = taxonomyBackfillFixture($this);
    match ($change) {
        'description' => DB::table('vacancies')->where('id', $f['first']->id)->update(['description' => 'Edited content']),
        'source_reference' => DB::table('vacancies')->where('id', $f['first']->id)->update(['source_reference' => 'different']),
        'source_slug' => $f['source']->update(['slug' => 'renamed-source']),
        'company' => DB::table('vacancies')->where('id', $f['first']->id)->update(['company_id' => Company::factory()->create()->id]),
        'status' => DB::table('vacancies')->where('id', $f['first']->id)->update(['status' => 'archived']),
        'filled' => DB::table('vacancies')->where('id', $f['first']->id)->update(['is_filled' => true]),
        'updated_at' => DB::table('vacancies')->where('id', $f['first']->id)->update(['updated_at' => now()->addSecond()]),
        'expiry' => DB::table('vacancies')->where('id', $f['first']->id)->update(['expires_at' => now()->addYear()]),
        'existing_relation' => $f['first']->categories()->attach($f['business']),
        'deleted_vacancy' => $f['first']->delete(),
        'deleted_source' => $f['source']->delete(),
        'deleted_company' => $f['company']->delete(),
    };
    $before = taxonomyBackfillCounts();
    $plan = $f['service']->plan($f['input']);
    expect($plan['ready'])->toBeFalse()->and($plan['counts']['blocked'])->toBeGreaterThan(0)
        ->and(taxonomyBackfillCounts())->toBe($before);
})->with(['description', 'source_reference', 'source_slug', 'company', 'status', 'filled', 'updated_at', 'expiry', 'existing_relation', 'deleted_vacancy', 'deleted_source', 'deleted_company']);

test('source settings or editorial relations changing after preview invalidate execution', function (string $change) {
    $f = taxonomyBackfillFixture($this);
    $admin = taxonomyBackfillStaff();
    $plan = $f['service']->plan($f['input']);
    if ($change === 'source_settings') {
        $f['source']->update(['configuration' => ['changed' => true]]);
    } else {
        $f['second']->categories()->attach($f['business']);
    }
    $before = taxonomyBackfillCounts();
    expect(fn () => $f['service']->execute($f['input'], $plan, $admin))->toThrow(InvalidArgumentException::class, 'gewijzigd');
    expect(taxonomyBackfillCounts())->toBe($before);
})->with(['source_settings', 'editorial_relation']);

test('reserved legacy source requires the matching durable provenance and contract', function (string $fault) {
    $f = taxonomyBackfillFixture($this, true);
    expect($f['service']->plan($f['input'])['ready'])->toBeTrue();
    $config = $f['source']->configuration;
    match ($fault) {
        'mapping' => data_set($config, 'legacy.records.61079.vacancy_id', $f['second']->id),
        'contract' => data_set($config, 'source_contract', 'not-the-contract'),
        'workflow' => data_set($config, 'legacy.workflow', 'different'),
        'product_code' => $f['first']->update(['source_product_code' => 'different']),
    };
    $f['source']->update(['configuration' => $config]);
    $report = $f['service']->plan($f['input']);
    expect($report['ready'])->toBeFalse()->and($report['rows'][0]['errors'])->toContain('legacy_provenance_conflict');
})->with(['mapping', 'contract', 'workflow', 'product_code']);

test('deleted or conflicting target categories block creation while exact existing definitions are reused', function (string $state) {
    $f = taxonomyBackfillFixture($this);
    $category = Category::factory()->create(['name' => $state === 'name' ? 'Other name' : 'Industrie & techniek',
        'slug' => 'industrie-en-techniek', 'type' => CategoryType::sector,
        'parent_id' => $state === 'parent' ? $f['business']->id : null]);
    if ($state === 'deleted') {
        $category->delete();
    }
    $plan = $f['service']->plan($f['input']);
    expect($plan['ready'])->toBe($state === 'exact');
    if ($state === 'exact') {
        expect($plan['counts']['categories_to_create'])->toBe(1);
        $result = $f['service']->execute($f['input'], $plan, taxonomyBackfillStaff());
        expect($result['categories_created'])->toHaveCount(1)
            ->and($f['first']->categories()->whereKey($category)->exists())->toBeTrue();
    }
})->with(['name', 'parent', 'deleted', 'exact']);

test('manifest validation rejects duplicate identities wrong types unapproved creation and parent cycles', function (string $fault) {
    $f = taxonomyBackfillFixture($this);
    $manifest = $f['manifest'];
    match ($fault) {
        'duplicate_id' => $manifest['records'][] = $manifest['records'][0],
        'wrong_type' => $manifest['records'][0]['assignments']['function_area'] = 'sector:industrie-en-techniek',
        'cycle' => $manifest['categories'][2]['parent_key'] = 'sector:industrie-en-techniek',
        'hold_and_assign' => $manifest['records'][0]['holds']['sector'] = 'Not reviewed',
        'replace_existing' => $manifest['records'][1]['assignments']['function_area'] = 'function_area:sales',
        'unapproved' => $manifest['categories'][2]['approved'] = false,
        'orphan_import' => $manifest['records'][0]['expected'] = [...$manifest['records'][0]['expected'], 'import_source_id' => null, 'source_slug' => null],
    };
    $path = taxonomyBackfillFile($this, json_encode($manifest));
    if ($fault === 'unapproved') {
        expect($f['service']->plan($f['service']->read($path))['ready'])->toBeFalse();
    } else {
        expect(fn () => $f['service']->read($path))->toThrow(InvalidArgumentException::class);
    }
})->with(['duplicate_id', 'wrong_type', 'cycle', 'hold_and_assign', 'replace_existing', 'unapproved', 'orphan_import']);

test('held classifications and excluded test records stay untouched and unused categories are not created', function () {
    $f = taxonomyBackfillFixture($this);
    $manifest = $f['manifest'];
    $manifest['records'][0]['assignments'] = [];
    $manifest['records'][0]['holds'] = ['sector' => 'Onvoldoende branchebewijs.'];
    $manifest['records'][1]['assignments'] = [];
    $manifest['records'][1]['excluded_reason'] = 'Synthetic test record';
    $input = $f['service']->read(taxonomyBackfillFile($this, json_encode($manifest)));
    $before = taxonomyBackfillCounts();
    $plan = $f['service']->plan($input);
    expect($plan['counts']['would_attach'])->toBe(0)->and($plan['counts']['categories_to_create'])->toBe(0)
        ->and($plan['counts']['held'])->toBe(1)->and($plan['counts']['excluded'])->toBe(1);
    $f['service']->execute($input, $plan, taxonomyBackfillStaff());
    expect(taxonomyBackfillCounts())->toBe($before);
});

test('different vacancies can share a current category but duplicate IDs within one type are invalid', function () {
    $f = taxonomyBackfillFixture($this);
    $f['first']->categories()->attach($f['sales']);
    $manifest = $f['manifest'];
    $manifest['records'][0]['expected']['function_area_ids'] = [$f['sales']->id];
    unset($manifest['records'][0]['assignments']['function_area']);
    $input = $f['service']->read(taxonomyBackfillFile($this, json_encode($manifest)));
    expect($f['service']->plan($input)['ready'])->toBeTrue();
    $manifest['records'][0]['expected']['function_area_ids'][] = $f['sales']->id;
    $path = taxonomyBackfillFile($this, json_encode($manifest));
    expect(fn () => $f['service']->read($path))->toThrow(InvalidArgumentException::class, 'Dubbele categorie-IDs');
});

test('approved new function areas are created with their own type and same slugs on other types are independent', function () {
    $f = taxonomyBackfillFixture($this);
    Category::factory()->create(['type' => CategoryType::company_category, 'name' => 'Industrie & techniek', 'slug' => 'industrie-en-techniek']);
    $manifest = $f['manifest'];
    $manifest['categories'][] = ['key' => 'function_area:training-en-coaching', 'type' => 'function_area',
        'name' => 'Training & coaching', 'slug' => 'training-en-coaching', 'parent_key' => null, 'expected_id' => null, 'approved' => true];
    $manifest['records'][0]['assignments']['function_area'] = 'function_area:training-en-coaching';
    $input = $f['service']->read(taxonomyBackfillFile($this, json_encode($manifest)));
    $plan = $f['service']->plan($input);
    expect($plan['ready'])->toBeTrue()->and($plan['counts']['categories_to_create'])->toBe(3);
    $f['service']->execute($input, $plan, taxonomyBackfillStaff());
    $function = $f['first']->categories()->where('type', 'function_area')->sole();
    expect($function->name)->toBe('Training & coaching')->and($function->type)->toBe(CategoryType::function_area);
});

test('a late persistence failure rolls back every category pivot and audit write', function () {
    $f = taxonomyBackfillFixture($this);
    $admin = taxonomyBackfillStaff();
    $plan = $f['service']->plan($f['input']);
    $before = taxonomyBackfillCounts();
    Event::listen('eloquent.created: '.Category::class, function (Category $category): void {
        if ($category->slug === 'recruitment-en-personeelsdiensten') {
            throw new RuntimeException('Synthetic persistence failure');
        }
    });
    expect(fn () => $f['service']->execute($f['input'], $plan, $admin))->toThrow(RuntimeException::class, 'Synthetic persistence failure');
    expect(taxonomyBackfillCounts())->toBe($before);
    $lock = Cache::lock(VacancyImportRunner::sourceLockKey($f['source']->id), 10);
    expect($lock->get())->toBeTrue();
    $lock->release();
});

test('a source lock collision performs no writes and releases previously acquired locks', function () {
    $f = taxonomyBackfillFixture($this);
    $admin = taxonomyBackfillStaff();
    $plan = $f['service']->plan($f['input']);
    $sourceLock = Cache::lock(VacancyImportRunner::sourceLockKey($f['source']->id), 10);
    $sourceLock->get();
    $before = taxonomyBackfillCounts();
    try {
        expect(fn () => $f['service']->execute($f['input'], $plan, $admin))->toThrow(InvalidArgumentException::class, 'bronlock');
        expect(taxonomyBackfillCounts())->toBe($before);
        $global = Cache::lock('vacancies:taxonomy-backfill', 10);
        expect($global->get())->toBeTrue();
        $global->release();
    } finally {
        $sourceLock->release();
    }
});

test('non administrators cannot execute the backfill', function (string $role) {
    $f = taxonomyBackfillFixture($this);
    $before = taxonomyBackfillCounts();
    expect(fn () => $f['service']->execute($f['input'], $f['service']->plan($f['input']), taxonomyBackfillStaff($role)))
        ->toThrow(InvalidArgumentException::class, 'admin');
    expect(taxonomyBackfillCounts())->toBe($before);
})->with(['editor', 'employer']);

test('changed reports and different target fingerprints cannot authorize writes', function (string $fault) {
    $f = taxonomyBackfillFixture($this);
    $admin = taxonomyBackfillStaff();
    $plan = $f['service']->plan($f['input']);
    if ($fault === 'target') {
        $plan['target_sha256'] = str_repeat('0', 64);
        unset($plan['plan_sha256']);
        $plan['plan_sha256'] = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    } else {
        $plan['counts']['would_attach'] = 999;
    }
    $before = taxonomyBackfillCounts();
    expect(fn () => $f['service']->execute($f['input'], $plan, $admin))->toThrow(InvalidArgumentException::class);
    expect(taxonomyBackfillCounts())->toBe($before);
})->with(['target', 'edited_report']);

test('an existing report is never overwritten and dry-run cannot be combined with execute', function () {
    $f = taxonomyBackfillFixture($this);
    $path = taxonomyBackfillFile($this, 'Keep this file');
    $before = taxonomyBackfillCounts();
    $this->artisan('vacancies:backfill-taxonomies', ['manifest' => $f['path'], '--report' => $path])->assertFailed();
    $this->artisan('vacancies:backfill-taxonomies', ['manifest' => $f['path'], '--dry-run' => true, '--execute' => true])->assertFailed();
    expect(file_get_contents($path))->toBe('Keep this file')->and(taxonomyBackfillCounts())->toBe($before);
});
