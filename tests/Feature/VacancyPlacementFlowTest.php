<?php

use App\Enums\AdvertisingPackage;
use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CommercialNotificationType;
use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\OrderStatus;
use App\Enums\SalaryBasis;
use App\Enums\VacancyCompensationType;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function placementEmployer(array $attributes = []): User
{
    Role::firstOrCreate(['name' => 'employer', 'guard_name' => 'web']);

    $user = User::factory()->create($attributes);
    $user->assignRole('employer');

    return $user;
}

function placementCompany(User $user, array $attributes = []): Company
{
    return Company::factory()->for($user)->create([
        'status' => CompanyStatus::Pending,
        ...$attributes,
    ]);
}

function validPlacementData(Company $company, array $overrides = []): array
{
    return [
        'company_id' => $company->id,
        'title' => 'Senior accountmanager duurzame groei',
        'description' => 'In deze functie bouwt u langdurige klantrelaties op en werkt u samen met een ervaren commercieel team aan duurzame groei.',
        'location' => 'Utrecht',
        'application_mode' => ApplicationMode::Internal->value,
        'compensation_type' => VacancyCompensationType::GrossMonthlySalary->value,
        'compensation_min' => 4000,
        'compensation_max' => 5200,
        'compensation_salary_basis' => SalaryBasis::GrossFullTimeEquivalent->value,
        'deadline_at' => now()->addMonth()->toDateString(),
        ...$overrides,
    ];
}

test('a guest sees the package step before authentication and maatwerk follows contact', function () {
    $this->get(route('vacancy-placement.index'))
        ->assertOk()
        ->assertSee('Standaard')
        ->assertSee('€ 189')
        ->assertSee('Superior')
        ->assertSee('€ 398')
        ->assertSee('Maatwerk')
        ->assertSee('noindex, nofollow');

    $this->post(route('vacancy-placement.package'), ['package' => AdvertisingPackage::Superior->value])
        ->assertRedirect(route('vacancy-placement.account'))
        ->assertSessionHas('vacancy_placement.package', AdvertisingPackage::Superior->value)
        ->assertSessionHas('url.intended', route('vacancy-placement.create'));

    expect(Vacancy::count())->toBe(0)
        ->and(Company::count())->toBe(0);

    $this->post(route('vacancy-placement.package'), ['package' => AdvertisingPackage::Custom->value])
        ->assertRedirect(route('contact', ['reason' => 'advertising', 'package' => 'custom']));
});

test('quick registration creates one employer and pending company then resumes the chosen package', function () {
    $this->post(route('vacancy-placement.package'), ['package' => AdvertisingPackage::Superior->value]);

    $this->post(route('register.store'), [
        'context' => 'employer',
        'name' => 'Sanne Werkgever',
        'company_name' => 'Duurzame Sales BV',
        'email' => 'sanne@example.com',
        'password' => 'Sterk1234',
        'password_confirmation' => 'Sterk1234',
    ])->assertRedirect(route('vacancy-placement.create'));

    $user = User::where('email', 'sanne@example.com')->firstOrFail();
    $company = $user->companies()->sole();

    expect(auth()->id())->toBe($user->id)
        ->and($user->hasRole('employer'))->toBeTrue()
        ->and($user->role)->toBe('employer')
        ->and(Hash::check('Sterk1234', $user->password))->toBeTrue()
        ->and($company->status)->toBe(CompanyStatus::Pending);

    $this->get(route('vacancy-placement.create'))
        ->assertOk()
        ->assertSee('Superior')
        ->assertSee('Duurzame Sales BV');
});

test('normal account registration creates a general candidate without a company', function () {
    $this->post(route('register.store'), [
        'context' => 'job_seeker',
        'name' => 'Nieuwe Kandidaat',
        'email' => 'nieuw@example.com',
        'password' => 'Veilig123',
        'password_confirmation' => 'Veilig123',
    ])->assertRedirect(route('account.index'));

    $this->assertAuthenticated();
    $user = User::where('email', 'nieuw@example.com')->firstOrFail();

    expect($user->role)->toBe('candidate')
        ->and($user->hasRole('candidate'))->toBeTrue()
        ->and($user->companies()->count())->toBe(0);
});

