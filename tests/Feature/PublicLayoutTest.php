<?php

use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\BlogPost;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function homepageSearchVacancy(string $title, array $attributes = []): Vacancy
{
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);

    return Vacancy::factory()->create([
        'company_id' => $company->id,
        'title' => $title,
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'published_at' => now()->subHour(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addWeek(),
        ...$attributes,
    ]);
}

test('the homepage renders the shared public navigation footer and vacancy search form', function () {
    homepageSearchVacancy('Homepage kaartcontract');

    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertViewIs('home')
        ->assertSee('Sales- en marketingvacatures zonder de ruis')
        ->assertSee('action="'.route('home').'"', false)
        ->assertSee('name="zoek"', false)
        ->assertSee('name="locatie"', false)
        ->assertSee('name="dienstverband"', false)
        ->assertSee('name="functiegebied"', false)
        ->assertSee('id="vacancy-filter-form"', false)
        ->assertSee('data-primary-vacancy-filters', false)
        ->assertSee('data-vacancy-sort', false)
        ->assertSee('form="vacancy-filter-form"', false)
        ->assertSee('data-vacancy-card-grid', false)
        ->assertSee('href="'.route('home').'"', false)
        ->assertSee('href="'.route('vacancies.index').'"', false)
        ->assertSee('href="'.route('companies.index').'"', false)
        ->assertSee('href="'.route('blog.index').'"', false)
        ->assertSee('href="'.route('advertising').'"', false)
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('href="'.route('register').'"', false)
        ->assertSee('bg-white/95', false)
        ->assertSee('max-h-9 w-auto max-w-full object-contain', false)
        ->assertSee('h-10 w-10', false)
        ->assertSee('data-public-main-navigation', false)
        ->assertSee('data-public-account-control', false)
        ->assertSee('border-blue-700 font-semibold text-blue-800', false)
        ->assertDontSee('bg-blue-50 font-semibold text-blue-800', false)
        ->assertSee('aria-label="Terug naar boven"', false)
        ->assertSee('fixed right-4 bottom-4', false)
        ->assertSee('window.matchMedia(\'(prefers-reduced-motion: reduce)\')', false)
        ->assertSee('Footer navigatie')
        ->assertSee('© '.now()->year.' Sales en Marketing Vacatures');
});

test('the homepage presents public companies and the three latest public articles', function () {
    Company::factory()->create([
        'name' => 'Zichtbare werkgever',
        'status' => CompanyStatus::Active,
    ]);
    Company::factory()->create([
        'name' => 'Verborgen werkgever',
        'status' => CompanyStatus::Draft,
    ]);

    foreach (range(1, 4) as $number) {
        BlogPost::factory()->published()->create([
            'title' => "Publiek artikel {$number}",
            'published_at' => now()->subDays($number),
        ]);
    }

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Zichtbare werkgever')
        ->assertDontSee('Verborgen werkgever')
        ->assertSee('Publiek artikel 1')
        ->assertSee('Publiek artikel 2')
        ->assertSee('Publiek artikel 3')
        ->assertDontSee('Publiek artikel 4');
});

