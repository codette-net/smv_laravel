<?php

namespace App\Filament\Resources\Vacancies\Pages\Concerns;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Vacancy;

trait SynchronizesVacancyTaxonomies
{
    /** @var array<string, CategoryType> */
    private const TAXONOMY_FIELDS = [
        'employment_type_categories' => CategoryType::employment_type,
        'workplace_categories' => CategoryType::workplace,
        'sector_categories' => CategoryType::sector,
        'function_area_categories' => CategoryType::function_area,
        'experience_categories' => CategoryType::experience,
        'qualification_categories' => CategoryType::qualification,
    ];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (self::TAXONOMY_FIELDS as $field => $type) {
            $data[$field] = $this->record->categories()
                ->where('type', $type->value)
                ->pluck('categories.id')
                ->all();
        }

        return $data;
    }

    protected function syncTaxonomies(Vacancy $vacancy): void
    {
        foreach (self::TAXONOMY_FIELDS as $field => $type) {
            $selectedIds = Category::query()
                ->where('type', $type->value)
                ->whereKey($this->data[$field] ?? [])
                ->pluck('id')
                ->all();
            $currentIds = $vacancy->categories()
                ->where('type', $type->value)
                ->pluck('categories.id')
                ->all();

            $vacancy->categories()->detach(array_diff($currentIds, $selectedIds));
            $vacancy->categories()->syncWithoutDetaching($selectedIds);
        }
    }
}
