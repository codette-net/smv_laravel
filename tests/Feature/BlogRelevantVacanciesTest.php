<?php

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\VacancyStatus;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Blog\SyncBlogPostTaxonomy;
use App\Support\Vacancies\RelevantVacancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function blogRelevanceVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company->getKey(),
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'is_featured' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addMonth(),
        'expires_at' => now()->addMonths(2),
        ...$attributes,
    ]);
}

test('blog relevance ranks manual links before function areas and sectors without duplicates', function () {
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $post = BlogPost::factory()->published()->create();
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $post->categories()->attach([$functionArea->id, $sector->id]);

    $manualRecent = blogRelevanceVacancy($company, ['published_at' => now()]);
    $manualFeaturedOld = blogRelevanceVacancy($company, ['is_featured' => true, 'published_at' => now()->subYear()]);
    $functionFeatured = blogRelevanceVacancy($company, ['is_featured' => true, 'published_at' => now()->subYear()]);
    $functionAndSector = blogRelevanceVacancy($company, ['published_at' => now()]);
    $sectorFeatured = blogRelevanceVacancy($company, ['is_featured' => true, 'published_at' => now()->subYear()]);
    $sectorRecent = blogRelevanceVacancy($company, ['published_at' => now()]);

    $post->vacancies()->attach([$manualRecent->id, $manualFeaturedOld->id]);
    $functionFeatured->categories()->attach($functionArea);
    $functionAndSector->categories()->attach([$functionArea->id, $sector->id]);
    $sectorFeatured->categories()->attach($sector);
    $sectorRecent->categories()->attach($sector);
    $post->load(['functionAreas', 'sectors']);

    $results = app(RelevantVacancies::class)->forBlogPost($post);

    expect($results->modelKeys())->toBe([
        $manualRecent->id,
        $manualFeaturedOld->id,
        $functionFeatured->id,
        $functionAndSector->id,
        $sectorFeatured->id,
        $sectorRecent->id,
    ])->and($results->where('id', $functionAndSector->id))->toHaveCount(1);
});

test('blog relevance matches only exact function area and sector taxonomy types', function () {
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $post = BlogPost::factory()->published()->create();
    $functionArea = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]);
    $sameNameWrongType = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::vacancy_category]);
    $otherFunctionArea = Category::factory()->create(['name' => 'Marketing', 'type' => CategoryType::function_area]);
    $post->categories()->attach($functionArea);
    $wrongType = blogRelevanceVacancy($company);
    $wrongType->categories()->attach($sameNameWrongType);
    $unrelated = blogRelevanceVacancy($company);
    $unrelated->categories()->attach($otherFunctionArea);
    $post->load(['functionAreas', 'sectors']);

    expect(app(RelevantVacancies::class)->forBlogPost($post))->toBeEmpty();
});

test('blog relevance treats parent and child taxonomy selections as explicit exact matches', function () {
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $post = BlogPost::factory()->published()->create();
    $parent = Category::factory()->create(['type' => CategoryType::function_area]);
    $child = Category::factory()->create([
        'type' => CategoryType::function_area,
        'parent_id' => $parent->id,
    ]);
    $post->categories()->attach($parent);
    $parentMatch = blogRelevanceVacancy($company);
    $parentMatch->categories()->attach($parent);
    $childOnly = blogRelevanceVacancy($company);
    $childOnly->categories()->attach($child);
    $post->load(['functionAreas', 'sectors']);

    expect(app(RelevantVacancies::class)->forBlogPost($post)->modelKeys())
        ->toBe([$parentMatch->id])
        ->not->toContain($childOnly->id);
});

test('blog relevance excludes every non-public vacancy and company lifecycle state', function () {
    $visibleCompany = Company::factory()->create(['status' => CompanyStatus::Active]);
    $hiddenCompany = Company::factory()->create(['status' => CompanyStatus::Draft]);
    $post = BlogPost::factory()->published()->create();
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $post->categories()->attach($functionArea);
    $candidates = collect([
        blogRelevanceVacancy($hiddenCompany),
        blogRelevanceVacancy($visibleCompany, ['status' => VacancyStatus::Draft]),
        blogRelevanceVacancy($visibleCompany, ['is_filled' => true]),
        blogRelevanceVacancy($visibleCompany, ['published_at' => now()->addDay()]),
        blogRelevanceVacancy($visibleCompany, ['deadline_at' => now()->subDay()]),
        blogRelevanceVacancy($visibleCompany, ['expires_at' => now()->subDay()]),
    ]);
    $deleted = blogRelevanceVacancy($visibleCompany);
    $candidates->push($deleted);
    $candidates->each(fn (Vacancy $vacancy) => $vacancy->categories()->attach($functionArea));
    $deleted->delete();
    $post->load(['functionAreas', 'sectors']);

    expect(app(RelevantVacancies::class)->forBlogPost($post))->toBeEmpty();
});

test('blog relevance is bounded deterministic eager loaded and preserves saved state', function () {
    $company = Company::factory()->create(['status' => CompanyStatus::Active]);
    $post = BlogPost::factory()->published()->create();
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $post->categories()->attach($sector);
    $matches = collect(range(1, 10))->map(function () use ($company, $sector): Vacancy {
        $vacancy = blogRelevanceVacancy($company, ['published_at' => now()->subDay()]);
        $vacancy->categories()->attach($sector);

        return $vacancy;
    });
    $user = User::factory()->create();
    $user->savedVacancies()->attach($matches->last());
    $post->load(['functionAreas', 'sectors']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $results = app(RelevantVacancies::class)->forBlogPost($post, $user);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($results)->toHaveCount(6)
        ->and($results->modelKeys())->toBe($matches->sortByDesc('id')->take(6)->pluck('id')->values()->all())
        ->and($queryCount)->toBeLessThanOrEqual(5)
        ->and($results->every(fn (Vacancy $vacancy): bool => $vacancy->relationLoaded('media')))->toBeTrue()
        ->and($results->every(fn (Vacancy $vacancy): bool => $vacancy->relationLoaded('company') && $vacancy->relationLoaded('categories')))->toBeTrue()
        ->and((bool) $results->firstWhere('id', $matches->last()->id)?->is_saved)->toBeTrue();
});

test('type scoped blog taxonomy synchronization preserves unrelated types and rejects wrong ids', function () {
    $post = BlogPost::factory()->create();
    $blogCategory = Category::factory()->create(['type' => CategoryType::blog_category]);
    $oldFunction = Category::factory()->create(['type' => CategoryType::function_area]);
    $newFunction = Category::factory()->create(['type' => CategoryType::function_area]);
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $post->categories()->attach([$blogCategory->id, $oldFunction->id, $sector->id]);

    app(SyncBlogPostTaxonomy::class)($post, CategoryType::function_area, [$newFunction->id, $sector->id]);

    expect($post->fresh()->categories()->pluck('categories.id')->sort()->values()->all())
        ->toBe(collect([$blogCategory->id, $newFunction->id, $sector->id])->sort()->values()->all());
});
