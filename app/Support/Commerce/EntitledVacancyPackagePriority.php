<?php

namespace App\Support\Commerce;

use App\Contracts\VacancyPackagePriorityProvider;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Builder;

class EntitledVacancyPackagePriority implements VacancyPackagePriorityProvider
{
    public function __construct(private readonly VacancyFeaturedBenefit $benefits) {}

    private function priorityQuery(string $vacancyTable = 'vacancies'): Builder
    {
        return $this->benefits->eligibleCredits($vacancyTable)
            ->select('commercial_priority_snapshot')
            ->orderByDesc('placement_credits.id')
            ->limit(1);
    }

    public function queryExpression(string $vacancyTable): string
    {
        return 'COALESCE(('.$this->priorityQuery($vacancyTable)->toSql().'), 0)';
    }

    public function queryBindings(): array
    {
        return $this->priorityQuery()->getBindings();
    }

    public function priorityFor(Vacancy $vacancy): int
    {
        return (int) Vacancy::query()->whereKey($vacancy->getKey())
            ->selectSub($this->priorityQuery(), 'package_priority')
            ->value('package_priority');
    }
}
