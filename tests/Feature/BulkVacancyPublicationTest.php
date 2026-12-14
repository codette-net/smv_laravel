<?php

use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Actions\Orders\CreateOrder;
use App\Actions\Placements\AllocatePlacementCredit;
use App\Actions\Vacancies\BulkPublishVacancies;
use App\Actions\Vacancies\PublishVacancy;
use App\Enums\ApplicationMode;
use App\Enums\CompanyStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Pages\ListVacancies;
use App\Imports\VacancyImportRunner;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\Package;
use App\Models\PlacementCredit;
use App\Models\User;
use App\Models\Vacancy;
use Database\Seeders\ManualPlacementPermissionSeeder;
use Database\Seeders\PackageSeeder;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function bulkPublicationStaff(string $role = 'admin'): User
{
    Role::findOrCreate($role, 'web');

    return User::factory()->create()->assignRole($role);
}

function bulkReviewVacancy(array $attributes = []): Vacancy
{
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $source = ImportSource::factory()->for($company)->create();

    return Vacancy::factory()->for($company)->create([
        'import_source_id' => $source->id,
        'source' => VacancySource::Import,
        'status' => VacancyStatus::Pending,
        'application_mode' => ApplicationMode::Internal,
        'is_filled' => false,
        'published_at' => null,
        'deadline_at' => now()->addMonth(),
        'expires_at' => null,
        ...$attributes,
    ]);
}

function bulkReleasedCredit(User $admin, Vacancy $vacancy): PlacementCredit
{
    test()->seed([ManualPlacementPermissionSeeder::class, PackageSeeder::class]);
    $admin->refresh();
    $package = Package::query()->where('slug', 'standard')->firstOrFail();
    $order = app(CreateOrder::class)->executeManual($admin, $vacancy->company->user, $vacancy->company, $package);
    app(IssueManualInvoice::class)->execute($admin, $order, 'BULK-TEST-INVOICE', now(), now()->addMonth());
    $credit = app(ReleaseManualPlacementCredits::class)->execute($admin, $order)->firstOrFail();

    return app(AllocatePlacementCredit::class)->executeForStaff($admin, $credit, $vacancy);
}

test('admin and super admin can explicitly review imported vacancies without commercial credits or source automation approval', function (string $role) {
    $admin = bulkPublicationStaff($role);
    $vacancy = bulkReviewVacancy();
    $before = $vacancy->getAttributes();
    $source = $vacancy->importSource;

    expect($source->approved_at)->toBeNull()->and($source->publishesNewVacanciesAutomatically())->toBeFalse();
    Livewire::actingAs($admin)->test(ListVacancies::class)
        ->mountTableBulkAction('publishSelected', [$vacancy])
        ->assertSet('publicationPreflight.eligible', 1)->assertMountedActionModalSee('1 geschikt')->assertMountedActionModalSee('0 geblokkeerd')
        ->callMountedTableBulkAction()
        ->assertDispatched('deselectAllTableRecords');

    Notification::assertNotified('1 gepubliceerd · 0 overgeslagen · 0 mislukt');
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Active)
        ->and($vacancy->fresh()->published_at)->not->toBeNull()
        ->and($vacancy->placementCredits()->count())->toBe(0)
        ->and($source->fresh()->publication_policy)->toBe($source->publication_policy)
        ->and($source->fresh()->approved_at)->toBeNull()
        ->and(Activity::query()->where('log_name', 'vacancy-publication')->sole()->causer_id)->toBe($admin->id);
    foreach (['company_id', 'source', 'import_source_id', 'source_reference', 'last_seen_at', 'last_seen_import_id', 'description'] as $field) {
        expect($vacancy->fresh()->getAttributes()[$field] ?? null)->toBe($before[$field] ?? null);
    }
})->with(['admin', 'super-admin']);

test('mixed selection confirms reasons and reports successful and skipped records', function () {
    $admin = bulkPublicationStaff();
    $valid = bulkReviewVacancy();
    $invalid = bulkReviewVacancy(['is_filled' => true]);
    Livewire::actingAs($admin)->test(ListVacancies::class)
        ->mountTableBulkAction('publishSelected', [$valid, $invalid])
        ->assertSet('publicationPreflight.eligible', 1)->assertMountedActionModalSee('1 geschikt')->assertMountedActionModalSee('1 geblokkeerd')->assertMountedActionModalSee('vervuld')
        ->callMountedTableBulkAction();
    Notification::assertNotified('1 gepubliceerd · 1 overgeslagen · 0 mislukt');
    expect($valid->fresh()->status)->toBe(VacancyStatus::Active)
        ->and($invalid->fresh()->status)->toBe(VacancyStatus::Pending);
});

