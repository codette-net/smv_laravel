<?php

namespace App\Support\Commerce;

use App\Models\PlacementCredit;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Builder;

class VacancyFeaturedBenefit
{
    /** The same credit eligibility supplies both package score and featured exposure. */
    public function eligibleCredits(string $vacancyTable = 'vacancies'): Builder
    {
        return PlacementCredit::query()
            ->active()
            ->whereColumn('placement_credits.vacancy_id', "{$vacancyTable}.id")
            ->whereColumn('placement_credits.company_id', "{$vacancyTable}.company_id")
            ->whereHas('vacancy', fn (Builder $query): Builder => $query
                ->publiclyVisible()
                ->whereHas('company', fn (Builder $query): Builder => $query->publiclyVisible()));
    }

    public function addSelects(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->getModel()->getTable().'.*');
        }

        return $query->selectSub(
            $this->eligibleCredits($query->getModel()->getTable())
                ->where('benefits_snapshot->includes_featured', true)
                ->selectRaw('1')
                ->limit(1),
            'has_entitled_featured',
        );
    }

    public function isFeatured(Vacancy $vacancy): bool
    {
        // Historical/editorial styling is independent of paid benefits and never adds score.
        if ($vacancy->is_featured) {
            return true;
        }

        if (array_key_exists('has_entitled_featured', $vacancy->getAttributes())) {
            return (bool) $vacancy->getAttribute('has_entitled_featured');
        }

        return Vacancy::query()->whereKey($vacancy->getKey())
            ->whereExists($this->eligibleCredits()->where('benefits_snapshot->includes_featured', true)->selectRaw('1'))
            ->exists();
    }
}
