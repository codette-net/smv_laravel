<?php

use App\Enums\AdvertisingPackage;
use App\Enums\CategoryType;
use App\Enums\ImportMissingVacancyPolicy;
use App\Enums\ImportPublicationPolicy;
use App\Enums\ImportStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Application;
use App\Models\BlogPost;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\Import;
use App\Models\ImportSource;
use App\Models\Order;
use App\Models\OrderOperation;
use App\Models\OutboundApplyClick;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PlacementCredit;
use App\Models\PlacementCreditEvent;
use App\Models\User;
use App\Models\Vacancy;
use App\Models\VacancyDetailView;
use App\Support\Vacancies\RelevantVacancies;
use Database\Seeders\AcceptanceDemoSeeder;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function seedAcceptanceDataset(): void
{
    test()->seed(AcceptanceDemoSeeder::class);
}

test('acceptance seeder creates the documented role, company, vacancy, source and history scenarios', function (): void {
    seedAcceptanceDataset();

    expect(User::query()->where('email', 'like', '%@smv-acceptance.test')->count())->toBe(8)
        ->and(Role::query()->whereIn('name', ['candidate', 'employer', 'editor', 'admin', 'super-admin'])->count())->toBe(5)
        ->and(Company::query()->where('slug', 'like', 'acceptance-company-%')->count())->toBe(6)
        ->and(Vacancy::query()->where('reference', 'like', 'acceptance-%')->count())->toBeGreaterThanOrEqual(13)
        ->and(Vacancy::query()->where('source', VacancySource::Manual->value)->where('status', VacancyStatus::Draft->value)->where('reference', 'acceptance-manual-draft')->exists())->toBeTrue()
        ->and(Vacancy::query()->where('source', VacancySource::Manual->value)->where('status', VacancyStatus::Active->value)->where('is_filled', true)->where('reference', 'acceptance-manual-filled')->exists())->toBeTrue()
        ->and(Vacancy::query()->where('source', VacancySource::Import->value)->where('source_reference', 'acceptance-import-review')->where('status', VacancyStatus::Pending->value)->exists())->toBeTrue()
        ->and(Vacancy::query()->where('source_reference', 'acceptance-import-missing')->whereNotNull('missing_since')->exists())->toBeTrue()
        ->and(Vacancy::query()->where('source_reference', 'acceptance-import-offline')->where('status', VacancyStatus::Archived->value)->whereNotNull('source_offlined_at')->exists())->toBeTrue()
        ->and(Vacancy::query()->where('source_reference', 'acceptance-import-restored')->where('status', VacancyStatus::Active->value)->whereNull('missing_since')->whereNull('source_offlined_at')->exists())->toBeTrue()
        ->and(Order::query()->whereIn('order_number', ['SMV-ACCEPTANCE-DRAFT', 'SMV-ACCEPTANCE-PENDING'])->count())->toBe(2)
        ->and(Order::query()->where('order_number', 'SMV-ACCEPTANCE-PENDING')->where('status', 'pending_payment')->whereHas('orderItems')->exists())->toBeTrue()
        ->and(Order::query()->where('order_number', 'SMV-ACCEPTANCE-PENDING')->where('vat_rate_basis_points', 2100)->where('vat_cents', 8358)->exists())->toBeTrue()
        ->and(Order::query()->where('order_number', 'SMV-ACCEPTANCE-PAID')->where('status', 'paid')->exists())->toBeTrue()
        ->and(Order::query()->where('order_number', 'SMV-ACCEPTANCE-CANCELLABLE')->where('status', 'pending_payment')->exists())->toBeTrue()
        ->and(Order::query()->where('order_number', 'SMV-ACCEPTANCE-REFUNDED')->where('status', 'refunded')->exists())->toBeTrue()
        ->and(Order::query()->where('order_number', 'SMV-ACCEPTANCE-REFUND-REVIEW')->where('status', 'refunded')->exists())->toBeTrue()
        ->and(OrderOperation::query()->where('provider_status', 'succeeded')->count())->toBe(2)
        ->and(OrderOperation::query()->where('status', 'requires_review')->count())->toBe(1)
        ->and(Payment::query()->whereIn('idempotency_key', ['acceptance-payment-failed', 'acceptance-payment-cancelled', 'acceptance-payment-paid'])->count())->toBe(3)
        // Two commerce confirmations plus the two SMV-120C refund confirmations.
        ->and(CommercialNotification::query()->where('recipient_email', 'employer@smv-acceptance.test')->where('status', 'sent')->count())->toBe(4)
        ->and(Package::query()->whereIn('slug', ['standard', 'superior', 'custom'])->count())->toBe(3);

    expect(User::query()->where('email', 'candidate@smv-acceptance.test')->whereNotNull('email_verified_at')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'employer@smv-acceptance.test')->whereNotNull('email_verified_at')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'unverified_candidate@smv-acceptance.test')->whereNull('email_verified_at')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'unverified_employer@smv-acceptance.test')->whereNull('email_verified_at')->exists())->toBeTrue()
        ->and(Company::query()->whereBelongsTo(User::query()->where('email', 'unverified_employer@smv-acceptance.test')->firstOrFail())->exists())->toBeTrue();

    $availableStandard = PlacementCredit::query()
        ->where('product_code', AdvertisingPackage::Standard->value)
        ->whereNull('vacancy_id')
        ->whereHas('order', fn ($query) => $query->where('order_number', 'SMV-ACCEPTANCE-CREDIT-STANDARD'))
        ->sole();
    $availableSuperior = PlacementCredit::query()
        ->where('product_code', AdvertisingPackage::Superior->value)
        ->whereNull('vacancy_id')
        ->whereHas('order', fn ($query) => $query->where('order_number', 'SMV-ACCEPTANCE-CREDIT-SUPERIOR'))
        ->sole();
    $pendingPlacement = PlacementCredit::query()
        ->whereHas('vacancy', fn ($query) => $query->where('reference', 'acceptance-placement-pending'))
        ->sole();
    $standardPlacement = PlacementCredit::query()
        ->whereHas('vacancy', fn ($query) => $query->where('reference', 'acceptance-manual-external'))
        ->sole();
    $superiorPlacement = PlacementCredit::query()
        ->whereHas('vacancy', fn ($query) => $query->where('reference', 'acceptance-placement-superior-active'))
        ->sole();
    $expiredPlacement = PlacementCredit::query()
        ->whereHas('vacancy', fn ($query) => $query->where('reference', 'acceptance-placement-expired'))
        ->sole();

    expect($availableStandard->activated_at)->toBeNull()
        ->and($availableSuperior->activated_at)->toBeNull()
        ->and($pendingPlacement->allocated_at)->not->toBeNull()
        ->and($pendingPlacement->activated_at)->toBeNull()
        ->and($standardPlacement->activated_at)->not->toBeNull()
        ->and($superiorPlacement->activated_at)->not->toBeNull()
        ->and($expiredPlacement->expires_at?->isPast())->toBeTrue()
        ->and(PlacementCreditEvent::query()->where('event_type', 'granted')->count())->toBe(PlacementCredit::count());

    $internal = Vacancy::query()->where('reference', 'acceptance-manual-internal')->firstOrFail();
    $external = Vacancy::query()->where('reference', 'acceptance-manual-external')->firstOrFail();
    $imported = Vacancy::query()->where('source_reference', 'acceptance-import-active')->firstOrFail();

    expect($internal->company->commercial_priority)->toBe(5)
        ->and($internal->promotional_banner_enabled)->toBeTrue()
        ->and($internal->isPromotionalBannerActive())->toBeTrue()
        ->and($internal->commercial_priority_adjustment)->toBe(5)
        ->and($internal->placement_package)->toBe(AdvertisingPackage::Superior)
        ->and($external->commercial_priority_adjustment)->toBe(0)
        ->and($imported->commercial_priority_adjustment)->toBe(6)
        ->and(Vacancy::query()->withCommercialPriority()->findOrFail($internal->id)->commercialPriorityComponents())->toBe([
            'package' => 0,
            'company' => 5,
            'vacancy' => 5,
            'effective' => 10,
        ]);

    $completeCompany = $internal->company->load(['sectors', 'companyCategories']);
    expect($completeCompany->sectors->pluck('slug')->all())->toBe(['financiele-dienstverlening'])
        ->and($completeCompany->companyCategories->pluck('slug')->all())->toBe(['saas'])
        ->and($internal->categories()->where('type', CategoryType::sector->value)->pluck('slug')->all())
        ->toEqualCanonicalizing(['saas', 'it'])
        ->and($completeCompany->sectors->modelKeys())->not->toContain(
            $internal->categories()->where('type', CategoryType::sector->value)->where('slug', 'saas')->value('categories.id'),
        );

    $blogPost = BlogPost::query()->where('slug', 'zo-bouw-je-een-moderne-contentstrategie')->firstOrFail();
    $blogPost->load(['functionAreas', 'sectors']);
    $blogResults = app(RelevantVacancies::class)->forBlogPost($blogPost);

    expect($blogPost->vacancies->modelKeys())->toBe([$internal->id])
        ->and($blogPost->functionAreas->pluck('slug')->all())->toBe(['business-development'])
        ->and($blogPost->sectors->pluck('slug')->all())->toBe(['fintech'])
        ->and($blogResults->first()->is($internal))->toBeTrue()
        ->and($blogResults->pluck('title')->all())->toContain('Business developer externe sollicitatielink');
});