test('an existing user logs in and returns to the selected package flow', function () {
    $user = placementEmployer(['email' => 'bestaand@example.com', 'password' => 'Wachtwoord123']);
    placementCompany($user);

    $this->post(route('vacancy-placement.package'), ['package' => AdvertisingPackage::Standard->value]);
    $this->post(route('login.store'), [
        'email' => 'bestaand@example.com',
        'password' => 'Wachtwoord123',
    ])->assertRedirect(route('vacancy-placement.create'));

    $this->assertAuthenticatedAs($user);
    $this->get(route('vacancy-placement.create'))
        ->assertOk()
        ->assertSee('Standaard')
        ->assertSee('x-modelable="value"', false)
        ->assertSee('Geen vergoeding opgegeven')
        ->assertSee('Het maximum moet gelijk zijn aan of hoger zijn dan het minimum');
});

test('an employer creates only a private protected draft for an owned company', function () {
    $user = placementEmployer();
    $company = placementCompany($user);
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area, 'name' => 'Sales']);

    $response = $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Superior->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, [
            'function_area_category_id' => $functionArea->id,
            'status' => VacancyStatus::Active->value,
            'is_featured' => true,
            'published_at' => now()->toDateTimeString(),
            'placement_package' => AdvertisingPackage::Standard->value,
            'description' => '<script>alert("x")</script> Dit is een veilige vacaturebeschrijving met voldoende inhoud voor de validatieregel.',
        ]));

    $vacancy = Vacancy::sole();
    $response->assertRedirect(route('vacancy-placement.preview', $vacancy));

    expect($vacancy->status)->toBe(VacancyStatus::Draft)
        ->and($vacancy->source)->toBe(VacancySource::Manual)
        ->and($vacancy->placement_package)->toBe(AdvertisingPackage::Superior)
        ->and($vacancy->is_featured)->toBeFalse()
        ->and($vacancy->is_filled)->toBeFalse()
        ->and($vacancy->published_at)->toBeNull()
        ->and($vacancy->expires_at)->toBeNull()
        ->and($vacancy->description)->toContain('<p>Dit is een veilige vacaturebeschrijving')
        ->not->toContain('<script>', 'alert')
        ->and($vacancy->categories()->pluck('categories.id')->all())->toBe([$functionArea->id])
        ->and(Vacancy::publiclyVisible()->count())->toBe(0);

    $this->get(route('vacancies.show', $vacancy))->assertNotFound();
});

test('vacancy placement validates ownership enums destinations and taxonomy types', function () {
    $user = placementEmployer();
    $owned = placementCompany($user);
    $foreign = placementCompany(User::factory()->create());
    $wrongCategory = Category::factory()->create(['type' => CategoryType::sector]);

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($foreign))
        ->assertSessionHasErrors('company_id');

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($owned, [
            'application_mode' => ApplicationMode::Email->value,
            'application_email' => null,
            'function_area_category_id' => $wrongCategory->id,
        ]))
        ->assertSessionHasErrors(['application_email', 'function_area_category_id'])
        ->assertSessionHasInput('title', 'Senior accountmanager duurzame groei')
        ->assertSessionHasInput('location', 'Utrecht');

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($owned, [
            'application_mode' => 'unsupported',
        ]))
        ->assertSessionHasErrors('application_mode');

    expect(Vacancy::count())->toBe(0);
});

test('employer compensation input validates ranges and maps all three types without conversion', function () {
    $user = placementEmployer();
    $company = placementCompany($user);

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, ['compensation_min' => 0]))
        ->assertSessionHasErrors('compensation_min');

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, [
            'compensation_type' => null,
            'compensation_min' => 18,
            'compensation_max' => 24,
            'compensation_salary_basis' => null,
        ]))
        ->assertSessionHasErrors('compensation_type');

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, [
            'compensation_min' => 5000,
            'compensation_max' => 4000,
        ]))
        ->assertSessionHasErrors('compensation_max');

    foreach ([
        VacancyCompensationType::GrossMonthlySalary->value => ['salary_min' => 2800, 'salary_max' => 3500, 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossOfferedHours, 'rate_min' => null],
        VacancyCompensationType::GrossHourlyWage->value => ['salary_min' => 18, 'salary_max' => 24, 'salary_period' => CompensationPeriod::Hour, 'salary_basis' => null, 'rate_min' => null],
        VacancyCompensationType::FreelanceHourlyRate->value => ['salary_min' => null, 'salary_max' => null, 'salary_period' => null, 'salary_basis' => null, 'rate_min' => 65],
    ] as $type => $expected) {
        $this->actingAs($user)
            ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
            ->post(route('vacancy-placement.store'), validPlacementData($company, [
                'compensation_type' => $type,
                'compensation_min' => $type === VacancyCompensationType::FreelanceHourlyRate->value ? 65 : ($type === VacancyCompensationType::GrossHourlyWage->value ? 18 : 2800),
                'compensation_max' => $type === VacancyCompensationType::FreelanceHourlyRate->value ? 95 : ($type === VacancyCompensationType::GrossHourlyWage->value ? 24 : 3500),
                'compensation_salary_basis' => $type === VacancyCompensationType::GrossMonthlySalary->value ? SalaryBasis::GrossOfferedHours->value : null,
            ]))
            ->assertRedirect();

        $vacancy = Vacancy::latest('id')->firstOrFail();
        foreach ($expected as $attribute => $value) {
            expect($vacancy->{$attribute})->toBe($value);
        }
    }

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, [
            'compensation_type' => VacancyCompensationType::GrossHourlyWage->value,
            'compensation_min' => null,
            'compensation_max' => null,
            'compensation_salary_basis' => null,
        ]))
        ->assertRedirect();

    expect(Vacancy::latest('id')->firstOrFail()->compensationLabel())->toBeNull();
});

