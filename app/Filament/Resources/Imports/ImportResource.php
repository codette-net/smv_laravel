<?php

namespace App\Filament\Resources\Imports;

use App\Enums\ImportStatus;
use App\Filament\Resources\Imports\Pages\ListImports;
use App\Filament\Resources\Imports\Pages\ViewImport;
use App\Filament\Resources\ImportSources\ImportSourceResource;
use App\Models\Import;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ImportResource extends Resource
{
    protected static ?string $model = Import::class;

    protected static ?string $navigationLabel = 'Importhistorie';

    protected static string|UnitEnum|null $navigationGroup = 'Imports';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('importSource.company'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('started_at')->orderByDesc('id'))
            ->emptyStateHeading('Nog geen importruns')
            ->columns([
                TextColumn::make('importSource.name')->label('Bron')->searchable()->sortable()->wrap()->width('15rem')->lineClamp(2)
                    ->tooltip(fn (Import $record): ?string => $record->importSource?->name)
                    ->url(fn (Import $record): ?string => $record->importSource !== null && ImportSourceResource::canView($record->importSource) ? ImportSourceResource::getUrl('view', ['record' => $record->importSource]) : null),
                TextColumn::make('importSource.company.name')->label('Bedrijf')->wrap()->limit(35)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('execution_origin')->label('Herkomst')->badge()->placeholder('Onbekend')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->badge()->description(fn (Import $record): ?string => $record->status === ImportStatus::Processing && $record->started_at?->lt(now()->subMinutes(15)) ? 'Deze import lijkt langer te duren dan verwacht.' : null),
                TextColumn::make('total_rows')->label('Gelezen')->numeric()->alignEnd()->sortable(),
                TextColumn::make('accepted_rows')->label('Toegepast')->state(fn (Import $record): int => $record->acceptedRows())->numeric()->alignEnd()
                    ->description(fn (Import $record): string => "{$record->imported_rows} nieuw · {$record->updated_rows} bijgewerkt")
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw('(imported_rows + updated_rows) '.($direction === 'asc' ? 'asc' : 'desc'))),
                TextColumn::make('imported_rows')->label('Nieuw')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_rows')->label('Bijgewerkt')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('rejected_rows')->label('Afgewezen')->state(fn (Import $record): int => $record->rejectedRows())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('skipped_rows')->label('Overgeslagen')->numeric()->alignEnd()->sortable(),
                TextColumn::make('failed_rows')->label('Mislukt')->numeric()->alignEnd()->sortable(),
                TextColumn::make('missing_rows')->label('Nieuw ontbrekend')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('restored_rows')->label('Teruggekeerd')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('snapshot_state')->label('Snapshot')->state(fn (Import $record): string => $record->snapshotLabel())->badge()
                    ->color(fn (Import $record): string => match ($record->snapshotState()) {
                        'verified_complete' => 'success', null, 'not_configured' => 'gray', default => 'warning'
                    })
                    ->tooltip(fn (Import $record): string => ($record->snapshotState() ?? 'Onbekend').' · '.$record->reconciliationOutcome())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('started_at')->label('Gestart')->dateTime('d-m-Y H:i')->sortable(),
                TextColumn::make('finished_at')->label('Afgerond')->dateTime('d-m-Y H:i')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('import_source_id')->relationship('importSource', 'name')->label('Importbron')->searchable()->preload(),
                SelectFilter::make('status')->options(ImportStatus::class)->label('Uitkomst'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Samenvatting')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('importSource.name')->label('Bron')->url(fn (Import $record): ?string => $record->importSource !== null && ImportSourceResource::canView($record->importSource) ? ImportSourceResource::getUrl('view', ['record' => $record->importSource]) : null),
                TextEntry::make('importSource.company.name')->label('Bedrijf'),
                TextEntry::make('execution_origin')->label('Herkomst')->badge()->placeholder('Onbekend'),
                TextEntry::make('status')->badge(),
                TextEntry::make('total_rows')->label('Gelezen'),
                TextEntry::make('accepted_rows')->label('Toegepast')->state(fn (Import $record): int => $record->acceptedRows()),
                TextEntry::make('rejected_rows')->label('Afgewezen')->state(fn (Import $record): int => $record->rejectedRows()),
                TextEntry::make('imported_rows')->label('Nieuw'),
                TextEntry::make('updated_rows')->label('Bijgewerkt'),
                TextEntry::make('skipped_rows')->label('Overgeslagen'),
                TextEntry::make('failed_rows')->label('Mislukt'),
                TextEntry::make('missing_rows')->label('Nieuw ontbrekend'),
                TextEntry::make('restored_rows')->label('Teruggekeerd'),
                TextEntry::make('started_at')->label('Gestart')->dateTime('d-m-Y H:i'),
                TextEntry::make('finished_at')->label('Afgerond')->dateTime('d-m-Y H:i')->placeholder('-'),
            ]),
            Section::make('Snapshotveiligheid')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('snapshot_state')->label('Verificatieresultaat / foutcategorie')->state(fn (Import $record): ?string => $record->snapshotState())->placeholder('-'),
                TextEntry::make('reconciliation_outcome')->label('Reconciliatie')->state(fn (Import $record): string => $record->reconciliationOutcome()),
            ]),
            Section::make('Veilige logregels')->columnSpanFull()->schema([
                RepeatableEntry::make('importLogs')->schema([
                    TextEntry::make('level')->badge(),
                    TextEntry::make('message'),
                    TextEntry::make('context.position')->label('Recordpositie'),
                    TextEntry::make('context.source_reference')->label('Bronreferentie'),
                    TextEntry::make('context.vacancy_id')->label('Vacaturenummer'),
                    TextEntry::make('context.code')->label('Uitkomstcode'),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListImports::route('/'), 'view' => ViewImport::route('/{record}')];
    }
}