test('acceptance imports use safe local fixtures and expose useful policy and monitoring states', function (): void {
    seedAcceptanceDataset();

    $trusted = ImportSource::query()->where('slug', 'acceptance-source-trusted')->firstOrFail();
    $review = ImportSource::query()->where('slug', 'acceptance-source-review')->firstOrFail();
    $manual = ImportSource::query()->where('slug', 'acceptance-source-manual')->firstOrFail();

    expect($trusted->publication_policy)->toBe(ImportPublicationPolicy::AutoPublish)
        ->and($trusted->missing_vacancy_policy)->toBe(ImportMissingVacancyPolicy::AutoOffline)
        ->and($trusted->isEligibleForAutomaticExecution())->toBeTrue()
        ->and($review->publication_policy)->toBe(ImportPublicationPolicy::ReviewRequired)
        ->and($review->missing_vacancy_policy)->toBe(ImportMissingVacancyPolicy::ReviewRequired)
        ->and($review->isEligibleForAutomaticExecution())->toBeFalse()
        ->and($manual->endpoint_url)->toBeNull()
        ->and($manual->automatic_import_enabled)->toBeFalse()
        ->and($manual->imports()->count())->toBe(0)
        ->and(ImportSource::query()->where('slug', 'like', 'acceptance-source-%')->get()->every(fn (ImportSource $source): bool => $source->credentials === null))->toBeTrue()
        ->and(ImportSource::query()->where('slug', 'like', 'acceptance-source-%')->pluck('endpoint_url')->filter()->every(fn (string $url): bool => str_contains($url, 'acceptance.invalid')))->toBeTrue()
        ->and(ImportSource::query()->where('slug', 'like', 'acceptance-source-%')->pluck('endpoint_url')->filter()->every(fn (string $url): bool => ! preg_match('/joobs|vnom|partner/i', $url)))->toBeTrue()
        ->and(Import::query()->where('status', ImportStatus::Completed->value)->exists())->toBeTrue()
        ->and(Import::query()->where('status', ImportStatus::Incomplete->value)->exists())->toBeTrue()
        ->and(Import::query()->where('status', ImportStatus::Failed->value)->exists())->toBeTrue()
        ->and(Import::query()->where('status', ImportStatus::Skipped->value)->exists())->toBeTrue();
});

