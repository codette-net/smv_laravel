<?php

namespace App\Filament\Resources\Vacancies\Pages;

use App\Actions\Placements\AllocatePlacementCredit;
use App\Enums\OrderChannel;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Actions\MakeManualCopyAction;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Order;
use App\Models\PlacementCredit;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use InvalidArgumentException;

class ViewVacancy extends ViewRecord
{
    protected static string $resource = VacancyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MakeManualCopyAction::make(),
            Action::make('allocatePlacementCredit')
                ->label('Credit koppelen')
                ->color('success')
                ->disabled(fn (): bool => ! $this->hasAvailableCredits())
                ->tooltip(fn (): ?string => $this->hasAvailableCredits()
                    ? null
                    : 'Voor dit bedrijf is geen vrijgegeven, passend credit beschikbaar.')
                ->requiresConfirmation()
                ->modalHeading('Credit koppelen')
                ->schema([
                    Select::make('placement_credit_id')
                        ->label('Beschikbaar credit')
                        ->helperText('Alleen vrijgegeven credits van dit bedrijf zijn beschikbaar. Een manual Order wordt niet automatisch aan deze vacature gekoppeld.')
                        ->options(function (): array {
                            $preferredOrderId = $this->preferredManualPlacementOrderId();

                            return PlacementCredit::query()
                                ->available()
                                ->where('company_id', $this->record->company_id)
                                ->when($this->record->placement_package, fn ($query, $package) => $query->where('product_code', $package->value))
                                ->where(function ($query): void {
                                    $query->whereDoesntHave('order', fn ($orders) => $orders
                                        ->where('channel', OrderChannel::ManualInvoice->value)
                                        ->where(function ($unreleased): void {
                                            $unreleased->whereNull('invoice_issued_at')
                                                ->orWhereNull('placement_credits_released_at');
                                        }));
                                })
                                ->with('order')
                                ->when($preferredOrderId !== null, fn ($query) => $query->orderByRaw('CASE WHEN order_id = ? THEN 0 ELSE 1 END', [$preferredOrderId]))
                                ->orderBy('granted_at')
                                ->get()
                                ->mapWithKeys(fn (PlacementCredit $credit): array => [
                                    $credit->id => sprintf(
                                        '%s #%d · %d dagen · %s',
                                        $credit->package_name_snapshot,
                                        $credit->grant_sequence,
                                        $credit->duration_days_snapshot,
                                        $credit->order?->order_number ?? 'bronorder onbekend',
                                    ),
                                ])
                                ->all();
                        })
                        ->required(),
                ])
                ->authorize(fn (): bool => auth()->user()?->can('manual_placements.allocate') ?? false)
                ->visible(fn (): bool => $this->record->source === VacancySource::Manual
                    && $this->record->status === VacancyStatus::Draft
                    && ! $this->record->placementCredits()->exists())
                ->action(function (array $data): void {
                    try {
                        app(AllocatePlacementCredit::class)->executeForStaff(
                            auth()->user(),
                            PlacementCredit::query()->findOrFail((int) $data['placement_credit_id']),
                            $this->record,
                        );
                        $this->record->refresh();
                        Notification::make()
                            ->title('Credit gekoppeld')
                            ->body('Het credit is aan deze vacature gekoppeld. Open Bewerken om de vacature bij geschiktheid direct te publiceren.')
                            ->success()
                            ->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->title('Plaatsingsrecht niet toegewezen')->body($exception->getMessage())->danger()->send();
                    }
                }),
            EditAction::make(),
        ];
    }

    private function preferredManualPlacementOrderId(): ?int
    {
        $placementId = request()->query('manual_placement_id');

        if (! is_string($placementId) || preg_match('/\A[1-9][0-9]*\z/', $placementId) !== 1) {
            return null;
        }

        $order = Order::query()->find((int) $placementId);

        if ($order === null
            || ! $order->isManualPlacement()
            || $order->company_id !== $this->record->company_id
            || $order->invoice_issued_at === null
            || $order->placement_credits_released_at === null) {
            return null;
        }

        return (int) $order->getKey();
    }

    private function hasAvailableCredits(): bool
    {
        return PlacementCredit::query()
            ->available()
            ->where('company_id', $this->record->company_id)
            ->when($this->record->placement_package, fn ($query, $package) => $query->where('product_code', $package->value))
            ->whereDoesntHave('order', fn ($orders) => $orders
                ->where('channel', OrderChannel::ManualInvoice->value)
                ->where(function ($unreleased): void {
                    $unreleased->whereNull('invoice_issued_at')
                        ->orWhereNull('placement_credits_released_at');
                }))
            ->exists();
    }
}
