<?php

use App\Enums\AdvertisingPackage;
use App\Enums\CategoryType;
use App\Enums\CommercialNotificationType;
use App\Enums\CompensationPeriod;
use App\Enums\PlacementCreditEventType;
use App\Enums\SalaryBasis;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Pages\CreateVacancy;
use App\Filament\Resources\Vacancies\Pages\EditVacancy;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Category;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlacementCredit;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyPublicationEligibility;
use Carbon\Carbon;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    collect(['super-admin', 'admin', 'editor', 'employer', 'candidate'])
        ->each(fn (string $role) => Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

    Carbon::setTestNow('2026-08-17 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function vacancyAdminUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('an administrator can create a manual vacancy with lifecycle fields and categories', function () {
    $administrator = vacancyAdminUser('admin');
    $company = Company::factory()->create();
    $category = Category::create([
        'name' => 'Sales',
        'slug' => 'sales',
        'type' => CategoryType::function_area,
    ]);
    $qualification = Category::create([
        'name' => 'HBO',
        'slug' => 'hbo',
        'type' => CategoryType::qualification,
    ]);

    $this->actingAs($administrator);

    Livewire::test(CreateVacancy::class)
        ->fillForm([
            'company_id' => $company->id,
            'title' => 'Accountmanager',
            'description' => '<h2>De functie</h2><p onclick="bad()">Een commerciële functie met voldoende inhoud voor een duidelijke vacaturetekst.</p><script>secret()</script>',
            'status' => VacancyStatus::Active->value,
            'published_at' => now()->toDateTimeString(),
            'expires_at' => now()->addMonths(3)->toDateTimeString(),
            'application_email' => 'solliciteren@example.test',
            'application_url' => 'https://example.test/solliciteren',
            'is_featured' => true,
            'is_filled' => false,
            'function_area_categories' => [$category->id],
            'qualification_categories' => [$qualification->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $vacancy = Vacancy::query()->sole();

    expect($vacancy->company->is($company))->toBeTrue()
        ->and($vacancy->status)->toBe(VacancyStatus::Active)
        ->and($vacancy->source)->toBe(VacancySource::Manual)
        ->and($vacancy->description)->toContain('<h2>De functie</h2>')
        ->and($vacancy->description)->not->toContain('onclick', '<script', 'secret()')
        ->and($vacancy->deadline_at?->equalTo(now()->addMonths(2)))->toBeTrue()
        ->and($vacancy->categories->contains($category))->toBeTrue()
        ->and($vacancy->categories->contains($qualification))->toBeTrue()
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::VacancyPublicationConfirmation->value)->count())->toBe(1);
});

test('create form hydrates an authorized query Company through the data state path', function () {
    $administrator = vacancyAdminUser('admin');
    $company = Company::factory()->create();

    Livewire::actingAs($administrator)
        ->withQueryParams(['company_id' => (string) $company->id])
        ->test(CreateVacancy::class)
        ->assertSet('data.company_id', $company->id)
        ->assertSee('Geen credit gekoppeld. Sla deze vacature op als concept.');
});

test('create form leaves Company unset for missing malformed and unknown query identifiers', function () {
    $administrator = vacancyAdminUser('admin');

    Livewire::actingAs($administrator)
        ->withQueryParams([])
        ->test(CreateVacancy::class)
        ->assertSet('data.company_id', null);

    foreach (['bad-id', ['7'], '999999'] as $value) {
        Livewire::actingAs($administrator)
            ->withQueryParams(['company_id' => $value])
            ->test(CreateVacancy::class)
            ->assertSet('data.company_id', null);
    }
});

test('unauthorized Company is not preselected and a valid preselection persists after draft creation', function () {
    $owner = vacancyAdminUser('employer');
    $ownedCompany = Company::factory()->for($owner, 'user')->create();
    $foreignCompany = Company::factory()->create();

    Livewire::actingAs($owner)
        ->withQueryParams(['company_id' => (string) $foreignCompany->id])
        ->test(CreateVacancy::class)
        ->assertSet('data.company_id', null);

    $administrator = vacancyAdminUser('admin');
    Livewire::actingAs($administrator)
        ->withQueryParams(['company_id' => (string) $ownedCompany->id])
        ->test(CreateVacancy::class)
        ->fillForm([
            'title' => 'Voorbereide sales vacature',
            'description' => 'Een uitgebreide vacaturetekst die als concept bewaard wordt tot de plaatsingsrechten zijn vrijgegeven.',
            'status' => VacancyStatus::Draft->value,
            'application_email' => 'sales@example.test',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Vacancy::query()->where('title', 'Voorbereide sales vacature')->sole()->company_id)
        ->toBe($ownedCompany->id);
});

test('Vacancy taxonomy editing is type scoped and rejects forged wrong-type IDs', function () {
    $administrator = vacancyAdminUser('admin');
    $company = Company::factory()->create();
    $vacancy = Vacancy::factory()->create(['company_id' => $company]);
    $companyCategory = Category::factory()->create(['type' => CategoryType::company_category]);
    $oldSector = Category::factory()->create(['type' => CategoryType::sector]);
    $sectorParent = Category::factory()->create(['type' => CategoryType::sector]);
    $sectorChild = Category::factory()->create(['type' => CategoryType::sector, 'parent_id' => $sectorParent->id]);
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $vacancy->categories()->attach([$companyCategory->id, $oldSector->id]);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([
            'sector_categories' => [$sectorChild->id],
            'function_area_categories' => [$functionArea->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($vacancy->fresh()->categories->modelKeys())->toEqualCanonicalizing([
        $companyCategory->id,
        $sectorChild->id,
        $functionArea->id,
    ]);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['sector_categories' => [$functionArea->id]])
        ->call('save')
        ->assertHasFormErrors(['sector_categories.0']);

    expect($vacancy->fresh()->categories->modelKeys())->toEqualCanonicalizing([
        $companyCategory->id,
        $sectorChild->id,
        $functionArea->id,
    ]);
});

test('editing a vacancy does not overwrite its existing deadline', function () {
    $administrator = vacancyAdminUser('admin');
    $deadline = now()->addDays(10);
    $vacancy = Vacancy::factory()->create([
        'company_id' => Company::factory(),
        'deadline_at' => $deadline,
    ]);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['title' => 'Aangepaste functietitel'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($vacancy->fresh()->deadline_at?->equalTo($deadline))->toBeTrue();
});

test('Filament persists explicit compensation metadata and rejects zero amounts', function () {
    $administrator = vacancyAdminUser('admin');
    $vacancy = Vacancy::factory()->create([
        'company_id' => Company::factory(),
        'salary_min' => null,
        'salary_max' => null,
        'salary_currency' => null,
        'salary_period' => null,
        'salary_basis' => null,
        'rate_min' => null,
        'rate_max' => null,
        'rate_currency' => null,
        'rate_period' => null,
    ]);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([
            'salary_min' => 3500,
            'salary_max' => 4500,
            'salary_currency' => 'eur',
            'salary_period' => CompensationPeriod::Month->value,
            'salary_basis' => SalaryBasis::GrossFullTimeEquivalent->value,
            'rate_min' => 95,
            'rate_max' => 125,
            'rate_currency' => 'eur',
            'rate_period' => CompensationPeriod::Hour->value,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $vacancy->refresh();
    expect($vacancy->salary_currency)->toBe('EUR')
        ->and($vacancy->salary_period)->toBe(CompensationPeriod::Month)
        ->and($vacancy->salary_basis)->toBe(SalaryBasis::GrossFullTimeEquivalent)
        ->and($vacancy->rate_currency)->toBe('EUR')
        ->and($vacancy->rate_period)->toBe(CompensationPeriod::Hour);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['salary_min' => 0])
        ->call('save')
        ->assertHasFormErrors(['salary_min']);
});

test('an administrator can configure a scheduled promotional banner without changing vacancy lifecycle or featured state', function () {
    $administrator = vacancyAdminUser('admin');
    $vacancy = Vacancy::factory()->create([
        'company_id' => Company::factory(),
        'is_featured' => false,
        'status' => VacancyStatus::Active,
    ]);
    $startsAt = now()->addDay();
    $endsAt = now()->addDays(2);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([
            'promotional_banner_enabled' => true,
            'promotional_banner_starts_at' => $startsAt->toDateTimeString(),
            'promotional_banner_ends_at' => $endsAt->toDateTimeString(),
            'promotional_banner_text' => 'Tijdelijke promotietekst',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $vacancy->refresh();
    expect($vacancy->promotional_banner_enabled)->toBeTrue()
        ->and($vacancy->promotional_banner_starts_at?->equalTo($startsAt))->toBeTrue()
        ->and($vacancy->promotional_banner_ends_at?->equalTo($endsAt))->toBeTrue()
        ->and($vacancy->promotional_banner_text)->toBe('Tijdelijke promotietekst')
        ->and($vacancy->is_featured)->toBeFalse()
        ->and($vacancy->isPromotionalBannerActive())->toBeFalse();
});

test('the promotional banner end cannot precede its start in Filament', function () {
    $administrator = vacancyAdminUser('admin');
    $vacancy = Vacancy::factory()->create(['company_id' => Company::factory()]);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([
            'promotional_banner_enabled' => true,
            'promotional_banner_starts_at' => now()->addDay()->toDateTimeString(),
            'promotional_banner_ends_at' => now()->toDateTimeString(),
        ])
        ->call('save')
        ->assertHasFormErrors(['promotional_banner_ends_at']);
});

test('admin publication without a date publishes now while later edits preserve the date', function () {
    $administrator = vacancyAdminUser('admin');
    $vacancy = Vacancy::factory()->create([
        'company_id' => Company::factory(),
        'status' => VacancyStatus::Pending,
        'published_at' => null,
        'is_filled' => false,
        'deadline_at' => now()->addMonth(),
        'expires_at' => now()->addMonths(2),
    ]);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([
            'status' => VacancyStatus::Active->value,
            'published_at' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $publishedAt = $vacancy->fresh()->published_at;
    expect($publishedAt?->equalTo(now()))->toBeTrue();

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['title' => 'Titel na publicatie'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($vacancy->fresh()->published_at?->equalTo($publishedAt))->toBeTrue();
});

test('admin publication preserves an explicitly selected future schedule', function () {
    $administrator = vacancyAdminUser('admin');
    $future = now()->addDay();
    $vacancy = Vacancy::factory()->create([
        'company_id' => Company::factory(),
        'status' => VacancyStatus::Pending,
        'published_at' => null,
    ]);

    $this->actingAs($administrator);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([
            'status' => VacancyStatus::Active->value,
            'published_at' => $future->toDateTimeString(),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($vacancy->fresh()->published_at?->equalTo($future))->toBeTrue()
        ->and(Vacancy::publiclyVisible()->whereKey($vacancy)->exists())->toBeFalse();
});

test('editor cannot publish a manual commercial vacancy before a released credit is allocated', function () {
    $editor = vacancyAdminUser('editor');
    $company = Company::factory()->create();
    $vacancy = Vacancy::factory()->for($company)->create([
        'status' => VacancyStatus::Draft,
        'placement_package' => AdvertisingPackage::Standard,
    ]);

    Livewire::actingAs($editor)
        ->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->assertSee(VacancyPublicationEligibility::MANUAL_DRAFT_GUIDANCE)
        ->assertSee('Geen credit gekoppeld.')
        ->assertSee(VacancyPublicationEligibility::EDITOR_BLOCKED_MESSAGE)
        ->fillForm(['status' => VacancyStatus::Active->value])
        ->call('save')
        ->assertHasFormErrors();

    Livewire::actingAs($editor)
        ->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['status' => VacancyStatus::Pending->value])
        ->call('save')
        ->assertHasFormErrors();

    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Draft)
        ->and(PlacementCredit::query()->where('vacancy_id', $vacancy->id)->exists())->toBeFalse();
});

test('editor may publish immediately after same-company credit allocation without payment recording', function () {
    $editor = vacancyAdminUser('editor');
    $company = Company::factory()->create();
    $vacancy = Vacancy::factory()->for($company)->create([
        'status' => VacancyStatus::Draft,
        'is_filled' => false,
        'placement_package' => AdvertisingPackage::Standard,
    ]);
    $credit = PlacementCredit::query()->create([
        'order_id' => ($order = Order::factory()->for($company)->create())->id,
        'order_item_id' => OrderItem::factory()->for($order)->create()->id,
        'company_id' => $company->id,
        'product_code' => AdvertisingPackage::Standard->value,
        'package_name_snapshot' => 'Standaard',
        'package_type_snapshot' => 'placement',
        'duration_days_snapshot' => 60,
        'commercial_priority_snapshot' => 0,
        'benefits_snapshot' => [],
        'grant_sequence' => 1,
        'granted_at' => now(),
        'vacancy_id' => $vacancy->id,
        'allocated_at' => now(),
    ]);
    expect($vacancy->fresh()->placement_package->value)->toBe($credit->product_code)
        ->and(app(VacancyPublicationEligibility::class)->hasEligibleCredit($vacancy->fresh()))->toBeTrue()
        ->and(app(VacancyPublicationEligibility::class)->canEditorPublish($vacancy->fresh()))->toBeTrue();

    Livewire::actingAs($editor)
        ->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->assertSee(VacancyPublicationEligibility::MANUAL_ELIGIBLE_GUIDANCE)
        ->assertSee('Credit gekoppeld, vacature nog concept. Je kunt deze vacature nu direct publiceren.')
        ->assertSee('Publiceren')
        ->fillForm(['status' => VacancyStatus::Active->value])
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::actingAs($editor)
        ->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->assertSee('Credit actief, vacature gepubliceerd.')
        ->fillForm(['status' => VacancyStatus::Active->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Active)
        ->and($credit->fresh()->activated_at)->not->toBeNull()
        ->and($vacancy->placementCredits()->count())->toBe(1)
        ->and($credit->events()->where('event_type', PlacementCreditEventType::Activated->value)->count())->toBe(1);
});

test('a Company with an allocated credit cannot be changed through Vacancy editing', function () {
    $administrator = vacancyAdminUser('admin');
    $company = Company::factory()->create();
    $otherCompany = Company::factory()->create();
    $vacancy = Vacancy::factory()->for($company)->create([
        'status' => VacancyStatus::Draft,
        'placement_package' => AdvertisingPackage::Standard,
    ]);
    $order = Order::factory()->for($company)->create();
    PlacementCredit::query()->create([
        'order_id' => $order->id,
        'order_item_id' => OrderItem::factory()->for($order)->create()->id,
        'company_id' => $company->id,
        'product_code' => AdvertisingPackage::Standard->value,
        'package_name_snapshot' => 'Standaard',
        'package_type_snapshot' => 'placement',
        'duration_days_snapshot' => 60,
        'commercial_priority_snapshot' => 0,
        'benefits_snapshot' => [],
        'grant_sequence' => 1,
        'granted_at' => now(),
        'vacancy_id' => $vacancy->id,
        'allocated_at' => now(),
    ]);

    Livewire::actingAs($administrator)
        ->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['company_id' => $otherCompany->id])
        ->assertSet('data.company_id', $otherCompany->id)
        ->call('save')
        ->assertHasFormErrors(['company_id']);

    expect($vacancy->fresh()->company_id)->toBe($company->id)
        ->and($vacancy->placementCredits()->sole()->company_id)->toBe($company->id);
});

test('editor cannot publish with a credit belonging to another Company or through a forged create request', function () {
    $editor = vacancyAdminUser('editor');
    $company = Company::factory()->create();
    $otherCompany = Company::factory()->create();
    $vacancy = Vacancy::factory()->for($company)->create([
        'status' => VacancyStatus::Draft,
        'placement_package' => AdvertisingPackage::Standard,
    ]);
    $otherOrder = Order::factory()->for($otherCompany)->create();
    PlacementCredit::query()->create([
        'order_id' => $otherOrder->id,
        'order_item_id' => OrderItem::factory()->for($otherOrder)->create()->id,
        'company_id' => $otherCompany->id,
        'product_code' => AdvertisingPackage::Standard->value,
        'package_name_snapshot' => 'Standaard',
        'package_type_snapshot' => 'placement',
        'duration_days_snapshot' => 60,
        'commercial_priority_snapshot' => 0,
        'benefits_snapshot' => [],
        'grant_sequence' => 1,
        'granted_at' => now(),
        'vacancy_id' => $vacancy->id,
        'allocated_at' => now(),
    ]);

    Livewire::actingAs($editor)
        ->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['status' => VacancyStatus::Active->value])
        ->call('save')
        ->assertHasFormErrors();

    Livewire::actingAs($editor)
        ->test(CreateVacancy::class)
        ->fillForm([
            'company_id' => $company->id,
            'title' => 'Ongeautoriseerde publicatie',
            'description' => 'Een voldoende lange vacaturetekst voor de beveiligingstest.',
            'status' => VacancyStatus::Active->value,
            'application_email' => 'test@example.test',
        ])
        ->call('create')
        ->assertHasFormErrors();

    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Draft)
        ->and(Vacancy::query()->where('title', 'Ongeautoriseerde publicatie')->exists())->toBeFalse();
});

test('the vacancy resource respects the established administrative policy', function () {
    $vacancy = Vacancy::factory()->create(['company_id' => Company::factory()]);
    $editor = vacancyAdminUser('editor');
    $employer = vacancyAdminUser('employer');
    $candidate = vacancyAdminUser('candidate');
    $administrator = vacancyAdminUser('admin');

    $this->actingAs($editor);
    expect(VacancyResource::canViewAny())->toBeTrue()
        ->and(VacancyResource::canCreate())->toBeTrue()
        ->and(VacancyResource::canDelete($vacancy))->toBeFalse()
        ->and(VacancyResource::canRestore($vacancy))->toBeFalse();

    $this->actingAs($employer);
    expect(VacancyResource::canViewAny())->toBeFalse();

    $this->actingAs($candidate);
    expect(VacancyResource::canViewAny())->toBeFalse();

    $this->actingAs($administrator);
    expect(VacancyResource::canViewAny())->toBeTrue()
        ->and(VacancyResource::canDelete($vacancy))->toBeTrue()
        ->and(VacancyResource::canRestore($vacancy))->toBeTrue();

    $this->get(VacancyResource::getUrl())
        ->assertSuccessful();
});

test('editor panel access remains available while employer and candidate access is denied', function (string $role, bool $allowed) {
    $user = vacancyAdminUser($role);

    expect($user->canAccessPanel(Panel::make()))->toBe($allowed);
})->with([
    'editor' => ['editor', true],
    'employer' => ['employer', false],
    'candidate' => ['candidate', false],
]);
