<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Vacancy;
use App\Support\Categories\PublicCategoryOverview;
use App\Support\Seo\SocialImage;
use App\Support\Seo\StructuredData;
use App\Support\Vacancies\RelevantVacancies;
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
    public function category(
        Request $request,
        string $category,
        VacancyFilterOptions $filterOptions,
        VacancySearch $vacancySearch,
        PublicCategoryOverview $categoryOverview,
    ): View {
        $filter = (string) $request->route('taxonomy');
        $type = match ($filter) {
            'sector' => CategoryType::sector,
            'functiegebied' => CategoryType::function_area,
            default => abort(404),
        };
        $archiveCategory = Category::query()
            ->where('type', $type->value)
            ->where('slug', $category)
            ->firstOrFail();

        $ancestors = collect();
        $ancestor = $archiveCategory->parent;
        while ($ancestor !== null) {
            $ancestors->prepend($ancestor);
            $ancestor = $ancestor->parent;
        }

        $request->attributes->set('archiveCategory', $archiveCategory);
        $request->attributes->set('archiveAncestors', $ancestors);

        return $this->index($request, $filterOptions, $vacancySearch, $categoryOverview);
    }

    public function index(Request $request, VacancyFilterOptions $filterOptions, VacancySearch $vacancySearch, PublicCategoryOverview $categoryOverview): View
    {
        /** @var Category|null $archiveCategory */
        $archiveCategory = $request->attributes->get('archiveCategory');
        $archiveAncestors = $request->attributes->get('archiveAncestors', collect());
        $archiveFilter = $archiveCategory?->type === CategoryType::sector ? 'sector' : 'functiegebied';
        $filters = $vacancySearch->filters($request, $filterOptions);
        if ($archiveCategory !== null) {
            $filters[$archiveFilter] = $archiveCategory->slug;
        }
        $sort = $vacancySearch->sort($request);
        $sortOptions = VacancyFilterOptions::SORTS;
        $vacancies = $vacancySearch->query(
            $filters,
            $sort,
        );
        $secondaryFilterCount = $vacancySearch->secondaryFilterCount($filters);

        $userFilters = collect($filters)->when(
            $archiveCategory !== null,
            fn (Collection $filters): Collection => $filters->except($archiveFilter),
        );
        $hasFilters = $userFilters->contains(fn (string $value): bool => filled($value)) || $sort !== 'aanbevolen';
        $vacancies = $vacancies->paginate(12)->withQueryString();
        $page = $vacancies->currentPage();
        $activeFilters = $this->activeFilters($filters, $sort);

        $filterErrors = $vacancySearch->validationErrors($filters);

        if ($request->header('X-SMV-Search-Results') === '1') {
            return view('vacancies.partials.search-results', compact('vacancies', 'activeFilters', 'sort', 'sortOptions', 'filterErrors'));
        }

        abort_if(! $hasFilters && $page > $vacancies->lastPage(), 404);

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
            'hasAdditionalFilters' => $secondaryFilterCount > 0 || $sort !== 'aanbevolen' || $request->boolean('meer_filters'),
            'secondaryFilterCount' => $secondaryFilterCount,
            'filterErrors' => $filterErrors,
            'archiveCategory' => $archiveCategory,
            'filterAction' => $archiveCategory?->publicVacancyUrl() ?? route('vacancies.index'),
            'filterBaseline' => $archiveCategory === null ? [] : [$archiveFilter => $archiveCategory->slug],
            'metaDescription' => $archiveCategory?->seo_description ?: ($archiveCategory
                ? 'Bekijk actuele vacatures binnen '.$archiveCategory->name.' en verfijn op locatie, dienstverband en ervaring.'
                : 'Vind actuele sales- en marketingvacatures bij toonaangevende werkgevers.'),
            'seoCanonical' => $archiveCategory !== null
                ? ($hasFilters || $page === 1 ? $archiveCategory->publicVacancyUrl() : $archiveCategory->publicVacancyUrl().'?page='.$page)
                : ($hasFilters || $page === 1 ? route('vacancies.index') : route('vacancies.index', ['page' => $page])),
            'seoRobots' => $hasFilters || ($archiveCategory !== null && $vacancies->total() === 0)
                ? 'noindex, follow'
                : 'index, follow',
            'categoryCompanies' => $archiveCategory?->type === CategoryType::sector
                ? $categoryOverview->sectorCompanies($archiveCategory)
                : collect(),
            'categoryDescription' => $archiveCategory?->description,
            'archiveAncestors' => $archiveAncestors,
        ]);
    }

    public function show(Request $request, Vacancy $vacancy, RelevantVacancies $relevantVacancies): Response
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
            'importSource:id,slug',
        ]);
        $vacancy->setAttribute(
            'is_saved',
            auth()->user()?->savedVacancies()->whereKey($vacancy)->exists() ?? false,
        );

        $relatedVacancies = $relevantVacancies->forVacancy($vacancy, $request->user());
        $descriptionHtml = app(VacancyDescription::class)->sanitize($vacancy->description);

        $response = response()->view('vacancies.show', [
            'vacancy' => $vacancy,
            'taxonomy' => $this->vacancyTaxonomy($vacancy),
            'logoUrl' => $vacancy->company->publicLogoUrl(),
            'relatedVacancies' => $relatedVacancies,
            'structuredData' => StructuredData::jobPosting($vacancy, $descriptionHtml),
            'descriptionHtml' => $descriptionHtml,
            'socialImage' => SocialImage::forPage(
                SocialImage::cover($vacancy->publicCoverUrl(), $vacancy->getFirstMedia(Vacancy::COVER_COLLECTION))
                    ?? SocialImage::cover($vacancy->company->publicCoverUrl(verifyFile: true), $vacancy->company->getFirstMedia('cover')),
                'Omslagafbeelding voor '.$vacancy->title,
            ),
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

        if ($sort !== 'aanbevolen') {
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
