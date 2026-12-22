<?php

use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\Category;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function seoCompany(array $attributes = []): Company
{
    return Company::factory()->create([
        'status' => CompanyStatus::Active,
        ...$attributes,
    ]);
}

function seoVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company->id,
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'application_mode' => ApplicationMode::Internal,
        'workplace_city' => 'Utrecht',
        'workplace_country' => 'NL',
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        ...$attributes,
    ]);
}

test('public detail pages expose their slug canonicals titles and safe descriptions', function () {
    config(['app.env' => 'production']);
    $company = seoCompany([
        'name' => 'Acme & Partners',
        'tagline' => '<strong>Commercieel groeien</strong>',
        'description' => null,
    ]);
    $vacancy = seoVacancy($company, [
        'title' => 'Accountmanager',
        'location' => 'Utrecht',
        'description' => '<p>Bouw aan <strong>duurzame relaties</strong>.</p>',
        'application_url' => 'https://ats.example.test/jobs/secret-reference',
        'source_reference' => 'secret-reference',
    ]);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('<title>Accountmanager vacature in Utrecht | Sales en Marketing Vacatures</title>', false)
        ->assertSee('<meta name="description" content="Bouw aan duurzame relaties.">', false)
        ->assertSee('<link rel="canonical" href="'.route('vacancies.show', $vacancy).'">', false)
        ->assertDontSee('<link rel="canonical" href="https://ats.example.test', false);

    $this->get(route('bedrijven.show', $company))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('bedrijven.show', $company).'">', false)
        ->assertSee('<meta name="description" content="Commercieel groeien">', false)
        ->assertSee('"@context":"https://schema.org","@type":"Organization"', false);
});

test('public metadata escapes content values without double escaping', function () {
    config(['app.env' => 'production']);

    $company = seoCompany([
        'name' => 'ACME & "Partners" <Groei>',
        'tagline' => 'Samen & "groeien" > gisteren',
        'description' => null,
    ]);

    $title = e($company->name.' | Sales en Marketing Vacatures');
    $description = e($company->tagline);
    $canonical = route('bedrijven.show', $company);

    $this->get($canonical)
        ->assertOk()
        ->assertSee('<title>'.$title.'</title>', false)
        ->assertSee('<meta name="description" content="'.$description.'">', false)
        ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
        ->assertSee('<meta property="og:title" content="'.$title.'">', false)
        ->assertSee('<meta property="og:description" content="'.$description.'">', false)
        ->assertSee('<meta property="og:url" content="'.$canonical.'">', false)
        ->assertDontSee('<Groei>', false)
        ->assertDontSee('&amp;amp;', false);
});

test('vacancy filters are noindex while clean pagination remains self canonical', function () {
    config(['app.env' => 'production']);
    $company = seoCompany();
    foreach (range(1, 13) as $position) {
        seoVacancy($company, ['title' => "Vacature {$position}"]);
    }

    $this->get(route('vacancies.index', ['zoek' => 'sales', 'sort' => 'az']))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('<link rel="canonical" href="'.route('vacancies.index').'">', false);

    $this->get(route('vacancies.index', ['page' => 2]))
        ->assertOk()
        ->assertSee('<meta name="robots" content="index, follow">', false)
        ->assertSee('<link rel="canonical" href="'.route('vacancies.index', ['page' => 2]).'">', false);

    $this->get(route('vacancies.index', ['page' => 99999]))->assertNotFound();
});

test('homepage and company listing canonicals discard unrelated query parameters', function () {
    config(['app.env' => 'production']);

    foreach (range(1, 13) as $position) {
        seoCompany(['name' => "Canoniek bedrijf {$position}"]);
    }

    $this->get(route('home', ['utm_source' => 'test']))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
        ->assertDontSee('<link rel="canonical" href="'.e(route('home', ['utm_source' => 'test'])).'">', false);

    $this->get(route('companies.index', ['page' => 1, 'utm_source' => 'test']))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('companies.index').'">', false)
        ->assertDontSee('<link rel="canonical" href="'.e(route('companies.index', ['page' => 1, 'utm_source' => 'test'])).'">', false);

    $this->get(route('companies.index', ['page' => 2, 'utm_source' => 'test']))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('companies.index', ['page' => 2]).'">', false)
        ->assertDontSee('<link rel="canonical" href="'.e(route('companies.index', ['page' => 2, 'utm_source' => 'test'])).'">', false);
});

