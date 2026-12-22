<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Company;
use App\Support\Companies\CompanyDescription;
use App\Support\Seo\SocialImage;
use App\Support\Seo\StructuredData;
use App\Support\Vacancies\RelevantVacancies;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CompanyController extends Controller
{
    public function index(Request $request): View
    {
        $searchInput = $request->query('q');
        $categoryInput = $request->query('category');
        $search = is_string($searchInput) ? Str::limit(Str::squish($searchInput), 100, '') : '';
        $category = is_string($categoryInput) ? Str::limit(Str::slug($categoryInput), 100, '') : '';

        $companies = Company::query()
            ->publiclyVisible()
            ->matchingSearch($search)
            ->inCompanyCategory($category)
            ->withSavedStateFor($request->user())
            ->with([
                'media',
                'categories' => fn ($query) => $query->where('type', CategoryType::company_category->value),
                'sectors' => fn ($query) => $query->orderBy('name')->orderBy('id'),
                'publicVacanciesPreview',
            ])
            ->withCount([
                'vacancies as public_vacancies_count' => fn ($query) => $query->publiclyVisible(),
            ])
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(12)
            ->withQueryString();
        $hasFilters = $search !== '' || $category !== '';
        $page = $companies->currentPage();
        abort_if(! $hasFilters && $page > $companies->lastPage(), 404);

        $companyCategories = Category::query()
            ->where('type', CategoryType::company_category->value)
            ->whereHas('companies', fn ($query) => $query->publiclyVisible())
            ->withCount([
                'companies as public_companies_count' => fn ($query) => $query->publiclyVisible(),
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('companies.index', [
            'category' => $category,
            'companyCategories' => $companyCategories,
            'companies' => $companies,
            'search' => $search,
            'seoCanonical' => ! $hasFilters && $page > 1
                ? route('companies.index', ['page' => $page])
                : route('companies.index'),
            'seoRobots' => $hasFilters ? 'noindex, follow' : 'index, follow',
        ]);
    }

    public function show(Company $company, RelevantVacancies $relevantVacancies): View
    {
        abort_unless($company->isPubliclyVisible(), 404);

        $company->load(['categories', 'sectors' => fn ($query) => $query->orderBy('name')->orderBy('id'), 'media'])
            ->loadCount([
                'vacancies as public_vacancies_count' => fn ($query) => $query->publiclyVisible(),
            ]);
        $company->setAttribute(
            'is_saved',
            auth()->user()?->savedCompanies()->whereKey($company)->exists() ?? false,
        );

        $vacancies = $relevantVacancies->forCompany($company, auth()->user());

        $companyDescription = app(CompanyDescription::class);
        $description = $companyDescription->plainText($company->description ?? $company->tagline);

        return view('companies.show', [
            'company' => $company,
            'descriptionHtml' => $companyDescription->sanitize($company->description),
            'coverUrl' => $company->publicCoverUrl(),
            'logoUrl' => $company->publicLogoUrl(),
            'metaDescription' => Str::limit($description ?: 'Bekijk het bedrijfsprofiel van '.$company->name.' en ontdek de actuele vacatures.', 155),
            'socialImage' => SocialImage::forPage(
                SocialImage::cover($company->publicCoverUrl(verifyFile: true), $company->getFirstMedia('cover')),
                'Omslagafbeelding van '.$company->name,
            ),
            'structuredData' => StructuredData::organization($company, withContext: true),
            'vacancies' => $vacancies,
        ]);
    }
}
