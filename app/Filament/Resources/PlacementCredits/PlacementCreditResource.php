<?php

namespace App\Filament\Resources\PlacementCredits;

use App\Enums\OrderChannel;
use App\Enums\PlacementCreditStatus;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PlacementCredits\Pages\ListPlacementCredits;
use App\Filament\Resources\PlacementCredits\Pages\ViewPlacementCredit;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Payment;
use App\Models\PlacementCredit;
use App\Support\Commerce\Money;
use App\Support\Commerce\PlacementCreditPresentation;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PlacementCreditResource extends Resource
{
    protected static ?string $model = PlacementCredit::class;

    protected static ?string $navigationLabel = 'Credits';

    protected static ?string $modelLabel = 'credit';

    protected static ?string $pluralModelLabel = 'credits';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyEuro;

    protected static string|\UnitEnum|null $navigationGroup = 'Commercieel';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'company',
            'vacancy',
            'order',
            'orderItem',
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Credit')->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextEntry::make('status_display')
                        ->label('Status')
                        ->state(fn (PlacementCredit $record): PlacementCreditStatus => $record->status())
                        ->badge(),
                    TextEntry::make('source_channel')
                        ->label('Kanaal van herkomst')
                        ->state(fn (PlacementCredit $record): string => self::sourceChannel($record)),
                    TextEntry::make('company.name')->label('Bedrijf'),
                    TextEntry::make('package_name_snapshot')->label('Pakket'),
                    TextEntry::make('product_code')->label('Productcode'),
                    TextEntry::make('duration_days_snapshot')->label('Duur')->suffix(' dagen'),
                    TextEntry::make('commercial_priority_snapshot')->label('Pakketprioriteit')->numeric(),
                    TextEntry::make('vacancy.title')
                        ->label('Vacature')
                        ->url(fn (PlacementCredit $record): ?string => $record->vacancy === null
                            ? null
                            : VacancyResource::getUrl('view', ['record' => $record->vacancy]))
                        ->placeholder('-'),
                    TextEntry::make('order.order_number')
                        ->label('Bronorder')
                        ->url(fn (PlacementCredit $record): ?string => $record->order === null
                            ? null
                            : ($record->order->isManualPlacement()
                                ? ManualPlacementResource::getUrl('view', ['record' => $record->order])
                                : OrderResource::getUrl('view', ['record' => $record->order]))),
                    TextEntry::make('orderItem.id')
                        ->label('Orderregel')
                        ->formatStateUsing(fn (?int $state, PlacementCredit $record): string => $record->orderItem === null
                            ? '-'
                            : sprintf(
                                '#%d · %d × %s · %s per stuk',
                                $record->orderItem->id,
                                $record->orderItem->quantity,
                                $record->orderItem->title_snapshot,
                                Money::format($record->orderItem->price_cents, $record->orderItem->currency),
                            )),
                    TextEntry::make('grant_sequence')->label('Grantnummer'),
                    TextEntry::make('granted_at')->label('Toegekend')->dateTime('d-m-Y H:i', timezone: config('app.timezone')),
                    TextEntry::make('allocated_at')->label('Toegewezen')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-'),
                    TextEntry::make('activated_at')->label('Geactiveerd')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-'),
                    TextEntry::make('expires_at')->label('Verloopt')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-'),
                    TextEntry::make('reversed_at')->label('Teruggedraaid')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-'),
                    TextEntry::make('review_required_at')->label('Controle vereist sinds')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-'),
                    TextEntry::make('review_reason')->label('Controlereden')->placeholder('-'),
                ]),
            Section::make('Auditgeschiedenis')
                ->schema([
                    TextEntry::make('events')
                        ->label('Gebeurtenissen')
                        ->state(fn (PlacementCredit $record): string => $record->events
                            ->map(fn ($event): string => sprintf(
                                '%s · %s · vacature %s · actor %s',
                                $event->occurred_at->timezone(config('app.timezone'))->format('d-m-Y H:i:s'),
                                $event->event_type->getLabel(),
                                $event->vacancy_id ?: '-',
                                $event->actor_user_id ?: 'systeem',
                            ))
                            ->join('; '))
                        ->placeholder('-'),
                ]),
            Section::make('Operationele controle')
                ->description('Een bevestigde financiële terugbetaling wijzigt de gekoppelde vacature niet automatisch.')
                ->visible(fn (PlacementCredit $record): bool => $record->status() === PlacementCreditStatus::RequiresReview)
                ->schema([
                    TextEntry::make('review_next_action')
                        ->label('Volgende stap')
                        ->state(fn (PlacementCredit $record): string => PlacementCreditPresentation::explanation($record)
                            .' Beoordeel de vacature handmatig en behoud de bestaande auditgeschiedenis; herstel, verleng of publiceer niet automatisch.')
                        ->color('warning'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('company.name')->label('Bedrijf')->wrap()->lineClamp(2)->searchable()->sortable(),
                TextColumn::make('package_name_snapshot')->label('Pakket')->searchable()->sortable(),
                TextColumn::make('status_display')
                    ->label('Status')
                    ->state(fn (PlacementCredit $record): PlacementCreditStatus => $record->status())
                    ->badge(),
                TextColumn::make('vacancy.title')->label('Vacature')->wrap()->lineClamp(2)->searchable()->placeholder('-'),
                TextColumn::make('order.order_number')->label('Bestelling')->limit(24)->tooltip(fn (PlacementCredit $record): ?string => $record->order?->order_number)->searchable(),
                TextColumn::make('created_at')->label('Aangemaakt')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->sortable(),
                TextColumn::make('allocated_at')->label('Toegewezen')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('granted_at')->label('Toegekend')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->sortable(),
                TextColumn::make('activated_at')->label('Actief vanaf')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-')->sortable(),
                TextColumn::make('expires_at')->label('Verloopt')->dateTime('d-m-Y H:i', timezone: config('app.timezone'))->placeholder('-')->sortable(),
            ])
            ->filters([
                SelectFilter::make('credit_status')->label('Status')->options(PlacementCreditStatus::class)
                    ->query(fn (Builder $query, array $data): Builder => self::filterStatus($query, $data['value'] ?? null)),
                SelectFilter::make('source_channel')->label('Bronkanaal')
                    ->options(['stripe' => 'Stripe', 'manual_invoice' => 'Handmatige factuur'])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('order', fn (Builder $orders): Builder => $orders->where('channel', $data['value'])) : $query),
                Filter::make('granted_range')->label('Toegekend op')
                    ->schema([DatePicker::make('from')->label('Vanaf'), DatePicker::make('until')->label('Tot en met')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('granted_at', '>=', Carbon::parse($date, config('app.timezone'))->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where('granted_at', '<=', Carbon::parse($date, config('app.timezone'))->endOfDay()->utc()))),
                SelectFilter::make('product_code')
                    ->label('Pakket')
                    ->options(['standard' => 'Standaard', 'superior' => 'Superior']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /** SQL equivalent of PlacementCredit::status(), including its precedence. */
    private static function filterStatus(Builder $query, ?string $status): Builder
    {
        if ($status === null || PlacementCreditStatus::tryFrom($status) === null) {
            return $query;
        }
        if ($status === 'reversed') {
            return $query->whereNotNull('reversed_at');
        }
        $query->whereNull('reversed_at');
        if ($status === 'requires_review') {
            return $query->whereNotNull('review_required_at');
        }
        $query->whereNull('review_required_at');
        if ($status === 'available') {
            return $query->whereNull('vacancy_id');
        }
        $query->whereNotNull('vacancy_id');
        if ($status === 'allocated') {
            return $query->whereNull('activated_at');
        }
        $query->whereNotNull('activated_at');
        if ($status === 'scheduled') {
            return $query->where('activated_at', '>', now());
        }
        $query->where('activated_at', '<=', now());

        return $status === 'expired'
            ? $query->where('expires_at', '<', now())
            : $query->where(fn (Builder $q): Builder => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
    }

    private static function sourceChannel(PlacementCredit $credit): string
    {
        $order = $credit->order;

        if ($order === null) {
            return 'Onbekende of ontbrekende bronorder';
        }

        if ($order->channel === OrderChannel::ManualInvoice) {
            return 'Handmatige factuur';
        }

        if ($order->channel === OrderChannel::Stripe) {
            $isAcceptanceFixture = $order->payments->contains(
                fn (Payment $payment): bool => data_get($payment->metadata, 'fixture') === true,
            );

            return $isAcceptanceFixture
                ? 'Acceptatie-fixture (testbetaling)'
                : 'Stripe';
        }

        return 'Onbekend kanaal';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlacementCredits::route('/'),
            'view' => ViewPlacementCredit::route('/{record}'),
        ];
    }
}