test('vacancy detail emits bounded JobPosting data without inventing unsupported fields', function () {
    $company = seoCompany(['name' => 'Veilige Werkgever']);
    $vacancy = seoVacancy($company, [
        'title' => 'Sales consultant',
        'description' => '<p>Werk met klanten.</p><script>alert("x")</script>',
        'salary_min' => null,
        'salary_max' => null,
        'salary_currency' => null,
        'salary_period' => null,
    ]);

    $response = $this->get(route('vacancies.show', $vacancy))->assertOk();
    $response->assertSee('"@type":"JobPosting"', false)
        ->assertSee('"url":"'.route('vacancies.show', $vacancy).'"', false)
        ->assertDontSee('alert(\\"x\\")', false)
        ->assertDontSee('"employmentType"', false)
        ->assertDontSee('"baseSalary"', false)
        ->assertDontSee('</script><script>', false);
});

test('JobPosting prefers actual workplace and falls back to the advertised legacy location', function () {
    $company = seoCompany();
    $actual = seoVacancy($company, [
        'location' => 'Breda',
        'advertised_country' => 'NL',
        'workplace_city' => 'Antwerpen',
        'workplace_country' => 'BE',
    ]);
    $legacy = seoVacancy($company, [
        'location' => 'Utrecht', 'advertised_country' => 'NL',
        'workplace_city' => null, 'workplace_country' => null,
    ]);

    $this->get(route('vacancies.show', $actual))
        ->assertOk()
        ->assertSee('Werklocatie: Antwerpen, BE')
        ->assertSee('Advertentielocatie: Breda')
        ->assertSee('"addressLocality":"Antwerpen"', false)
        ->assertSee('"addressCountry":"BE"', false)
        ->assertDontSee('"addressLocality":"Breda"', false);

    $this->get(route('vacancies.show', $legacy))
        ->assertOk()
        ->assertSee('"addressLocality":"Utrecht"', false);
});

test('supported salary data is represented without using independent rate data as salary', function () {
    $company = seoCompany();
    $vacancy = seoVacancy($company, [
        'salary_min' => 3500,
        'salary_max' => 4500,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'rate_min' => 80,
        'rate_max' => 100,
        'rate_currency' => 'EUR',
        'rate_period' => CompensationPeriod::Hour,
    ]);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('"baseSalary"', false)
        ->assertSee('"minValue":3500', false)
        ->assertSee('"maxValue":4500', false)
        ->assertSee('"unitText":"MONTH"', false)
        ->assertDontSee('"minValue":80', false);
});

test('sitemap contains only canonical publicly visible entities', function () {
    $publicCompany = seoCompany(['name' => 'Publiek bedrijf']);
    $draftCompany = seoCompany(['name' => 'Concept bedrijf', 'status' => CompanyStatus::Draft]);
    $publicVacancy = seoVacancy($publicCompany, ['title' => 'Publieke vacature']);
    $expiredVacancy = seoVacancy($publicCompany, ['title' => 'Verlopen vacature', 'expires_at' => now()->subMinute()]);
    $hiddenCompanyVacancy = seoVacancy($draftCompany, ['title' => 'Vacature verborgen bedrijf']);

    $response = $this->get(route('sitemap'))
        ->assertOk()
        ->assertHeader('content-type', 'text/xml; charset=UTF-8')
        ->assertSee(route('home'), false)
        ->assertSee(route('vacancies.index'), false)
        ->assertSee(route('companies.index'), false)
        ->assertSee(route('blog.index'), false)
        ->assertSee(route('about'), false)
        ->assertSee(route('pricing'), false)
        ->assertSee(route('contact'), false)
        ->assertSee(route('advertising'), false)
        ->assertSee(route('vacancies.show', $publicVacancy), false)
        ->assertSee(route('bedrijven.show', $publicCompany), false)
        ->assertDontSee(route('vacancies.show', $expiredVacancy), false)
        ->assertDontSee(route('vacancies.show', $hiddenCompanyVacancy), false)
        ->assertDontSee(route('bedrijven.show', $draftCompany), false);

    expect(substr_count($response->getContent(), '<loc>'.route('about').'</loc>'))->toBe(1)
        ->and(substr_count($response->getContent(), '<loc>'.route('pricing').'</loc>'))->toBe(1)
        ->and(substr_count($response->getContent(), '<loc>'.route('contact').'</loc>'))->toBe(1)
        ->and(substr_count($response->getContent(), '<loc>'.route('advertising').'</loc>'))->toBe(1);
});

