<?php

namespace App\Filament\Resources\Vacancies\Schemas;

use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancyCardImageSource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Pages\CreateVacancy;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\Category;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyCompensationInput;
use App\Support\Vacancies\VacancyPublicationEligibility;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\SpatieTagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class VacancyForm
{
    public static function configure(Schema $schema): Schema
    {
        $requiresMetadata = static function (string $prefix, Get $get, ?Vacancy $record): bool {
            if (blank($get($prefix . '_min')) && blank($get($prefix . '_max'))) {
                return false;
            }
            if ($record === null) {
                return true;
            }
            foreach (['_min', '_max', '_currency', '_period'] as $suffix) {
                $value = $get($prefix . $suffix);
                $value = $value instanceof \BackedEnum ? $value->value : $value;
                if (!is_scalar($value) && $value !== null) {
                    return true;
                }
                if ((string)$value !== (string)$record->getRawOriginal($prefix . $suffix)) {
                    return true;
                }
            }

            return false;
        };

        return $schema
            ->columns(['default' => 1, 'xl' => 2])
            ->components([
                Section::make('Algemeen')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Functietitel')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('location')
                            ->label('Locatie')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Select::make('company_id')
                            ->label('Bedrijf')
                            ->relationship('company', 'name')
                            ->searchable()
                            ->default(fn(?Vacancy $record): ?int => $record === null
                                ? CreateVacancy::authorizedCompanyIdFromRequest()
                                : null)
                            ->required()
                            ->ColumnSpanFull(),

                        Select::make('application_mode')
                            ->label('Sollicitatiemethode')
                            ->options(ApplicationMode::class)
                            ->required()
                            ->default(ApplicationMode::Internal->value)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('application_email')
                            ->label('Sollicitatie e-mailadres')
                            ->email(fn(Get $get): bool => self::applicationModeIs($get, ApplicationMode::Email))
                            ->maxLength(255)
                            ->visible(fn(Get $get): bool => self::applicationModeIs($get, ApplicationMode::Email))
                            ->required(fn(Get $get, ?Vacancy $record): bool => self::applicationModeIs($get, ApplicationMode::Email) && !self::incompleteLegacyDraft($get, $record))
                            ->columnSpanFull(),
                        TextInput::make('application_url')
                            ->label('Externe sollicitatielink')
                            ->url(fn(Get $get): bool => self::applicationModeIs($get, ApplicationMode::External))
                            ->rule('url:http,https', fn(Get $get): bool => self::applicationModeIs($get, ApplicationMode::External))
                            ->maxLength(2048)
                            ->visible(fn(Get $get): bool => self::applicationModeIs($get, ApplicationMode::External))
                            ->required(fn(Get $get, ?Vacancy $record): bool => self::applicationModeIs($get, ApplicationMode::External) && !self::incompleteLegacyDraft($get, $record))
                            ->columnSpanFull(),
                        Toggle::make('is_featured')
                            ->label('Uitgelichte opmaak (handmatig)')
                            ->helperText('Alleen opmaak, geen rankingbonus. Een actieve credit met uitgelicht voordeel levert deze opmaak automatisch; de pakketprioriteit bepaalt de commerciële voorsprong.')
                            ->default(false),
                        Toggle::make('is_filled')
                            ->label('Vervuld')
                            ->default(false),
                    ]),

                Section::make('Taxonomie en tags')
                    ->description('Gebruik vaste taxonomieën voor filterbare vacaturekenmerken en tags alleen voor vrije, beschrijvende onderwerpen.')
                    ->columns(2)
                    ->schema([
                        ...self::taxonomyFields(),
                        SpatieTagsInput::make('tags')
                            ->label('Tags')
                            ->placeholder('Bijvoorbeeld AI, CRM of B2B')
                            ->helperText('Gebruik geen tags voor dienstverband, werklocatie, senioriteit of functiegebied.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Credits en publicatie')
                    ->description(fn(?Vacancy $record): string => self::publicationGuidance($record))
                    ->columns(2)
                    ->schema([
                        Placeholder::make('placement_credit_summary')
                            ->label('Creditstatus')
                            ->content(fn(?Vacancy $record): string => $record === null
                                ? 'Geen credit gekoppeld. Sla deze vacature op als concept. Na factuurregistratie en vrijgave kan Sales een bedrijfscredit koppelen.'
                                : app(VacancyPublicationEligibility::class)->creditSummary($record))
                            ->columnSpanFull(),
                        Select::make('status')
                            ->label('Status')
                            // Remount the native select when publication changes its options.
                            ->extraInputAttributes(fn(?Vacancy $record, Select $component): array => [
                                'wire:key' => 'vacancy-status-' . ($record?->status->value ?? 'new') . '-' . implode('-', array_keys($component->getOptions())),
                            ])
                            ->options(fn(?Vacancy $record): array => collect(VacancyStatus::cases())
                                ->reject(function (VacancyStatus $status) use ($record): bool {
                                    // Keeping the current state is editing, not a new publication.
                                    if ($status === $record?->status || !auth()->user()?->hasRole('editor')) {
                                        return false;
                                    }

                                    if ($status === VacancyStatus::Pending && $record?->status !== VacancyStatus::Pending) {
                                        return true;
                                    }

                                    return $status === VacancyStatus::Active
                                        && ($record === null || !app(VacancyPublicationEligibility::class)->canEditorPublish($record, $record->status));
                                })
                                ->mapWithKeys(fn(VacancyStatus $status): array => [
                                    $status->value => $status === VacancyStatus::Active && $record?->status !== VacancyStatus::Active && auth()->user()?->hasRole('editor')
                                        ? 'Publiceren'
                                        : $status->getLabel(),
                                ])
                                ->all())
                            ->required()
                            ->default(VacancyStatus::Draft->value)
                            ->helperText(fn(?Vacancy $record): ?string => auth()->user()?->hasRole('editor')
                            && $record?->status !== VacancyStatus::Active
                            && ($record === null || !app(VacancyPublicationEligibility::class)->canEditorPublish($record, $record->status))
                                ? app(VacancyPublicationEligibility::class)->editorBlockMessage($record)
                                : null),
                        DateTimePicker::make('published_at')
                            ->label('Publiceren op')
                            ->helperText('Laat leeg om bij de status Gepubliceerd direct te publiceren. Kies een toekomstig moment om de vacature later automatisch zichtbaar te maken.'),
                        DateTimePicker::make('expires_at')->label('Verloopt op')
                            ->helperText('Na dit moment is de vacature niet meer publiek actief.'),
                        DateTimePicker::make('deadline_at')
                            ->label('Solliciteren mogelijk tot')
                            ->helperText('Dit is een exact datum- en tijdstip in de applicatietijdzone (UTC). Vanaf dit moment kunnen kandidaten niet meer solliciteren en is de vacature niet meer publiek zichtbaar.')
                            ->default(fn(?Vacancy $record) => $record !== null && SelectedLegacyVacancyMigration::isDraftFirst($record) ? null : now()->addMonths(2)),
                    ]),
                Section::make('Kaartafbeelding')
                    ->columns(2)
                    ->schema([
                        Select::make('card_image_source')
                            ->label('Afbeeldingsbron')
                            ->options(VacancyCardImageSource::options())
                            ->default(VacancyCardImageSource::Auto->value)
                            ->placeholder('Bestaande weergave')
                            ->required(fn (?Vacancy $record): bool => $record === null || $record->card_image_source !== null)
                            ->selectablePlaceholder(fn (?Vacancy $record): bool => $record !== null && $record->card_image_source === null)
                            ->rule(Rule::enum(VacancyCardImageSource::class))
                            ->helperText(VacancyCardImageSource::HELP),
                        SpatieMediaLibraryFileUpload::make('vacancy_cover')
                            ->label('Eigen vacatureafbeelding')
                            ->collection(Vacancy::COVER_COLLECTION)
                            ->disk('public')
                            ->visibility('public')
                            ->image()
                            ->acceptedFileTypes(Vacancy::IMAGE_MIME_TYPES)
                            ->maxSize(Vacancy::IMAGE_MAX_KB)
                            ->helperText('JPG, PNG of WebP, maximaal 5 MB. U kunt de afbeelding bewaren terwijl u een andere bron gebruikt.'),
                    ]),
                Section::make('Promotiebanner')
                    ->description('Redactionele promotie: een actieve banner staat bovenaan bij Aanbevolen, binnen de bestaande filters en publieke zichtbaarheid. Geen betaald bannerproduct of automatisch Superior-voordeel. Expliciete sortering blijft leidend.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('promotional_banner_enabled')
                            ->label('Toon als promotiebanner')
                            ->default(false)
                            ->live(),
                        TextInput::make('promotional_banner_text')
                            ->label('Korte promotietekst')
                            ->maxLength(255)
                            ->visible(fn(Get $get): bool => (bool)$get('promotional_banner_enabled'))
                            ->columnSpanFull(),
                        DateTimePicker::make('promotional_banner_starts_at')
                            ->label('Start banner (UTC)')
                            ->visible(fn(Get $get): bool => (bool)$get('promotional_banner_enabled')),
                        DateTimePicker::make('promotional_banner_ends_at')
                            ->label('Einde banner (UTC)')
                            ->after('promotional_banner_starts_at')
                            ->visible(fn(Get $get): bool => (bool)$get('promotional_banner_enabled')),
                        SpatieMediaLibraryFileUpload::make('promotional_banner_media')
                            ->label('Bannerafbeelding')
                            ->collection('promotional-banner')
                            ->image()
                            ->maxSize(5120)
                            ->helperText('Optioneel. Zonder bannerafbeelding wordt de bestaande bedrijfsafbeelding gebruikt.')
                            ->visible(fn(Get $get): bool => (bool)$get('promotional_banner_enabled'))
                            ->columnSpanFull(),
                    ]),
                Section::make('Vacaturetekst')
                    ->columnSpanFull()
                    ->schema([
                        RichEditor::make('description')
                            ->extraAttributes(['class' => 'smv-vacancy-description'])
                            ->label('Beschrijving')
                            ->required(fn(Get $get, ?Vacancy $record): bool => !self::incompleteLegacyDraft($get, $record))
                            ->minLength(fn(Get $get, ?Vacancy $record): ?int => self::incompleteLegacyDraft($get, $record) ? null : 50)
                            ->maxLength(20000)
                            ->toolbarButtons([
                                ['bold', 'italic', 'link'],
                                ['h2', 'h3'],
                                ['bulletList', 'orderedList'],
                                ['undo', 'redo'],
                            ])
                            ->helperText('Toegestaan: alinea’s, tussenkoppen, vet, cursief, lijsten en veilige links.')
                            ->columnSpanFull(),
                    ]),

                Section::make('Salaris — loondienst')
                    ->description('Vul het oorspronkelijke bedrag, de valuta en de periode in. Kies de salarisbasis als die bekend is. Het maandfilter neemt ook jaarsalarissen mee.')
                    ->columns(2)
                    ->schema([
                        Placeholder::make('compensation_searchability')
                            ->label('Zoekbaarheid vergoeding')
                            ->content(fn(?Vacancy $record): string => app(VacancyCompensationInput::class)->searchabilityMessage($record))
                            ->columnSpanFull(),
                        TextInput::make('salary_min')
                            ->label('Salaris vanaf')
                            ->numeric()
                            ->integer()
                            ->minValue(1),
                        TextInput::make('salary_max')
                            ->label('Salaris tot')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->gte('salary_min'),
                        TextInput::make('salary_currency')
                            ->required(fn(Get $get, ?Vacancy $record): bool => $requiresMetadata('salary', $get, $record))
                            ->label('Salarisvaluta')
                            ->maxLength(3)
                            ->rules(['nullable', 'alpha:ascii', 'size:3'])
                            ->placeholder('EUR')
                            ->default('EUR')
                            ->dehydrateStateUsing(fn(?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                        Select::make('salary_period')
                            ->required(fn(Get $get, ?Vacancy $record): bool => $requiresMetadata('salary', $get, $record))
                            ->label('Salarisperiode')
                            ->options(CompensationPeriod::class)
                            ->placeholder('Niet opgegeven'),
                        Select::make('salary_basis')
                            ->label('Salarisbasis')
                            ->options(SalaryBasis::class)
                            ->placeholder('Niet opgegeven')
                            ->helperText('Kies alleen FTE wanneer het bedrag aantoonbaar een bruto fulltime-equivalent is. Fulltime betekent niet automatisch 40 uur.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Tarief — freelance / ZZP')
                    ->description('Een tarief is de vergoeding voor een zelfstandige, geen bruto werknemerssalaris. Salaris en tarief worden afzonderlijk bewaard.')
                    ->collapsible()
                    ->collapsed(fn(?Vacancy $record): bool => $record?->rate_min === null && $record?->rate_max === null)
                    ->columns(2)
                    ->schema([
                        TextInput::make('rate_min')
                            ->label('Tarief vanaf')
                            ->numeric()
                            ->integer()
                            ->minValue(1),
                        TextInput::make('rate_max')
                            ->label('Tarief tot')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->gte('rate_min'),
                        TextInput::make('rate_currency')
                            ->required(fn(Get $get, ?Vacancy $record): bool => $requiresMetadata('rate', $get, $record))
                            ->helperText('EUR is een voorbeeld, geen standaardwaarde. Vul de werkelijke valuta in; het publieke bedragfilter vergelijkt alleen expliciete EUR-bedragen.')
                            ->label('Tariefvaluta')
                            ->maxLength(3)
                            ->rules(['nullable', 'alpha:ascii', 'size:3'])
                            ->placeholder('EUR')
                            ->dehydrateStateUsing(fn(?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                        Select::make('rate_period')
                            ->required(fn(Get $get, ?Vacancy $record): bool => $requiresMetadata('rate', $get, $record))
                            ->label('Tariefperiode')
                            ->options(CompensationPeriod::class)
                            ->placeholder('Niet opgegeven'),
                    ]),
//                Section::make('Solliciteren')
//                    ->description('De gekozen manier bepaalt welke bestemming bezoekers op de vacaturepagina zien.')
//                    ->columns(2)
//                    ->schema([
//
//                    ]),
                Section::make('SEO')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        Placeholder::make('seo_guidance')
                            ->label('Automatische zoekmachinegegevens')
                            ->content('Vul de werkelijke werklocatie in als die bekend is. De advertentielocatie kan hiervan afwijken. Alleen vacatures met voldoende gegevens kunnen als JobPosting worden gemarkeerd.'),
                        TextInput::make('workplace_city')
                            ->label('Werkelijke werkplaats')
                            ->maxLength(255),
                        TextInput::make('workplace_country')
                            ->label('Werkland (landcode)')
                            ->helperText('Gebruik de landcode van de werkplaats, bijvoorbeeld NL of BE.')
                            ->length(2)
                            ->regex('/^[A-Z]{2}$/'),
                        Placeholder::make('remote_seo_guidance')
                            ->label('Volledig op afstand')
                            ->content('Als dit klopt, zet in de vacaturetekst: Deze functie is volledig remote. Je werkt uitsluitend vanuit Nederland.'),
                    ]),
                Section::make('Import en bron')
                    ->collapsible()
                    ->collapsed()
                    ->description(fn(?Vacancy $record): string => $record !== null && SelectedLegacyVacancyMigration::isDraftFirst($record)
                        ? 'Deze vacature is eenmalig uit WordPress overgenomen. Je kunt de inhoud hier bewerken; opnieuw importeren overschrijft je wijzigingen niet.'
                        : 'Deze vacature wordt beheerd door een externe feed. Geïmporteerde velden kunnen bij een volgende import worden overschreven. Voor permanente redactionele controle is een afzonderlijke handmatige vacature nodig.')
                    ->columns(2)
                    ->visible(fn(?Vacancy $record): bool => $record?->import_source_id !== null)
                    ->schema([
                        Select::make('import_source_id')
                            ->label('Importbron')
                            ->relationship('importSource', 'name')
                            ->disabled(),
                        TextInput::make('source_reference')
                            ->label('Bronreferentie')
                            ->disabled(),
                        TextInput::make('reference')
                            ->label('Interne referentie')
                            ->disabled(),
                        DateTimePicker::make('missing_since')
                            ->label('Ontbreekt sinds')
                            ->disabled(),
                        DateTimePicker::make('source_offlined_at')
                            ->label('Automatisch offline sinds')
                            ->disabled(),
                    ]),
            ]);
    }

    private static function applicationModeIs(Get $get, ApplicationMode $mode): bool
    {
        $state = $get('application_mode');

        return $state === $mode || $state === $mode->value;
    }

    private static function incompleteLegacyDraft(Get $get, ?Vacancy $record): bool
    {
        return $record !== null && SelectedLegacyVacancyMigration::isDraftFirst($record)
            && in_array($get('status'), [VacancyStatus::Draft, VacancyStatus::Draft->value], true);
    }

    /** @return array<int, Select> */
    private static function taxonomyFields(): array
    {
        return [
            self::taxonomyField('employment_type_categories', 'Dienstverband', CategoryType::employment_type)
                ->placeholder('Niet opgegeven')
                ->helperText('Kies alleen bevestigde dienstverbanden. Vermeld indien bekend ook fulltime of parttime bij loondienst.'),
            self::taxonomyField('workplace_categories', 'Werklocatie', CategoryType::workplace),
            self::taxonomyField('sector_categories', 'Sector', CategoryType::sector),
            self::taxonomyField('function_area_categories', 'Functiegebied', CategoryType::function_area),
            self::taxonomyField('experience_categories', 'Ervaring', CategoryType::experience),
            self::taxonomyField('qualification_categories', 'Opleidingsniveau', CategoryType::qualification),
        ];
    }

    private static function taxonomyField(string $name, string $label, CategoryType $type): Select
    {
        return Select::make($name)
            ->label($label)
            ->multiple()
            ->options(fn(): array => Category::query()
                ->where('type', $type->value)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->preload()
            ->nestedRecursiveRules([
                Rule::exists('categories', 'id')->where('type', $type->value),
            ])
            ->dehydrated(false);
    }

    private static function publicationGuidance(?Vacancy $vacancy): string
    {
        $guidance = app(VacancyPublicationEligibility::class)->publicationGuidance($vacancy);
        $manualContext = $vacancy === null ? CreateVacancy::manualPlacementContextFromRequest() : null;

        return filled($manualContext) ? "{$guidance} {$manualContext}" : $guidance;
    }
}
