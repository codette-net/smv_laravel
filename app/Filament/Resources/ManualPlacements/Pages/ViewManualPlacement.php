<?php

namespace App\Filament\Resources\ManualPlacements\Pages;

use App\Actions\ManualPlacements\CancelManualPlacement;
use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\RecordManualPayment;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Enums\ManualPlacementStatus;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Filament\Resources\Vacancies\VacancyResource;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use InvalidArgumentException;

class ViewManualPlacement extends ViewRecord
{
    protected static string $resource = ManualPlacementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issueInvoice')
                ->label('Factuurgegevens registreren')
                ->requiresConfirmation()
                ->modalHeading('Factuurgegevens registreren')
                ->schema([
                    TextInput::make('external_invoice_reference')->label('Externe factuurreferentie')->required()->maxLength(255),
                    DatePicker::make('invoice_date')->label('Factuurdatum')->default(now())->required(),
                    DatePicker::make('payment_due_date')->label('Vervaldatum')->default(now()->addDays(30))->afterOrEqual('invoice_date')->required(),
                ])
                ->authorize(fn (): bool => auth()->user()?->can('manual_placements.issue_invoice') ?? false)
                ->visible(fn (): bool => $this->record->manual_placement_status === ManualPlacementStatus::Draft)
                ->action(function (array $data): void {
                    try {
                        app(IssueManualInvoice::class)->execute(
                            auth()->user(),
                            $this->record,
                            $data['external_invoice_reference'],
                            Carbon::parse($data['invoice_date']),
                            Carbon::parse($data['payment_due_date']),
                        );
                        $this->record->refresh();
                        Notification::make()->title('Factuurgegevens opgeslagen')->success()->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->title('Factuurgegevens niet opgeslagen')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('releaseCredits')
                ->label('Plaatsingsrechten vrijgeven')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Plaatsingsrechten vrijgeven')
                ->modalDescription('Bevestig dat de externe factuur is aangemaakt en verzonden. De factuur blijft openstaand totdat een betaling apart wordt geregistreerd.')
                ->authorize(fn (): bool => auth()->user()?->can('manual_placements.release_credits') ?? false)
                ->visible(fn (): bool => $this->record->placement_credits_released_at === null
                    && in_array($this->record->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true))
                ->action(function (): void {
                    try {
                        app(ReleaseManualPlacementCredits::class)->execute(auth()->user(), $this->record);
                        $this->record->refresh();
                        Notification::make()->title('Plaatsingsrechten vrijgegeven')->body('Factuur openstaand en plaatsingsrechten vrijgegeven blijven afzonderlijke statussen.')->success()->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->title('Plaatsingsrechten niet vrijgegeven')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('recordPayment')
                ->label('Betaling registreren')
                ->requiresConfirmation()
                ->modalHeading('Externe betaling registreren')
                ->schema([
                    DatePicker::make('payment_date')->label('Betaaldatum')->default(now())->required(),
                    TextInput::make('amount_cents')->label('Bedrag in eurocenten')->numeric()->integer()->default(fn (): int => $this->record->total_cents)->required(),
                    TextInput::make('currency')->label('Valuta')->default(fn (): string => $this->record->currency)->length(3)->required(),
                    TextInput::make('external_reference')->label('Externe betalingsreferentie')->required()->maxLength(255),
                    Textarea::make('internal_note')->label('Interne notitie')->rows(3)->maxLength(2000),
                ])
                ->authorize(fn (): bool => auth()->user()?->can('manual_placements.record_payment') ?? false)
                ->visible(fn (): bool => in_array($this->record->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true))
                ->action(function (array $data): void {
                    try {
                        app(RecordManualPayment::class)->execute(
                            auth()->user(),
                            $this->record,
                            Carbon::parse($data['payment_date']),
                            (int) $data['amount_cents'],
                            $data['currency'],
                            $data['external_reference'],
                            $data['internal_note'] ?? null,
                        );
                        $this->record->refresh();
                        Notification::make()->title('Betaling geregistreerd')->success()->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->title('Betaling niet geregistreerd')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('cancelManualPlacement')
                ->label('Handmatige plaatsing annuleren')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Handmatige plaatsing annuleren')
                ->schema([
                    Textarea::make('reason')->label('Interne reden')->required()->minLength(5)->maxLength(2000)->rows(4),
                ])
                ->authorize(fn (): bool => auth()->user()?->can('manual_placements.cancel') ?? false)
                ->visible(fn (): bool => $this->record->placement_credits_released_at === null
                    && in_array($this->record->manual_placement_status, [ManualPlacementStatus::Draft, ManualPlacementStatus::InvoiceIssued], true)
                    && ! $this->record->manualPayments()->exists())
                ->action(function (array $data): void {
                    try {
                        app(CancelManualPlacement::class)->execute(auth()->user(), $this->record, $data['reason']);
                        $this->record->refresh();
                        Notification::make()->title('Handmatige plaatsing geannuleerd')->success()->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->title('Annulering niet uitgevoerd')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('vacancy')
                ->label('Vacature aanmaken')
                ->url(fn (): string => VacancyResource::getUrl('create', ['company_id' => $this->record->company_id]))
                ->openUrlInNewTab(),
        ];
    }
}
