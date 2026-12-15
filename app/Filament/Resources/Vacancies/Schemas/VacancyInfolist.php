<?php

namespace App\Filament\Resources\Vacancies\Schemas;

use App\Models\Vacancy;
use App\Support\Vacancies\VacancyDescription;
use App\Support\Vacancies\VacancyPublicationEligibility;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\SpatieTagsEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VacancyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Algemeen')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('title')
                            ->label('Functietitel')
                            ->columnSpanFull(),
                        TextEntry::make('company.name')
                            ->label('Bedrijf'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge(),
                        IconEntry::make('is_featured')
                            ->label('Handmatige uitgelichte opmaak')
                            ->boolean(),
                        IconEntry::make('is_filled')
                            ->label('Vervuld')
                            ->boolean(),
                        TextEntry::make('categories.name')
                            ->label('Categorieën')
                            ->badge()
                            ->placeholder('-')
                            ->columnSpanFull(),
                        SpatieTagsEntry::make('tags')
                            ->label('Tags')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),
                Section::make('Credits en publicatie')
                    ->schema([
                        TextEntry::make('placement_credit_summary')
                            ->label('Creditstatus')
                            ->state(fn (Vacancy $record): string => app(VacancyPublicationEligibility::class)->creditSummary($record)),
                    ]),
                Section::make('Vacaturetekst')
                    ->schema([
                        TextEntry::make('description')
                            ->label('Beschrijving')
                            ->formatStateUsing(fn (?string $state): string => app(VacancyDescription::class)->sanitize($state))
                            ->html()
                            ->columnSpanFull(),
                    ]),
                Section::make('Locatie en voorwaarden')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('location')
                            ->label('Locatie')
                            ->placeholder('-'),
                        TextEntry::make('reference')
                            ->label('Interne referentie')
                            ->placeholder('-'),
                        TextEntry::make('salary_min')
                            ->label('Salaris vanaf')
                            ->numeric()
                            ->placeholder('-'),
                        TextEntry::make('salary_max')
                            ->label('Salaris tot')
                            ->numeric()
                            ->placeholder('-'),
                        TextEntry::make('salary_currency')
                            ->label('Salarisvaluta')
                            ->placeholder('-'),
                        TextEntry::make('salary_period')
                            ->label('Salarisperiode')
                            ->badge()
                            ->placeholder('-'),
                        TextEntry::make('salary_basis')
                            ->label('Salarisbasis')
                            ->badge()
                            ->placeholder('Onbekend'),
                        TextEntry::make('rate_min')
                            ->label('Tarief vanaf')
                            ->numeric()
                            ->placeholder('-'),
                        TextEntry::make('rate_max')
                            ->label('Tarief tot')
                            ->numeric()
                            ->placeholder('-'),
                        TextEntry::make('rate_currency')
                            ->label('Tariefvaluta')
                            ->placeholder('-'),
                        TextEntry::make('rate_period')
                            ->label('Tariefperiode')
                            ->badge()
                            ->placeholder('-'),
                    ]),
                Section::make('Publicatie')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('published_at')
                            ->label('Publicatie')
                            ->dateTime()
                            ->placeholder('-'),
                        TextEntry::make('deadline_at')
                            ->label('Deadline')
                            ->dateTime()
                            ->placeholder('-'),
                        TextEntry::make('expires_at')
                            ->label('Verloopt')
                            ->dateTime()
                            ->placeholder('-'),
                    ]),
                Section::make('Solliciteren')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('application_email')
                            ->label('Sollicitatie e-mailadres')
                            ->placeholder('-'),
                        TextEntry::make('application_url')
                            ->label('Externe sollicitatielink')
                            ->url(fn (?string $state): ?string => $state)
                            ->placeholder('-'),
                    ]),
                Section::make('Import en bron')
                    ->columns(2)
                    ->visible(fn (Vacancy $record): bool => $record->import_source_id !== null)
                    ->schema([
                        TextEntry::make('importSource.name')
                            ->label('Importbron'),
                        TextEntry::make('source_reference')
                            ->label('Bronreferentie')
                            ->placeholder('-'),
                        TextEntry::make('missing_since')
                            ->label('Ontbreekt sinds')
                            ->dateTime()
                            ->placeholder('-'),
                        TextEntry::make('source_offlined_at')
                            ->label('Automatisch offline sinds')
                            ->dateTime()
                            ->placeholder('-'),
                    ]),
                Section::make('Administratie')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('slug')
                            ->label('Slug'),
                        TextEntry::make('deleted_at')
                            ->label('Verwijderd op')
                            ->dateTime()
                            ->visible(fn (Vacancy $record): bool => $record->trashed()),
                        TextEntry::make('created_at')
                            ->label('Aangemaakt op')
                            ->dateTime(),
                        TextEntry::make('updated_at')
                            ->label('Gewijzigd op')
                            ->dateTime(),
                    ]),
            ]);
    }
}