test('non production responses and robots prevent indexing while production robots advertises sitemap', function () {
    config(['app.env' => 'staging']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    $this->get(route('robots'))
        ->assertOk()
        ->assertSee('Disallow: /');

    config(['app.env' => 'production']);

    $this->get(route('robots'))
        ->assertOk()
        ->assertSee('Allow: /')
        ->assertSee('Disallow: /dashboard')
        ->assertDontSee('Disallow: /admin')
        ->assertSee('Sitemap: '.route('sitemap'));
});

test('typed archives keep taxonomy boundaries and sitemap eligibility visibility safe', function () {
    config(['app.env' => 'production']);

    $company = seoCompany(['name' => 'Archive werkgever']);
    $sector = Category::factory()->create([
        'name' => 'Techniek',
        'slug' => 'gedeelde-archive-slug',
        'type' => CategoryType::sector,
    ]);
    $functionArea = Category::factory()->create([
        'name' => 'Sales',
        'slug' => 'gedeelde-archive-slug',
        'type' => CategoryType::function_area,
    ]);
    $emptySector = Category::factory()->create([
        'name' => 'Lege sector',
        'slug' => 'lege-sector',
        'type' => CategoryType::sector,
    ]);
    $vacancy = seoVacancy($company, ['title' => 'Archive vacature']);
    $vacancy->categories()->attach([$sector->id, $functionArea->id]);

    $this->get(route('vacancies.sectors.show', ['category' => $sector->slug]))
        ->assertOk()
        ->assertSee('Techniek')
        ->assertSee('<meta name="robots" content="index, follow">', false)
        ->assertSee('<link rel="canonical" href="'.route('vacancies.sectors.show', ['category' => $sector->slug]).'">', false);

    $this->get(route('vacancies.function-areas.show', ['category' => $functionArea->slug]))
        ->assertOk()
        ->assertSee('Sales')
        ->assertSee($vacancy->title);

    $sitemap = $this->get(route('sitemap'))->assertOk();
    $sitemap->assertSee($sector->publicVacancyUrl(), false)
        ->assertDontSee($emptySector->publicVacancyUrl(), false);
});

test('JobPosting maps exact employment taxonomy codes', function (string $slug, string $expected) {
    $vacancy = seoVacancy(seoCompany());
    $vacancy->categories()->attach(Category::factory()->create(['slug' => $slug, 'type' => CategoryType::employment_type]));
    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('"employmentType":"'.$expected.'"', false);
})->with([
    ['fulltime', 'FULL_TIME'],
    ['parttime', 'PART_TIME'],
    ['zzp', 'CONTRACTOR'],
    ['tijdelijk', 'TEMPORARY'],
    ['stage', 'INTERN'],
    ['vrijwilliger', 'VOLUNTEER'],
    ['per-diem', 'PER_DIEM'],
    ['overig', 'OTHER'],
]);

test('multiple employment types are unique and never inferred from title or other taxonomies', function () {
    $vacancy = seoVacancy(seoCompany(), ['title' => 'Freelance fulltime consultant']);
    $categories = [];
    foreach (['fulltime', 'full-time', 'parttime', 'loondienst', 'onbekend'] as $slug) {
        $categories[$slug] = Category::factory()->create(['slug' => $slug, 'type' => CategoryType::employment_type])->id;
    }
    $categories['freelance'] = Category::factory()->create(['slug' => 'freelance', 'type' => CategoryType::function_area])->id;
    $vacancy->categories()->attach(array_values($categories));

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('"employmentType":["FULL_TIME","PART_TIME"]', false);

    $vacancy->categories()->detach([$categories['fulltime'], $categories['full-time'], $categories['parttime']]);
    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('"@type":"JobPosting"', false)
        ->assertDontSee('"employmentType"', false);
});

test('JobPosting keeps original salary units and requires a reliable salary range', function (CompensationPeriod $period, string $unit) {
    $vacancy = seoVacancy(seoCompany(), [
        'salary_min' => 20, 'salary_max' => 30, 'salary_currency' => 'EUR', 'salary_period' => $period,
        'rate_min' => 140, 'rate_max' => 160, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour,
    ]);
    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('"minValue":20,"maxValue":30,"unitText":"'.$unit.'"', false)
        ->assertDontSee('"minValue":140', false);

    $vacancy->update(['salary_max' => null]);
    $this->get(route('vacancies.show', $vacancy))->assertOk()->assertDontSee('"baseSalary"', false);
})->with([
    [CompensationPeriod::Hour, 'HOUR'],
    [CompensationPeriod::Day, 'DAY'],
    [CompensationPeriod::Week, 'WEEK'],
    [CompensationPeriod::Month, 'MONTH'],
    [CompensationPeriod::Year, 'YEAR'],
]);

test('JobPosting excludes a freelance rate and a full-time equivalent for other hours', function () {
    $vacancy = seoVacancy(seoCompany(), [
        'salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
    ]);
    $parttime = Category::factory()->create(['slug' => 'parttime', 'type' => CategoryType::employment_type]);
    $vacancy->categories()->sync([$parttime->id]);
    $this->get(route('vacancies.show', $vacancy))->assertSee('"employmentType":"PART_TIME"', false)->assertDontSee('"baseSalary"', false);

    $fulltime = Category::factory()->create(['slug' => 'fulltime', 'type' => CategoryType::employment_type]);
    $vacancy->categories()->sync([$fulltime->id]);
    $this->get(route('vacancies.show', $vacancy))->assertSee('"baseSalary"', false);

    $freelance = Category::factory()->create(['slug' => 'freelance', 'type' => CategoryType::employment_type]);
    $vacancy->categories()->sync([$freelance->id]);
    $this->get(route('vacancies.show', $vacancy))->assertSee('"employmentType":"CONTRACTOR"', false)->assertDontSee('"baseSalary"', false);
});

test('public vacancies without reliable required metadata remain reachable without JobPosting', function (array $attributes) {
    $vacancy = seoVacancy(seoCompany(), $attributes);
    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertDontSee('"@type":"JobPosting"', false);
})->with([
    'no apply URL' => [['application_mode' => ApplicationMode::External, 'application_url' => null]],
    'invalid apply URL' => [['application_mode' => ApplicationMode::External, 'application_url' => 'https://user@example.com/job']],
    'no email' => [['application_mode' => ApplicationMode::Email, 'application_email' => null]],
    'no country' => [['workplace_city' => 'Antwerpen', 'workplace_country' => null]],
    'no verified location for a feed' => [[
        'source' => VacancySource::Import, 'workplace_city' => null, 'workplace_country' => null,
        'location' => 'Breda', 'advertised_country' => 'NL',
    ]],
    'empty description' => [['description' => '<p>&nbsp;</p>']],
]);

test('ineligible lifecycle states are absent from discovery and JobPosting', function () {
    $company = seoCompany();
    $hiddenCompany = seoCompany(['status' => CompanyStatus::Draft]);
    $sitemap = $this->get(route('sitemap'))->assertOk();
    foreach ([
        ['status' => VacancyStatus::Draft],
        ['status' => VacancyStatus::Pending],
        ['status' => VacancyStatus::Expired],
        ['is_filled' => true],
        ['deadline_at' => now()->subMinute()],
        ['expires_at' => now()->subMinute()],
        ['published_at' => now()->addDay()],
        ['company_id' => $hiddenCompany->id],
    ] as $attributes) {
        $vacancy = seoVacancy($company, $attributes);
        $url = route('vacancies.show', $vacancy);
        $this->get($url)->assertNotFound()->assertDontSee('"@type":"JobPosting"', false);
    }
    $this->get(route('sitemap'))->assertOk()->assertContent($sitemap->getContent());
});

test('a remote tag or a missing original publication date cannot produce invalid JobPosting', function () {
    $vacancy = seoVacancy(seoCompany());
    $remote = Category::factory()->create(['slug' => 'remote', 'type' => CategoryType::workplace]);
    $vacancy->categories()->attach($remote);
    $url = route('vacancies.show', $vacancy);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);

    $vacancy->categories()->detach($remote);
    DB::table('vacancies')->where('id', $vacancy->id)->update(['published_at' => null]);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);
});