test('non administrators cannot invoke publication even outside Filament', function (string $role) {
    $user = bulkPublicationStaff($role);
    $vacancy = bulkReviewVacancy();
    expect(fn () => app(BulkPublishVacancies::class)->execute($user, [$vacancy->id]))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishVacancy::class)->execute($user, $vacancy->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(BulkPublishVacancies::class)->preflight($user, [$vacancy->id]))->toThrow(AuthorizationException::class);
    if ($role === 'editor') {
        Livewire::actingAs($user)->test(ListVacancies::class)->assertTableBulkActionHidden('publishSelected');
    }
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Pending);
})->with(['editor', 'employer', 'candidate']);

test('ineligible lifecycle and malformed imported records cannot be published', function (array $attributes) {
    $admin = bulkPublicationStaff();
    $vacancy = bulkReviewVacancy($attributes);
    $result = app(BulkPublishVacancies::class)->execute($admin, [$vacancy->id]);
    expect($result['successful'])->toBe(0)->and($result['skipped'])->toBe(1)->and($result['failed'])->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with([
    'already published' => [['status' => VacancyStatus::Active]],
    'archived' => [['status' => VacancyStatus::Archived]],
    'expired status' => [['status' => VacancyStatus::Expired]],
    'filled' => [['is_filled' => true]],
    'deadline elapsed' => [['deadline_at' => now()->subDay()]],
    'expiry elapsed' => [['expires_at' => now()->subDay()]],
    'missing source record' => [['missing_since' => now()]],
    'source offlined' => [['source_offlined_at' => now()]],
    'blank reference' => [['source_reference' => '']],
    'empty title' => [['title' => '']],
    'empty sanitized description' => [['description' => '<script>alert(1)</script>']],
    'missing location' => [['location' => '']],
    'unsafe destination' => [['application_mode' => ApplicationMode::External, 'application_url' => 'javascript:alert(1)']],
    'credential destination' => [['application_mode' => ApplicationMode::External, 'application_url' => 'https://secret:token@example.test/apply']],
    'missing email' => [['application_mode' => ApplicationMode::Email, 'application_email' => null]],
    'malformed compensation' => [['salary_min' => 5000, 'salary_max' => 1000]],
    'scheduled separately' => [['published_at' => now()->addDay()]],
]);

test('deleted records inactive sources and unapproved companies are blocked', function () {
    $admin = bulkPublicationStaff();
    $deleted = bulkReviewVacancy();
    $deleted->delete();
    $inactiveSource = bulkReviewVacancy();
    $inactiveSource->importSource->update(['is_active' => false]);
    $pendingCompany = bulkReviewVacancy();
    $pendingCompany->company->update(['status' => CompanyStatus::Pending]);
    $sourceDeleted = bulkReviewVacancy();
    $sourceDeleted->importSource->delete();
    $result = app(BulkPublishVacancies::class)->execute($admin, [$deleted->id, $inactiveSource->id, $pendingCompany->id, $sourceDeleted->id, 999999]);
    expect($result['successful'])->toBe(0)->and($result['skipped'])->toBe(5)->and($result['failed'])->toBe(0);
});

test('manual draft requires released allocated credit and activation remains exactly once without payment', function () {
    $admin = bulkPublicationStaff();
    $vacancy = bulkReviewVacancy(['source' => VacancySource::Manual, 'import_source_id' => null, 'status' => VacancyStatus::Draft]);
    $bulk = app(BulkPublishVacancies::class);
    expect($bulk->execute($admin, [$vacancy->id])['skipped'])->toBe(1);
    $credit = bulkReleasedCredit($admin, $vacancy);
    expect($credit->activated_at)->toBeNull()->and($credit->order->payments()->count())->toBe(0);
    expect($bulk->execute($admin, [$vacancy->id])['successful'])->toBe(1);
    $activatedAt = $credit->fresh()->activated_at;
    expect($bulk->execute($admin, [$vacancy->id])['skipped'])->toBe(1)
        ->and($credit->fresh()->activated_at->equalTo($activatedAt))->toBeTrue()
        ->and($credit->events()->where('event_type', 'activated')->count())->toBe(1)
        ->and($vacancy->fresh()->expires_at->equalTo($credit->fresh()->expires_at))->toBeTrue();
});

test('unusable grants never allow manual publication', function (string $state) {
    $admin = bulkPublicationStaff();
    $vacancy = bulkReviewVacancy(['source' => VacancySource::Manual, 'import_source_id' => null, 'status' => VacancyStatus::Draft]);
    $credit = bulkReleasedCredit($admin, $vacancy);
    match ($state) {
        'expired' => $credit->update(['activated_at' => now()->subMonths(3), 'expires_at' => now()->subDay()]),
        'review' => $credit->update(['review_required_at' => now()]),
        'reversed' => $credit->update(['reversed_at' => now()]),
        'foreign' => $credit->update(['company_id' => Company::factory()->create()->id]),
        'mismatch' => $credit->update(['product_code' => 'superior']),
        'unreleased' => $credit->order->update(['placement_credits_released_at' => null]),
        'invalid duration' => $credit->update(['duration_days_snapshot' => 0]),
        'unpaid stripe' => $credit->order->update(['channel' => OrderChannel::Stripe, 'status' => OrderStatus::PendingPayment]),
    };
    $result = app(BulkPublishVacancies::class)->execute($admin, [$vacancy->id]);
    expect($result['skipped'])->toBe(1)->and($result['failed'])->toBe(0)
        ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Draft);
})->with(['expired', 'review', 'reversed', 'foreign', 'mismatch', 'unreleased', 'invalid duration', 'unpaid stripe']);

test('employer moderation requires submission and retains its credit-free pending path', function () {
    $admin = bulkPublicationStaff();
    $draft = bulkReviewVacancy(['source' => VacancySource::Manual, 'import_source_id' => null, 'status' => VacancyStatus::Draft]);
    $pending = bulkReviewVacancy(['source' => VacancySource::Manual, 'import_source_id' => null, 'status' => VacancyStatus::Pending]);
    $result = app(BulkPublishVacancies::class)->execute($admin, [$draft->id, $pending->id]);
    expect($result['successful'])->toBe(1)->and($result['skipped'])->toBe(1)
        ->and($draft->fresh()->status)->toBe(VacancyStatus::Draft)
        ->and($pending->fresh()->status)->toBe(VacancyStatus::Active);
});

test('execution rechecks eligibility and never expands the reviewed eligible selection', function () {
    $admin = bulkPublicationStaff();
    $eligible = bulkReviewVacancy();
    $blocked = bulkReviewVacancy(['is_filled' => true]);
    $component = Livewire::actingAs($admin)->test(ListVacancies::class)->mountTableBulkAction('publishSelected', [$eligible, $blocked]);
    $eligible->update(['missing_since' => now()]);
    $blocked->update(['is_filled' => false]);
    $component->callMountedTableBulkAction();
    expect($eligible->fresh()->status)->toBe(VacancyStatus::Pending)->and($blocked->fresh()->status)->toBe(VacancyStatus::Pending);
    Notification::assertNotified('0 gepubliceerd · 2 overgeslagen · 0 mislukt');
});

test('a record deleted after confirmation is still counted as skipped', function () {
    $vacancy = bulkReviewVacancy();
    $component = Livewire::actingAs(bulkPublicationStaff())->test(ListVacancies::class)
        ->mountTableBulkAction('publishSelected', [$vacancy]);
    $vacancy->delete();
    $component->callMountedTableBulkAction();
    Notification::assertNotified('0 gepubliceerd · 1 overgeslagen · 0 mislukt');
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Pending);
});

