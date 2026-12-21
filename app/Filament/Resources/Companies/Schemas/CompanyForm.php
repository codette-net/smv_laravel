<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\LogoDisplayMode;
use App\Models\Category;
use App\Models\Company;
use App\Support\Commerce\CommercialPriority;
use App\Support\Companies\SyncCompanyTaxonomy;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Algemeen')
                    ->columns(2)
                    ->schema([
                        Select::make('user_id')
                            ->label('Eigenaar')
                            ->relationship('user', 'name')
                            ->searchable()
                            ->preload(),
                        Select::make('status')
                            ->label('Status')
                            ->options(CompanyStatus::class)
                            ->required()
                            ->default(CompanyStatus::Draft->value),
                        Toggle::make('is_featured')
                            ->label('Uitgelicht')
                            ->default(false),
                        TextInput::make('name')
                            ->label('Naam')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('tagline')
                            ->label('Korte introductie (tagline)')
                            ->maxLength(255)
                            ->columnSpanFull()

                    ]),
                Section::make('Media')
                    ->description('Nieuwe uploads worden opgeslagen in de Media Library.')
                    ->columns(2)
                    ->schema([
                        Group::make([
                            SpatieMediaLibraryFileUpload::make('logo_media')
                                ->label('Logo')
                                ->collection('logo')
                                ->disk('public')
                                ->image()
                                ->panelLayout(fn (?Company $record): ?string => $record?->hasWideLogo() === false ? 'compact circle' : null)
                                ->maxSize(5120),
                            Select::make('logo_display_mode')
                                ->label('Logoweergave')
                                ->options(LogoDisplayMode::options())
                                ->default(LogoDisplayMode::Circle->value)
                                ->rule(Rule::enum(LogoDisplayMode::class))
                                ->required()
                                ->helperText(LogoDisplayMode::HELP),
                        ]),
                        SpatieMediaLibraryFileUpload::make('cover_media')
                            ->label('Omslagafbeelding')
                            ->collection('cover')
                            ->disk('public')
                            ->image()
                            ->maxSize(5120),
                    ]),
                Section::make('Bedrijfsbeschrijving')
                    ->schema([
                        RichEditor::make('description')
                            ->label('Beschrijving')
                            ->maxLength(10000)
                            ->toolbarButtons([
                                ['bold', 'italic', 'link'],
                                ['h2', 'h3'],
                                ['bulletList', 'orderedList'],
                                ['undo', 'redo'],
                            ])
                            ->helperText('Toegestaan: alinea’s, tussenkoppen, vet, cursief, lijsten en veilige links.')
                            ->extraInputAttributes(['style' => 'min-height: 25rem; overflow-y: auto;'])
                        ,
                    ])->columnSpanFull(),
                Section::make('Commerciële ranking')
                    ->description('Handmatige bedrijfsprioriteit voor in aanmerking komende vacatures. Dit wijzigt geen zichtbaarheid of publicatiestatus.')
                    ->schema([
                        TextInput::make('commercial_priority')
                            ->label('Bedrijfsprioriteit')
                            ->numeric()
                            ->integer()
                            ->minValue(CommercialPriority::MINIMUM)
                            ->maxValue(CommercialPriority::MAXIMUM)
                            ->default(0)
                            ->required(),
                    ]),
                Section::make('Contact')
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')
                            ->label('E-mailadres')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Telefoon')
                            ->tel()
                            ->maxLength(255),
                        TextInput::make('website')
                            ->label('Website')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('location')
                            ->label('Locatie')
                            ->maxLength(255),
                    ]),
                Section::make('Sociale media en extern')
                    ->columns(2)
                    ->schema([
                        TextInput::make('linkedin_url')
                            ->label('LinkedIn')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('facebook_url')
                            ->label('Facebook')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('instagram_url')
                            ->label('Instagram')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('video_url')
                            ->label('Video')
                            ->url()
                            ->maxLength(255),
                    ]),
                Section::make('Taxonomie')
                    ->schema([
                        self::taxonomySelect(
                            'companyCategories',
                            'Categorieën',
                            CategoryType::company_category,
                            'Bedrijfscategorieën blijven gescheiden van sectoren.',
                        ),
                        self::taxonomySelect(
                            'sectors',
                            'Sectoren',
                            CategoryType::sector,
                            'Selecteer de sectoren waarin dit bedrijf actief is. Dit staat los van de sectoren en functiegebieden van de vacatures.',
                        ),
                    ]),
            ]);
    }

    private static function taxonomySelect(string $relationship, string $label, CategoryType $type, string $helperText): Select
    {
        return Select::make($relationship)
            ->label($label)
            ->multiple()
            ->relationship(
                $relationship,
                'name',
                fn(Builder $query): Builder => $query->with('parent')->orderBy('name')->orderBy('id'),
            )
            ->getOptionLabelFromRecordUsing(fn(Category $record): string => $record->parent === null
                ? $record->name
                : $record->parent->name . ' — ' . $record->name)
            ->searchable()
            ->preload()
            ->nestedRecursiveRules([
                Rule::exists('categories', 'id')->where('type', $type->value),
            ])
            ->saveRelationshipsUsing(fn(Company $record, ?array $state) => app(SyncCompanyTaxonomy::class)($record, $type, $state))
            ->helperText($helperText);
    }
}
