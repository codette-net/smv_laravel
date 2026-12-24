<?php

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-08-17 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function publicListingCompany(array $attributes = []): Company
{
    return Company::factory()->create([
        'status' => CompanyStatus::Active,
        ...$attributes,
    ]);
}

function publicListingVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company->id,
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'published_at' => now(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        ...$attributes,
    ]);
}

test('the vacancy index only renders publicly visible vacancies', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, ['title' => 'Zichtbare vacature']);
    publicListingVacancy($company, ['title' => 'Concept vacature', 'status' => VacancyStatus::Draft]);
    publicListingVacancy($company, ['title' => 'Vervulde vacature', 'is_filled' => true]);
    publicListingVacancy($company, ['title' => 'Verlopen vacature', 'expires_at' => now()->subSecond()]);
    publicListingVacancy($company, ['title' => 'Geplande vacature', 'published_at' => now()->addSecond()]);

    $this->get(route('vacancies.index'))
        ->assertOk()
        ->assertSee('Zichtbare vacature')
        ->assertSee('Bewaar vacature')
        ->assertDontSee('Concept vacature')
        ->assertDontSee('Vervulde vacature')
        ->assertDontSee('Verlopen vacature')
        ->assertDontSee('Geplande vacature');
});

test('an active promotional banner replaces its matching public vacancy card without changing result eligibility or ordering', function () {
    $company = publicListingCompany();
    $before = publicListingVacancy($company, ['title' => 'Eerste gewone vacature', 'published_at' => now()->subMinutes(3)]);
    $banner = publicListingVacancy($company, [
        'title' => 'Promotionele accountmanager',
        'published_at' => now()->subMinutes(2),
        'promotional_banner_enabled' => true,
        'promotional_banner_starts_at' => now()->subMinute(),
        'promotional_banner_ends_at' => now()->addMinute(),
        'promotional_banner_text' => 'Werk aan commerciële groei met een ervaren team.',
    ]);
    $after = publicListingVacancy($company, ['title' => 'Laatste gewone vacature', 'published_at' => now()->subMinute()]);

    $response = $this->get(route('vacancies.index', ['sort' => 'nieuwste']))
        ->assertOk()
        ->assertSee('data-promotional-vacancy-banner', false)
        ->assertSee('Werk aan commerciële groei met een ervaren team.')
        ->assertSee(route('vacancies.show', $banner), false);

    $html = $response->getContent();
    expect(substr_count($html, 'Promotionele accountmanager'))->toBe(1)
        ->and(strpos($html, $after->title))->toBeLessThan(strpos($html, $banner->title))
        ->and(strpos($html, $banner->title))->toBeLessThan(strpos($html, $before->title));
});

test('disabled, scheduled-out, and non-public promotional vacancies remain ordinary or absent from public results', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, [
        'title' => 'Uitgeschakelde promotie',
        'promotional_banner_enabled' => false,
    ]);
    publicListingVacancy($company, [
        'title' => 'Toekomstige promotie',
        'promotional_banner_enabled' => true,
        'promotional_banner_starts_at' => now()->addMinute(),
    ]);
    publicListingVacancy($company, [
        'title' => 'Verstreken promotie',
        'promotional_banner_enabled' => true,
        'promotional_banner_ends_at' => now()->subMinute(),
    ]);
    publicListingVacancy($company, [
        'title' => 'Niet-publieke promotie',
        'status' => VacancyStatus::Draft,
        'promotional_banner_enabled' => true,
    ]);

    $response = $this->get(route('vacancies.index'))->assertOk();

    $response->assertSee('Uitgeschakelde promotie')
        ->assertSee('Toekomstige promotie')
        ->assertSee('Verstreken promotie')
        ->assertDontSee('Niet-publieke promotie')
        ->assertDontSee('data-promotional-vacancy-banner', false);
});

test('promotional banners remain within live-search results and respect filters and pagination', function () {
    $company = publicListingCompany();
    $banner = publicListingVacancy($company, [
        'title' => 'Zoekbare promotievacature',
        'promotional_banner_enabled' => true,
        'promotional_banner_text' => 'Alleen zichtbaar in het passende resultaat.',
    ]);
    publicListingVacancy($company, ['title' => 'Andere vacature']);

    $this->withHeader('X-SMV-Search-Results', '1')
        ->get(route('vacancies.index', ['zoek' => 'Zoekbare promotievacature']))
        ->assertOk()
        ->assertViewIs('vacancies.partials.search-results')
        ->assertSee('data-promotional-vacancy-banner', false)
        ->assertSee(route('vacancies.show', $banner), false)
        ->assertDontSee('Andere vacature');

    $this->withHeader('X-SMV-Search-Results', '1')
        ->get(route('vacancies.index', ['zoek' => 'Andere vacature']))
        ->assertOk()
        ->assertDontSee('data-promotional-vacancy-banner', false)
        ->assertSee('Andere vacature');
});