test('a late lifecycle failure rolls back only its record including audit and activation', function () {
    $admin = bulkPublicationStaff();
    $good = bulkReviewVacancy();
    $bad = bulkReviewVacancy(['source' => VacancySource::Manual, 'import_source_id' => null, 'status' => VacancyStatus::Draft]);
    $credit = bulkReleasedCredit($admin, $bad);
    $after = bulkReviewVacancy();
    $badId = $bad->id;
    DB::unprepared("CREATE TRIGGER bulk_publication_audit_failure BEFORE INSERT ON activity_log WHEN NEW.subject_id = {$badId} BEGIN SELECT RAISE(ABORT, 'private database diagnostic'); END");
    try {
        $result = app(BulkPublishVacancies::class)->execute($admin, [$good->id, $badId, $after->id]);
    } finally {
        DB::unprepared('DROP TRIGGER bulk_publication_audit_failure');
    }
    expect($result['successful'])->toBe(2)->and($result['failed'])->toBe(1)->and($result['skipped'])->toBe(0)
        ->and(implode(' ', $result['messages']))->not->toContain('private database diagnostic')
        ->and($bad->fresh()->status)->toBe(VacancyStatus::Draft)
        ->and($credit->fresh()->activated_at)->toBeNull()
        ->and($credit->events()->where('event_type', 'activated')->count())->toBe(0)
        ->and(CommercialNotification::query()->where('vacancy_id', $bad->id)->count())->toBe(0)
        ->and($bad->fresh()->published_at)->toBeNull()
        ->and($good->fresh()->status)->toBe(VacancyStatus::Active)
        ->and($after->fresh()->status)->toBe(VacancyStatus::Active)
        ->and(Activity::query()->count())->toBe(2);
});