test('validThrough is the first known closing timestamp and is absent for open-ended jobs', function () {
    $deadline = now()->addDays(2);
    $vacancy = seoVacancy(seoCompany(), ['deadline_at' => $deadline]);
    $this->get(route('vacancies.show', $vacancy))
        ->assertSee('"validThrough":"'.$deadline->toAtomString().'"', false)
        ->assertDontSee('"directApply"', false);

    $vacancy->update(['deadline_at' => null, 'expires_at' => null]);
    $this->get(route('vacancies.show', $vacancy))->assertSee('"@type":"JobPosting"', false)->assertDontSee('"validThrough"', false);
});

test('the vacancy audit reports public slugs with SEO data gaps only', function () {
    $company = seoCompany();
    $vnom = ImportSource::factory()->create(['slug' => 'vnom']);
    $orange = ImportSource::factory()->create(['slug' => 'orange-career']);
    $legacy = ImportSource::factory()->create(['slug' => SelectedLegacyVacancyMigration::SOURCE_SLUG]);
    seoVacancy($company, [
        'slug' => 'feed-ter-controle', 'source' => VacancySource::Import, 'import_source_id' => $vnom->id,
        'location' => 'Overal', 'workplace_city' => null, 'workplace_country' => null,
        'application_mode' => ApplicationMode::External, 'application_url' => null,
    ]);
    $orangeVacancy = seoVacancy($company, ['source' => VacancySource::Import, 'import_source_id' => $orange->id]);
    $orangeVacancy->categories()->attach(Category::factory()->create(['slug' => 'loondienst', 'type' => CategoryType::employment_type]));
    seoVacancy($company, ['source' => VacancySource::Import, 'import_source_id' => $legacy->id]);
    seoVacancy($company);
    seoVacancy($company, ['slug' => 'besloten-concept', 'status' => VacancyStatus::Draft]);

    $this->artisan('seo:audit-vacancies')
        ->expectsOutputToContain("feed-ter-controle\tVNOM\tgeldige sollicitatiebestemming ontbreekt, bevestigde werkplaats ontbreekt, werkland ontbreekt of is onbevestigd\tniet opgegeven")
        ->doesntExpectOutputToContain('besloten-concept')
        ->expectsTable(
            ['Bron', 'Actief', 'JobPosting ja', 'JobPosting nee', 'Werkland', 'Werkplaats', 'Remote onbevestigd', 'Dienstverband ontbreekt', 'Dienstverband ongemapt', 'Sollicitatiebestemming'],
            [
                ['VNOM', 1, 0, 1, 1, 1, 0, 1, 0, 1],
                ['Orange Career', 1, 1, 0, 0, 0, 0, 0, 1, 0],
                ['Handmatig', 1, 1, 0, 0, 0, 0, 1, 0, 0],
                ['Legacy', 1, 1, 0, 0, 0, 0, 1, 0, 0],
            ],
        )
        ->assertSuccessful();
});

