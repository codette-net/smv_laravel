<?php

namespace App\Filament\Widgets;

use App\Enums\CompanyStatus;
use App\Enums\OrderOperationStatus;
use App\Enums\VacancyStatus;
use App\Models\Company;
use App\Models\OrderOperation;
use App\Models\PlacementCredit;
use App\Models\Vacancy;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationalAttentionOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super-admin', 'admin', 'editor']) === true;
    }

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $pendingVacancies = Vacancy::query()->where('status', VacancyStatus::Pending->value)->count();
        $pendingCompanies = Company::query()->where('status', CompanyStatus::Pending->value)->count();
        $commercialReviews = OrderOperation::query()
            ->whereIn('status', [OrderOperationStatus::Requested->value, OrderOperationStatus::Pending->value, OrderOperationStatus::RequiresReview->value])
            ->count();
        $placementReviews = PlacementCredit::query()->whereNotNull('review_required_at')->count();

        return [
            Stat::make('Vacatures wachten op beoordeling', $pendingVacancies)
                ->description('Alleen de bestaande status In afwachting')
                ->color($pendingVacancies > 0 ? 'warning' : 'success'),
            Stat::make('Bedrijven wachten op goedkeuring', $pendingCompanies)
                ->description('Alleen de bestaande status In afwachting')
                ->color($pendingCompanies > 0 ? 'warning' : 'success'),
            Stat::make('Commerciële acties in behandeling', $commercialReviews)
                ->description('Annuleringen en terugbetalingen met bestaande operationele status')
                ->color($commercialReviews > 0 ? 'warning' : 'success'),
            Stat::make('Plaatsingsrechten: controle vereist', $placementReviews)
                ->description('Na terugbetaling of een andere bestaande controlesituatie')
                ->color($placementReviews > 0 ? 'warning' : 'success'),
        ];
    }
}
