<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Vacancy;
use App\Support\Analytics\SavedContentStatistics;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class TopSavedVacancies extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 11;

    public static function canView(): bool
    {
        return SavedContentStatisticsWidget::canView() && VacancyResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Meest bewaarde vacatures')
            ->description('Actuele saves per vacature; geen historische gebeurtenissen.')
            ->query(app(SavedContentStatistics::class)->vacancyRankingQuery()->when(! static::canView(), fn ($query) => $query->whereRaw('1 = 0')))
            ->defaultSort(fn ($query) => $query->orderByDesc('saved_by_users_count')->orderBy('title')->orderBy('id'))
            ->paginated([5])
            ->poll(null)
            ->columns([
                TextColumn::make('title')->label('Vacature')->wrap()->lineClamp(2)->width('20rem')->sortable()->tooltip(fn (Vacancy $record): string => $record->title)
                    ->description(fn (Vacancy $record): ?string => $record->company?->name),
                TextColumn::make('saved_by_users_count')->label('Bewaard')->numeric()->alignEnd()->sortable(),
            ])
            ->recordUrl(fn (Vacancy $record): string => VacancyResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nog geen bewaarde vacatures');
    }
}