test('home results and company filters keep their clean canonical without indexing', function () {
    config(['app.env' => 'production']);

    foreach ([
        ['home', ['zoek' => 'sales']],
        ['companies.index', ['q' => 'Acme', 'page' => 2]],
        ['vacancies.index', ['locatie' => 'Utrecht', 'vergoeding' => 'maand', 'bedrag_van' => 3000, 'dienstverband' => 'fulltime']],
    ] as [$name, $query]) {
        $response = $this->get(route($name, $query))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('<link rel="canonical" href="'.route($name).'">', false)
            ->assertDontSee('prelive.salesenmarketingvacatures.nl', false);
        expect(substr_count($response->getContent(), 'rel="canonical"'))->toBe(1);
    }
});

test('trusted Dutch location supplies a country in JSON-LD without updating the record', function () {
    $vacancy = seoVacancy(seoCompany(), [
        'workplace_city' => null, 'workplace_country' => null, 'location' => 'Amsterdam',
    ]);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()->assertSee('"addressLocality":"Amsterdam","addressCountry":"NL"', false);
    expect($vacancy->fresh()->workplace_country)->toBeNull();

    config(['seo.default_work_country' => null]);
    $this->get(route('vacancies.show', $vacancy))->assertOk()->assertDontSee('"@type":"JobPosting"', false);
});

