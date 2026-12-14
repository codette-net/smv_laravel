<?php

namespace App\Filament\Widgets;

use App\Support\Analytics\SavedContentStatistics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SavedContentStatisticsWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 10;

    protected ?string $heading = 'Actuele bewaarstatistieken';

    protected ?string $description = 'Huidige saves van bestaande vacatures en bedrijven. Dit zijn geen historische totalen.';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super-admin', 'admin', 'editor']) === true;
    }

    protected function getStats(): array
    {
        if (! static::canView()) {
            return [];
        }

        $statistics = app(SavedContentStatistics::class);

        return [
            Stat::make('Bewaarde vacatures', $statistics->currentVacancySaves()),
            Stat::make('Bewaarde bedrijven', $statistics->currentCompanySaves()),
        ];
    }
}
