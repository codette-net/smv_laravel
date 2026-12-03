<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Enums\CategoryType;
use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Naam')
                    ->required(),
                TextInput::make('slug')
                    ->label('Slug')
                    ->helperText('Blijft na creatie stabiel voor filters en toekomstige URL’s.'),
                Select::make('type')
                    ->label('Type')
                    ->options(CategoryType::class)
                    ->required()
                    ->default(CategoryType::function_area->value)
                    ->live(),
                Select::make('parent_id')
                    ->label('Bovenliggende categorie')
                    ->relationship('parent', 'name', fn (Builder $query, callable $get): Builder => $query->where('type', $get('type')))
                    ->getOptionLabelFromRecordUsing(fn (Category $record): string => $record->name)
                    ->searchable()
                    ->preload()
                    ->rules(fn (Get $get): array => filled($get('type')) ? [
                        Rule::exists('categories', 'id')->where('type', $get('type') instanceof CategoryType ? $get('type')->value : $get('type')),
                    ] : [])
                    ->helperText('Alleen categorieën van hetzelfde type zijn beschikbaar.'),
                Textarea::make('description')
                    ->label('Introductietekst')
                    ->helperText('Beschrijf kort welke vacatures bezoekers binnen deze categorie kunnen vinden. Gebruik unieke, nuttige tekst en vermijd het herhalen van zoekwoorden.')
                    ->rows(4)
                    ->nullable(),
                Textarea::make('seo_description')
                    ->label('SEO-omschrijving')
                    ->helperText('Optioneel. Maximaal 320 tekens; gebruik een concrete omschrijving voor zoekmachines.')
                    ->maxLength(320)
                    ->rows(3)
                    ->nullable(),
            ]);
    }
}
