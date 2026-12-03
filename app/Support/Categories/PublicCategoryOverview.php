<?php

namespace App\Support\Categories;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PublicCategoryOverview
{
    /** @return array{sectors: Collection<int, Category>, functionAreas: Collection<int, Category>} */
    public function categories(): array
    {
        $categories = Category::query()
            ->whereIn('type', [CategoryType::sector->value, CategoryType::function_area->value])
            ->orderBy('type')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $counts = $this->counts($categories);
        $categories->each(fn (Category $category) => $category->setAttribute('public_vacancies_count', $counts[$category->getKey()] ?? 0));

        $visible = $categories->filter(fn (Category $category): bool => $category->public_vacancies_count > 0);

        return [
            'sectors' => $visible->where('type', CategoryType::sector)->values(),
            'functionAreas' => $visible->where('type', CategoryType::function_area)->values(),
        ];
    }

    /** @param Collection<int, Category> $categories @return array<int, int> */
    private function counts(Collection $categories): array
    {
        $categoryIds = $categories->modelKeys();
        if ($categoryIds === []) {
            return [];
        }

        $eligibleVacancyIds = Vacancy::query()
            ->publiclyVisible()
            ->whereHas('company', fn (Builder $query): Builder => $query->publiclyVisible())
            ->select('vacancies.id');

        $categoryVacancies = Vacancy::query()
            ->from('vacancies')
            ->join('categoryables', function ($join): void {
                $join->on('categoryables.categoryable_id', '=', 'vacancies.id')
                    ->where('categoryables.categoryable_type', Vacancy::class);
            })
            ->whereIn('categoryables.category_id', $categoryIds)
            ->whereIn('vacancies.id', $eligibleVacancyIds)
            ->select(['categoryables.category_id', 'vacancies.id as vacancy_id'])
            ->distinct()
            ->get();

        $children = $categories->groupBy('parent_id');
        $descendantMap = [];
        foreach ($categories as $category) {
            $descendantMap[$category->getKey()] = $this->descendantIdsFromCollection($category, $children);
        }

        $counts = [];
        foreach ($categories as $category) {
            $ids = $descendantMap[$category->getKey()];
            $counts[$category->getKey()] = $categoryVacancies
                ->whereIn('category_id', $ids)
                ->pluck('vacancy_id')
                ->unique()
                ->count();
        }

        return $counts;
    }

    /** @param Collection<int, Collection<int, Category>> $children @return Collection<int, int> */
    private function descendantIdsFromCollection(Category $category, Collection $children): Collection
    {
        $ids = collect([$category->getKey()]);
        foreach ($children->get($category->getKey(), collect()) as $child) {
            $ids = $ids->merge($this->descendantIdsFromCollection($child, $children));
        }

        return $ids->unique()->values();
    }

    /** @return Collection<int, Company> */
    public function sectorCompanies(Category $sector): Collection
    {
        $ids = $this->descendantIds($sector);

        return Company::query()
            ->publiclyVisible()
            ->whereHas('sectors', fn (Builder $query): Builder => $query->whereIn('categories.id', $ids))
            ->with(['media', 'categories' => fn ($query) => $query->where('type', 'company_category')])
            ->withCount(['vacancies as public_vacancies_count' => fn (Builder $query): Builder => $query->publiclyVisible()])
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->orderBy('id')
            ->limit(6)
            ->get();
    }

    /** @return Collection<int, int> */
    public function descendantIds(Category $category): Collection
    {
        $ids = collect([$category->getKey()]);
        $frontier = $ids;
        while ($frontier->isNotEmpty()) {
            $frontier = Category::query()
                ->where('type', $category->type->value)
                ->whereIn('parent_id', $frontier)
                ->whereNotIn('id', $ids)
                ->pluck('id');
            $ids = $ids->merge($frontier)->unique()->values();
        }

        return $ids;
    }
}