test('JobPosting respects the explicit foreign worksite and avoids ambiguous default countries', function () {
    $vacancy = seoVacancy(seoCompany(), [
        'workplace_city' => 'Antwerpen', 'workplace_country' => 'BE',
        'location' => 'Amsterdam', 'advertised_country' => 'NL',
    ]);
    $url = route('vacancies.show', $vacancy);

    $this->get($url)->assertOk()->assertSee('"addressLocality":"Antwerpen","addressCountry":"BE"', false);

    $vacancy->update(['workplace_city' => null]);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);

    $vacancy->update(['workplace_city' => 'Utrecht', 'workplace_country' => null, 'location' => 'Antwerpen', 'advertised_country' => 'BE']);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);

    $vacancy->update(['location' => 'Utrecht', 'advertised_country' => null, 'description' => 'Je mag werken vanuit België.']);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);
});

test('a configured Orange Career place can be used but Overal and a Dutch province are never localities', function () {
    $source = ImportSource::factory()->create(['slug' => 'orange-career']);
    $vacancy = seoVacancy(seoCompany(), [
        'source' => VacancySource::Import, 'import_source_id' => $source->id,
        'workplace_city' => null, 'workplace_country' => null, 'location' => 'Zwolle',
    ]);
    $url = route('vacancies.show', $vacancy);

    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);

    config(['seo.feed_location_is_workplace' => ['vnom', 'orange-career']]);
    $this->get($url)->assertOk()->assertSee('"addressLocality":"Zwolle","addressCountry":"NL"', false);

    foreach (['Overal', 'Zuid-Holland'] as $location) {
        $vacancy->update(['location' => $location, 'advertised_country' => 'NL']);
        $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);
    }
});

test('only confirmed Netherlands-only remote work is eligible for TELECOMMUTE', function () {
    $vacancy = seoVacancy(seoCompany(), [
        'description' => '<p>Deze functie is volledig remote.</p><p>Je werkt uitsluitend vanuit Nederland.</p>',
        'workplace_city' => null, 'workplace_country' => null, 'location' => 'Overal',
    ]);
    $remote = Category::factory()->create(['slug' => 'remote', 'type' => CategoryType::workplace]);
    $vacancy->categories()->attach($remote);
    $url = route('vacancies.show', $vacancy);

    $this->get($url)->assertOk()
        ->assertSee('"jobLocationType":"TELECOMMUTE"', false)
        ->assertSee('"applicantLocationRequirements":{"@type":"Country","name":"Netherlands"}', false)
        ->assertDontSee('"jobLocation":', false);

    $vacancy->update(['description' => 'Deze functie is volledig remote. Je werkt vanuit Nederland of België.']);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);

    $vacancy->update(['description' => 'Deze functie is volledig remote. Je werkt uitsluitend vanuit Nederland. Ook wereldwijd werken is mogelijk.']);
    $this->get($url)->assertOk()->assertDontSee('"@type":"JobPosting"', false);

    $hybrid = Category::factory()->create(['slug' => 'hybride', 'type' => CategoryType::workplace]);
    $vacancy->categories()->attach($hybrid);
    $vacancy->update(['description' => 'Dit is hybride werk met kantoordagen in Utrecht.', 'workplace_city' => 'Utrecht']);
    $this->get($url)->assertOk()
        ->assertSee('"addressLocality":"Utrecht","addressCountry":"NL"', false)
        ->assertDontSee('TELECOMMUTE', false);
});

test('filled HCS vacancy is deliberately absent from public details and sitemap', function () {
    $vacancy = seoVacancy(seoCompany(), ['slug' => 'hcs_account-manager', 'is_filled' => true]);
    $url = route('vacancies.show', $vacancy);
    $this->head($url)->assertNotFound();
    $this->get($url)->assertNotFound()->assertDontSee('"@type":"JobPosting"', false);
    $this->get(route('sitemap'))->assertOk()->assertDontSee($url, false);
});
