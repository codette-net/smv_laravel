<?php

namespace App\Support\Vacancies;

use App\Enums\CategoryType;
use App\Enums\CompensationPeriod;
use App\Models\Category;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class VacancySearch
{
    /** @return array<string, string> */
    public function filters(Request $request, VacancyFilterOptions $filterOptions): array
    {
        return collect($filterOptions->emptyFilters())
            ->map(function (string $default, string $filter) use ($request): string {
                $value = $request->query($filter, $default);

                $value = is_scalar($value) || $value === null
                    ? trim((string) $value)
                    : '__ongeldige_invoer__';

                if (in_array($filter, ['bedrag_van', 'bedrag_tot'], true) && $value !== '') {
                    $amount = FilterAmount::parse($value);

                    return $amount === null ? $value : (string) $amount;
                }

                return $value;
            })
            ->all();
    }

    public function sort(Request $request): string
    {
        $sort = $request->query('sort');

        return is_string($sort) && array_key_exists($sort, VacancyFilterOptions::SORTS)
            ? $sort
            : 'aanbevolen';
    }

    /** @param array<string, string> $filters */
    public function validationErrors(array $filters): array
    {
        $errors = [];
        $hasAmount = $filters['bedrag_van'] !== '' || $filters['bedrag_tot'] !== '';

        if (! $hasAmount) {
            return $errors;
        }

        if (! in_array($filters['vergoeding'], ['maand', 'uurloon', 'uurtarief', 'uur'], true)) {
            $errors['vergoeding'] = 'Kies of je op maandsalaris, bruto uurloon of ZZP-uurtarief wilt filteren.';
        }

        foreach (['bedrag_van' => 'Het minimumbedrag', 'bedrag_tot' => 'Het maximumbedrag'] as $field => $label) {
            if ($filters[$field] !== '' && FilterAmount::parse($filters[$field]) === null) {
                $errors[$field] = $label.' moet een positief heel bedrag zijn.';
            }
        }

        if ($errors === []
            && $filters['bedrag_van'] !== ''
            && $filters['bedrag_tot'] !== ''
            && (int) $filters['bedrag_van'] > (int) $filters['bedrag_tot']) {
            $errors['bedrag_tot'] = 'Het maximumbedrag moet gelijk zijn aan of hoger zijn dan het minimumbedrag.';
        }

        return $errors;
    }

    /** @param array<string, string> $filters */
    public function secondaryFilterCount(array $filters): int
    {
        $count = collect($filters)
            ->only(['categorie', 'bedrijf', 'dienstverband', 'werklocatie', 'sector', 'functiegebied', 'ervaring', 'opleiding'])
            ->filter(fn (string $value): bool => $value !== '')
            ->count();

        return $count + (($filters['vergoeding'] !== '' || $filters['bedrag_van'] !== '' || $filters['bedrag_tot'] !== '') ? 1 : 0);
    }

    /** @param array<string, string> $filters */
    public function activeFilters(array $filters, string $sort, string $route = 'vacancies.index'): array
    {
        $labels = [
            'zoek' => 'Zoeken',
            'locatie' => 'Locatie',
            'categorie' => 'Categorie',
            'bedrijf' => 'Bedrijf',
            'dienstverband' => 'Dienstverband',
            'werklocatie' => 'Werklocatie',
            'sector' => 'Sector',
            'functiegebied' => 'Functiegebied',
            'ervaring' => 'Ervaring',
            'opleiding' => 'Opleidingsniveau',
        ];

        $compensationKeys = ['vergoeding', 'bedrag_van', 'bedrag_tot'];
        $parameters = array_filter($filters, fn (string $value): bool => $value !== '');

        if ($sort !== 'aanbevolen') {
            $parameters['sort'] = $sort;
        }

        return collect($filters)
            ->except($compensationKeys)
            ->filter(fn (string $value): bool => $value !== '')
            ->map(fn (string $value, string $key): array => [
                'label' => $labels[$key].': '.$this->activeFilterValue($key, $value),
                'url' => route($route, array_diff_key($parameters, [$key => true])),
            ])
            ->values()
            ->when(
                collect($filters)->only($compensationKeys)->contains(fn (string $value): bool => $value !== ''),
                fn (Collection $active): Collection => $active->push([
                    'label' => $this->compensationFilterLabel($filters),
                    'url' => route($route, array_diff_key($parameters, array_fill_keys($compensationKeys, true))),
                ]),
            )
            ->all();
    }

    private function activeFilterValue(string $key, string $value): string
    {
        $type = VacancyFilterOptions::taxonomyFilterTypes()[$key] ?? null;

        if ($type !== null) {
            return Category::query()
                ->where('type', $type->value)
                ->where('slug', $value)
                ->value('name') ?? $value;
        }

        if ($key === 'categorie') {
            return Category::query()
                ->whereIn('type', [CategoryType::function_area->value, CategoryType::vacancy_category->value])
                ->where('slug', $value)
                ->value('name') ?? $value;
        }

        return $value;
    }

    /** @param array<string, string> $filters */
    private function compensationFilterLabel(array $filters): string
    {
        if (in_array('__ongeldige_invoer__', [$filters['vergoeding'], $filters['bedrag_van'], $filters['bedrag_tot']], true)) {
            return 'Vergoeding: ongeldige invoer';
        }

        $range = match (true) {
            $filters['bedrag_van'] !== '' && $filters['bedrag_tot'] !== '' => '€ '.$filters['bedrag_van'].' – € '.$filters['bedrag_tot'],
            $filters['bedrag_van'] !== '' => 'vanaf € '.$filters['bedrag_van'],
            $filters['bedrag_tot'] !== '' => 'tot € '.$filters['bedrag_tot'],
            default => 'alle bedragen',
        };

        $mode = match ($filters['vergoeding']) {
            'uur', 'uurtarief' => ' per uur (ZZP)',
            'uurloon' => ' bruto per uur',
            'maand' => ' per maand',
            default => ' (kies een geldig type)',
        };

        return 'Vergoeding: '.$range.$mode;
    }

    /** @param array<string, string> $filters */
    public function query(array $filters, string $sort): Builder
    {
        $vacancies = Vacancy::query()
            ->publiclyVisible()
            ->whereHas('company', fn (Builder $query): Builder => $query->publiclyVisible())
            ->withSavedStateFor(auth()->user())
            ->withFeaturedBenefit()
            ->with(['media', 'company.media', 'categories'])
            ->when($filters['zoek'] !== '', function (Builder $query) use ($filters): Builder {
                $search = '%'.$filters['zoek'].'%';

                return $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', $search)
                        ->orWhere('description', 'like', $search)
                        ->orWhereHas('company', fn (Builder $query): Builder => $query->where('name', 'like', $search));
                });
            })
            ->when($filters['locatie'] !== '', fn (Builder $query): Builder => $query
                ->whereRaw('TRIM(location) = ?', [$filters['locatie']]))
            ->when($filters['dienstverband'] !== '', fn (Builder $query): Builder => $this->whereHasCategory($query, CategoryType::employment_type, $filters['dienstverband']))
            ->when($filters['werklocatie'] !== '', fn (Builder $query): Builder => $this->whereHasCategory($query, CategoryType::workplace, $filters['werklocatie']))
            ->when($filters['sector'] !== '', fn (Builder $query): Builder => $this->whereHasCategory($query, CategoryType::sector, $filters['sector'], true))
            ->when($filters['functiegebied'] !== '', fn (Builder $query): Builder => $this->whereHasCategory($query, CategoryType::function_area, $filters['functiegebied'], true))
            // `categorie` remains a backward-compatible alias from SMV-022.
            ->when($filters['functiegebied'] === '' && $filters['categorie'] !== '', fn (Builder $query): Builder => $query
                ->whereHas('categories', fn (Builder $categoryQuery): Builder => $categoryQuery
                    ->whereIn('type', [CategoryType::function_area->value, CategoryType::vacancy_category->value])
                    ->where('slug', $filters['categorie'])))
            ->when($filters['ervaring'] !== '', fn (Builder $query): Builder => $this->whereHasCategory($query, CategoryType::experience, $filters['ervaring']))
            ->when($filters['opleiding'] !== '', fn (Builder $query): Builder => $this->whereHasCategory($query, CategoryType::qualification, $filters['opleiding']))
            ->when($filters['bedrijf'] !== '', fn (Builder $query): Builder => $query
                ->whereHas('company', fn (Builder $query): Builder => $query
                    ->where('slug', $filters['bedrijf'])));

        if ($this->validationErrors($filters) === [] && ($filters['bedrag_van'] !== '' || $filters['bedrag_tot'] !== '')) {
            $this->applyCompensationFilter($vacancies, $filters);
        }

        // Public/Company eligibility and filters are already applied above.
        $vacancies->selectRaw('CASE WHEN promotional_banner_enabled = 1
            AND (promotional_banner_starts_at IS NULL OR promotional_banner_starts_at <= ?)
            AND (promotional_banner_ends_at IS NULL OR promotional_banner_ends_at >= ?)
            THEN 1 ELSE 0 END AS is_active_promotional_banner', [now(), now()]);

        $this->applySort($vacancies, $sort);

        return $vacancies;
    }

    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'deadline' => $query
                ->orderByRaw('deadline_at IS NULL')
                ->orderBy('deadline_at')
                ->orderByDesc('published_at')
                ->orderByDesc('id'),
            'az' => $query->orderBy('title')->orderByDesc('id'),
            'nieuwste' => $query
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            default => $query
                ->withCommercialPriority()
                ->orderByDesc('is_active_promotional_banner')
                ->orderByDesc('effective_priority')
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        };
    }

    /** @param array<string, string> $filters */
    private function applyCompensationFilter(Builder $query, array $filters): void
    {
        $isRate = in_array($filters['vergoeding'], ['uur', 'uurtarief'], true);
        $minimumColumn = $isRate ? 'rate_min' : 'salary_min';
        $maximumColumn = $isRate ? 'rate_max' : 'salary_max';

        match ($filters['vergoeding']) {
            'maand' => $query->withComparableMonthlySalary(),
            'uurloon' => $query->withComparableHourlyWage(),
            default => $query->withComparableHourlyRate(),
        };

        // Compare in the stored period to avoid rounding annual salaries at the boundaries.
        $monthly = $filters['vergoeding'] === 'maand';
        $bound = $monthly ? '? * (CASE WHEN salary_period = ? THEN 12 ELSE 1 END)' : '?';
        $period = $monthly ? [CompensationPeriod::Year->value] : [];

        if ($filters['bedrag_van'] !== '') {
            $query->whereRaw("COALESCE({$maximumColumn}, {$minimumColumn}) >= {$bound}", [(int) $filters['bedrag_van'], ...$period]);
        }

        if ($filters['bedrag_tot'] !== '') {
            $query->whereRaw("COALESCE({$minimumColumn}, {$maximumColumn}) <= {$bound}", [(int) $filters['bedrag_tot'], ...$period]);
        }
    }

    private function whereHasCategory(Builder $query, CategoryType $type, string $slug, bool $includeDescendants = false): Builder
    {
        $categoryIds = $this->categoryIds($type, $slug, $includeDescendants);

        if ($categoryIds->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('categories', fn (Builder $categoryQuery): Builder => $categoryQuery
            ->where('type', $type->value)
            ->whereIn('categories.id', $categoryIds));
    }

    /** @return Collection<int, int> */
    private function categoryIds(CategoryType $type, string $slug, bool $includeDescendants): Collection
    {
        $category = Category::query()
            ->where('type', $type->value)
            ->where('slug', $slug)
            ->first(['id']);

        if ($category === null) {
            return collect();
        }

        $ids = collect([$category->id]);

        if (! $includeDescendants) {
            return $ids;
        }

        $frontier = $ids;
        while ($frontier->isNotEmpty()) {
            $frontier = Category::query()
                ->where('type', $type->value)
                ->whereIn('parent_id', $frontier)
                ->whereNotIn('id', $ids)
                ->pluck('id');
            $ids = $ids->merge($frontier);
        }

        return $ids->unique()->values();
    }
}
