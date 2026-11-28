<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Vacancy;
use App\Support\Seo\StructuredData;
use App\Support\Vacancies\VacancyDescription;
use App\Support\Vacancies\VacancyFilterOptions;
use App\Support\Vacancies\VacancySearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class VacancyController extends Controller
{
    public function index(Request $request, VacancyFilterOptions $filterOptions, VacancySearch $vacancySearch): View
    {
        $filters = $vacancySearch->filters($request, $filterOptions);
        $sort = $vacancySearch->sort($request);
        $sortOptions = VacancyFilterOptions::SORTS;
        $vacancies = $vacancySearch->query(
            $filters,
            $sort,
            ! $vacancySearch->hasExplicitSort($request),
        );
        $secondaryFilterCount = $vacancySearch->secondaryFilterCount($filters);

        $hasFilters = collect($filters)->contains(fn (string $value): bool => filled($value)) || $sort !== 'nieuwste';
        $page = max(1, $request->integer('page', 1));
        $vacancies = $vacancies->paginate(12)->withQueryString();
        $activeFilters = $this->activeFilters($filters, $sort);

        if ($request->header('X-SMV-Search-Results') === '1') {
            return view('vacancies.partials.search-results', compact('vacancies', 'activeFilters', 'sort', 'sortOptions'));
        }

        return view('vacancies.index', [
            'vacancies' => $vacancies,
            'filters' => $filters,
            'sort' => $sort,
            'sortOptions' => $sortOptions,
            'locations' => $filterOptions->locations(),
            'taxonomyOptions' => $filterOptions->taxonomyOptions(),
            'companies' => $filterOptions->companies(),
            'activeFilters' => $activeFilters,
            'hasFilters' => $hasFilters,
            'hasAdditionalFilters' => $secondaryFilterCount > 0 || $sort !== 'nieuwste' || $request->boolean('meer_filters'),
            'secondaryFilterCount' => $secondaryFilterCount,
            'filterErrors' => $vacancySearch->validationErrors($filters),
            'seoCanonical' => $hasFilters || $page === 1
                ? route('vacancies.index')
                : route('vacancies.index', ['page' => $page]),
            'seoRobots' => $hasFilters ? 'noindex, follow' : 'index, follow',
        ]);
    }

    public function show(Request $request, Vacancy $vacancy): Response
    {
        abort_unless(Vacancy::query()->publiclyVisible()->whereKey($vacancy->getKey())->exists(), 404);
        abort_unless($vacancy->company()->publiclyVisible()->exists(), 404);

        $vacancy->load([
            'company' => fn ($query) => $query->withCount([
                'vacancies as public_vacancies_count' => fn ($query) => $query->publiclyVisible(),
            ]),
            'company.media',
            'categories.parent',
            'tags',
        ]);
        $vacancy->setAttribute(
            'is_saved',
            auth()->user()?->savedVacancies()->whereKey($vacancy)->exists() ?? false,
        );

        $relatedVacancies = Vacancy::query()
            ->publiclyVisible()
            ->where('company_id', $vacancy->company_id)
            ->whereKeyNot($vacancy->getKey())
            ->withSavedStateFor(auth()->user())
            ->with(['company.media', 'categories'])
            ->latest('published_at')
            ->limit(3)
            ->get();

        $response = response()->view('vacancies.show', [
            'vacancy' => $vacancy,
            'taxonomy' => $this->vacancyTaxonomy($vacancy),
            'logoUrl' => $vacancy->company->publicLogoUrl(),
            'relatedVacancies' => $relatedVacancies,
            'structuredData' => StructuredData::jobPosting($vacancy),
            'descriptionHtml' => app(VacancyDescription::class)->sanitize($vacancy->description),
        ]);

        if ($request->isMethod('GET')) {
            try {
                $vacancy->detailViews()->create();
            } catch (Throwable $exception) {
                Log::warning('Vacancy detail view recording failed.', [
                    'vacancy_id' => $vacancy->getKey(),
                    'exception' => $exception::class,
                ]);
            }
        }

        return $response;
    }

    /** @param array<string, string> $filters */
    private function activeFilters(array $filters, string $sort): array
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

        if ($sort !== 'nieuwste') {
            $parameters['sort'] = $sort;
        }

        return collect($filters)
            ->except($compensationKeys)
            ->filter(fn (string $value): bool => $value !== '')
            ->map(fn (string $value, string $key): array => [
                'label' => $labels[$key].': '.$this->activeFilterValue($key, $value),
                'url' => route('vacancies.index', array_diff_key($parameters, [$key => true])),
            ])
            ->values()
            ->when(
                collect($filters)->only($compensationKeys)->contains(fn (string $value): bool => $value !== ''),
                fn (Collection $active): Collection => $active->push([
                    'label' => $this->compensationFilterLabel($filters),
                    'url' => route('vacancies.index', array_diff_key($parameters, array_fill_keys($compensationKeys, true))),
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
        $range = match (true) {
            $filters['bedrag_van'] !== '' && $filters['bedrag_tot'] !== '' => '€ '.$filters['bedrag_van'].' – € '.$filters['bedrag_tot'],
            $filters['bedrag_van'] !== '' => 'vanaf € '.$filters['bedrag_van'],
            $filters['bedrag_tot'] !== '' => 'tot € '.$filters['bedrag_tot'],
            default => 'alle bedragen',
        };

        $mode = match ($filters['vergoeding']) {
            'uur' => ' per uur',
            'maand' => ' bruto per maand (FTE)',
            default => ' (kies een geldig type)',
        };

        return 'Vergoeding: '.$range.$mode;
    }

    /** @return array<string, Collection<int, Category>> */
    private function vacancyTaxonomy(Vacancy $vacancy): array
    {
        return collect(VacancyFilterOptions::taxonomyFilterTypes())
            ->map(fn (CategoryType $type): Collection => $vacancy->categories
                ->where('type', $type)
                ->values())
            ->all();
    }
}
