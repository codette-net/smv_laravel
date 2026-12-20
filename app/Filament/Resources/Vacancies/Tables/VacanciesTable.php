<?php

namespace App\Filament\Resources\Vacancies\Tables;

use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Actions\MakeManualCopyAction;
use App\Filament\Resources\Vacancies\Actions\PublishSelectedVacanciesAction;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\Company;
use App\Models\Vacancy;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VacanciesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->maxSelectableRecords(100)
            ->emptyStateHeading('Geen vacatures gevonden')
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->with(['company', 'importSource']);
                $request = request();

                if ($request->query->has('company_id')) {
                    $companyId = $request->query('company_id');
                    $company = (is_string($companyId) || is_int($companyId))
                        && preg_match('/\A[1-9][0-9]*\z/', (string) $companyId) === 1
                            ? Company::query()->find((int) $companyId)
                            : null;

                    if ($company === null || ! auth()->user()?->can('view', $company)) {
                        return $query->whereRaw('1 = 0');
                    }

                    $query->where('company_id', $company->id);
                }

                $status = $request->query('vacancy_status');

                if (is_string($status) && ($status = VacancyStatus::tryFrom($status)) !== null) {
                    $query->where('status', $status->value);
                }

                return $query;
            })
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [VacancyStatus::Pending->value])
                ->orderByDesc('created_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('id')
                    ->label('Nr.')
                    ->formatStateUsing(fn ($state): string => 'V-'.$state)
                    ->copyable()
                    ->copyableState(fn ($state): string => 'V-'.$state)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Vacature')
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->width('22rem')
                    ->lineClamp(2)
                    ->limit(80)
                    ->tooltip(fn (Vacancy $record): string => $record->title),
                TextColumn::make('company.name')
                    ->label('Bedrijf')
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->limit(50)
                    ->tooltip(fn (Vacancy $record): ?string => $record->company?->name),
                TextColumn::make('status')
                    ->label('Status')
                    ->sortable()
                    ->badge(),
                TextColumn::make('lifecycle')
                    ->label('Beschikbaarheid')
                    ->tooltip('Combineert status, planning, vervulling, deadline en vervaldatum; geen creditstatus.')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Vacancy $record): string => self::lifecycleLabel($record))
                    ->badge()
                    ->color(fn (Vacancy $record): string => self::lifecycleColor($record)),
                TextColumn::make('source')
                    ->label('Bron')
                    ->formatStateUsing(fn (Vacancy $record): string => match (true) {
                        SelectedLegacyVacancyMigration::isDraftFirst($record) => 'Legacy',
                        $record->import_source_id !== null => 'Feed',
                        default => $record->source->getLabel(),
                    })
                    ->badge()
                    ->color('gray'),
                IconColumn::make('is_featured')
                    ->label('Uitgelicht')
                    ->boolean()
                    ->sortable(),
                IconColumn::make('promotional_banner_enabled')
                    ->label('Banner')
                    ->boolean()
                    ->tooltip(fn (Vacancy $record): string => $record->isPromotionalBannerActive() ? 'Banner is nu actief' : 'Banner is niet actief')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_filled')
                    ->label('Vervuld')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('location')
                    ->label('Locatie')
                    ->wrap()
                    ->lineClamp(2)
                    ->searchable()
                    ->sortable()
                    ->limit(35)
                    ->tooltip(fn (Vacancy $record): ?string => $record->location)
                    ->toggleable(),
                TextColumn::make('published_at')
                    ->label('Publicatie')
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deadline_at')
                    ->label('Deadline')
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('expires_at')
                    ->label('Verloopt')
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('importSource.name')
                    ->label('Importbron')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('missing_since')
                    ->label('Ontbreekt sinds')
                    ->dateTime('d-m-Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->label('Verwijderd op')
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Aangemaakt op')
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Gewijzigd op')
                    ->dateTime('d-m-Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(VacancyStatus::class),
                SelectFilter::make('company')
                    ->label('Bedrijf')
                    ->relationship('company', 'name')
                    ->searchable(),
                TernaryFilter::make('is_featured')
                    ->label('Uitgelicht'),
                TernaryFilter::make('is_filled')
                    ->label('Vervuld'),
                Filter::make('publicly_visible')
                    ->label('Momenteel publiek')
                    ->query(fn (Builder $query): Builder => $query->publiclyVisible()),
                TernaryFilter::make('missing_since')
                    ->label('Ontbreekt in importbron')
                    ->nullable(),
                TrashedFilter::make()
                    ->label('Verwijderd'),
            ])
            ->recordActions([
                ActionGroup::make([
                    MakeManualCopyAction::make(),
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ], position: RecordActionsPosition::BeforeColumns)
            ->toolbarActions([
                BulkActionGroup::make([
                    PublishSelectedVacanciesAction::make(),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    private static function lifecycleLabel(Vacancy $vacancy): string
    {
        return match (true) {
            $vacancy->is_filled => 'Vervuld',
            $vacancy->status !== VacancyStatus::Active => $vacancy->status->getLabel(),
            $vacancy->published_at?->isFuture() => 'Ingepland',
            $vacancy->deadline_at?->isPast() => 'Deadline verstreken',
            $vacancy->expires_at?->isPast() => 'Verlopen',
            default => 'Open',
        };
    }

    private static function lifecycleColor(Vacancy $vacancy): string
    {
        return match (self::lifecycleLabel($vacancy)) {
            'Open' => 'success',
            'Ingepland', 'Deadline verstreken' => 'warning',
            'Vervuld', 'Verlopen' => 'danger',
            default => 'gray',
        };
    }
}
