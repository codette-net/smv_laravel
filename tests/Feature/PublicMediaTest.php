<?php

use App\Enums\AdvertisingPackage;
use App\Enums\CompanyStatus;
use App\Enums\LogoDisplayMode;
use App\Enums\VacancyCardImageSource;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Vacancies\Pages\EditVacancy;
use App\Models\BlogPost;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('company detail and vacancy branding render circle, wide and missing logo states', function () {
    Storage::fake('public');
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $vacancy = Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Active, 'is_filled' => false]);
    $transparentPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGMAAQAABQABDQottAAAAABJRU5ErkJggg==');
    $logo = $company->addMedia(UploadedFile::fake()->createWithContent('transparant.png', $transparentPng))
        ->toMediaCollection('logo');

    $this->get(route('bedrijven.show', $company))->assertOk()
        ->assertSee('data-company-logo="circle"', false)
        ->assertSee($logo->getUrl());

    $company->update(['logo_display_mode' => LogoDisplayMode::Wide]);
    foreach (['bedrijven.show' => $company, 'vacancies.show' => $vacancy] as $route => $record) {
        $this->get(route($route, $record))->assertOk()
            ->assertSee('data-company-logo="wide"', false)
            ->assertSee('object-contain')
            ->assertSee($logo->getUrl());
    }
    expect(Storage::disk('public')->get($logo->getPathRelativeToRoot()))->toBe($transparentPng);

    $company->clearMediaCollection('logo');
    $this->get(route('bedrijven.show', $company))->assertOk()
        ->assertSee('data-company-logo="circle"', false)
        ->assertDontSee($logo->getUrl());
});

test('only the authorized employer can create or change the logo display mode', function () {
    $employer = User::factory()->create();
    $this->actingAs($employer)
        ->withSession(['vacancy_placement.package' => AdvertisingPackage::Standard->value])
        ->get(route('vacancy-placement.company.create'))->assertOk()->assertSee('Logoweergave');
    $this->post(route('vacancy-placement.company.store'), [
        'name' => 'Breed logo BV',
        'logo_display_mode' => 'wide',
        'status' => CompanyStatus::Active->value,
        'user_id' => User::factory()->create()->id,
    ])->assertRedirect(route('vacancy-placement.create'));

    $company = $employer->companies()->sole();
    expect($company->logo_display_mode)->toBe(LogoDisplayMode::Wide)
        ->and($company->status)->toBe(CompanyStatus::Pending);
    $this->get(route('account.companies.edit', $company))->assertOk()->assertSee('Logoweergave');
    $edit = route('account.companies.update', $company);
    $this->patch($edit, ['name' => $company->name, 'logo_display_mode' => 'square'])
        ->assertSessionHasErrors('logo_display_mode');
    $this->patch($edit, ['name' => $company->name, 'logo_display_mode' => 'circle'])
        ->assertRedirect(route('account.index'));
    $this->actingAs(User::factory()->create())
        ->patch($edit, ['name' => $company->name, 'logo_display_mode' => 'wide'])
        ->assertForbidden();

    expect($company->fresh()->logo_display_mode)->toBe(LogoDisplayMode::Circle);
});

test('staff sees both media previews and can edit logo mode without replacing media', function () {
    Storage::fake('public');
    $staff = User::factory()->create();
    $staff->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($staff);
    $company = Company::factory()->create(['phone' => null]);
    $logo = $company->addMedia(UploadedFile::fake()->image('logo.png', 300, 70))->toMediaCollection('logo');
    $cover = $company->addMedia(UploadedFile::fake()->image('bedrijf.jpg'))->toMediaCollection('cover');

    Livewire::test(EditCompany::class, ['record' => $company->slug])
        ->fillForm(['logo_display_mode' => 'wide'])
        ->call('save')->assertHasNoFormErrors();

    $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertOk()
        ->assertSee($logo->getUrl())->assertSee($cover->getUrl())->assertSee('object-fit: contain');
    expect($company->fresh()->logo_display_mode)->toBe(LogoDisplayMode::Wide)
        ->and($company->media()->count())->toBe(2);
});