test('the homepage reuses the promotional banner result presentation', function () {
    $company = publicListingCompany();
    $banner = publicListingVacancy($company, [
        'title' => 'Homepage promotievacature',
        'promotional_banner_enabled' => true,
        'promotional_banner_text' => 'Zichtbaar in de gedeelde homepage-resultaten.',
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-promotional-vacancy-banner', false)
        ->assertSee('Zichtbaar in de gedeelde homepage-resultaten.')
        ->assertSee(route('vacancies.show', $banner), false);
});

test('homepage chips share the directory labels and their links keep search on the homepage', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, ['title' => 'Accountmanager Rotterdam', 'location' => 'Rotterdam']);
    publicListingVacancy($company, ['title' => 'Accountmanager Utrecht', 'location' => 'Utrecht']);
    publicListingVacancy($company, ['title' => 'Adviseur Rotterdam', 'location' => 'Rotterdam']);

    $this->get(route('home', ['zoek' => 'Accountmanager']))->assertOk()
        ->assertSee('Zoeken: Accountmanager')->assertDontSee('Locatie: Rotterdam');
    $this->get(route('home', ['locatie' => 'Rotterdam']))->assertOk()
        ->assertSee('Locatie: Rotterdam')->assertDontSee('Zoeken: Accountmanager');

    $headers = ['X-SMV-Search-Results' => '1'];
    $this->get(route('home', ['zoek' => 'Accountmanager', 'locatie' => 'Rotterdam', 'sort' => 'az']), $headers)
        ->assertOk()->assertViewIs('home.partials.vacancy-results')
        ->assertSee('Accountmanager Rotterdam')
        ->assertDontSee('Accountmanager Utrecht')
        ->assertDontSee('Adviseur Rotterdam')
        ->assertViewHas('activeFilters', [
            ['label' => 'Zoeken: Accountmanager', 'url' => route('home', ['locatie' => 'Rotterdam', 'sort' => 'az'])],
            ['label' => 'Locatie: Rotterdam', 'url' => route('home', ['zoek' => 'Accountmanager', 'sort' => 'az'])],
        ])
        ->assertSee('href="'.route('home').'">Wis filters', false);

    $this->get(route('home', ['locatie' => 'Rotterdam', 'sort' => 'az']), $headers)
        ->assertOk()->assertViewHas('sort', 'az')->assertSee('Adviseur Rotterdam');

    $this->get(route('home'), $headers)
        ->assertOk()->assertViewHas('sort', 'aanbevolen')->assertSee('Accountmanager Utrecht')
        ->assertDontSee('Actieve filters')->assertDontSee('Wis filters');
});

test('the vacancy index searches titles and company names', function () {
    $salesCompany = publicListingCompany(['name' => 'Commercieel Collectief']);
    $otherCompany = publicListingCompany(['name' => 'Ander Bedrijf']);
    publicListingVacancy($salesCompany, ['title' => 'Accountmanager buitendienst']);
    publicListingVacancy($otherCompany, ['title' => 'Marketing specialist']);

    $this->get(route('vacancies.index', ['zoek' => 'accountmanager']))
        ->assertOk()
        ->assertSee('Accountmanager buitendienst')
        ->assertDontSee('Marketing specialist');

    $this->get(route('vacancies.index', ['zoek' => 'collectief']))
        ->assertOk()
        ->assertSee('Accountmanager buitendienst')
        ->assertDontSee('Marketing specialist');
});

