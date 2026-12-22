<?php

namespace App\Support\Seo;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Vacancy;

class EmploymentType
{
    public static function forCategory(Category $category): ?string
    {
        if ($category->type !== CategoryType::employment_type) {
            return null;
        }

        return match ($category->slug) {
            'fulltime', 'full-time' => 'FULL_TIME',
            'parttime', 'part-time' => 'PART_TIME',
            'freelance', 'zzp', 'contractor' => 'CONTRACTOR',
            'tijdelijk', 'temporary' => 'TEMPORARY',
            'stage', 'intern', 'internship' => 'INTERN',
            'vrijwilliger', 'vrijwilligerswerk', 'volunteer' => 'VOLUNTEER',
            'per-diem' => 'PER_DIEM',
            'overig', 'other' => 'OTHER',
            default => null,
        };
    }

    /** @return list<string> */
    public static function forVacancy(Vacancy $vacancy): array
    {
        return $vacancy->categories
            ->map(self::forCategory(...))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