test('vacancy cards select all sources and fall back consistently around missing, legacy and imported media', function () {
    Storage::fake('public');
    Storage::fake('local');
    $company = Company::factory()->create(['logo' => '/images/legacy-logo.png', 'cover_image' => '/images/legacy-cover.jpg']);
    $vacancy = Vacancy::factory()->for($company)->create([
        'source' => VacancySource::Import,
        'card_image_source' => null,
    ]);
    expect($vacancy->cardImage())->toBe(['url' => $company->cover_image, 'isLogo' => false]);

    $vacancy->card_image_source = VacancyCardImageSource::Auto;
    expect($vacancy->cardImage())->toBe(['url' => $company->logo, 'isLogo' => true]);
    $company->logo = null;
    $vacancy->setRelation('company', $company);
    expect($vacancy->cardImage())->toBe(['url' => $company->cover_image, 'isLogo' => false]);
    $company->cover_image = null;
    expect($vacancy->cardImage())->toBe(['url' => null, 'isLogo' => false]);

    $company->logo = '/images/legacy-logo.png';
    $company->cover_image = '/images/legacy-cover.jpg';
    $cover = $vacancy->addMedia(UploadedFile::fake()->image('vacature.png'))->toMediaCollection(Vacancy::COVER_COLLECTION);
    $vacancy->unsetRelation('media');

    foreach ([
        'auto' => [$cover->getUrl(), false],
        'vacancy_cover' => [$cover->getUrl(), false],
        'company_logo' => [$company->logo, true],
        'company_cover' => [$company->cover_image, false],
    ] as $source => [$url, $isLogo]) {
        $vacancy->card_image_source = $source;
        expect($vacancy->cardImage())->toBe(['url' => $url, 'isLogo' => $isLogo]);
    }

    $company->cover_image = null;
    expect($vacancy->cardImage()['url'])->toBe($cover->getUrl());
    Storage::disk('public')->delete($cover->getPathRelativeToRoot());
    $vacancy->card_image_source = VacancyCardImageSource::VacancyCover;
    expect($vacancy->cardImage()['url'])->toBe($company->logo);

    $vacancy->addMedia(UploadedFile::fake()->image('privé.png'))->toMediaCollection(Vacancy::COVER_COLLECTION, 'local');
    expect($vacancy->unsetRelation('media')->publicCoverUrl())->toBeNull();

    $logo = $company->addMedia(UploadedFile::fake()->image('ontbreekt.png'))->toMediaCollection('logo');
    Storage::disk('public')->delete($logo->getPathRelativeToRoot());
    $company->unsetRelation('media');
    $vacancy->card_image_source = VacancyCardImageSource::CompanyLogo;
    expect($vacancy->cardImage()['url'])->toBe($company->logo);
});

test('homepage, vacancy index and compact cards use the same vacancy cover', function () {
    Storage::fake('public');
    $company = Company::factory()->create(['status' => CompanyStatus::Active, 'logo' => '/images/smv-logo.svg']);
    $vacancy = Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Active, 'is_filled' => false]);
    $related = Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Active, 'is_filled' => false]);
    $cover = $vacancy->addMedia(UploadedFile::fake()->image('vacaturebeeld.jpg'))->toMediaCollection(Vacancy::COVER_COLLECTION);

    foreach ([
        route('home'),
        route('vacancies.index'),
        route('bedrijven.show', $company),
        route('vacancies.show', $related),
    ] as $url) {
        $this->get($url)->assertOk()->assertSee($cover->getUrl())->assertSee('object-cover');
    }
});

