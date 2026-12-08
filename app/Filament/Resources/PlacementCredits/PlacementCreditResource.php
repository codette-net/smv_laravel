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
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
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

    protected static ?int $navigationSort = 6;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'company',
            'vacancy',
            'order.payments',
            'orderItem',
            'events',
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plaatsingsrecht')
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
                    TextEntry::make('granted_at')->label('Toegekend')->dateTime(),
                    TextEntry::make('allocated_at')->label('Toegewezen')->dateTime()->placeholder('-'),
                    TextEntry::make('activated_at')->label('Geactiveerd')->dateTime()->placeholder('-'),
                    TextEntry::make('expires_at')->label('Verloopt')->dateTime()->placeholder('-'),
                    TextEntry::make('reversed_at')->label('Teruggedraaid')->dateTime()->placeholder('-'),
                    TextEntry::make('review_required_at')->label('Controle vereist sinds')->dateTime()->placeholder('-'),
                    TextEntry::make('review_reason')->label('Controlereden')->placeholder('-'),
                ]),
            Section::make('Auditgeschiedenis')
                ->schema([
                    TextEntry::make('events')
                        ->label('Gebeurtenissen')
                        ->state(fn (PlacementCredit $record): string => $record->events
                            ->map(fn ($event): string => sprintf(
                                '%s · %s · vacature %s · actor %s',
                                $event->occurred_at->toDateTimeString(),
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
            ->columns([
                TextColumn::make('company.name')->label('Bedrijf')->searchable()->sortable(),
                TextColumn::make('package_name_snapshot')->label('Pakket')->searchable(),
                TextColumn::make('status_display')
                    ->label('Status')
                    ->state(fn (PlacementCredit $record): PlacementCreditStatus => $record->status())
                    ->badge(),
                TextColumn::make('vacancy.title')->label('Vacature')->searchable()->placeholder('-'),
                TextColumn::make('order.order_number')->label('Bestelling')->searchable(),
                TextColumn::make('granted_at')->label('Toegekend')->dateTime()->sortable(),
                TextColumn::make('activated_at')->label('Actief vanaf')->dateTime()->placeholder('-')->sortable(),
                TextColumn::make('expires_at')->label('Verloopt')->dateTime()->placeholder('-')->sortable(),
            ])
            ->filters([
                SelectFilter::make('product_code')
                    ->label('Pakket')
                    ->options(['standard' => 'Standaard', 'superior' => 'Superior']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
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
