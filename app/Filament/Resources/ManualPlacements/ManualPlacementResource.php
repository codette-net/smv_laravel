<?php

namespace App\Filament\Resources\ManualPlacements;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\PackageType;
use App\Filament\Resources\ManualPlacements\Pages\CreateManualPlacement;
use App\Filament\Resources\ManualPlacements\Pages\ListManualPlacements;
use App\Filament\Resources\ManualPlacements\Pages\ViewManualPlacement;
use App\Models\Company;
use App\Models\Order;
use App\Models\Package;
use App\Models\User;
use App\Support\Commerce\Money;
use App\Support\Commerce\OrderPresentation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ManualPlacementResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'Handmatige plaatsingen';

    protected static ?string $modelLabel = 'handmatige plaatsing';

    protected static ?string $pluralModelLabel = 'handmatige plaatsingen';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocument;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'order_number';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('channel', OrderChannel::ManualInvoice->value)
            ->with(['company', 'user', 'orderItems', 'manualPayments', 'placementCredits']);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = static::getEloquentQuery()->needsManualPlacementAttention()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Handmatige plaatsingen die nog actie vragen';
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole(['super-admin', 'admin', 'editor']) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('manual_placements.create') ?? false;
    }

    public static function canView($record): bool
    {
        return auth()->user()?->hasAnyRole(['super-admin', 'admin', 'editor']) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Werkgever en pakket')
                ->description('Kies een bestaande werkgever en een bestaand pakket. Prijs, btw, duur en rechten worden op de order vastgelegd.')
                ->columns(2)
                ->schema([
                    Select::make('user_id')
                        ->label('Bevoegde werkgever')
                        ->options(fn (): array => User::query()
                            ->whereHas('companies')
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' ('.$user->email.')'])
                            ->all())
                        ->searchable()
                        ->preload()
                        ->live()
                        ->required(),
                    Select::make('company_id')
                        ->label('Bedrijf')
                        ->options(fn (Get $get): array => Company::query()
                            ->when($get('user_id'), fn (Builder $query, mixed $userId) => $query->where('user_id', $userId), fn (Builder $query) => $query->whereRaw('1 = 0'))
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->live()
                        ->disabled(fn (Get $get): bool => blank($get('user_id')))
                        ->required(),
                    Select::make('package_id')
                        ->label('Pakket')
                        ->options(fn (): array => Package::query()
                            ->where('package_type', PackageType::Placement->value)
                            ->where('is_active', true)
                            ->where('price_cents', '>', 0)
                            ->where('placement_quantity', '>', 0)
                            ->whereNotNull('vacancy_duration_days')
                            ->orderBy('sort_order')
                            ->orderBy('name')
                            ->get()
                            ->filter(fn (Package $package): bool => $package->hasApprovedPrice())
                            ->mapWithKeys(fn (Package $package): array => [$package->id => sprintf('%s · %s · %d dagen', $package->name, Money::format($package->price_cents, $package->currency), $package->vacancy_duration_days)])
                            ->all())
                        ->searchable()
                        ->preload()
                        ->required(),
                    TextInput::make('quantity')
                        ->label('Aantal plaatsingen')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(1)
                        ->required(),
                    Textarea::make('internal_commercial_note')
                        ->label('Interne commerciële notitie')
                        ->rows(4)
                        ->maxLength(5000)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Handmatige plaatsing')
                ->columns(2)
                ->schema([
                    TextEntry::make('order_number')->label('Referentie'),
                    TextEntry::make('workflow_status')
                        ->label('Werkstroom')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementWorkflowStatus($record)['label'])
                        ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementWorkflowStatus($record)['variant']))
                        ->badge(),
                    TextEntry::make('invoice_status')
                        ->label('Factuurstatus')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementInvoiceStatus($record)['label'])
                        ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementInvoiceStatus($record)['variant']))
                        ->badge(),
                    TextEntry::make('placement_release_status')
                        ->label('Plaatsingsrechten')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementReleaseStatus($record)['label'])
                        ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementReleaseStatus($record)['variant']))
                        ->badge(),
                    TextEntry::make('next_action')
                        ->label('Volgende stap')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementNextAction($record, auth()->user())['label'])
                        ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementNextAction($record, auth()->user())['variant']))
                        ->columnSpanFull(),
                    TextEntry::make('user.name')->label('Werkgever'),
                    TextEntry::make('company.name')->label('Bedrijf'),
                    TextEntry::make('orderItems')->label('Pakket')->state(fn (Order $record): string => $record->orderItems->map(fn ($item): string => sprintf('%d × %s', $item->quantity, $item->title_snapshot))->join(', ')),
                    TextEntry::make('total_cents')->label('Totaal incl. btw')->money(fn (Order $record): string => $record->currency),
                    TextEntry::make('external_invoice_reference')->label('Externe factuurreferentie')->placeholder('Nog niet geregistreerd'),
                    TextEntry::make('invoice_date')->label('Factuurdatum')->date()->placeholder('-'),
                    TextEntry::make('payment_due_date')->label('Vervaldatum')->date()->placeholder('-'),
                    TextEntry::make('createdByStaff.name')->label('Aangemaakt door')->placeholder('-'),
                    TextEntry::make('invoiceIssuedBy.name')->label('Factuur vrijgegeven door')->placeholder('-'),
                    TextEntry::make('internal_commercial_note')->label('Interne notitie')->placeholder('-')->columnSpanFull(),
                ]),
            Section::make('Betaling en plaatsingsrechten')
                ->columns(2)
                ->schema([
                    TextEntry::make('manualPayments')->label('Externe betaling')->state(fn (Order $record): string => $record->manualPayments->map(fn ($payment): string => sprintf('%s · %s · %s · geregistreerd door %s', $payment->payment_date?->format('d-m-Y') ?? '-', Money::format($payment->amount_cents, $payment->currency), $payment->external_reference, $payment->recordedBy?->name ?? 'verwijderde gebruiker'))->join('; '))->placeholder('Nog niet geregistreerd')->columnSpanFull(),
                    TextEntry::make('placement_credits_released_at')->label('Plaatsingsrechten vrijgegeven op')->dateTime()->placeholder('Niet vrijgegeven'),
                    TextEntry::make('placementCreditsReleasedBy.name')->label('Vrijgegeven door')->placeholder('-'),
                    TextEntry::make('placementCredits')->label('Rechten')->state(fn (Order $record): string => $record->placementCredits->map(fn ($credit): string => sprintf('%s #%d · %s', $credit->package_name_snapshot, $credit->grant_sequence, $credit->status()->getLabel()))->join('; '))->placeholder('Geen rechten vrijgegeven')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')->label('Referentie')->searchable()->sortable(),
                TextColumn::make('company.name')->label('Bedrijf')->searchable()->sortable(),
                TextColumn::make('user.name')->label('Werkgever')->searchable()->sortable(),
                TextColumn::make('workflow_status')
                    ->label('Werkstroom')
                    ->state(fn (Order $record): string => OrderPresentation::manualPlacementWorkflowStatus($record)['label'])
                    ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementWorkflowStatus($record)['variant']))
                    ->badge(),
                TextColumn::make('invoice_status')
                    ->label('Factuurstatus')
                    ->state(fn (Order $record): string => OrderPresentation::manualPlacementInvoiceStatus($record)['label'])
                    ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementInvoiceStatus($record)['variant']))
                    ->badge(),
                TextColumn::make('placement_release_status')
                    ->label('Rechten')
                    ->state(fn (Order $record): string => OrderPresentation::manualPlacementReleaseStatus($record)['label'])
                    ->color(fn (Order $record): string => self::filamentColor(OrderPresentation::manualPlacementReleaseStatus($record)['variant']))
                    ->badge(),
                TextColumn::make('external_invoice_reference')->label('Factuur')->searchable()->placeholder('-'),
                TextColumn::make('total_cents')->label('Totaal')->money(fn (Order $record): string => $record->currency)->sortable(),
                TextColumn::make('placement_credits_released_at')->label('Rechten vrijgegeven')->dateTime()->placeholder('-')->sortable(),
                TextColumn::make('created_at')->label('Aangemaakt')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('workflow')
                    ->label('Weergave')
                    ->options([
                        'needs_attention' => 'Te behandelen',
                        'all' => 'Alle',
                    ])
                    ->default('needs_attention')
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === 'needs_attention'
                        ? $query->needsManualPlacementAttention()
                        : $query),
                SelectFilter::make('manual_placement_status')->label('Status')->options(ManualPlacementStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListManualPlacements::route('/'),
            'create' => CreateManualPlacement::route('/create'),
            'view' => ViewManualPlacement::route('/{record}'),
        ];
    }

    private static function filamentColor(string $variant): string
    {
        return $variant === 'neutral' ? 'gray' : $variant;
    }
}
