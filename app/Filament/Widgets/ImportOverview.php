<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Imports\ImportResource;
use App\Models\Import;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ImportOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    protected ?string $heading = 'Importoverzicht · laatste 7 dagen';

    protected ?string $description = 'Run-totalen op basis van starttijd. Een herimport telt opnieuw mee; dit zijn geen unieke vacatures.';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return ImportResource::canViewAny();
    }

    protected function getStats(): array
    {
        if (! static::canView()) {
            return [];
        }

        $totals = Import::query()->where('started_at', '>=', now()->subDays(7))
            ->selectRaw('COALESCE(SUM(total_rows), 0) as read_total, COALESCE(SUM(imported_rows), 0) as created_total, COALESCE(SUM(updated_rows), 0) as updated_total, COALESCE(SUM(failed_rows), 0) as failed_total')->first();

        return [
            Stat::make('Gelezen records (7 dagen)', (int) $totals->read_total)->url(ImportResource::getUrl()),
            Stat::make('Toegepast (7 dagen)', (int) $totals->created_total + (int) $totals->updated_total)
                ->description("{$totals->created_total} nieuw · {$totals->updated_total} bijgewerkt")->url(ImportResource::getUrl()),
            Stat::make('Mislukte records (7 dagen)', (int) $totals->failed_total)->url(ImportResource::getUrl()),
        ];
    }
}
