<?php

use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancyStatus;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyFilterOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

uses(RefreshDatabase::class);

function polishVacancy(array $attributes = [], ?Company $company = null): Vacancy
{
    $company ??= Company::factory()->create(['status' => CompanyStatus::Active]);

    return Vacancy::factory()->create([
        'company_id' => $company->id,
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addMonth(),
        'expires_at' => now()->addMonth(),
        'salary_min' => 3100,
        'salary_max' => 3100,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
        ...$attributes,
    ]);
}

test('formatted compensation filters share canonical whole amounts and combined filtering on both public pages', function (string $input) {
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $employment = Category::factory()->create(['type' => CategoryType::employment_type]);
    $match = polishVacancy(['title' => 'SMV127 salesfunctie', 'location' => 'Utrecht'], $company);
    $match->categories()->attach([$sector->id, $employment->id]);
    polishVacancy(['title' => 'Verkeerde locatie', 'location' => 'Amsterdam'], $company);
    polishVacancy(['title' => 'Onder grens', 'salary_max' => 3099, 'salary_min' => 3000, 'location' => 'Utrecht'], $company);
    polishVacancy(['title' => 'Verkeerde valuta', 'salary_currency' => 'USD', 'location' => 'Utrecht'], $company);
    $parameters = [
        'zoek' => 'SMV127', 'locatie' => 'Utrecht', 'bedrijf' => $company->slug,
        'sector' => $sector->slug, 'dienstverband' => $employment->slug,
        'vergoeding' => 'maand', 'bedrag_van' => $input, 'bedrag_tot' => $input, 'sort' => 'az',
    ];

    foreach (['home', 'vacancies.index'] as $route) {
        $response = $this->get(route($route, $parameters))->assertOk()
            ->assertViewHas('filters', fn ($filters) => $filters['bedrag_van'] === '3100' && $filters['bedrag_tot'] === '3100')
            ->assertViewHas('filterErrors', [])
            ->assertSee('value="3100"', false)->assertSee('placeholder="3100"', false)
            ->assertSee('action="'.route($route).'"', false);
        expect($response->viewData('vacancies')->pluck('id')->all())->toBe([$match->id]);
        $this->withHeader('X-SMV-Search-Results', '1')->get(route($route, $parameters))
            ->assertOk()->assertSee('data-result-count="1"', false)->assertSee($match->title)
            ->assertDontSee('data-vacancy-filter-errors', false);
        $this->flushHeaders();
    }
})->with(['3100', '3.100', '3,100', '€3100', '€ 3.100', ' 3100 ']);

test('invalid live compensation input reports errors without partially applying the range or dropping other filters', function (mixed $input) {
    $match = polishVacancy(['title' => 'Bestaand ander filter', 'location' => 'Utrecht', 'salary_min' => 1000, 'salary_max' => 2000]);
    polishVacancy(['title' => 'Andere plaats', 'location' => 'Amsterdam']);
    foreach (['home', 'vacancies.index'] as $route) {
        $parameters = ['locatie' => 'Utrecht', 'vergoeding' => 'maand', 'bedrag_van' => '€ 3.100', 'bedrag_tot' => $input];
        foreach ([false, true] as $live) {
            $this->flushHeaders();
            if ($live) {
                $this->withHeader('X-SMV-Search-Results', '1');
            }
            $response = $this->get(route($route, $parameters))->assertOk()
                ->assertSee('Het salaris- of tarieffilter is niet toegepast.')
                ->assertSee('filter-error-bedrag_tot', false)->assertSee($match->title)->assertDontSee('Andere plaats')
                ->assertDontSee('value="__ongeldige_invoer__"', false)
                ->assertDontSee('€ __ongeldige_invoer__');
            expect($response->viewData('vacancies')->pluck('id')->all())->toBe([$match->id]);
        }
    }
})->with(['31,50', '3.100,00', '31.00', '3k', '€ 2.147.483.648', '-1', '0', [['3100']], '3.000']);

test('whole amount limits and explicit compensation types remain inclusive and independent', function (string $mode, array $attributes) {
    $match = polishVacancy(['salary_min' => null, 'salary_max' => null, ...$attributes]);
    polishVacancy(['salary_min' => 1, 'salary_max' => 2147483647, 'salary_currency' => 'USD']);
    $unknown = polishVacancy(['salary_min' => 1, 'salary_max' => 2147483647, 'salary_basis' => null]);
    $annual = polishVacancy(['salary_min' => 1, 'salary_max' => 2147483647, 'salary_period' => CompensationPeriod::Year]);
    foreach (['home', 'vacancies.index'] as $route) {
        foreach (['1', '2.147.483.647'] as $boundary) {
            $response = $this->get(route($route, ['vergoeding' => $mode, 'bedrag_van' => $boundary, 'bedrag_tot' => $boundary]))
                ->assertOk()->assertViewHas('filterErrors', []);
            $expected = [$match->id];
            if ($mode === 'maand') {
                $expected[] = $unknown->id;
                if ($boundary === '1') {
                    $expected[] = $annual->id;
                }
            }
            expect($response->viewData('vacancies')->pluck('id')->all())->toEqualCanonicalizing($expected);
        }
    }
})->with([
    'month' => ['maand', ['salary_min' => 1, 'salary_max' => 2147483647]],
    'wage' => ['uurloon', ['salary_min' => 1, 'salary_max' => 2147483647, 'salary_period' => CompensationPeriod::Hour]],
    'rate' => ['uurtarief', ['rate_min' => 1, 'rate_max' => 2147483647, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour]],
    'legacy rate alias' => ['uur', ['rate_min' => 1, 'rate_max' => 2147483647, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour]],
]);