test('live-search requests reuse the filtered vacancy results partial', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, ['title' => 'Asynchroon zoekresultaat']);
    publicListingVacancy($company, ['title' => 'Niet passend resultaat']);

    $this->withHeader('X-SMV-Search-Results', '1')
        ->get(route('vacancies.index', ['zoek' => 'Asynchroon']))
        ->assertOk()
        ->assertViewIs('vacancies.partials.search-results')
        ->assertSee('data-vacancy-results', false)
        ->assertSee('data-vacancy-sort', false)
        ->assertSee('form="vacancy-filter-form"', false)
        ->assertSee('data-vacancy-card-grid', false)
        ->assertSee('data-result-count="1"', false)
        ->assertSee('Asynchroon zoekresultaat')
        ->assertDontSee('Niet passend resultaat')
        ->assertDontSee('Vind jouw volgende vacature');
});

test('city filtering works independently and together with search', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, ['title' => 'Accountmanager Utrecht', 'location' => 'Utrecht']);
    publicListingVacancy($company, ['title' => 'Marketeer Utrecht', 'location' => 'Utrecht']);
    publicListingVacancy($company, ['title' => 'Accountmanager Amsterdam', 'location' => 'Amsterdam']);

    $this->get(route('vacancies.index', ['locatie' => 'Utrecht']))
        ->assertOk()
        ->assertSee('Accountmanager Utrecht')
        ->assertSee('Marketeer Utrecht')
        ->assertDontSee('Accountmanager Amsterdam');

    $this->get(route('vacancies.index', ['zoek' => 'Accountmanager', 'locatie' => 'Utrecht']))
        ->assertOk()
        ->assertSee('Accountmanager Utrecht')
        ->assertDontSee('Marketeer Utrecht')
        ->assertDontSee('Accountmanager Amsterdam');
});

test('location category and company filters combine through the query string', function () {
    $sales = Category::create([
        'name' => 'Sales',
        'slug' => 'sales',
        'type' => CategoryType::vacancy_category,
    ]);
    $marketing = Category::create([
        'name' => 'Marketing',
        'slug' => 'marketing',
        'type' => CategoryType::vacancy_category,
    ]);
    $targetCompany = publicListingCompany(['name' => 'Doelbedrijf']);
    $otherCompany = publicListingCompany(['name' => 'Ander bedrijf']);
    $match = publicListingVacancy($targetCompany, ['title' => 'Salesconsultant', 'location' => 'Utrecht']);
    $match->categories()->attach($sales);
    $otherCategory = publicListingVacancy($targetCompany, ['title' => 'Marketeer', 'location' => 'Utrecht']);
    $otherCategory->categories()->attach($marketing);
    publicListingVacancy($otherCompany, ['title' => 'Salesmanager', 'location' => 'Utrecht'])->categories()->attach($sales);

    $this->get(route('vacancies.index', [
        'locatie' => 'Utrecht',
        'categorie' => 'sales',
        'bedrijf' => $targetCompany->slug,
    ]))
        ->assertOk()
        ->assertSee('Salesconsultant')
        ->assertDontSee('Marketeer')
        ->assertDontSee('Salesmanager')
        ->assertSee('Locatie: Utrecht')
        ->assertSee('Categorie: Sales')
        ->assertSee('Bedrijf: '.$targetCompany->slug);
});

test('location filtering continues to use advertised location instead of actual workplace', function () {
    $company = publicListingCompany();
    $vacancy = publicListingVacancy($company, [
        'title' => 'Antwerpse werkplek',
        'location' => 'Breda',
        'workplace_city' => 'Antwerpen',
        'workplace_country' => 'BE',
    ]);

    $this->get(route('vacancies.index', ['locatie' => 'Breda']))
        ->assertOk()
        ->assertSee($vacancy->title);

    $this->get(route('vacancies.index', ['locatie' => 'Antwerpen']))
        ->assertOk()
        ->assertDontSee($vacancy->title);
});

test('the index filters structured vacancy taxonomies through stable slugs', function () {
    $fulltime = Category::factory()->create(['name' => 'Fulltime', 'type' => CategoryType::employment_type]);
    $hybrid = Category::factory()->create(['name' => 'Hybride', 'type' => CategoryType::workplace]);
    $it = Category::factory()->create(['name' => 'IT', 'type' => CategoryType::sector]);
    $sales = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]);
    $medior = Category::factory()->create(['name' => 'Medior', 'type' => CategoryType::experience]);
    $company = publicListingCompany();
    $match = publicListingVacancy($company, ['title' => 'Passende vacature']);
    $match->categories()->attach([$fulltime->id, $hybrid->id, $it->id, $sales->id, $medior->id]);
    publicListingVacancy($company, ['title' => 'Andere vacature']);

    $this->get(route('vacancies.index', [
        'dienstverband' => $fulltime->slug,
        'werklocatie' => $hybrid->slug,
        'sector' => $it->slug,
        'functiegebied' => $sales->slug,
        'ervaring' => $medior->slug,
    ]))
        ->assertOk()
        ->assertSee('Passende vacature')
        ->assertDontSee('Andere vacature')
        ->assertSee('Dienstverband: Fulltime')
        ->assertSee('Ervaring: Medior');
});

