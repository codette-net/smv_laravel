<?php

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function categoryOverviewCompany(array $attributes = []): Company
{
    return Company::factory()->create(['status' => CompanyStatus::Active, ...$attributes]);
}

function categoryOverviewVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company,
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

test('category overview separates typed sections and counts public descendants once', function () {
    config(['app.env' => 'production']);
    $company = categoryOverviewCompany();
    $parent = Category::factory()->create(['name' => 'Technologie', 'type' => CategoryType::sector]);
    $child = Category::factory()->create(['name' => 'SaaS', 'type' => CategoryType::sector, 'parent_id' => $parent]);
    $function = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]);
    $vacancy = categoryOverviewVacancy($company);
    $vacancy->categories()->attach([$parent->id, $child->id, $function->id]);

    $this->get(route('vacancies.categories.index'))
        ->assertOk()
        ->assertSee('Vacatures per categorie')
        ->assertSee('Sectoren')
        ->assertSee('Functiegebieden')
        ->assertSee('Technologie')
        ->assertSee('SaaS')
        ->assertSee('Sales')
        ->assertSee('1 vacature');
});

test('empty category overview is noindex and category introductions are escaped on archives', function () {
    config(['app.env' => 'production']);
    $empty = Category::factory()->create(['name' => 'Lege sector', 'type' => CategoryType::sector]);

    $this->get(route('vacancies.categories.index'))
        ->assertOk()
        ->assertSee('noindex, follow')
        ->assertSee('Categorieën worden binnenkort gevuld');

    $empty->update(['description' => '<script>alert(1)</script>Introductie', 'seo_description' => 'SEO tekst']);
    $this->get(route('vacancies.sectors.show', ['category' => $empty->slug]))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;Introductie', false)
        ->assertSee('SEO tekst');
});

test('sector archives show explicitly assigned public companies only', function () {
    config(['app.env' => 'production']);
    $sector = Category::factory()->create(['type' => CategoryType::sector, 'name' => 'Gezondheid']);
    $public = categoryOverviewCompany(['name' => 'Publiek bedrijf']);
    $hidden = categoryOverviewCompany(['name' => 'Verborgen bedrijf', 'status' => CompanyStatus::Draft]);
    $public->sectors()->attach($sector);
    $hidden->sectors()->attach($sector);
    categoryOverviewVacancy($public)->categories()->attach($sector);

    $this->get(route('vacancies.sectors.show', ['category' => $sector->slug]))
        ->assertOk()
        ->assertSee('Bedrijven in deze sector')
        ->assertSee('Publiek bedrijf')
        ->assertDontSee('Verborgen bedrijf');
});