test('acceptance seeder creates candidate account history and outbound reporting data without fake external applications', function (): void {
    seedAcceptanceDataset();

    $candidate = User::query()->where('email', 'candidate@smv-acceptance.test')->firstOrFail();

    expect($candidate->savedVacancies()->where('reference', 'acceptance-manual-internal')->exists())->toBeTrue()
        ->and($candidate->savedCompanies()->where('slug', 'acceptance-company-complete')->exists())->toBeTrue()
        ->and(Application::query()->where('candidate_id', $candidate->id)->count())->toBe(1)
        ->and(Application::query()->where('candidate_id', $candidate->id)->whereHas('vacancy', fn ($query) => $query->where('application_mode', 'external'))->count())->toBe(0)
        ->and(OutboundApplyClick::query()->count())->toBe(5)
        ->and(OutboundApplyClick::query()->whereHas('vacancy', fn ($query) => $query->where('source', VacancySource::Import->value))->exists())->toBeTrue()
        ->and(OutboundApplyClick::query()->where('clicked_at', '<', now()->subDays(30))->exists())->toBeFalse()
        ->and(VacancyDetailView::query()->count())->toBe(12)
        ->and(VacancyDetailView::query()->whereHas('vacancy', fn ($query) => $query->where('source', VacancySource::Manual->value))->exists())->toBeTrue()
        ->and(VacancyDetailView::query()->whereHas('vacancy', fn ($query) => $query->where('source', VacancySource::Import->value))->exists())->toBeTrue();
});

