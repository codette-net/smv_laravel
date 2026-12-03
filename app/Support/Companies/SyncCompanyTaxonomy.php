<?php

namespace App\Support\Companies;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Company;
use Illuminate\Support\Arr;

class SyncCompanyTaxonomy
{
    /** @param array<int, int|string>|int|string|null $categoryIds */
    public function __invoke(Company $company, CategoryType $type, array|int|string|null $categoryIds): void
    {
        $selectedIds = Category::query()
            ->where('type', $type->value)
            ->whereKey(Arr::wrap($categoryIds))
            ->pluck('id')
            ->all();
        $currentIds = $company->categories()
            ->where('type', $type->value)
            ->pluck('categories.id')
            ->all();

        $company->categories()->detach(array_diff($currentIds, $selectedIds));
        $company->categories()->syncWithoutDetaching($selectedIds);
    }
}
