<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Imports\ImportResource;
use App\Filament\Resources\ImportSources\ImportSourceResource;
use App\Models\Import;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentImportRuns extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return ImportResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recente importruns')
            ->query(Import::query()->with('importSource')->when(! static::canView(), fn ($query) => $query->whereRaw('1 = 0')))
            ->defaultSort(fn ($query) => $query->orderByDesc('started_at')->orderByDesc('id'))
            ->paginated([5])
            ->poll(null)
            ->columns([
                TextColumn::make('importSource.name')->label('Bron')->wrap()->lineClamp(2)->width('18rem')->tooltip(fn (Import $record): ?string => $record->importSource?->name)
                    ->url(fn (Import $record): ?string => $record->importSource !== null && ImportSourceResource::canView($record->importSource) ? ImportSourceResource::getUrl('view', ['record' => $record->importSource]) : null),
                TextColumn::make('status')->label('Uitkomst')->badge(),
                TextColumn::make('total_rows')->label('Gelezen')->numeric()->alignEnd(),
                TextColumn::make('accepted_rows')->label('Toegepast')->state(fn (Import $record): int => $record->acceptedRows())->numeric()->alignEnd()
                    ->description(fn (Import $record): string => "{$record->imported_rows} nieuw · {$record->updated_rows} bijgewerkt"),
                TextColumn::make('failed_rows')->label('Mislukt')->numeric()->alignEnd(),
                TextColumn::make('started_at')->label('Gestart')->dateTime('d-m-Y H:i'),
            ])
            ->recordUrl(fn (Import $record): string => ImportResource::getUrl('view', ['record' => $record]))
            ->headerActions([Action::make('history')->label('Importhistorie')->url(ImportResource::getUrl())])
            ->emptyStateHeading('Nog geen importruns');
    }
}