test('compensation edit roundtrip can clear known data and preserves ambiguous legacy data', function () {
    $user = placementEmployer();
    $company = placementCompany($user);
    $known = Vacancy::factory()->for($company)->create([
        'status' => VacancyStatus::Draft,
        'source' => VacancySource::Manual,
        'salary_min' => 18,
        'salary_max' => 24,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Hour,
        'rate_min' => null,
        'rate_max' => null,
    ]);

    $this->actingAs($user)->get(route('vacancy-placement.edit', $known))
        ->assertOk()->assertSee('Bruto uurloon')->assertSee('value="18"', false);

    $this->actingAs($user)->patch(route('vacancy-placement.update', $known), validPlacementData($company, [
        'compensation_type' => VacancyCompensationType::GrossHourlyWage->value,
        'compensation_min' => 18,
        'compensation_max' => 24,
        'compensation_salary_basis' => null,
    ]))->assertRedirect();
    expect($known->fresh()->salary_period)->toBe(CompensationPeriod::Hour)
        ->and($known->fresh()->salary_min)->toBe(18)
        ->and($known->fresh()->rate_min)->toBeNull();

    $this->actingAs($user)->patch(route('vacancy-placement.update', $known), validPlacementData($company, [
        'compensation_type' => null,
        'compensation_min' => null,
        'compensation_max' => null,
        'compensation_salary_basis' => null,
    ]))->assertRedirect();
    expect($known->fresh()->salary_min)->toBeNull()->and($known->fresh()->rate_min)->toBeNull();

    $legacy = Vacancy::factory()->for($company)->create([
        'status' => VacancyStatus::Draft,
        'source' => VacancySource::Manual,
        'salary_min' => 72000,
        'salary_max' => 84000,
        'salary_currency' => 'USD',
        'salary_period' => CompensationPeriod::Year,
    ]);

    $this->actingAs($user)->get(route('vacancy-placement.edit', $legacy))
        ->assertOk()->assertSee('historische of afwijkende gegevens');

    $this->actingAs($user)->patch(route('vacancy-placement.update', $legacy), validPlacementData($company, [
        'compensation_type' => null,
        'compensation_min' => null,
        'compensation_max' => null,
        'compensation_salary_basis' => null,
        'preserve_legacy_compensation' => '1',
    ]))->assertRedirect();

    expect($legacy->fresh()->salary_min)->toBe(72000)
        ->and($legacy->fresh()->salary_currency)->toBe('USD')
        ->and($legacy->fresh()->salary_period)->toBe(CompensationPeriod::Year);
});

test('employer date deadline remains open through the selected calendar day', function () {
    $user = placementEmployer();
    $company = placementCompany($user);
    $date = now()->addDays(5)->toDateString();

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, ['deadline_at' => $date]))
        ->assertRedirect();

    expect(Vacancy::sole()->deadline_at?->format('Y-m-d H:i:s'))->toBe($date.' 23:59:59');

    Vacancy::query()->delete();

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), validPlacementData($company, ['deadline_at' => now()->subDay()->toDateString()]))
        ->assertSessionHasErrors('deadline_at');
});