test('each structured taxonomy filter and their combined selection use only matching categories', function () {
    $categories = [
        'dienstverband' => Category::factory()->create(['name' => 'Fulltime', 'type' => CategoryType::employment_type]),
        'werklocatie' => Category::factory()->create(['name' => 'Hybride', 'type' => CategoryType::workplace]),
        'sector' => Category::factory()->create(['name' => 'IT', 'type' => CategoryType::sector]),
        'functiegebied' => Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]),
        'ervaring' => Category::factory()->create(['name' => 'Senior', 'type' => CategoryType::experience]),
    ];
    $company = publicListingCompany();
    $match = publicListingVacancy($company, ['title' => 'Volledig getaxeerde vacature']);
    $match->categories()->attach(collect($categories)->pluck('id')->all());
    publicListingVacancy($company, ['title' => 'Vacature zonder taxonomie']);

    foreach ($categories as $parameter => $category) {
        $this->get(route('vacancies.index', [$parameter => $category->slug]))
            ->assertOk()
            ->assertSee('Volledig getaxeerde vacature')
            ->assertDontSee('Vacature zonder taxonomie');
    }

    $this->get(route('vacancies.index', collect($categories)->map(fn (Category $category): string => $category->slug)->all()))
        ->assertOk()
        ->assertSee('Volledig getaxeerde vacature')
        ->assertDontSee('Vacature zonder taxonomie');
});

test('taxonomy options only expose relevant categories of their matching type and chips use names', function () {
    $it = Category::factory()->create(['name' => 'IT', 'type' => CategoryType::sector]);
    $legacy = Category::factory()->create(['name' => 'Verborgen oude categorie', 'type' => CategoryType::vacancy_category]);
    $company = publicListingCompany();
    $vacancy = publicListingVacancy($company, ['title' => 'IT vacature']);
    $vacancy->categories()->attach($it);
    publicListingVacancy($company, ['title' => 'Andere vacature'])->categories()->attach($legacy);

    $this->get(route('vacancies.index', ['sector' => 'it']))
        ->assertOk()
        ->assertSee('Sector: IT')
        ->assertSee('>IT<', false)
        ->assertDontSee('Verborgen oude categorie');
});

test('the index supports safe newest deadline and alphabetical sorting', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, ['title' => 'Zebra', 'published_at' => now()->subDay(), 'deadline_at' => now()->addDays(5)]);
    publicListingVacancy($company, ['title' => 'Alfa', 'published_at' => now(), 'deadline_at' => now()->addDays(2)]);
    publicListingVacancy($company, ['title' => 'Geen deadline', 'published_at' => now()->subHours(2), 'deadline_at' => null]);

    $newest = $this->get(route('vacancies.index', ['sort' => 'nieuwste']))->assertOk()->getContent();
    expect(strpos($newest, 'Alfa'))->toBeLessThan(strpos($newest, 'Geen deadline'));

    $deadline = $this->get(route('vacancies.index', ['sort' => 'deadline']))->assertOk()->getContent();
    expect(strpos($deadline, 'Alfa'))->toBeLessThan(strpos($deadline, 'Zebra'))
        ->and(strpos($deadline, 'Zebra'))->toBeLessThan(strpos($deadline, 'Geen deadline'));

    $alphabetical = $this->get(route('vacancies.index', ['sort' => 'az']))->assertOk()->getContent();
    expect(strpos($alphabetical, 'Alfa'))->toBeLessThan(strpos($alphabetical, 'Zebra'));

    $this->get(route('vacancies.index', ['sort' => 'onveilig']))
        ->assertOk()
        ->assertSee('Alfa');
});

