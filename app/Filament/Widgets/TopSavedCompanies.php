<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use App\Support\Analytics\SavedContentStatistics;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class TopSavedCompanies extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 12;

    public static function canView(): bool
    {
        return SavedContentStatisticsWidget::canView() && CompanyResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Meest bewaarde bedrijven')
            ->description('Actuele saves per bedrijf; geen historische gebeurtenissen.')
            ->query(app(SavedContentStatistics::class)->companyRankingQuery()->when(! static::canView(), fn ($query) => $query->whereRaw('1 = 0')))
            ->defaultSort(fn ($query) => $query->orderByDesc('saved_by_users_count')->orderBy('name')->orderBy('id'))
            ->paginated([5])
            ->poll(null)
            ->columns([
                TextColumn::make('name')->label('Bedrijf')->wrap()->lineClamp(2)->width('20rem')->sortable()->tooltip(fn (Company $record): string => $record->name),
                TextColumn::make('saved_by_users_count')->label('Bewaard')->numeric()->alignEnd()->sortable(),
            ])
            ->recordUrl(fn (Company $record): string => CompanyResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nog geen bewaarde bedrijven');
    }
}