test('only the owner may preview and edit a draft and editing returns to preview', function () {
    $owner = placementEmployer();
    $other = placementEmployer();
    $vacancy = Vacancy::factory()->create([
        'company_id' => placementCompany($owner)->id,
        'status' => VacancyStatus::Draft,
        'source' => VacancySource::Manual,
        'placement_package' => AdvertisingPackage::Standard,
        'application_mode' => ApplicationMode::Internal,
        'description' => 'Eerste regel &amp; veilig.<br />'.PHP_EOL.'Tweede regel met voldoende inhoud voor de publieke vacaturetekst.',
    ]);

    $this->actingAs($owner)
        ->get(route('vacancy-placement.preview', $vacancy))
        ->assertOk()
        ->assertSee('Privévoorbeeld')
        ->assertSee('noindex, nofollow');

    $this->actingAs($other)->get(route('vacancy-placement.preview', $vacancy))->assertForbidden();
    $this->actingAs($other)->get(route('vacancy-placement.edit', $vacancy))->assertForbidden();

    $this->actingAs($owner)
        ->get(route('vacancy-placement.edit', $vacancy))
        ->assertOk()
        ->assertSee('Eerste regel &amp;amp; veilig.', false)
        ->assertSee('Tweede regel met voldoende inhoud');

    $this->actingAs($owner)
        ->patch(route('vacancy-placement.update', $vacancy), validPlacementData($vacancy->company, [
            'title' => 'Bijgewerkte accountmanager vacature',
            'description' => "Eerste regel & veilig.\nTweede regel met voldoende inhoud voor de publieke vacaturetekst.",
        ]))
        ->assertRedirect(route('vacancy-placement.preview', $vacancy));

    expect($vacancy->refresh()->title)->toBe('Bijgewerkte accountmanager vacature')
        ->and($vacancy->description)->toContain('Eerste regel &amp; veilig.')
        ->not->toContain('&amp;amp;');
});

test('submission creates one immutable pending Order without payment publication or featured entitlement', function () {
    $user = placementEmployer();
    $vacancy = Vacancy::factory()->create([
        'company_id' => placementCompany($user)->id,
        'status' => VacancyStatus::Draft,
        'source' => VacancySource::Manual,
        'placement_package' => AdvertisingPackage::Superior,
        'application_mode' => ApplicationMode::Internal,
        'is_featured' => false,
        'published_at' => null,
    ]);

    $response = $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Superior->value])
        ->post(route('vacancy-placement.submit', $vacancy), [
            'status' => VacancyStatus::Active->value,
            'is_featured' => true,
        ])
        ->assertSessionMissing('vacancy_placement.package');

    $vacancy->refresh();
    $order = Order::query()->with('orderItems')->sole();
    $response->assertRedirect(route('account.orders.show', $order));

    expect($vacancy->status)->toBe(VacancyStatus::Pending)
        ->and($vacancy->published_at)->toBeNull()
        ->and($vacancy->is_featured)->toBeFalse()
        ->and(Vacancy::publiclyVisible()->count())->toBe(0)
        ->and($order->status)->toBe(OrderStatus::PendingPayment)
        ->and($order->total_cents)->toBe(48_158)
        ->and($order->orderItems->sole()->product_code)->toBe('superior')
        ->and($order->orderItems->sole()->vacancy_id)->toBe($vacancy->id)
        ->and(Payment::count())->toBe(0)
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::VacancySubmissionConfirmation->value)->count())->toBe(1);

    $this->get(route('account.orders.show', $order))
        ->assertOk()
        ->assertSee('Superior')
        ->assertSee('Veilig betalen via Stripe')
        ->assertSee('gekoppelde vacature blijft in beoordeling');

    $this->get(route('vacancy-placement.edit', $vacancy))->assertForbidden();
});

test('an authenticated user without a company can create only an owned pending company', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->get(route('vacancy-placement.create'))
        ->assertRedirect(route('vacancy-placement.company.create'));

    $this->actingAs($user)
        ->post(route('vacancy-placement.company.store'), [
            'name' => 'Eigen Werkgever BV',
            'email' => 'werkgever@example.com',
            'location' => 'Rotterdam',
        ])->assertRedirect(route('vacancy-placement.create'));

    $company = Company::where('name', 'Eigen Werkgever BV')->firstOrFail();
    expect($company->user_id)->toBe($user->id)
        ->and($company->status)->toBe(CompanyStatus::Pending)
        ->and($user->refresh()->hasRole('employer'))->toBeTrue();
});