test('the index paginates while preserving filter query parameters', function () {
    $company = publicListingCompany();

    foreach (range(1, 25) as $number) {
        publicListingVacancy($company, [
            'title' => sprintf('Pagina vacature %02d', $number),
            'published_at' => now()->subMinutes($number),
        ]);
    }

    $this->get(route('vacancies.index', ['zoek' => 'Pagina vacature']))
        ->assertOk()
        ->assertSee('25 vacatures gevonden')
        ->assertSee('Pagina vacature 01')
        ->assertSee('Pagina vacature 12')
        ->assertDontSee('Pagina vacature 13')
        ->assertSee('zoek=Pagina%20vacature', false);

    $this->get(route('vacancies.index', ['zoek' => 'Pagina vacature', 'page' => 2]))
        ->assertOk()
        ->assertSee('Pagina vacature 13')
        ->assertSee('Pagina vacature 24')
        ->assertDontSee('Pagina vacature 25');

    $this->get(route('vacancies.index', ['zoek' => 'Pagina vacature', 'page' => 3]))
        ->assertOk()
        ->assertSee('Pagina vacature 25')
        ->assertDontSee('Pagina vacature 24');
});

test('the index has stable pagination boundaries when sort values are equal', function () {
    $company = publicListingCompany();

    $newest = collect(range(1, 13))->map(fn (int $number) => publicListingVacancy($company, [
        'title' => sprintf('Gelijke nieuwste %02d', $number),
        'published_at' => now()->subDay(),
        'created_at' => now()->subDay(),
    ]));

    $this->get(route('vacancies.index', ['zoek' => 'Gelijke nieuwste', 'sort' => 'nieuwste']))
        ->assertOk()
        ->assertSee($newest->last()->title)
        ->assertDontSee($newest->first()->title);

    $this->get(route('vacancies.index', ['zoek' => 'Gelijke nieuwste', 'sort' => 'nieuwste', 'page' => 2]))
        ->assertOk()
        ->assertSee($newest->first()->title);

    $deadlines = collect(range(1, 13))->map(fn (int $number) => publicListingVacancy($company, [
        'title' => sprintf('Gelijke deadline %02d', $number),
        'deadline_at' => now()->addWeek(),
        'published_at' => now()->subDay(),
    ]));

    $this->get(route('vacancies.index', ['zoek' => 'Gelijke deadline', 'sort' => 'deadline']))
        ->assertOk()
        ->assertSee($deadlines->last()->title)
        ->assertDontSee($deadlines->first()->title);

    $this->get(route('vacancies.index', ['zoek' => 'Gelijke deadline', 'sort' => 'deadline', 'page' => 2]))
        ->assertOk()
        ->assertSee($deadlines->first()->title);

    $alphabetical = collect(range(1, 13))->map(fn () => publicListingVacancy($company, [
        'title' => 'Gelijke alfabetische vacature',
        'published_at' => now()->subDay(),
    ]));

    $this->get(route('vacancies.index', ['zoek' => 'Gelijke alfabetische vacature', 'sort' => 'az']))
        ->assertOk()
        ->assertSee('href="'.route('vacancies.show', $alphabetical->last()).'"', false)
        ->assertDontSee('href="'.route('vacancies.show', $alphabetical->first()).'"', false);

    $this->get(route('vacancies.index', ['zoek' => 'Gelijke alfabetische vacature', 'sort' => 'az', 'page' => 2]))
        ->assertOk()
        ->assertSee('href="'.route('vacancies.show', $alphabetical->first()).'"', false);
});

test('the index renders a Dutch empty state and handles company logos', function () {
    config(['filesystems.disks.company-logo-test' => [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/company-logo-test'),
    ]]);
    Storage::fake('company-logo-test');
    $company = publicListingCompany(['name' => 'Bedrijf met logo']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $company->addMedia(UploadedFile::fake()->createWithContent('logo.png', $png))->toMediaCollection('logo', 'company-logo-test');
    publicListingVacancy($company, ['title' => 'Vacature met logo']);

    $this->get(route('vacancies.index'))
        ->assertOk()
        ->assertSee('1 vacature gevonden')
        ->assertSee('Logo van Bedrijf met logo');

    $this->get(route('vacancies.index', ['zoek' => 'onvindbaar']))
        ->assertOk()
        ->assertSee('Geen vacatures gevonden');
});

test('monthly salary filtering uses inclusive overlap regardless of basis', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, [
        'title' => 'Passend maandsalaris',
        'salary_min' => 3500,
        'salary_max' => 4500,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
    ]);
    publicListingVacancy($company, [
        'title' => 'Vaste grenswaarde',
        'salary_min' => 5000,
        'salary_max' => null,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
    ]);
    publicListingVacancy($company, [
        'title' => 'Onbekende salarisbasis',
        'salary_min' => 4000,
        'salary_max' => 5000,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => null,
    ]);
    publicListingVacancy($company, [
        'title' => 'Alleen uurtarief',
        'rate_min' => 80,
        'rate_max' => 100,
        'rate_currency' => 'EUR',
        'rate_period' => CompensationPeriod::Hour,
    ]);

    $this->get(route('vacancies.index'))
        ->assertOk()
        ->assertSee('Onbekende salarisbasis')
        ->assertSee('Alleen uurtarief');

    $this->get(route('vacancies.index', ['vergoeding' => 'maand', 'bedrag_van' => 4500, 'bedrag_tot' => 5000]))
        ->assertOk()
        ->assertSee('Passend maandsalaris')
        ->assertSee('Vaste grenswaarde')
        ->assertSee('Onbekende salarisbasis')
        ->assertDontSee('Alleen uurtarief')
        ->assertSee('Vergoeding: € 4500 – € 5000 per maand');
});

