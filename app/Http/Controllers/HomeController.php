<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Models\BlogPost;
use App\Models\Company;
use App\Support\Vacancies\VacancyFilterOptions;
use App\Support\Vacancies\VacancySearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request, VacancyFilterOptions $filterOptions, VacancySearch $vacancySearch): View
    {
        $filters = $vacancySearch->filters($request, $filterOptions);
        $sort = $vacancySearch->sort($request);
        $sortOptions = VacancyFilterOptions::SORTS;
        $hasFilters = collect($filters)->contains(fn (string $value): bool => filled($value))
            || $sort !== 'aanbevolen';
        $secondaryFilterCount = $vacancySearch->secondaryFilterCount($filters);
        $hasAdditionalFilters = $secondaryFilterCount > 0
            || $sort !== 'aanbevolen'
            || $request->boolean('meer_filters');
        $vacancies = $vacancySearch
            ->query($filters, $sort)
            ->paginate(6)
            ->withQueryString();

        $filterErrors = $vacancySearch->validationErrors($filters);
        $activeFilters = $vacancySearch->activeFilters($filters, $sort, 'home');

        if ($request->header('X-SMV-Search-Results') === '1') {
            return view('home.partials.vacancy-results', compact(
                'vacancies', 'activeFilters', 'hasFilters', 'sort', 'sortOptions', 'filterErrors', 'secondaryFilterCount',
            ));
        }

        $latestBlogPosts = BlogPost::query()
            ->publiclyVisible()
            ->with([
                'media',
                'categories' => fn ($query) => $query->where('type', CategoryType::blog_category->value),
                'tags' => fn ($query) => $query->where('type', 'blog'),
            ])
            ->latest('published_at')
            ->latest('id')
            ->limit(3)
            ->get();
        $companyCategoryConstraint = fn ($query) => $query->where('type', CategoryType::company_category->value);

        return view('home', [
            'vacancies' => $vacancies,
            'featuredCompanies' => Company::query()
                ->publiclyVisible()
                ->withSavedStateFor($request->user())
                ->with(['media', 'categories' => $companyCategoryConstraint])
                ->withCount([
                    'vacancies as public_vacancies_count' => fn ($query) => $query->publiclyVisible(),
                ])
                ->inPublicPriorityOrder()
                ->limit(3)
                ->get(),
            'bannerCompanies' => Company::query()
                ->publiclyVisible()
                ->with('media')
                ->withExists([
                    'media as has_media_logo' => fn ($query) => $query->where('collection_name', 'logo'),
                ])
                ->orderByDesc('has_media_logo')
                ->orderByRaw("case when logo is null or logo = '' then 0 else 1 end desc")
                ->orderByDesc('is_featured')
                ->orderBy('name')
                ->orderBy('id')
                ->limit(8)
                ->get(),
            'latestBlogPosts' => $latestBlogPosts,
            'latestBlogPost' => $latestBlogPosts->first(),
            'filters' => $filters,
            'activeFilters' => $activeFilters,
            'sort' => $sort,
            'sortOptions' => $sortOptions,
            'locations' => $filterOptions->locations(),
            'taxonomyOptions' => $filterOptions->taxonomyOptions(),
            'companies' => $filterOptions->companies(),
            'hasFilters' => $hasFilters,
            'hasAdditionalFilters' => $hasAdditionalFilters,
            'secondaryFilterCount' => $secondaryFilterCount,
            'filterErrors' => $filterErrors,
        ]);
    }
}