test('public auth and placement pages are noindex and excluded from the sitemap', function () {
    config(['app.env' => 'production']);

    foreach (['login', 'register', 'vacancy-placement.index'] as $routeName) {
        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    $sitemap = $this->get(route('sitemap'))->assertOk();
    $sitemap->assertDontSee('<loc>'.route('vacancy-placement.index').'</loc>', false)
        ->assertDontSee('<loc>'.route('login').'</loc>', false)
        ->assertDontSee('<loc>'.route('register').'</loc>', false);
});

test('employers upload and replace a public draft cover and keep it when changing source or submitting', function () {
    Storage::fake('public');
    Storage::fake('local');
    config(['media-library.disk_name' => 'local']);

    $owner = placementEmployer();
    $company = placementCompany($owner);
    $this->actingAs($owner)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->get(route('vacancy-placement.create'))
        ->assertOk()->assertSee('Kaartafbeelding')->assertSee('multipart/form-data');

    $this->post(route('vacancy-placement.store'), validPlacementData($company, [
        'card_image_source' => 'vacancy_cover',
        'vacancy_cover' => UploadedFile::fake()->image('eerste.png'),
    ]))->assertRedirect();

    $draft = $company->vacancies()->sole();
    $first = $draft->getFirstMedia(Vacancy::COVER_COLLECTION);
    expect($first->disk)->toBe('public');
    Storage::disk('public')->assertExists($first->getPathRelativeToRoot());
    Storage::disk('local')->assertMissing($first->getPathRelativeToRoot());

    $edit = route('vacancy-placement.update', $draft);
    $this->patch($edit, validPlacementData($company, [
        'card_image_source' => 'company_logo',
        'vacancy_cover' => UploadedFile::fake()->image('nieuwe.jpg'),
    ]))->assertRedirect(route('vacancy-placement.preview', $draft));

    $second = $draft->fresh()->media()->where('collection_name', Vacancy::COVER_COLLECTION)->sole();
    expect($second->id)->not->toBe($first->id);
    Storage::disk('public')->assertMissing($first->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($second->getPathRelativeToRoot());

    $this->patch($edit, validPlacementData($company, ['title' => 'Gewijzigd concept']))
        ->assertRedirect(route('vacancy-placement.preview', $draft));
    expect($draft->fresh()->getFirstMedia(Vacancy::COVER_COLLECTION)->id)->toBe($second->id)
        ->and($draft->fresh()->card_image_source->value)->toBe('company_logo')
        ->and($draft->fresh()->status)->toBe(VacancyStatus::Draft)
        ->and($draft->fresh()->published_at)->toBeNull()
        ->and($draft->placementCredits()->count())->toBe(0)
        ->and(Order::count())->toBe(0);

    $this->post(route('vacancy-placement.submit', $draft))->assertRedirect();
    expect($draft->fresh()->status)->toBe(VacancyStatus::Pending)
        ->and($draft->fresh()->getFirstMedia(Vacancy::COVER_COLLECTION)->id)->toBe($second->id)
        ->and($draft->placementCredits()->count())->toBe(0);
});

test('invalid or failed cover uploads and unauthorized edits leave the draft and existing file intact', function () {
    Storage::fake('public');
    $owner = placementEmployer();
    $company = placementCompany($owner);
    $draft = $company->vacancies()->create([
        ...validPlacementData($company),
        'status' => VacancyStatus::Draft,
        'source' => VacancySource::Manual,
    ]);
    $first = $draft->addMedia(UploadedFile::fake()->image('bestaand.png'))->toMediaCollection(Vacancy::COVER_COLLECTION);

    $edit = route('vacancy-placement.update', $draft);
    $this->actingAs(placementEmployer())
        ->patch($edit, validPlacementData($company, ['card_image_source' => 'company_cover']))
        ->assertForbidden();

    $this->actingAs($owner)->patch($edit, validPlacementData($company, [
        'card_image_source' => 'onbekend',
        'vacancy_cover' => UploadedFile::fake()->image('verkeerd.gif'),
    ]))->assertSessionHasErrors(['card_image_source', 'vacancy_cover']);

    $this->mock(Filesystem::class, function ($mock): void {
        $mock->shouldReceive('add')->twice()->andReturn(false);
        $mock->shouldReceive('removeAllFiles')->twice();
    });

    $payload = fn () => validPlacementData($company, [
        'title' => 'Dit mag niet blijven staan',
        'card_image_source' => 'company_cover',
        'vacancy_cover' => UploadedFile::fake()->image('vervanging.png'),
    ]);
    $this->patch($edit, $payload())->assertSessionHasErrors('vacancy_cover');
    $this->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->post(route('vacancy-placement.store'), $payload())->assertSessionHasErrors('vacancy_cover');

    expect($company->vacancies()->sole()->title)->toBe($draft->title)
        ->and($draft->fresh()->card_image_source->value)->toBe('auto')
        ->and($draft->media()->sole()->id)->toBe($first->id);
    Storage::disk('public')->assertExists($first->getPathRelativeToRoot());
});
