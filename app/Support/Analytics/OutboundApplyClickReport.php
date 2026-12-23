<?php

namespace App\Support\Analytics;

use App\Enums\ApplyClickType;
use App\Models\Application;
use App\Models\ImportSource;
use App\Models\OutboundApplyClick;
use App\Models\Vacancy;
use App\Models\VacancyDetailView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OutboundApplyClickReport
{
    /** @return Builder<Vacancy> */
    public function vacancies(OutboundApplyClickFilters $filters): Builder
    {
        $clickScope = fn (Builder $query): Builder => $query
            ->whereBetween('clicked_at', [$filters->dateFrom, $filters->dateTo]);
        $viewScope = fn (Builder $query): Builder => $query
            ->whereBetween('viewed_at', [$filters->dateFrom, $filters->dateTo]);
        $applicationScope = fn (Builder $query): Builder => $query
            ->whereBetween('created_at', [$filters->dateFrom, $filters->dateTo]);

        return Vacancy::query()
            ->withTrashed()
            ->with([
                'company' => fn ($query) => $query->withTrashed(),
                'importSource' => fn ($query) => $query->withTrashed(),
            ])
            ->where(fn (Builder $query): Builder => $query
                ->whereHas('outboundApplyClicks', $clickScope)
                ->orWhereHas('detailViews', $viewScope)
                ->orWhereHas('applications', $applicationScope))
            ->withCount([
                'outboundApplyClicks as outbound_apply_clicks_count' => fn (Builder $query): Builder => $clickScope($query)
                    ->where('event_type', ApplyClickType::External->value),
                'outboundApplyClicks as email_apply_clicks_count' => fn (Builder $query): Builder => $clickScope($query)
                    ->where('event_type', ApplyClickType::Email->value),
                'detailViews as vacancy_detail_views_count' => $viewScope,
                'applications as applications_count' => $applicationScope,
            ])
            ->tap(fn (Builder $query) => $this->filterVacancies($query, $filters));
    }

    public function total(OutboundApplyClickFilters $filters): int
    {
        return $this->totalClicks($filters, ApplyClickType::External);
    }

    public function totalClicks(OutboundApplyClickFilters $filters, ApplyClickType $type): int
    {
        return OutboundApplyClick::query()
            ->where('event_type', $type->value)
            ->whereBetween('clicked_at', [$filters->dateFrom, $filters->dateTo])
            ->whereHas('vacancy', fn (Builder $query) => $this->filterVacancies($query, $filters))
            ->count();
    }

    public function totalViews(OutboundApplyClickFilters $filters): int
    {
        return VacancyDetailView::query()
            ->whereBetween('viewed_at', [$filters->dateFrom, $filters->dateTo])
            ->whereHas('vacancy', fn (Builder $query) => $this->filterVacancies($query, $filters))
            ->count();
    }

    public function totalApplications(OutboundApplyClickFilters $filters): int
    {
        return Application::query()
            ->whereBetween('created_at', [$filters->dateFrom, $filters->dateTo])
            ->whereHas('vacancy', fn (Builder $query) => $this->filterVacancies($query, $filters))
            ->count();
    }

    public function rawCtr(int $clicks, int $views): ?float
    {
        return $views === 0 ? null : ($clicks / $views) * 100;
    }

    /** @return Collection<int, object{id: int, name: string, click_count: int, email_click_count: int, view_count: int}> */
    public function companies(OutboundApplyClickFilters $filters): Collection
    {
        return $this->aggregateQuery($filters)
            ->join('companies', 'companies.id', '=', 'vacancies.company_id')
            ->addSelect(['companies.id', 'companies.name'])
            ->groupBy('companies.id', 'companies.name')
            ->orderByDesc('click_count')
            ->orderBy('companies.name')
            ->orderBy('companies.id')
            ->get();
    }

    /** @return Collection<int, object{id: ?int, name: ?string, click_count: int, email_click_count: int, view_count: int, campaign: ?string}> */
    public function importSources(OutboundApplyClickFilters $filters): Collection
    {
        $totals = $this->aggregateQuery($filters)
            ->leftJoin('import_sources', 'import_sources.id', '=', 'vacancies.import_source_id')
            ->addSelect(['import_sources.id', 'import_sources.name'])
            ->groupBy('import_sources.id', 'import_sources.name')
            ->orderByDesc('click_count')
            ->orderBy('import_sources.name')
            ->orderBy('import_sources.id')
            ->get();
        $sources = ImportSource::withTrashed()->whereKey($totals->pluck('id')->filter()->all())
            ->get(['id', 'slug', 'configuration'])->keyBy('id');
        $urls = app(ExternalApplicationUrlBuilder::class);

        foreach ($totals as $total) {
            $total->campaign = $urls->campaign($sources->get($total->id));
        }

        return $totals;
    }

    private function filterVacancies(Builder|QueryBuilder $query, OutboundApplyClickFilters $filters): void
    {
        $query
            ->when($filters->vacancyId, fn ($query, int $id) => $query->where('vacancies.id', $id))
            ->when($filters->companyId, fn ($query, int $id) => $query->where('vacancies.company_id', $id))
            ->when($filters->importSourceId, fn ($query, int $id) => $query->where('vacancies.import_source_id', $id));
    }

    private function aggregateQuery(OutboundApplyClickFilters $filters): QueryBuilder
    {
        $clickTotals = DB::table('outbound_apply_clicks')
            ->select('vacancy_id')
            ->selectRaw('SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as click_count', [ApplyClickType::External->value])
            ->selectRaw('SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as email_click_count', [ApplyClickType::Email->value])
            ->whereBetween('clicked_at', [$filters->dateFrom, $filters->dateTo])
            ->groupBy('vacancy_id');
        $viewTotals = DB::table('vacancy_detail_views')
            ->select('vacancy_id')
            ->selectRaw('COUNT(*) as view_count')
            ->whereBetween('viewed_at', [$filters->dateFrom, $filters->dateTo])
            ->groupBy('vacancy_id');

        return DB::table('vacancies')
            ->selectRaw('SUM(COALESCE(click_totals.click_count, 0)) as click_count')
            ->selectRaw('SUM(COALESCE(click_totals.email_click_count, 0)) as email_click_count')
            ->selectRaw('SUM(COALESCE(view_totals.view_count, 0)) as view_count')
            ->leftJoinSub($clickTotals, 'click_totals', 'click_totals.vacancy_id', '=', 'vacancies.id')
            ->leftJoinSub($viewTotals, 'view_totals', 'view_totals.vacancy_id', '=', 'vacancies.id')
            ->where(fn (QueryBuilder $query): QueryBuilder => $query
                ->whereNotNull('click_totals.vacancy_id')
                ->orWhereNotNull('view_totals.vacancy_id')
                ->orWhereExists(Application::query()
                    ->whereColumn('applications.vacancy_id', 'vacancies.id')
                    ->whereBetween('applications.created_at', [$filters->dateFrom, $filters->dateTo])
                    ->toBase()))
            ->tap(fn (QueryBuilder $query) => $this->filterVacancies($query, $filters));
    }
}
