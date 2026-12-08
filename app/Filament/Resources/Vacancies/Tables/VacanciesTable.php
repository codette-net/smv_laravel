<?php

namespace App\Filament\Resources\Vacancies\Tables;

use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Actions\MakeManualCopyAction;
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
                ->orderByDesc('updated_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('title')
                    ->label('Functietitel')
                    ->searchable()
                    ->sortable()
                    ->wrap()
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
                    ->label('Huidige staat')
                    ->state(fn (Vacancy $record): string => self::lifecycleLabel($record))
                    ->badge()
                    ->color(fn (Vacancy $record): string => self::lifecycleColor($record)),
                IconColumn::make('is_featured')
                    ->label('Uitgelicht')
                    ->boolean()
                    ->sortable(),
                IconColumn::make('promotional_banner_enabled')
                    ->label('Banner')
                    ->boolean()
                    ->tooltip(fn (Vacancy $record): string => $record->isPromotionalBannerActive() ? 'Banner is nu actief' : 'Banner is niet actief')
                    ->toggleable(),
                IconColumn::make('is_filled')
                    ->label('Vervuld')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('location')
                    ->label('Locatie')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('published_at')
                    ->label('Publicatie')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('deadline_at')
                    ->label('Deadline')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('expires_at')
                    ->label('Verloopt')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('importSource.name')
                    ->label('Importbron')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('missing_since')
                    ->label('Ontbreekt sinds')
                    ->dateTime()
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('deleted_at')
                    ->label('Verwijderd op')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Aangemaakt op')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Gewijzigd op')
                    ->dateTime()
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
