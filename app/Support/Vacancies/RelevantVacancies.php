<?php

namespace App\Support\Vacancies;

use App\Enums\CategoryType;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\BlogPost;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class RelevantVacancies
{
    private const DEFAULT_LIMIT = 6;

    // Imported legacy styling is approved presentation, not an editorial ranking grant.
    private const EDITORIAL_FEATURED = 'CASE WHEN vacancies.source_product_code = ? THEN 0 ELSE vacancies.is_featured END';

    /** @return Collection<int, Vacancy> */
    public function forVacancy(Vacancy $vacancy, ?User $user = null, int $limit = self::DEFAULT_LIMIT): Collection
    {
        return $this->matchingVacancies($this->publicQuery($user), $vacancy)
            ->withExists([
                'categories as shares_function_area' => fn (Builder $query): Builder => $query
                    ->where('type', CategoryType::function_area->value)
                    ->whereKey($vacancy->categories->where('type', CategoryType::function_area)->modelKeys()),
            ])
            ->orderByRaw(
                'CASE WHEN company_id = ? THEN 0 WHEN shares_function_area = 1 THEN 1 ELSE 2 END',
                [$vacancy->company_id],
            )
            ->orderByRaw(self::EDITORIAL_FEATURED.' DESC', [SelectedLegacyVacancyMigration::CONTRACT])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Collection<int, Vacancy>  $shown
     * @return array{url: string, count: ?int}|null
     */
    public function moreForVacancy(Vacancy $vacancy, Collection $shown): ?array
    {
        if ($shown->count() < self::DEFAULT_LIMIT) {
            return null;
        }

        $matches = $this->matchingVacancies($this->visibleQuery(), $vacancy);
        $extra = $matches->count() - $shown->count();

        if ($extra <= 0) {
            return null;
        }

        foreach ([CategoryType::sector, CategoryType::function_area] as $type) {
            foreach ($vacancy->categories->where('type', $type)->sortBy('id') as $category) {
                if ((clone $matches)->whereDoesntHave('categories', fn (Builder $query): Builder => $query->whereKey($category->id))->doesntExist()) {
                    return ['url' => $category->publicVacancyUrl(), 'count' => $extra];
                }
            }
        }

        if ((clone $matches)->where('company_id', '!=', $vacancy->company_id)->doesntExist()) {
            return ['url' => route('vacancies.index', ['bedrijf' => $vacancy->company->slug]), 'count' => $extra];
        }

        return ['url' => route('vacancies.index'), 'count' => null];
    }

    /**
     * @param  Builder<Vacancy>  $query
     * @return Builder<Vacancy>
     */
    private function matchingVacancies(Builder $query, Vacancy $vacancy): Builder
    {
        $functionAreaIds = $vacancy->categories
            ->where('type', CategoryType::function_area)
            ->modelKeys();
        $sectorIds = $vacancy->categories
            ->where('type', CategoryType::sector)
            ->modelKeys();

        return $query
            ->whereKeyNot($vacancy->getKey())
            ->where(function (Builder $query) use ($vacancy, $functionAreaIds, $sectorIds): void {
                $query->where('company_id', $vacancy->company_id)
                    ->when($functionAreaIds !== [], fn (Builder $query): Builder => $query
                        ->orWhereHas('categories', fn (Builder $query): Builder => $query
                            ->where('type', CategoryType::function_area->value)
                            ->whereKey($functionAreaIds)))
                    ->when($sectorIds !== [], fn (Builder $query): Builder => $query
                        ->orWhereHas('categories', fn (Builder $query): Builder => $query
                            ->where('type', CategoryType::sector->value)
                            ->whereKey($sectorIds)));
            });
    }

    /** @return Collection<int, Vacancy> */
    public function forCompany(Company $company, ?User $user = null, int $limit = self::DEFAULT_LIMIT): Collection
    {
        return $this->publicQuery($user)
            ->whereBelongsTo($company)
            ->orderByRaw(self::EDITORIAL_FEATURED.' DESC', [SelectedLegacyVacancyMigration::CONTRACT])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, Vacancy> */
    public function forBlogPost(BlogPost $blogPost, ?User $user = null, int $limit = self::DEFAULT_LIMIT): Collection
    {
        $functionAreaIds = $blogPost->functionAreas->modelKeys();
        $sectorIds = $blogPost->sectors->modelKeys();

        return $this->publicQuery($user)
            ->where(function (Builder $query) use ($blogPost, $functionAreaIds, $sectorIds): void {
                $query->whereHas('relatedBlogPosts', fn (Builder $query): Builder => $query->whereKey($blogPost->getKey()))
                    ->when($functionAreaIds !== [], fn (Builder $query): Builder => $query
                        ->orWhereHas('categories', fn (Builder $query): Builder => $query
                            ->where('type', CategoryType::function_area->value)
                            ->whereKey($functionAreaIds)))
                    ->when($sectorIds !== [], fn (Builder $query): Builder => $query
                        ->orWhereHas('categories', fn (Builder $query): Builder => $query
                            ->where('type', CategoryType::sector->value)
                            ->whereKey($sectorIds)));
            })
            ->withExists([
                'relatedBlogPosts as is_manual_blog_match' => fn (Builder $query): Builder => $query
                    ->whereKey($blogPost->getKey()),
                'categories as shares_function_area' => fn (Builder $query): Builder => $query
                    ->where('type', CategoryType::function_area->value)
                    ->whereKey($functionAreaIds),
            ])
            ->orderByRaw('CASE WHEN is_manual_blog_match = 1 THEN 0 WHEN shares_function_area = 1 THEN 1 ELSE 2 END')
            ->orderByRaw('CASE WHEN is_manual_blog_match = 1 OR ('.self::EDITORIAL_FEATURED.') = 1 THEN 0 ELSE 1 END', [SelectedLegacyVacancyMigration::CONTRACT])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** @return Builder<Vacancy> */
    private function publicQuery(?User $user): Builder
    {
        return $this->visibleQuery()
            ->withSavedStateFor($user)
            ->withFeaturedBenefit()
            ->with(['media', 'company.media', 'categories']);
    }

    /** @return Builder<Vacancy> */
    private function visibleQuery(): Builder
    {
        return Vacancy::query()
            ->publiclyVisible()
            ->whereHas('company', fn (Builder $query): Builder => $query->publiclyVisible());
    }
}