test('the homepage renders a public company banner directly after the hero with safe fallbacks', function () {
    $public = Company::factory()->create([
        'name' => 'Banner Werkgever',
        'status' => CompanyStatus::Active,
        'is_featured' => true,
        'logo' => null,
    ]);
    Company::factory()->create([
        'name' => 'Verborgen Banner Werkgever',
        'status' => CompanyStatus::Draft,
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-company-logo-banner', false)
        ->assertSee('company-logo-marquee-window', false)
        ->assertSee('company-logo-marquee', false)
        ->assertSeeInOrder(['id="vacature-zoeker"', 'data-company-logo-banner'], false)
        ->assertSee('Bekijk Banner Werkgever')
        ->assertSee('href="'.route('bedrijven.show', $public).'"', false)
        ->assertDontSee('Verborgen Banner Werkgever')
        ->assertDontSee('Trusted by')
        ->assertDontSee('client-01.svg');
});

test('the homepage applies submitted vacancy filters and keeps its debounced search on the homepage', function () {
    homepageSearchVacancy('Accountmanager Utrecht', ['location' => 'Utrecht']);
    homepageSearchVacancy('Marketing specialist Amsterdam', ['location' => 'Amsterdam']);
    homepageSearchVacancy('Verborgen conceptvacature', ['status' => VacancyStatus::Draft]);

    $response = $this->get(route('home', ['zoek' => 'accountmanager', 'locatie' => 'Utrecht']));

    $response->assertOk()
        ->assertSee('Accountmanager Utrecht')
        ->assertDontSee('Marketing specialist Amsterdam')
        ->assertDontSee('Verborgen conceptvacature')
        ->assertSee('value="accountmanager"', false)
        ->assertSee('data-clear-vacancy-filters href="'.route('home').'"', false)
        ->assertSee('Wis filters')
        ->assertSee('action="'.route('home').'"', false)
        ->assertSee('x-on:input.debounce.350ms="submitSearch()"', false)
        ->assertSee('x-data="vacancyLiveSearch(', false)
        ->assertDontSee('requestSubmit()', false)
        ->assertDontSee('action="'.route('vacancies.index').'"', false);
});

test('the homepage keeps additional filters collapsible and opens them only for active additional filters', function () {
    homepageSearchVacancy('Accountmanager Utrecht', ['location' => 'Utrecht']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('id="aanvullende-filters"', false)
        ->assertSee('<details class="w-full min-w-0"', false)
        ->assertSee('filtersOpen: false', false)
        ->assertSee('x-data="vacancyLiveSearch(', false)
        ->assertSee('aria-controls="aanvullende-filters"', false)
        ->assertSee('x-bind:aria-expanded="filtersOpen.toString()"', false);

    $this->get(route('home', ['zoek' => 'Accountmanager']))
        ->assertOk()
        ->assertSee('filtersOpen: false', false);

    $this->get(route('home', ['zoek' => 'Accountmanager', 'meer_filters' => 1]))
        ->assertOk()
        ->assertSee('filtersOpen: true', false)
        ->assertSee('<details class="w-full min-w-0" open', false);

    $this->get(route('home', ['locatie' => 'Utrecht']))
        ->assertOk()
        ->assertSee('filtersOpen: false', false)
        ->assertDontSee('<details class="w-full min-w-0" open', false)
        ->assertSee('data-clear-vacancy-filters href="'.route('home').'"', false)
        ->assertSee('Wis filters');

    $this->get(route('home', ['sector' => 'sales']))
        ->assertOk()
        ->assertSee('filtersOpen: true', false)
        ->assertSee('<details class="w-full min-w-0" open', false)
        ->assertSee('1 actieve aanvullende filtergroepen')
        ->assertSee('data-clear-vacancy-filters href="'.route('home').'"', false)
        ->assertSee('Wis filters')
        ->assertSee('x-on:change=', false)
        ->assertSee('submitSearch()', false)
        ->assertDontSee('requestSubmit()', false);
});

test('homepage result pagination preserves submitted query parameters', function () {
    foreach (range(1, 7) as $number) {
        homepageSearchVacancy(sprintf('Homepage pagina %02d', $number), ['published_at' => now()->subMinutes($number)]);
    }

    $this->get(route('home', ['zoek' => 'Homepage pagina']))
        ->assertOk()
        ->assertSee('Homepage pagina 01')
        ->assertSee('Homepage pagina 06')
        ->assertDontSee('Homepage pagina 07')
        ->assertSee('zoek=Homepage%20pagina', false);

    $this->get(route('home', ['zoek' => 'Homepage pagina', 'page' => 2]))
        ->assertOk()
        ->assertSee('Homepage pagina 07')
        ->assertDontSee('Homepage pagina 06');
});

test('the shared public shell is rendered on public pages', function () {
    BlogPost::factory()->published()->create(['title' => 'Publiek artikel']);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertSee('Hoofdnavigatie')
        ->assertSee('Footer navigatie')
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('href="'.route('register').'"', false);
});

test('the public account menu hides the dashboard link without panel access', function () {
    $user = User::factory()->create(['name' => 'Publieke Gebruiker']);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Publieke Gebruiker')
        ->assertDontSee('href="'.route('filament.dashboard.pages.dashboard').'"', false)
        ->assertSee('hover:bg-blue-50 hover:text-blue-800', false)
        ->assertSee('action="'.route('logout').'"', false);
});

test('the public account menu shows the dashboard link with panel access', function () {
    Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $user = User::factory()->create(['name' => 'Redacteur']);
    $user->assignRole('editor');

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Redacteur')
        ->assertSee('href="'.route('filament.dashboard.pages.dashboard').'"', false)
        ->assertSee('action="'.route('logout').'"', false);
});

test('the vacancy index progressively enhances its shared live-search filter interaction', function () {
    homepageSearchVacancy('Vacaturekaart contract');

    $this->get(route('vacancies.index'))
        ->assertOk()
        ->assertSee('action="'.route('vacancies.index').'"', false)
        ->assertSee('method="GET"', false)
        ->assertSee('id="vacancy-filter-form"', false)
        ->assertSee('data-primary-vacancy-filters', false)
        ->assertSee('data-advanced-vacancy-filters', false)
        ->assertSee('data-vacancy-sort', false)
        ->assertSee('form="vacancy-filter-form"', false)
        ->assertSee('data-vacancy-card-grid', false)
        ->assertSee('x-on:input.debounce.350ms="submitSearch()"', false)
        ->assertSee('role="status" aria-live="polite"', false)
        ->assertDontSee('requestSubmit()', false)
        ->assertSee('id="aanvullende-filters"', false)
        ->assertSee('Meer filters');
});

test('homepage live-search requests return only the existing results region', function () {
    homepageSearchVacancy('Live homepage resultaat');

    $this->withHeader('X-SMV-Search-Results', '1')
        ->get(route('home', ['zoek' => 'Live homepage']))
        ->assertOk()
        ->assertViewIs('home.partials.vacancy-results')
        ->assertSee('data-vacancy-results', false)
        ->assertSee('data-vacancy-sort', false)
        ->assertSee('form="vacancy-filter-form"', false)
        ->assertSee('data-result-count="1"', false)
        ->assertSee('Live homepage resultaat')
        ->assertDontSee('Sales- en marketingvacatures zonder de ruis');
});

test('vacancy cards render compact salary text and preserve featured bookmark separation hooks', function () {
    $vacancy = homepageSearchVacancy('Compact uitgelichte vacature', [
        'is_featured' => true,
        'salary_min' => 3500,
        'salary_max' => 4500,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee($vacancy->title)
        ->assertSee('data-card-tier="featured"', false)
        ->assertSee('data-vacancy-bookmark', false)
        ->assertSee('data-compensation-summary', false)
        ->assertSee('Salaris: € 3.500 tot € 4.500 bruto per maand')
        ->assertDontSee('€ 3.500 – € 4.500', false)
        ->assertDontSee('Salarisindicatie:');
});

test('homepage and vacancy listing share compensation filter semantics while preserving their routes', function () {
    $match = homepageSearchVacancy('Salaris match', [
        'salary_min' => 3500,
        'salary_max' => 4500,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
    ]);
    homepageSearchVacancy('Salaris onbekend', [
        'salary_min' => 3500,
        'salary_max' => 4500,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => null,
    ]);
    $parameters = ['vergoeding' => 'maand', 'bedrag_van' => 4000, 'bedrag_tot' => 4000];

    $this->get(route('home', $parameters))
        ->assertOk()
        ->assertSee($match->title)
        ->assertDontSee('Salaris onbekend')
        ->assertSee('action="'.route('home').'"', false)
        ->assertSee('<details class="w-full min-w-0" open', false);

    $this->get(route('vacancies.index', $parameters))
        ->assertOk()
        ->assertSee($match->title)
        ->assertDontSee('Salaris onbekend')
        ->assertSee('action="'.route('vacancies.index').'"', false);
});