test('monthly bounds include annual salaries exactly without assuming FTE', function (string $route) {
    $company = publicListingCompany();
    $salary = [
        'salary_period' => CompensationPeriod::Year,
        'salary_currency' => 'EUR',
        'salary_basis' => null,
        'salary_min' => null,
        'salary_max' => null,
    ];
    $annual = publicListingVacancy($company, [
        ...$salary, 'title' => 'Exact jaarsalaris', 'salary_min' => 48000,
    ]);
    publicListingVacancy($company, [
        ...$salary, 'title' => 'Aangeboden uren', 'salary_basis' => SalaryBasis::GrossOfferedHours,
        'salary_min' => 45000, 'salary_max' => 48000,
    ]);
    publicListingVacancy($company, [
        ...$salary, 'title' => 'Maand zonder basis', 'salary_basis' => SalaryBasis::Unknown,
        'salary_period' => CompensationPeriod::Month, 'salary_min' => 4000,
    ]);
    publicListingVacancy($company, [...$salary, 'title' => 'Onder grens', 'salary_max' => 47999]);
    publicListingVacancy($company, [...$salary, 'title' => 'Boven grens', 'salary_min' => 48001]);
    publicListingVacancy($company, [...$salary, 'title' => 'Andere valuta', 'salary_min' => 48000, 'salary_currency' => 'USD']);
    publicListingVacancy($company, [...$salary, 'title' => 'Veel lager jaarloon', 'salary_max' => 4000]);

    $this->get(route($route, ['vergoeding' => 'maand', 'bedrag_van' => 4000, 'bedrag_tot' => 4000]))
        ->assertOk()->assertSee('Exact jaarsalaris')->assertSee('Aangeboden uren')->assertSee('Maand zonder basis')
        ->assertDontSee('Onder grens')->assertDontSee('Boven grens')->assertDontSee('Andere valuta')
        ->assertDontSee('Veel lager jaarloon')->assertSee('48.000 per jaar');

    expect($annual->fresh()->compensationLabel())->toBe('Salarisindicatie vanaf €48.000 per jaar')
        ->and($annual->fresh()->salary_basis)->toBeNull();
})->with(['home', 'vacancies.index']);

test('hourly rate filtering supports one-sided ranges without salary conversion', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, [
        'title' => 'Passend uurtarief',
        'rate_min' => null,
        'rate_max' => 95,
        'rate_currency' => 'EUR',
        'rate_period' => CompensationPeriod::Hour,
    ]);
    publicListingVacancy($company, [
        'title' => 'Te laag uurtarief',
        'rate_min' => 60,
        'rate_max' => 70,
        'rate_currency' => 'EUR',
        'rate_period' => CompensationPeriod::Hour,
    ]);
    publicListingVacancy($company, [
        'title' => 'Maandsalaris is geen tarief',
        'salary_min' => 5000,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
    ]);

    $this->get(route('vacancies.index', ['vergoeding' => 'uur', 'bedrag_van' => 80]))
        ->assertOk()
        ->assertSee('Passend uurtarief')
        ->assertDontSee('Te laag uurtarief')
        ->assertDontSee('Maandsalaris is geen tarief');
});

