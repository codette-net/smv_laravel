<?php

namespace App\Filament\Resources\ImportSources;

use App\Enums\ImportFormat;
use App\Enums\ImportMissingVacancyPolicy;
use App\Enums\ImportPublicationPolicy;
use App\Enums\ImportScheduleFrequency;
use App\Enums\ImportTransport;
use App\Models\ImportSource;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;

class ImportSourceForm
{
    private const REMOTE_TRANSPORTS = [ImportTransport::Http->value, ImportTransport::Api->value];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Algemeen')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label('Naam')->required()->maxLength(255),
                Select::make('company_id')->label('Bedrijf')->relationship('company', 'name')->required()->searchable()->preload(),
                Select::make('transport')->label('Transport')->options(ImportTransport::class)->required()->live(),
                Select::make('format')->label('Formaat')->options(ImportFormat::class)->required(),
                Toggle::make('is_active')->label('Actief')->helperText('De bron is ingeschakeld voor gebruik.')->default(true),
                Toggle::make('automatic_import_enabled')->label('Automatisch uitvoeren')->live()
                    ->visible(fn (Get $get): bool => self::isRemote($get('transport')))
                    ->helperText('Standaard uit. Alleen actieve, goedgekeurde externe bronnen met een standaardmapping worden ingepland.'),
                Select::make('schedule_frequency')->label('Frequentie')->options(ImportScheduleFrequency::class)
                    ->default(ImportScheduleFrequency::Hourly->value)
                    ->required(fn (Get $get): bool => $get('automatic_import_enabled') === true)
                    ->visible(fn (Get $get): bool => self::isRemote($get('transport')) && $get('automatic_import_enabled') === true),
                Toggle::make('uses_source_employers')->label('Werkgever per bronrecord oplossen')
                    ->helperText('Gebruik uitsluitend vooraf beoordeelde, brongebonden werkgeverkoppelingen. Er is geen terugval naar het standaardbedrijf.'),
                Toggle::make('preserves_existing_taxonomies')->label('Bestaande categorieën behouden')
                    ->helperText('Voeg gekoppelde categorieën toe zonder bestaande relaties te verwijderen.'),
                Toggle::make('uses_verified_snapshot_reconciliation')->label('Volledige snapshot veilig reconciliëren')->live()
                    ->helperText('Alleen een volledig gevalideerde en toegepaste feed mag ontbrekende vacatures markeren. Standaard uit.'),
                Toggle::make('allows_empty_verified_snapshot')->label('Lege snapshot uitdrukkelijk toegestaan')
                    ->visible(fn (Get $get): bool => $get('uses_verified_snapshot_reconciliation') === true)
                    ->helperText('Alleen inschakelen met een partnergarantie dat een lege feed volledig en legitiem is.'),
            ]),
            Section::make('Bron')->columns(2)->columnSpanFull()->schema([
                FileUpload::make('uploaded_source_path')
                    ->label('Bronbestand')
                    ->disk('local')
                    ->directory('imports/sources')
                    ->visibility('private')
                    ->storeFileNamesIn('uploaded_source_name')
                    ->acceptedFileTypes([
                        'application/json', 'text/json', 'application/xml', 'text/xml', 'text/csv', 'application/csv',
                        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->rules(['extensions:json,xml,csv,xlsx'])
                    ->maxSize(50 * 1024)
                    ->multiple(false)
                    ->downloadable(false)
                    ->openable(false)
                    ->previewable(false)
                    ->deleteUploadedFileUsing(fn (): null => null)
                    ->required(fn (Get $get, ?ImportSource $record): bool => self::isUpload($get('transport')) && blank(data_get($record?->configuration, 'source_path')))
                    ->visible(fn (Get $get): bool => self::isUpload($get('transport')))
                    ->helperText('Upload één JSON-, XML-, CSV- of XLSX-bestand (maximaal 50 MB). Het bestand wordt privé opgeslagen.')
                    ->columnSpanFull(),
                TextInput::make('endpoint_url')->label('Feed-URL of API-endpoint')->url()->maxLength(2048)
                    ->visible(fn (Get $get): bool => self::isRemote($get('transport')))
                    ->required(fn (Get $get): bool => self::isRemote($get('transport')))
                    ->helperText('De bron wordt alleen opgehaald wanneer je na opslaan bewust Bron analyseren kiest.')
                    ->columnSpanFull(),
                TextInput::make('record_path')->label('Recordpad')->maxLength(255)->placeholder('response.jobs.*')
                    ->helperText('Geeft aan waar de afzonderlijke vacatures in de bron staan. Bijvoorbeeld response.jobs.* bij een passende JSON-structuur; het juiste pad verschilt per feed.')
                    ->columnSpanFull(),
                Textarea::make('selection_rules')->label('Selectieregels (JSON)')->json()->rows(4)
                    ->helperText('Optionele regels die bepalen welke bronrecords worden verwerkt. Dit staat los van het koppelen van taxonomieën en categorieën.')
                    ->formatStateUsing(fn (?array $state): ?string => $state === null ? null : json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))
                    ->dehydrateStateUsing(fn (?string $state): ?array => filled($state) ? json_decode($state, true, 512, JSON_THROW_ON_ERROR) : null)
                    ->columnSpanFull(),
            ]),
            Section::make('Publicatiebeleid')->columns(2)->columnSpanFull()->schema([
                Select::make('publication_policy')
                    ->label('Nieuwe geïmporteerde vacatures')
                    ->options(ImportPublicationPolicy::class)
                    ->default(ImportPublicationPolicy::ReviewRequired->value)
                    ->required()
                    ->helperText('Dit geldt alleen voor nieuwe vacatures uit deze importbron. Handmatige vacatures blijven volledig redactioneel beheerd.'),
                Select::make('missing_vacancy_policy')
                    ->label('Ontbrekende advertenties')
                    ->options(ImportMissingVacancyPolicy::class)
                    ->default(ImportMissingVacancyPolicy::ReviewRequired->value)
                    ->required()
                    ->helperText('Automatisch offline wordt uitsluitend toegepast na een volledig geverifieerde snapshot; de vacature en historie blijven bewaard.'),
            ]),
            Section::make('Geavanceerde broninstellingen')
                ->description('Optionele technische instellingen voor deze bron; normaal kan dit leeg blijven.')
                ->collapsed()
                ->columnSpanFull()
                ->schema([
                    Textarea::make('advanced_configuration')->label('Configuratie (JSON)')->json()->rows(5)
                        ->helperText('Optionele UTM-instellingen voor externe sollicitatielinks staan onder application_attribution. Zonder instellingen gebruiken we de importbronslug als campagne.')
                        ->formatStateUsing(fn (?array $state): ?string => empty($state) ? null : json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))
                        ->dehydrateStateUsing(fn (?string $state): array => filled($state) ? json_decode($state, true, 512, JSON_THROW_ON_ERROR) : [])
                        ->columnSpanFull(),
                ]),
            Section::make('Beveiliging')->columnSpanFull()->schema([
                Textarea::make('credentials')->label('Inloggegevens (JSON)')->json()->rows(4)
                    ->visible(fn (Get $get): bool => self::isRemote($get('transport')))
                    ->helperText('Alleen nodig voor een beveiligde externe feed of API. Vul dit alleen in om nieuwe inloggegevens op te slaan; bestaande waarden worden nooit getoond.')
                    ->formatStateUsing(fn () => null)
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->dehydrateStateUsing(fn (string $state): array => json_decode($state, true, 512, JSON_THROW_ON_ERROR)),
                Toggle::make('approved_for_automatic_run')->label('Goedkeuren voor automatische imports')
                    ->helperText('Alleen relevant voor automatische externe productieruns; niet nodig voor een handmatig geüpload testbestand.')
                    ->visible(fn (Get $get): bool => self::isRemote($get('transport')) && (auth()->user()?->can('approve', ImportSource::class) ?? false))
                    ->dehydrated(false),
            ]),
        ]);
    }

    public static function prepareForFill(array $data): array
    {
        $configuration = is_array($data['configuration'] ?? null) ? $data['configuration'] : [];
        $data['uploaded_source_path'] = $configuration['source_path'] ?? null;
        $data['uploaded_source_name'] = $configuration['source_name'] ?? null;
        $data['advanced_configuration'] = Arr::except($configuration, ['source_path', 'source_name', 'sample_path']);
        $data['uses_source_employers'] = ($configuration['employer_resolution'] ?? null) === 'source_scoped';
        $data['preserves_existing_taxonomies'] = ($configuration['taxonomy_sync'] ?? null) === 'append';
        $data['uses_verified_snapshot_reconciliation'] = data_get($configuration, 'snapshot_reconciliation.enabled') === true;
        $data['allows_empty_verified_snapshot'] = data_get($configuration, 'snapshot_reconciliation.allow_empty') === true;
        $data['advanced_configuration'] = Arr::except($data['advanced_configuration'], ['employer_resolution', 'snapshot_reconciliation', 'taxonomy_sync']);
        unset($data['configuration']);

        return $data;
    }

    public static function prepareForSave(array $data, ?ImportSource $record = null): array
    {
        $existing = is_array($record?->configuration) ? $record->configuration : [];
        $configuration = is_array($data['advanced_configuration'] ?? null) ? $data['advanced_configuration'] : [];
        if ($data['uses_source_employers'] ?? false) {
            $configuration['employer_resolution'] = 'source_scoped';
        }
        unset($configuration['taxonomy_sync']);
        if ($data['preserves_existing_taxonomies'] ?? false) {
            $configuration['taxonomy_sync'] = 'append';
        }
        $snapshot = Arr::except(array_replace(
            (array) data_get($existing, 'snapshot_reconciliation'),
            (array) data_get($configuration, 'snapshot_reconciliation'),
        ), ['enabled', 'allow_empty']);
        unset($configuration['snapshot_reconciliation']);
        if ($data['uses_verified_snapshot_reconciliation'] ?? false) {
            $snapshot += ['enabled' => true, 'allow_empty' => (bool) ($data['allows_empty_verified_snapshot'] ?? false)];
        }
        if ($snapshot !== []) {
            $configuration['snapshot_reconciliation'] = $snapshot;
        }
        $path = $data['uploaded_source_path'] ?? data_get($existing, 'source_path');
        $name = $data['uploaded_source_name'] ?? data_get($existing, 'source_name');

        if (filled($path)) {
            $configuration['source_path'] = $path;
        }
        if (filled($name)) {
            $configuration['source_name'] = $name;
        }
        if (isset($existing['sample_path']) && ! isset($configuration['source_path'])) {
            $configuration['sample_path'] = $existing['sample_path'];
        }
        if (self::isUpload($data['transport'] ?? $record?->transport)) {
            $data['automatic_import_enabled'] = false;
        }

        $data['configuration'] = $configuration ?: null;
        unset($data['advanced_configuration'], $data['uploaded_source_path'], $data['uploaded_source_name'], $data['uses_source_employers'], $data['uses_verified_snapshot_reconciliation'], $data['allows_empty_verified_snapshot'], $data['preserves_existing_taxonomies']);

        return $data;
    }

    private static function isUpload(mixed $transport): bool
    {
        return ($transport instanceof ImportTransport ? $transport->value : $transport) === ImportTransport::Upload->value;
    }

    private static function isRemote(mixed $transport): bool
    {
        $value = $transport instanceof ImportTransport ? $transport->value : $transport;

        return in_array($value, self::REMOTE_TRANSPORTS, true);
    }
}
