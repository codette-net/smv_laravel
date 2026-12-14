<?php

namespace App\Filament\Widgets;

use App\Enums\CompanyStatus;
use App\Enums\ImportStatus;
use App\Enums\OrderOperationStatus;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Imports\ImportResource;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PlacementCredits\PlacementCreditResource;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Company;
use App\Models\Import;
use App\Models\Order;
use App\Models\OrderOperation;
use App\Models\PlacementCredit;
use App\Models\Vacancy;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationalAttentionOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected ?string $heading = 'Operationeel overzicht';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super-admin', 'admin', 'editor']) === true;
    }

    /** @return array<Stat> */
    protected function getStats(): array
    {
        if (! static::canView()) {
            return [];
        }

        $pendingVacancies = Vacancy::query()->where('status', VacancyStatus::Pending->value)->count();
        $pendingCompanies = Company::query()->where('status', CompanyStatus::Pending->value)->count();

        $stats = [
            Stat::make('Vacatures wachten op beoordeling', $pendingVacancies)
                ->description('Alleen de bestaande status In afwachting')
                ->url(VacancyResource::getUrl('index', ['filters' => ['status' => ['value' => VacancyStatus::Pending->value]]]))
                ->color($pendingVacancies > 0 ? 'warning' : 'success'),
            Stat::make('Bedrijven wachten op goedkeuring', $pendingCompanies)
                ->description('Alleen de bestaande status In afwachting')
                ->url(CompanyResource::getUrl('index'))
                ->color($pendingCompanies > 0 ? 'warning' : 'success'),
        ];

        // Editors keep editorial attention only; do not even query financial/import totals.
        if (! auth()->user()?->hasAnyRole(['super-admin', 'admin'])) {
            return $stats;
        }

        $commercialReviews = OrderOperation::query()
            ->whereIn('status', [OrderOperationStatus::Requested->value, OrderOperationStatus::Pending->value, OrderOperationStatus::RequiresReview->value])
            ->count();
        $placementReviews = PlacementCredit::query()->whereNull('reversed_at')->whereNotNull('review_required_at')->count();
        $manualOrders = Order::query()->needsManualPlacementAttention()->count();
        $importFailures = Import::query()->where('started_at', '>=', now()->subDays(7))
            ->where(fn ($query) => $query->whereIn('status', [ImportStatus::Failed->value, ImportStatus::Incomplete->value])->orWhere('failed_rows', '>', 0))->count();

        return [...$stats,
            Stat::make('Handmatige bestellingen: actie nodig', $manualOrders)
                ->description('Factuurregistratie of creditvrijgave nodig; geen betalingsteller')
                ->url(ManualPlacementResource::getUrl('index'))
                ->color($manualOrders > 0 ? 'warning' : 'success'),
            Stat::make('Commerciële acties in behandeling', $commercialReviews)
                ->description('Annuleringen en terugbetalingen met bestaande operationele status')
                ->url(OrderResource::getUrl('index'))
                ->color($commercialReviews > 0 ? 'warning' : 'success'),
            Stat::make('Plaatsingsrechten: controle vereist', $placementReviews)
                ->description('Na terugbetaling of een andere bestaande controlesituatie')
                ->url(PlacementCreditResource::getUrl('index', ['filters' => ['credit_status' => ['value' => 'requires_review']]]))
                ->color($placementReviews > 0 ? 'warning' : 'success'),
            Stat::make('Importruns met fouten (7 dagen)', $importFailures)
                ->description('Gestart in de laatste 7 dagen: mislukt, onvolledig of met mislukte records')
                ->url(ImportResource::getUrl('index'))
                ->color($importFailures > 0 ? 'danger' : 'success'),
        ];
    }
}