test('hourly wage filtering does not include freelance hourly rates', function () {
    $company = publicListingCompany();
    publicListingVacancy($company, [
        'title' => 'Passend bruto uurloon',
        'salary_min' => 18,
        'salary_max' => 24,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Hour,
    ]);
    publicListingVacancy($company, [
        'title' => 'Losstaand ZZP-tarief',
        'rate_min' => 18,
        'rate_max' => 24,
        'rate_currency' => 'EUR',
        'rate_period' => CompensationPeriod::Hour,
    ]);

    $this->get(route('vacancies.index', ['vergoeding' => 'uurloon', 'bedrag_van' => 20]))
        ->assertOk()
        ->assertSee('Passend bruto uurloon')
        ->assertDontSee('Losstaand ZZP-tarief')
        ->assertSee('Vergoeding: vanaf € 20 bruto per uur');
});

test('invalid compensation filters show Dutch feedback and are not partially applied', function (array $parameters, string $message) {
    $company = publicListingCompany();
    publicListingVacancy($company, ['title' => 'Blijft zichtbaar bij ongeldige invoer']);

    $this->get(route('vacancies.index', $parameters))
        ->assertOk()
        ->assertSee($message)
        ->assertSee('Blijft zichtbaar bij ongeldige invoer');
})->with([
    'missing mode' => [['bedrag_van' => '3000'], 'Kies of je op maandsalaris, bruto uurloon of ZZP-uurtarief wilt filteren.'],
    'negative amount' => [['vergoeding' => 'maand', 'bedrag_van' => '-1'], 'Het minimumbedrag moet een positief heel bedrag zijn.'],
    'non numeric amount' => [['vergoeding' => 'maand', 'bedrag_tot' => 'veel'], 'Het maximumbedrag moet een positief heel bedrag zijn.'],
    'array amount' => [['vergoeding' => 'maand', 'bedrag_van' => ['3000']], 'Het minimumbedrag moet een positief heel bedrag zijn.'],
    'reversed range' => [['vergoeding' => 'maand', 'bedrag_van' => '5000', 'bedrag_tot' => '4000'], 'Het maximumbedrag moet gelijk zijn aan of hoger zijn dan het minimumbedrag.'],
]);

test('education and parent taxonomy filters combine without duplicate vacancies', function () {
    $company = publicListingCompany();
    $parent = Category::factory()->create(['name' => 'Technologie', 'type' => CategoryType::sector]);
    $child = Category::factory()->create(['name' => 'SaaS', 'type' => CategoryType::sector, 'parent_id' => $parent->id]);
    $hbo = Category::factory()->create(['name' => 'HBO', 'type' => CategoryType::qualification]);
    $match = publicListingVacancy($company, ['title' => 'SaaS accountmanager']);
    $match->categories()->attach([$parent->id, $child->id, $hbo->id]);
    publicListingVacancy($company, ['title' => 'Andere opleiding'])->categories()->attach($child);

    $response = $this->get(route('vacancies.index', ['sector' => $parent->slug, 'opleiding' => $hbo->slug]))
        ->assertOk()
        ->assertSee('SaaS accountmanager')
        ->assertDontSee('Andere opleiding')
        ->assertSee('Opleidingsniveau: HBO');

    expect($response->viewData('vacancies')->total())->toBe(1);
});

test('canonical employment experience education and workplace values stay type scoped', function () {
    $company = publicListingCompany();
    $stage = Category::factory()->create(['name' => 'Stage', 'type' => CategoryType::employment_type]);
    $starter = Category::factory()->create(['name' => 'Starter', 'type' => CategoryType::experience]);
    $noRequirement = Category::factory()->create(['name' => 'Geen specifieke opleiding vereist', 'type' => CategoryType::qualification]);
    $remote = Category::factory()->create(['name' => 'Remote', 'type' => CategoryType::workplace]);
    $match = publicListingVacancy($company, ['title' => 'Remote salesstage']);
    $match->categories()->attach([$stage->id, $starter->id, $noRequirement->id, $remote->id]);
    publicListingVacancy($company, ['title' => 'Vacature met onbekende opleiding']);

    $this->get(route('vacancies.index', [
        'dienstverband' => $stage->slug,
        'ervaring' => $starter->slug,
        'opleiding' => $noRequirement->slug,
        'werklocatie' => $remote->slug,
    ]))
        ->assertOk()
        ->assertSee('Remote salesstage')
        ->assertDontSee('Vacature met onbekende opleiding')
        ->assertSee('Opleidingsniveau: Geen specifieke opleiding vereist');
});
