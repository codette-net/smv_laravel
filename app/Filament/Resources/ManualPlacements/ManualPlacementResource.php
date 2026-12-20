<?php

namespace App\Filament\Resources\ManualPlacements;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\PackageType;
use App\Enums\PlacementCreditStatus;
use App\Filament\Resources\ManualPlacements\Pages\CreateManualPlacement;
use App\Filament\Resources\ManualPlacements\Pages\ListManualPlacements;
use App\Filament\Resources\ManualPlacements\Pages\ViewManualPlacement;
use App\Filament\Resources\PlacementCredits\PlacementCreditResource;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Company;
use App\Models\Order;
use App\Models\Package;
use App\Models\PlacementCredit;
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
use Illuminate\Support\HtmlString;

class ManualPlacementResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'Handmatige bestellingen';

    protected static ?string $modelLabel = 'handmatige bestelling';

    protected static ?string $pluralModelLabel = 'handmatige bestellingen';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocument;

    protected static string|\UnitEnum|null $navigationGroup = 'Commercieel';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'order_number';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('channel', OrderChannel::ManualInvoice->value)
            ->with(['company', 'orderItems'])
            ->withCount(['placementCredits as available_credit_count' => fn (Builder $credits): Builder => self::releasedAvailableCredits($credits)]);

        if (auth()->user()?->hasRole('editor') && ! auth()->user()?->hasAnyRole(['super-admin', 'admin'])) {
            $query->where('created_by_user_id', auth()->id());
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $user = auth()->user();
        $query = static::getEloquentQuery();

        $count = $user?->hasRole('editor') && ! $user?->hasAnyRole(['super-admin', 'admin'])
            ? $query->whereHas('placementCredits', fn (Builder $credits): Builder => self::releasedAvailableCredits($credits))->count()
            : $query->needsManualPlacementAttention()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return auth()->user()?->hasRole('editor') && ! auth()->user()?->hasAnyRole(['super-admin', 'admin'])
            ? 'Eigen bestellingen met nog beschikbare credits'
            : 'Facturen of credits die nog door een beheerder moeten worden behandeld';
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
        $user = auth()->user();

        return $user?->hasAnyRole(['super-admin', 'admin'])
            || ($user?->hasRole('editor') && $record->created_by_user_id === $user->id);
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
                        ->label('Aantal pakketten')
                        ->helperText('Het bestelde credit-aantal is het aantal pakketten × credits per pakket.')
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
            Section::make('Overzicht')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextEntry::make('order_number')->label('Bestelling')->copyable(),
                    TextEntry::make('company.name')->label('Bedrijf'),
                    TextEntry::make('createdByStaff.name')->label('Verantwoordelijke')->placeholder('-'),
                    TextEntry::make('user.name')->label('Werkgever'),
                    TextEntry::make('workflow_status')
                        ->label('Status')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementWorkflowStatus($record)['label'])
                        ->color('gray')
                        ->badge(),
                    TextEntry::make('invoice_status')
                        ->label('Factuurstatus')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementInvoiceStatus($record)['label'])
                        ->color('gray')
                        ->badge(),
                ]),
            Section::make('Bestelde producten')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextEntry::make('orderItems')
                        ->label('Pakketten en aantallen')->columnSpanFull()
                        ->state(fn (Order $record): string => $record->orderItems->map(fn ($item): string => sprintf(
                            '%d × %s · %s per pakket · %d credit(s) per pakket',
                            $item->quantity,
                            $item->title_snapshot,
                            Money::format($item->price_cents, $item->currency),
                            $item->placement_quantity_snapshot,
                        ))->join(', ')),
                    TextEntry::make('subtotal_cents')->label('Subtotaal excl. btw')->formatStateUsing(fn ($state, Order $record): string => Money::format((int) $state, $record->currency)),
                    TextEntry::make('vat_cents')->label('Btw-bedrag')->formatStateUsing(fn ($state, Order $record): string => Money::format((int) $state, $record->currency)),
                    TextEntry::make('vat_rate_basis_points')
                        ->label('Btw-tarief')
                        ->state(fn (Order $record): string => $record->vat_rate_basis_points === null
                            ? '-'
                            : rtrim(rtrim(number_format($record->vat_rate_basis_points / 100, 2, ',', '.'), '0'), ',').'%'),
                    TextEntry::make('total_cents')->label('Totaal incl. btw')->formatStateUsing(fn ($state, Order $record): string => Money::format((int) $state, $record->currency)),
                ]),
            Section::make('Operationele acties')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->key('manual-placement-operations')
                ->schema([
                    TextEntry::make('next_action')
                        ->label('Volgende stap')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementNextAction($record, auth()->user())['label'])
                        ->color('gray')
                        ->columnSpanFull(),
                ]),
            Section::make('Credits')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextEntry::make('placement_release_status')
                        ->label('Creditvrijgave')
                        ->state(fn (Order $record): string => OrderPresentation::manualPlacementReleaseStatus($record)['label'])
                        ->color('gray')
                        ->badge(),
                    TextEntry::make('expected_credit_quantity')
                        ->label('Credits volgens bestelling')
                        ->state(fn (Order $record): int => $record->orderItems->sum(
                            fn ($item): int => $item->quantity * $item->placement_quantity_snapshot,
                        )),
                    TextEntry::make('granted_credit_quantity')
                        ->label('Credits toegekend')
                        ->state(fn (Order $record): int => $record->placementCredits->count()),
                    TextEntry::make('available_credit_quantity')
                        ->label('Credits beschikbaar')
                        ->state(fn (Order $record): int => self::creditCount($record, [PlacementCreditStatus::Available])),
                    TextEntry::make('assigned_credit_quantity')
                        ->label('Credits gekoppeld')
                        ->state(fn (Order $record): int => self::creditCount($record, [PlacementCreditStatus::Allocated, PlacementCreditStatus::Scheduled])),
                    TextEntry::make('active_credit_quantity')
                        ->label('Credits actief')
                        ->state(fn (Order $record): int => self::creditCount($record, [PlacementCreditStatus::Active])),
                    TextEntry::make('other_credit_states')
                        ->label('Overige statussen')
                        ->state(fn (Order $record): string => self::otherCreditStates($record))
                        ->placeholder('Geen'),
                    TextEntry::make('placementCreditLinks')
                        ->label('Credits en gekoppelde vacatures')
                        ->state(fn (Order $record): HtmlString => self::placementCreditLinks($record))
                        ->html()
                        ->placeholder('Geen rechten vrijgegeven')
                        ->columnSpanFull(),
                ]),
            Section::make('Historie en techniek')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible()
                ->collapsed()
                ->extraAttributes(['class' => 'smv-order-history'])
                ->schema([
                    TextEntry::make('external_invoice_reference')->label('Externe factuurreferentie')->placeholder('Nog niet geregistreerd')->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('invoice_date')->label('Factuurdatum')->date('d-m-Y')->placeholder('-')->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('payment_due_date')->label('Vervaldatum')->date('d-m-Y')->placeholder('-')->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('manualPayments')->label('Externe betaling')->state(fn (Order $record): string => $record->manualPayments->map(fn ($payment): string => sprintf('%s · %s · %s · geregistreerd door %s', $payment->payment_date?->format('d-m-Y') ?? '-', Money::format($payment->amount_cents, $payment->currency), $payment->external_reference, $payment->recordedBy?->name ?? 'verwijderde gebruiker'))->join('; '))->placeholder('Nog niet geregistreerd')->columnSpanFull()->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('placement_credits_released_at')->label('Credits vrijgegeven op')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('Niet vrijgegeven'),
                    TextEntry::make('placementCreditsReleasedBy.name')->label('Vrijgegeven door')->placeholder('-')->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('invoiceIssuedBy.name')->label('Factuur geregistreerd door')->placeholder('-')->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('internal_commercial_note')->label('Interne notitie')->placeholder('-')->columnSpanFull()->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                    TextEntry::make('notification_history')
                        ->label('Operationele notificaties')
                        ->state(fn (Order $record): string => $record->commercialNotifications->map(fn ($notification): string => $notification->type->label().' · '.$notification->status->label())->join('; '))
                        ->placeholder('Geen notificaties')
                        ->columnSpanFull()
                        ->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company', 'orderItems']))
            ->defaultSort(function (Builder $query): Builder {
                if (auth()->user()?->hasRole('editor') && ! auth()->user()?->hasAnyRole(['super-admin', 'admin'])) {
                    return $query
                        ->orderByRaw('CASE WHEN manual_placement_status = ? THEN 4 WHEN EXISTS (SELECT 1 FROM placement_credits WHERE placement_credits.order_id = orders.id AND placement_credits.vacancy_id IS NULL AND placement_credits.reversed_at IS NULL AND placement_credits.review_required_at IS NULL AND NOT EXISTS (SELECT 1 FROM orders AS credit_source_order WHERE credit_source_order.id = placement_credits.order_id AND credit_source_order.channel = ? AND (credit_source_order.invoice_issued_at IS NULL OR credit_source_order.placement_credits_released_at IS NULL))) THEN 0 WHEN placement_credits_released_at IS NULL THEN 1 WHEN manual_placement_status = ? THEN 3 ELSE 2 END', [ManualPlacementStatus::Cancelled->value, OrderChannel::ManualInvoice->value, ManualPlacementStatus::PaymentRecorded->value])
                        ->orderByDesc('updated_at')
                        ->orderByDesc('created_at')
                        ->orderByDesc('id');
                }

                return $query
                    ->orderByRaw('CASE WHEN manual_placement_status = ? THEN 4 WHEN placement_credits_released_at IS NULL AND manual_placement_status = ? THEN 0 WHEN placement_credits_released_at IS NULL THEN 1 WHEN manual_placement_status = ? THEN 3 ELSE 2 END', [ManualPlacementStatus::Cancelled->value, ManualPlacementStatus::Draft->value, ManualPlacementStatus::PaymentRecorded->value])
                    ->orderByDesc('updated_at')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id');
            })
            ->columns([
                TextColumn::make('order_number')->label('Referentie')->limit(24)->tooltip(fn ($record): string => $record->order_number)->searchable()->sortable(),
                TextColumn::make('company.name')->label('Bedrijf')->wrap()->lineClamp(2)->searchable()->sortable(),
                TextColumn::make('orderItems')->wrap()->lineClamp(2)->width('16rem')
                    ->label('Pakket / credits besteld')
                    ->state(fn (Order $record): string => $record->orderItems->map(fn ($item): string => sprintf(
                        '%s · %d × %d credit(s)',
                        $item->title_snapshot,
                        $item->quantity,
                        $item->placement_quantity_snapshot,
                    ))->join(', ')),
                TextColumn::make('workflow_status')
                    ->label('Status')
                    ->state(fn (Order $record): string => OrderPresentation::manualPlacementWorkflowStatus($record)['label'])
                    ->color('gray')
                    ->badge(),
                TextColumn::make('invoice_status')
                    ->label('Factuurstatus')
                    ->state(fn (Order $record): string => OrderPresentation::manualPlacementInvoiceStatus($record)['label'])
                    ->color('gray')
                    ->badge(),
                TextColumn::make('placement_release_status')
                    ->label('Creditvrijgave')
                    ->state(fn (Order $record): string => OrderPresentation::manualPlacementReleaseStatus($record)['label'])
                    ->color('gray')
                    ->badge(),
                TextColumn::make('available_credit_count')
                    ->label('Credits beschikbaar')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('external_invoice_reference')
                    ->label('Factuurreferentie')->limit(24)->tooltip(fn (Order $record): ?string => $record->external_invoice_reference)
                    ->searchable()->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('-')
                    ->visible(fn (): bool => auth()->user()?->hasAnyRole(['super-admin', 'admin']) ?? false),
                TextColumn::make('total_cents')->label('Totaal')->alignEnd()->formatStateUsing(fn ($state, Order $record): string => Money::format((int) $state, $record->currency))->sortable(),
                TextColumn::make('placement_credits_released_at')->label('Vrijgegeven')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Aangemaakt op')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('workflow')
                    ->label('Overzicht')
                    ->options([
                        'needs_admin_action' => 'Te behandelen door beheerder',
                        'sales_handoff' => 'Mijn verkooporders',
                        'credits_available' => 'Credits beschikbaar',
                        'payment_outstanding' => 'Betaling openstaand',
                        'completed' => 'Voltooid',
                        'cancelled' => 'Geannuleerd',
                        'all' => 'Alle statussen',
                    ])
                    ->default(fn (): string => auth()->user()?->hasRole('editor') ? 'sales_handoff' : 'needs_admin_action')
                    ->query(fn (Builder $query, array $data): Builder => self::applyWorkflowFilter($query, $data['value'] ?? null)),
                SelectFilter::make('manual_placement_status')->label('Status')->options(ManualPlacementStatus::class),
                SelectFilter::make('company_id')
                    ->label('Bedrijf')
                    ->relationship('company', 'name')
                    ->searchable(),
                SelectFilter::make('invoice_state')
                    ->label('Factuurstatus')
                    ->options([
                        'not_registered' => 'Niet geregistreerd',
                        'issued' => 'Factuur geregistreerd',
                        'paid' => 'Betaling geregistreerd',
                        'cancelled' => 'Geannuleerd',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::applyInvoiceFilter($query, $data['value'] ?? null)),
                SelectFilter::make('release_state')
                    ->label('Creditvrijgave')
                    ->options(['not_released' => 'Niet vrijgegeven', 'released' => 'Vrijgegeven'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'not_released' => $query->whereNull('placement_credits_released_at'),
                        'released' => $query->whereNotNull('placement_credits_released_at'),
                        default => $query,
                    }),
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

    private static function applyWorkflowFilter(Builder $query, ?string $filter): Builder
    {
        return match ($filter) {
            'needs_admin_action' => $query->needsManualPlacementAttention(),
            'sales_handoff' => $query->where('manual_placement_status', '<>', ManualPlacementStatus::Cancelled->value),
            'credits_available' => $query->whereHas('placementCredits', fn (Builder $credits): Builder => self::releasedAvailableCredits($credits)),
            'payment_outstanding' => $query->whereNotNull('placement_credits_released_at')
                ->where('manual_placement_status', ManualPlacementStatus::InvoiceIssued->value),
            'completed' => $query->whereNotNull('placement_credits_released_at')
                ->where('manual_placement_status', ManualPlacementStatus::PaymentRecorded->value),
            'cancelled' => $query->where('manual_placement_status', ManualPlacementStatus::Cancelled->value),
            default => $query,
        };
    }

    private static function applyInvoiceFilter(Builder $query, ?string $filter): Builder
    {
        return match ($filter) {
            'not_registered' => $query->where('manual_placement_status', ManualPlacementStatus::Draft->value),
            'issued' => $query->where('manual_placement_status', ManualPlacementStatus::InvoiceIssued->value),
            'paid' => $query->where('manual_placement_status', ManualPlacementStatus::PaymentRecorded->value),
            'cancelled' => $query->where('manual_placement_status', ManualPlacementStatus::Cancelled->value),
            default => $query,
        };
    }

    private static function releasedAvailableCredits(Builder $query): Builder
    {
        return $query->available()->whereDoesntHave('order', fn (Builder $orders): Builder => $orders
            ->where('channel', OrderChannel::ManualInvoice->value)
            ->where(function (Builder $manual): void {
                $manual->whereNull('invoice_issued_at')
                    ->orWhereNull('placement_credits_released_at');
            }));
    }

    /** @param array<int, PlacementCreditStatus> $statuses */
    private static function creditCount(Order $order, array $statuses): int
    {
        return $order->placementCredits
            ->filter(fn (PlacementCredit $credit): bool => in_array($credit->status(), $statuses, true))
            ->count();
    }

    private static function otherCreditStates(Order $order): string
    {
        $primaryStatuses = [
            PlacementCreditStatus::Available,
            PlacementCreditStatus::Allocated,
            PlacementCreditStatus::Scheduled,
            PlacementCreditStatus::Active,
        ];

        return $order->placementCredits
            ->groupBy(fn (PlacementCredit $credit): string => $credit->status()->value)
            ->reject(fn ($credits, string $status): bool => in_array(PlacementCreditStatus::from($status), $primaryStatuses, true))
            ->map(fn ($credits, string $status): string => PlacementCreditStatus::from($status)->getLabel().': '.$credits->count())
            ->values()
            ->join(' · ');
    }

    private static function placementCreditLinks(Order $order): HtmlString
    {
        $items = $order->placementCredits
            ->map(function (PlacementCredit $credit): string {
                $creditUrl = e(PlacementCreditResource::getUrl('view', ['record' => $credit]));
                $creditLink = sprintf(
                    '<a href="%s">Credit #%d · %s</a>',
                    $creditUrl,
                    $credit->getKey(),
                    e($credit->status()->getLabel()),
                );

                if ($credit->vacancy === null) {
                    return $creditLink;
                }

                $vacancyUrl = e(VacancyResource::getUrl('view', ['record' => $credit->vacancy]));
                $vacancyLink = sprintf(
                    '<a href="%s">V-%d · %s</a>',
                    $vacancyUrl,
                    $credit->vacancy->getKey(),
                    e($credit->vacancy->title),
                );

                return $creditLink.' · '.$vacancyLink;
            })
            ->join('<br>');

        return new HtmlString($items);
    }
}
