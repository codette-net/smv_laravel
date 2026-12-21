<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Models\Company;
use App\Support\Companies\CompanyDescription;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\SpatieMediaLibraryImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompanyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Media')
                    ->columns(2)
                    ->schema([
                        SpatieMediaLibraryImageEntry::make('logo_media')
                            ->label('Logo')
                            ->collection('logo')
                            ->visibility(fn (Company $record): string => $record->getFirstMedia('logo')?->disk === 'public' ? 'public' : 'private')
                            ->limit(1)
                            ->imageHeight('6rem')
                            ->imageWidth(fn (Company $record): string => $record->hasWideLogo() ? 'min(100%, 15rem)' : '6rem')
                            ->circular(fn (Company $record): bool => ! $record->hasWideLogo())
                            ->extraImgAttributes(fn (Company $record): array => $record->hasWideLogo()
                                ? ['style' => 'object-fit: contain; background: white; border-radius: 0.5rem; padding: 0.5rem;']
                                : []),
                        SpatieMediaLibraryImageEntry::make('cover_media')
                            ->label('Omslagafbeelding')
                            ->collection('cover')
                            ->visibility(fn (Company $record): string => $record->getFirstMedia('cover')?->disk === 'public' ? 'public' : 'private')
                            ->limit(1)
                            ->imageHeight('6rem')
                            ->imageWidth('min(100%, 20rem)'),
                    ]),
                Section::make('Overzicht')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')
                            ->label('Naam'),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge(),
                        IconEntry::make('is_featured')
                            ->label('Uitgelicht')
                            ->boolean(),
                        TextEntry::make('user.name')
                            ->label('Eigenaar')
                            ->placeholder('-'),
                        TextEntry::make('vacancies_count')
                            ->label('Aantal vacatures')
                            ->state(fn (Company $record): int => $record->vacancies()->count()),
                        TextEntry::make('categories.name')
                            ->label('Categorieën')
                            ->badge()
                            ->separator(',')
                            ->placeholder('-'),
                        TextEntry::make('tagline')
                            ->label('Korte introductie')
                            ->placeholder('-')
                            ->columnSpanFull(),
                        TextEntry::make('description')
                            ->label('Beschrijving')
                            ->formatStateUsing(fn (?string $state): string => app(CompanyDescription::class)->sanitize($state))
                            ->html()
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),
                Section::make('Contact')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('email')
                            ->label('E-mailadres')
                            ->placeholder('-'),
                        TextEntry::make('phone')
                            ->label('Telefoon')
                            ->placeholder('-'),
                        TextEntry::make('website')
                            ->label('Website')
                            ->placeholder('-'),
                        TextEntry::make('location')
                            ->label('Locatie')
                            ->placeholder('-'),
                    ]),
                Section::make('Sociale media en extern')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('linkedin_url')->label('LinkedIn')->placeholder('-'),
                        TextEntry::make('facebook_url')->label('Facebook')->placeholder('-'),
                        TextEntry::make('instagram_url')->label('Instagram')->placeholder('-'),
                        TextEntry::make('video_url')->label('Video')->placeholder('-'),
                    ]),
                Section::make('Administratie')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('slug')->label('Slug'),
                        TextEntry::make('deleted_at')
                            ->label('Verwijderd op')
                            ->dateTime()
                            ->visible(fn (Company $record): bool => $record->trashed()),
                        TextEntry::make('created_at')->label('Aangemaakt op')->dateTime(),
                        TextEntry::make('updated_at')->label('Bijgewerkt op')->dateTime(),
                    ]),
                Section::make('Credits')
                    ->schema([
                        TextEntry::make('placement_credits_summary')
                            ->label('Inventaris')
                            ->state(fn (Company $record): string => $record->placementCredits()
                                ->with(['vacancy', 'order'])
                                ->get()
                                ->map(fn ($credit): string => sprintf(
                                    '%s · %s · bestelling %s · vacature %s',
                                    $credit->package_name_snapshot,
                                    $credit->status()->getLabel(),
                                    $credit->order?->order_number ?? '-',
                                    $credit->vacancy?->title ?? '-',
                                ))
                                ->join('; '))
                            ->placeholder('Geen credits'),
                    ]),
            ]);
    }
}