test('cards present a missing location without persisting or offering the fallback as a place', function (?string $location) {
    $vacancy = polishVacancy(['location' => $location]);
    foreach (['home', 'vacancies.index'] as $route) {
        $this->get(route($route))->assertOk()->assertSee('Overal')->assertSee('data-vacancy-location', false);
        expect($this->get(route($route, ['locatie' => 'Overal']))->assertOk()->viewData('vacancies')->total())->toBe(0);
    }
    expect($vacancy->fresh()->location)->toBe($location)
        ->and(app(VacancyFilterOptions::class)->locations())->not->toContain('Overal');
})->with([null, '', '   ', "\u{00a0}"]);

test('shared cards preserve image roles and support a component fit override with solid featured decorations', function () {
    $company = Company::factory()->create(['status' => CompanyStatus::Active, 'logo' => '/images/smv-logo.svg', 'cover_image' => null]);
    $vacancy = polishVacancy(['is_featured' => true, 'card_image_source' => null], $company);
    $vacancy->listing_tier = 'standard';
    expect(Blade::render('<x-vacancy.card :vacancy="$vacancy" />', compact('vacancy')))
        ->toContain('object-contain')->not->toContain('object-cover');

    $vacancy->listing_tier = 'featured';
    $card = Blade::render('<x-vacancy.card :vacancy="$vacancy" />', compact('vacancy'));
    expect($card)->toContain('object-contain', 'bg-white', 'aspect-[16/9]', 'data-featured-ribbon', 'data-featured-badge', 'bg-blue-700', '-bottom-3')
        ->not->toContain('object-cover', 'bg-emerald-700/15');
    expect(Blade::render('<x-vacancy.card :vacancy="$vacancy" image-fit="cover" />', compact('vacancy')))
        ->toContain('object-cover')->not->toContain('object-contain');
    $company->update(['cover_image' => '/images/smv-logo.svg']);
    $vacancy->setRelation('company', $company->fresh());
    expect(Blade::render('<x-vacancy.card :vacancy="$vacancy" />', compact('vacancy')))->toContain('object-cover');
    expect(Blade::render('<x-vacancy.card :vacancy="$vacancy" image-fit="contain" />', compact('vacancy')))->toContain('object-contain');
    $company->update(['cover_image' => null, 'logo' => null]);
    $vacancy->setRelation('company', $company->fresh());
    expect(Blade::render('<x-vacancy.card :vacancy="$vacancy" />', compact('vacancy')))->toContain('Geen bedrijfsafbeelding beschikbaar');
});

test('missing routes and unavailable vacancies keep a branded non-indexable HTTP 404', function () {
    config(['app.env' => 'production']);
    $draft = polishVacancy(['status' => VacancyStatus::Draft]);
    foreach (['/smv127-bestaat-niet', '/vacatures/smv127-bestaat-niet', route('vacancies.show', $draft)] as $url) {
        $this->get($url)->assertNotFound()->assertSee('Pagina niet gevonden')
            ->assertSee('content="noindex, follow"', false)
            ->assertSee('href="'.route('home').'"', false)->assertSee('href="'.route('vacancies.index').'"', false)
            ->assertSee('repeating-linear-gradient', false)->assertDontSee($draft->title);
    }
});

test('account navigation and credits page use Credits with existing destinations', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))->assertOk()
        ->assertSee('Mijn credits')->assertSee('href="'.route('account.placements').'"', false);
    $this->get(route('account.placements'))->assertOk()->assertSee('Mijn credits')
        ->assertSee('Beschikbare credits')->assertDontSee('Plaatsingsrechten');
});

test('only pages without existing hero spacing opt in to shared header clearance', function () {
    $category = Category::factory()->create(['type' => CategoryType::blog_category]);
    $post = BlogPost::factory()->published()->create();
    $post->categories()->attach($category);
    $vacancy = polishVacancy(['application_mode' => ApplicationMode::Internal]);
    foreach ([route('applications.create', $vacancy), route('blog.show', $post), route('blog.categories.show', ['blogCategory' => $category->slug])] as $url) {
        $this->get($url)->assertOk()->assertSee('class="grow pt-16 md:pt-20"', false);
    }
    foreach (['home', 'vacancies.index', 'companies.index', 'blog.index', 'pricing', 'advertising'] as $route) {
        $this->get(route($route))->assertOk()->assertDontSee('class="grow pt-16 md:pt-20"', false);
    }
});
