<?php

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function clickableLabelCompany(array $attributes = []): Company
{
    return Company::factory()->create(['status' => CompanyStatus::Active, ...$attributes]);
}

function clickableLabelVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company,
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

test('public Company detail exposes explicit sectors as canonical links and excludes Company categories', function () {
    $company = clickableLabelCompany();
    $sector = Category::factory()->create(['name' => 'IT & Software', 'type' => CategoryType::sector]);
    $second = Category::factory()->create(['name' => 'Financiële dienstverlening', 'type' => CategoryType::sector]);
    $companyCategory = Category::factory()->create(['name' => 'SaaS', 'type' => CategoryType::company_category]);
    $company->sectors()->attach([$sector->id, $second->id]);
    $company->categories()->attach($companyCategory);
    clickableLabelVacancy($company);

    $response = $this->get(route('bedrijven.show', $company))->assertOk();
    $response->assertSee('Sectoren')
        ->assertSee('aria-label="Bekijk vacatures in sector IT &amp; Software"', false)
        ->assertSee(route('vacancies.sectors.show', ['category' => $sector->slug]), false)
        ->assertDontSee(route('vacancies.sectors.show', ['category' => $companyCategory->slug]), false);
});

test('public vacancy card and detail retain typed sector and function links', function () {
    $company = clickableLabelCompany();
    $sector = Category::factory()->create(['name' => 'Sales & Marketing', 'type' => CategoryType::sector]);
    $function = Category::factory()->create(['name' => 'Business Development', 'type' => CategoryType::function_area]);
    $vacancy = clickableLabelVacancy($company);
    $vacancy->categories()->attach([$sector->id, $function->id]);

    $this->get(route('vacancies.index'))
        ->assertOk()
        ->assertSee(route('vacancies.sectors.show', ['category' => $sector->slug]), false)
        ->assertSee(route('vacancies.function-areas.show', ['category' => $function->slug]), false);
    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee(route('vacancies.sectors.show', ['category' => $sector->slug]), false)
        ->assertSee(route('vacancies.function-areas.show', ['category' => $function->slug]), false);
});

test('CategoryType labels are unique and legacy values remain selectable', function () {
    $labels = collect(CategoryType::cases())->mapWithKeys(fn (CategoryType $type): array => [$type->value => $type->getLabel()]);

    expect($labels->keys()->all())->toHaveCount(count(CategoryType::cases()))
        ->and($labels->values()->unique()->count())->toBe($labels->count())
        ->and($labels->get(CategoryType::sector->value))->toBe('Sector')
        ->and($labels->get(CategoryType::function_area->value))->toBe('Functiegebied')
        ->and($labels->get(CategoryType::job_type->value))->toBe('Legacy dienstverband');
});