test('acceptance seeder separates legacy classification, staff authorization and dual account context', function (): void {
    seedAcceptanceDataset();

    $admin = User::query()->where('email', 'admin@smv-acceptance.test')->firstOrFail();
    $dual = User::query()->where('email', 'dual@smv-acceptance.test')->firstOrFail();

    expect($admin->role)->toBe('candidate')
        ->and($admin->getRoleNames()->all())->toBe(['admin'])
        ->and($admin->canAccessPanel(Panel::make()))->toBeTrue()
        ->and($admin->can('manual_placements.create'))->toBeTrue()
        ->and($admin->can('manual_placements.release_credits'))->toBeTrue()
        ->and($dual->role)->toBe('candidate')
        ->and($dual->getRoleNames()->sort()->values()->all())->toBe(['candidate', 'employer'])
        ->and($dual->companies()->where('slug', 'acceptance-company-dual')->exists())->toBeTrue()
        ->and($dual->applications()->exists())->toBeTrue()
        ->and($dual->accountContextLabels())->toBe(['Kandidaat', 'Werkgever'])
        ->and($dual->canAccessPanel(Panel::make()))->toBeFalse();
});

test('acceptance seeder is idempotent for deterministic fixture records', function (): void {
    seedAcceptanceDataset();

    $counts = [
        'users' => User::query()->where('email', 'like', '%@smv-acceptance.test')->count(),
        'companies' => Company::query()->where('slug', 'like', 'acceptance-company-%')->count(),
        'vacancies' => Vacancy::query()->where('reference', 'like', 'acceptance-%')->count(),
        'sources' => ImportSource::query()->where('slug', 'like', 'acceptance-source-%')->count(),
        'imports' => Import::query()->where('filename', 'like', 'acceptance-%')->count(),
        'applications' => Application::query()->whereHas('candidate', fn ($query) => $query->where('email', 'like', '%@smv-acceptance.test'))->count(),
        'clicks' => OutboundApplyClick::query()->count(),
        'detail_views' => VacancyDetailView::query()->count(),
        'orders' => Order::query()->whereIn('order_number', ['SMV-ACCEPTANCE-DRAFT', 'SMV-ACCEPTANCE-PENDING', 'SMV-ACCEPTANCE-PAID'])->count(),
        'payments' => Payment::query()->whereIn('idempotency_key', ['acceptance-payment-failed', 'acceptance-payment-cancelled', 'acceptance-payment-paid'])->count(),
        'packages' => Package::query()->whereIn('slug', ['standard', 'superior', 'custom'])->count(),
        'placement_credits' => PlacementCredit::query()->count(),
        'placement_credit_events' => PlacementCreditEvent::query()->count(),
        'order_operations' => OrderOperation::query()->count(),
    ];

    seedAcceptanceDataset();

    expect([
        'users' => User::query()->where('email', 'like', '%@smv-acceptance.test')->count(),
        'companies' => Company::query()->where('slug', 'like', 'acceptance-company-%')->count(),
        'vacancies' => Vacancy::query()->where('reference', 'like', 'acceptance-%')->count(),
        'sources' => ImportSource::query()->where('slug', 'like', 'acceptance-source-%')->count(),
        'imports' => Import::query()->where('filename', 'like', 'acceptance-%')->count(),
        'applications' => Application::query()->whereHas('candidate', fn ($query) => $query->where('email', 'like', '%@smv-acceptance.test'))->count(),
        'clicks' => OutboundApplyClick::query()->count(),
        'detail_views' => VacancyDetailView::query()->count(),
        'orders' => Order::query()->whereIn('order_number', ['SMV-ACCEPTANCE-DRAFT', 'SMV-ACCEPTANCE-PENDING', 'SMV-ACCEPTANCE-PAID'])->count(),
        'payments' => Payment::query()->whereIn('idempotency_key', ['acceptance-payment-failed', 'acceptance-payment-cancelled', 'acceptance-payment-paid'])->count(),
        'packages' => Package::query()->whereIn('slug', ['standard', 'superior', 'custom'])->count(),
        'placement_credits' => PlacementCredit::query()->count(),
        'placement_credit_events' => PlacementCreditEvent::query()->count(),
        'order_operations' => OrderOperation::query()->count(),
    ])->toBe($counts);
});

test('acceptance seeder refuses production environments before writing fixtures', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        expect(fn () => app(AcceptanceDemoSeeder::class)->run())
            ->toThrow(RuntimeException::class, 'AcceptanceDemoSeeder is limited');
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }

    expect(User::query()->count())->toBe(0)
        ->and(Company::query()->count())->toBe(0)
        ->and(Vacancy::query()->count())->toBe(0);
});