test('empty duplicate and oversized selections are handled safely', function () {
    $admin = bulkPublicationStaff();
    $vacancy = bulkReviewVacancy();
    $bulk = app(BulkPublishVacancies::class);
    expect($bulk->preflight($admin, [])['eligible'])->toBe(0)
        ->and($bulk->execute($admin, [])['successful'])->toBe(0)
        ->and($bulk->execute($admin, [$vacancy->id, $vacancy->id])['successful'])->toBe(1)
        ->and(fn () => $bulk->execute($admin, range(1, 101)))->toThrow(ValidationException::class)
        ->and(fn () => $bulk->preflight($admin, range(1, 101)))->toThrow(ValidationException::class);
});

test('a full bounded batch publishes one hundred records without a whole batch transaction', function () {
    $admin = bulkPublicationStaff();
    $template = bulkReviewVacancy();
    $records = Vacancy::factory()->count(100)->create([
        'company_id' => $template->company_id,
        'import_source_id' => $template->import_source_id,
        'source' => VacancySource::Import,
        'status' => VacancyStatus::Pending,
        'application_mode' => ApplicationMode::Internal,
        'published_at' => null,
        'is_filled' => false,
        'deadline_at' => now()->addMonth(),
        'expires_at' => null,
    ]);
    $bulk = app(BulkPublishVacancies::class);
    expect($bulk->preflight($admin, $records->modelKeys())['eligible'])->toBe(100);
    $result = $bulk->execute($admin, $records->modelKeys());
    expect($result['successful'])->toBe(100)->and($result['skipped'])->toBe(0)->and($result['failed'])->toBe(0)
        ->and(Activity::query()->where('log_name', 'vacancy-publication')->count())->toBe(100)
        ->and($template->fresh()->status)->toBe(VacancyStatus::Pending);
});

test('valid upper-only compensation ranges do not block editorial publication', function () {
    $vacancy = bulkReviewVacancy(['salary_min' => null, 'salary_max' => 5000, 'rate_min' => null, 'rate_max' => 100]);
    expect(app(BulkPublishVacancies::class)->execute(bulkPublicationStaff(), [$vacancy->id])['successful'])->toBe(1);
});

test('publication respects the import runner source lock and can be safely retried', function () {
    $vacancy = bulkReviewVacancy();
    $admin = bulkPublicationStaff();
    $lock = Cache::lock(VacancyImportRunner::sourceLockKey($vacancy->import_source_id), VacancyImportRunner::SOURCE_LOCK_SECONDS);
    expect($lock->get())->toBeTrue();
    try {
        $result = app(BulkPublishVacancies::class)->execute($admin, [$vacancy->id]);
        expect($result['skipped'])->toBe(1)->and($result['messages'][0])->toContain('importbron wordt al verwerkt')
            ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Pending);
    } finally {
        $lock->release();
    }
    expect(app(BulkPublishVacancies::class)->execute($admin, [$vacancy->id])['successful'])->toBe(1);
    $available = Cache::lock(VacancyImportRunner::sourceLockKey($vacancy->import_source_id), VacancyImportRunner::SOURCE_LOCK_SECONDS);
    expect($available->get())->toBeTrue();
    $available->release();
});
