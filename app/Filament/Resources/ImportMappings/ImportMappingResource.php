<?php

namespace App\Filament\Resources\ImportMappings;

use App\Filament\Resources\ImportMappings\Pages\CreateImportMapping;
use App\Filament\Resources\ImportMappings\Pages\EditImportMapping;
use App\Filament\Resources\ImportMappings\Pages\ListImportMappings;
use App\Filament\Resources\ImportMappings\Pages\PreviewImportMapping;
use App\Imports\Mapping\DestinationRegistry;
use App\Imports\Mapping\MappingCompletion;
use App\Imports\Mapping\SourceFieldOptions;
use App\Models\ImportMapping;
use App\Models\ImportSource;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ImportMappingResource extends Resource
{
    protected static ?string $model = ImportMapping::class;

    protected static ?string $navigationLabel = 'Importmapping';

    protected static string|UnitEnum|null $navigationGroup = 'Imports';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mappingprofiel')->columns(2)->columnSpanFull()->schema([
                Select::make('import_source_id')->label('Importbron')->relationship('importSource', 'name')->required()->live()->searchable(),
                TextInput::make('name')->label('Naam')->required()->default('Standaard mapping'),
                Toggle::make('is_active')->label('Actief')->default(true), Toggle::make('is_default')->label('Standaardmapping')->default(true),
            ]),
            Section::make('Veldkoppelingen')->description('Koppel minimaal de verplichte bronreferentie en vacaturetitel. Leeg laten betekent niet mappen. Gebruik bij een HTTP/API-bron eerst “Bronvelden vernieuwen” op de importbron.')->columnSpanFull()->schema([
                Repeater::make('fields')->relationship()->orderColumn('position')->schema([
                    Select::make('destination_key')->label('SMV-veld')->options(fn () => collect(app(DestinationRegistry::class)->all())->mapWithKeys(fn ($item) => [$item->key => "{$item->group}: {$item->label}"])->all())->required()->searchable()->live()
                        ->helperText(fn (Get $get): ?string => $get('destination_key') === 'source_reference' ? 'Unieke referentie uit de bron. Hiermee herkent SMV dezelfde vacature bij een volgende import.' : null),
                    Select::make('operation')->label('Bewerking')->options(['direct' => 'Direct koppelen', 'default' => 'Vaste waarde', 'combine' => 'Velden combineren', 'transform' => 'Transformeren'])->required()->live()
                        ->helperText(fn (Get $get): ?string => match ($get('operation')) {
                            'direct' => 'Neem de waarde rechtstreeks over uit één bronveld.',
                            'default' => 'Gebruik voor iedere vacature uit deze bron dezelfde vaste waarde.',
                            'combine' => 'Voeg meerdere bronvelden samen tot één SMV-veld.',
                            'transform' => 'Zet een bronwaarde eerst om, bijvoorbeeld een datum, boolean of salarisperiode.',
                            default => null,
                        }),
                    Select::make('source_paths')->label('Bronveld(en)')->multiple()->searchable()->options(function (Get $get): array {
                        $source = ImportSource::find($get('../../import_source_id'));

                        return $source ? app(SourceFieldOptions::class)->for($source) : [];
                    })
                        ->placeholder(function (Get $get): string {
                            $source = ImportSource::find($get('../../import_source_id'));

                            return $source && app(SourceFieldOptions::class)->for($source) === []
                                ? 'Nog geen bronvelden beschikbaar'
                                : 'Kies één of meer bronvelden';
                        })
                        ->noSearchResultsMessage('Geen passend bronveld gevonden.')
                        ->helperText(function (Get $get): ?string {
                            $source = ImportSource::find($get('../../import_source_id'));
                            if (! $source || app(SourceFieldOptions::class)->for($source) !== []) {
                                return null;
                            }

                            return 'Analyseer eerst de importbron. Status: '.app(SourceFieldOptions::class)->stateFor($source).'.';
                        })
                        ->visible(fn (Get $get) => $get('operation') !== 'default'),
                    TextInput::make('configuration.value')->label('Standaardwaarde')->visible(fn (Get $get) => $get('operation') === 'default'),
                    Select::make('configuration.transform')->label('Transformatie')->options(['trim' => 'Spaties verwijderen', 'string' => 'Tekst', 'integer' => 'Geheel getal', 'boolean' => 'Boolean', 'date' => 'Datum', 'annual_salary_to_monthly' => 'Jaarsalaris naar maand', 'compensation_text_min' => 'Compensatietekst: minimumbedrag', 'compensation_text_max' => 'Compensatietekst: maximumbedrag', 'compensation_text_currency' => 'Compensatietekst: valuta', 'compensation_text_period' => 'Compensatietekst: periode'])->live()->visible(fn (Get $get) => $get('operation') === 'transform'),
                    Select::make('configuration.number_format')->label('Bedragformaat')
                        ->options(['auto' => 'Alleen eenduidige bedragen', 'decimal_dot' => 'Punt als decimaal (4,000.00)', 'decimal_comma' => 'Komma als decimaal (4.000,00)'])
                        ->default('auto')
                        ->helperText('Kies een vast formaat alleen op basis van de bronafspraak. Bedragen worden in hele valuta-eenheden opgeslagen.')
                        ->visible(fn (Get $get) => in_array($get('destination_key'), ['vacancy.salary_min', 'vacancy.salary_max', 'vacancy.rate_min', 'vacancy.rate_max'], true) || str_starts_with((string) $get('configuration.transform'), 'compensation_text_')),
                    TextInput::make('configuration.separator')->label('Scheidingsteken')->default("\n\n")->visible(fn (Get $get) => $get('operation') === 'combine'),
                ])
                    ->itemLabel(function (array $state): string {
                        $destination = $state['destination_key'] ?? null;

                        return $destination && isset(app(DestinationRegistry::class)->all()[$destination])
                            ? app(DestinationRegistry::class)->all()[$destination]->label
                            : 'Nieuwe veldkoppeling';
                    })
                    ->columns(2)
                    ->addActionLabel('Veld koppelen')
                    ->defaultItems(0)
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Naam')->searchable(), TextColumn::make('importSource.name')->label('Importbron'), TextColumn::make('completion')->label('Status')->state(fn (ImportMapping $record) => app(MappingCompletion::class)->for($record))->badge(), TextColumn::make('fields_count')->counts('fields')->label('Velden'), TextColumn::make('updated_at')->label('Bijgewerkt')->dateTime()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListImportMappings::route('/'), 'create' => CreateImportMapping::route('/create'), 'edit' => EditImportMapping::route('/{record}/edit'), 'preview' => PreviewImportMapping::route('/{record}/preview')];
    }
}