test('Filament changes a draft card source without deleting its cover or publishing it', function () {
    Storage::fake('public');
    $staff = User::factory()->create();
    $staff->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($staff);
    $vacancy = Vacancy::factory()->for(Company::factory())->create([
        'status' => VacancyStatus::Draft,
        'card_image_source' => null,
        'application_mode' => 'internal',
        'salary_min' => null,
        'salary_max' => null,
        'rate_min' => null,
        'rate_max' => null,
    ]);
    $cover = $vacancy->addMedia(UploadedFile::fake()->image('concept.jpg'))->toMediaCollection(Vacancy::COVER_COLLECTION);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->slug])
        ->assertFormSet(['card_image_source' => null])
        ->fillForm(['card_image_source' => 'company_logo'])
        ->call('save')->assertHasNoFormErrors();

    expect($vacancy->fresh()->card_image_source)->toBe(VacancyCardImageSource::CompanyLogo)
        ->and($vacancy->fresh()->getFirstMedia(Vacancy::COVER_COLLECTION)->id)->toBe($cover->id)
        ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Draft)
        ->and($vacancy->placementCredits()->count())->toBe(0);

    Livewire::test(EditVacancy::class, ['record' => $vacancy->slug])
        ->fillForm(['vacancy_cover' => [UploadedFile::fake()->image('filament.png')]])
        ->call('save')->assertHasNoFormErrors();

    $replacement = $vacancy->media()->where('collection_name', Vacancy::COVER_COLLECTION)->sole();
    expect($replacement->id)->not->toBe($cover->id)
        ->and($replacement->mime_type)->toBe('image/png')
        ->and($replacement->disk)->toBe('public')
        ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Draft);
    Storage::disk('public')->assertExists($replacement->getPathRelativeToRoot());
    Storage::disk('public')->assertMissing($cover->getPathRelativeToRoot());
});

test('social cards use eligible covers and the SMV brand instead of company logos', function () {
    Storage::fake('public');
    $company = Company::factory()->create(['status' => CompanyStatus::Active, 'cover_image' => null]);
    $vacancy = Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Active, 'is_filled' => false]);
    $company->addMedia(UploadedFile::fake()->image('wide-logo.png', 800, 200))->toMediaCollection('logo');

    $origin = 'https://www.salesenmarketingvacatures.nl';
    $vacancyUrl = $origin.route('vacancies.show', $vacancy, absolute: false);
    $companyUrl = $origin.route('bedrijven.show', $company, absolute: false);
    foreach ([$origin, $origin.'/vacatures', $origin.'/bedrijven', $origin.'/blog', $vacancyUrl, $companyUrl] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('<meta property="og:image" content="'.$origin.'/images/smv-social.jpg">', false)
            ->assertSee('<meta property="og:image:alt" content="Sales en Marketing Vacatures">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
    }

    $companyCover = $company->addMedia(UploadedFile::fake()->image('bedrijf.jpg', 800, 400))->toMediaCollection('cover');
    $vacancy->addMedia(UploadedFile::fake()->image('smal.jpg', 300, 800))->toMediaCollection(Vacancy::COVER_COLLECTION);
    $companyImage = $origin.parse_url($companyCover->getUrl(), PHP_URL_PATH);
    foreach ([$companyUrl, $vacancyUrl] as $url) {
        $this->get($url)->assertOk()->assertSee('<meta property="og:image" content="'.$companyImage.'">', false);
    }
    $vacancyCover = $vacancy->addMedia(UploadedFile::fake()->image('vacature.jpg', 800, 400))->toMediaCollection(Vacancy::COVER_COLLECTION);
    $vacancyImage = $origin.parse_url($vacancyCover->getUrl(), PHP_URL_PATH);
    $this->get($vacancyUrl)->assertOk()
        ->assertSee('<meta property="og:image" content="'.$vacancyImage.'">', false)
        ->assertSee('<meta name="twitter:image" content="'.$vacancyImage.'">', false);

    Storage::disk('public')->delete($vacancyCover->getPathRelativeToRoot());
    $this->get($vacancyUrl)->assertOk()->assertSee('<meta property="og:image" content="'.$companyImage.'">', false);
});

test('blog social cards use the featured image and suppress prelive metadata', function () {
    $blog = BlogPost::factory()->published()->create(['featured_image' => 'https://media.example.test/feature.jpg']);
    $url = 'https://www.salesenmarketingvacatures.nl'.route('blog.show', $blog, absolute: false);

    $this->get($url)->assertOk()
        ->assertSee('<meta property="og:image" content="https://media.example.test/feature.jpg">', false)
        ->assertSee('<meta property="og:url" content="'.$url.'">', false);
    $blog->update(['featured_image' => 'https://prelive.salesenmarketingvacatures.nl/storage/feature.jpg']);
    $content = $this->get($url)->assertOk()->getContent();
    $head = str($content)->before('</head>')->toString();
    expect($head)->toContain('https://www.salesenmarketingvacatures.nl/images/smv-social.jpg')
        ->not->toContain('prelive.salesenmarketingvacatures.nl');
});
