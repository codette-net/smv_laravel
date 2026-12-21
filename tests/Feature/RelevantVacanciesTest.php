<?php

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\RelevantVacancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function relevanceCompany(array $attributes = []): Company
{
    return Company::factory()->create([
        'status' => CompanyStatus::Active,
        ...$attributes,
    ]);
}

function relevanceVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company->getKey(),
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addMonth(),
        'expires_at' => now()->addMonths(2),
        ...$attributes,
    ]);
}

function attachRelevanceCategories(Vacancy $vacancy, Category ...$categories): Vacancy
{
    $vacancy->categories()->attach(array_map(
        fn (Category $category): int => $category->getKey(),
        $categories,
    ));

    return $vacancy;
}

test('vacancy relevance is deterministic by group and featured state without duplicate matches', function () {
    $sourceCompany = relevanceCompany();
    $otherCompany = relevanceCompany();
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $source = attachRelevanceCategories(relevanceVacancy($sourceCompany), $functionArea, $sector);

    $sameFeatured = relevanceVacancy($sourceCompany, [
        'is_featured' => true,
        'published_at' => now()->subDays(10),
    ]);
    $sameRecent = attachRelevanceCategories(relevanceVacancy($sourceCompany, [
        'is_featured' => false,
        'published_at' => now(),
    ]), $functionArea);
    $functionFeatured = attachRelevanceCategories(relevanceVacancy($otherCompany, [
        'is_featured' => true,
        'published_at' => now()->subDays(10),
    ]), $functionArea);
    $functionAndSector = attachRelevanceCategories(relevanceVacancy($otherCompany, [
        'is_featured' => false,
        'published_at' => now(),
    ]), $functionArea, $sector);
    $sectorFeatured = attachRelevanceCategories(relevanceVacancy($otherCompany, [
        'is_featured' => true,
        'published_at' => now()->subDays(10),
    ]), $sector);
    $sectorRecent = attachRelevanceCategories(relevanceVacancy($otherCompany, [
        'is_featured' => false,
        'published_at' => now(),
    ]), $sector);

    $source->load('categories');
    $results = app(RelevantVacancies::class)->forVacancy($source);

    expect($results->modelKeys())->toBe([
        $sameFeatured->getKey(),
        $sameRecent->getKey(),
        $functionFeatured->getKey(),
        $functionAndSector->getKey(),
        $sectorFeatured->getKey(),
        $sectorRecent->getKey(),
    ])->and($results->where('id', $functionAndSector->getKey()))->toHaveCount(1)
        ->and($results->modelKeys())->not->toContain($source->getKey());
});

test('only matching function area and sector taxonomy types are relevant', function () {
    $sourceCompany = relevanceCompany();
    $otherCompany = relevanceCompany();
    $functionArea = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]);
    $sector = Category::factory()->create(['name' => 'Techniek', 'type' => CategoryType::sector]);
    $source = attachRelevanceCategories(relevanceVacancy($sourceCompany), $functionArea, $sector);
    $employment = Category::factory()->create(['name' => 'Fulltime', 'type' => CategoryType::employment_type]);
    $legacy = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::vacancy_category]);
    $unrelatedEmployment = attachRelevanceCategories(relevanceVacancy($otherCompany), $employment);
    $unrelatedLegacy = attachRelevanceCategories(relevanceVacancy($otherCompany), $legacy);

    $source->load('categories');
    $results = app(RelevantVacancies::class)->forVacancy($source);

    expect($results)->toBeEmpty()
        ->and(array_intersect($results->modelKeys(), [
            $unrelatedEmployment->getKey(),
            $unrelatedLegacy->getKey(),
        ]))->toBeEmpty();
});

test('related results respect company and vacancy lifecycle visibility', function () {
    $sourceCompany = relevanceCompany();
    $visibleCompany = relevanceCompany();
    $hiddenCompany = relevanceCompany(['status' => CompanyStatus::Draft]);
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $source = attachRelevanceCategories(relevanceVacancy($sourceCompany), $functionArea);

    $hiddenCompanyVacancy = attachRelevanceCategories(relevanceVacancy($hiddenCompany), $functionArea);
    $draft = attachRelevanceCategories(relevanceVacancy($visibleCompany, ['status' => VacancyStatus::Draft]), $functionArea);
    $filled = attachRelevanceCategories(relevanceVacancy($visibleCompany, ['is_filled' => true]), $functionArea);
    $expired = attachRelevanceCategories(relevanceVacancy($visibleCompany, ['expires_at' => now()->subDay()]), $functionArea);
    $closed = attachRelevanceCategories(relevanceVacancy($visibleCompany, ['deadline_at' => now()->subDay()]), $functionArea);
    $future = attachRelevanceCategories(relevanceVacancy($visibleCompany, ['published_at' => now()->addDay()]), $functionArea);
    $deleted = attachRelevanceCategories(relevanceVacancy($visibleCompany), $functionArea);
    $deleted->delete();

    $source->load('categories');
    $results = app(RelevantVacancies::class)->forVacancy($source);

    expect($results)->toBeEmpty()
        ->and(array_intersect($results->modelKeys(), [
            $hiddenCompanyVacancy->getKey(),
            $draft->getKey(),
            $filled->getKey(),
            $expired->getKey(),
            $closed->getKey(),
            $future->getKey(),
            $deleted->getKey(),
        ]))->toBeEmpty();
});

test('company vacancies are featured first and limited with stable publication ordering', function () {
    $company = relevanceCompany();
    $publishedAt = now()->subDay();
    $standard = collect(range(1, 7))->map(fn (): Vacancy => relevanceVacancy($company, [
        'is_featured' => false,
        'published_at' => $publishedAt,
    ]));
    $featured = relevanceVacancy($company, [
        'is_featured' => true,
        'published_at' => now()->subYear(),
    ]);

    $results = app(RelevantVacancies::class)->forCompany($company);

    expect($results)->toHaveCount(6)
        ->and($results->first()->is($featured))->toBeTrue()
        ->and($results->skip(1)->values()->modelKeys())->toBe($standard->sortByDesc('id')->take(5)->pluck('id')->values()->all());
});

test('relevance queries stay bounded and preserve eager and saved state', function () {
    $sourceCompany = relevanceCompany();
    $otherCompany = relevanceCompany();
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $source = attachRelevanceCategories(relevanceVacancy($sourceCompany), $functionArea);
    $matches = collect(range(1, 20))->map(
        fn (): Vacancy => attachRelevanceCategories(relevanceVacancy($otherCompany, [
            'is_featured' => false,
        ]), $functionArea),
    );
    $user = User::factory()->create();
    $savedMatch = $matches->last();
    $user->savedVacancies()->attach($savedMatch);
    $source->load('categories');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $results = app(RelevantVacancies::class)->forVacancy($source, $user);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($results)->toHaveCount(6)
        ->and($results->modelKeys())->toBe($matches->sortByDesc('id')->take(6)->pluck('id')->values()->all())
        ->and($queryCount)->toBeLessThanOrEqual(5)
        ->and($results->every(fn (Vacancy $vacancy): bool => $vacancy->relationLoaded('media')))->toBeTrue()
        ->and($results->every(fn (Vacancy $vacancy): bool => $vacancy->relationLoaded('company')))->toBeTrue()
        ->and($results->every(fn (Vacancy $vacancy): bool => $vacancy->company->relationLoaded('media')))->toBeTrue()
        ->and($results->every(fn (Vacancy $vacancy): bool => $vacancy->relationLoaded('categories')))->toBeTrue()
        ->and((bool) $results->firstWhere('id', $savedMatch->getKey())?->is_saved)->toBeTrue();
});
