<?php

namespace App\Filament\Resources\ManualPlacements\Pages;

use App\Actions\ManualPlacements\CancelManualPlacement;
use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\RecordManualPayment;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Enums\ManualPlacementStatus;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Support\Commerce\OrderPresentation;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use InvalidArgumentException;

class ViewManualPlacement extends ViewRecord
{
    protected static string $resource = ManualPlacementResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing([
            'company',
            'user',
            'orderItems',
            'manualPayments.recordedBy',
            'placementCredits.orderItem',
            'placementCredits.vacancy',
            'createdByStaff',
            'invoiceIssuedBy',
            'placementCreditsReleasedBy',
            'commercialNotifications',
        ]);
    }

    public function getTitle(): string
    {
        return $this->record->order_number;
    }

    public function getSubheading(): ?string
    {
        return OrderPresentation::manualPlacementWorkflowStatus($this->record)['label'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('draftVacancies')
                ->label('Conceptvacatures bekijken')
                ->color('gray')
                ->visible(fn (): bool => $this->record->manual_placement_status !== ManualPlacementStatus::Cancelled)
                ->url(fn (): string => VacancyResource::getUrl('index', [
                    'company_id' => $this->record->company_id,
                    'vacancy_status' => 'draft',
                ])),
            Action::make('vacancy')
                ->label('Nieuwe vacature maken')
                ->color('primary')
                ->visible(fn (): bool => $this->record->manual_placement_status !== ManualPlacementStatus::Cancelled)
                ->url(fn (): string => VacancyResource::getUrl('create', [
                    'company_id' => $this->record->company_id,
                    'manual_placement_id' => $this->record->getKey(),
                ])),

        ];
    }

    public function infolist(Schema $schema): Schema
    {
        $schema = parent::infolist($schema);
        $sections = $schema->getComponents();
        foreach ($sections as $section) {
            if ($section->getKey() !== 'manual-placement-operations') {
                continue;
            }

            $section->schema([
                ...$section->getChildComponents(),
                Section::make('Administratieve acties')
                    ->compact()
                    ->columnSpanFull()
                    ->columns(1)
                    ->schema([
                        Actions::make([$this->issueInvoiceAction()])->fullWidth(),
                        Actions::make([$this->releaseCreditsAction()])->fullWidth(),
                        Actions::make([$this->recordPaymentAction()])->fullWidth(),
                        Section::make('Annuleren')->compact()->collapsible()->collapsed()->schema([
                            Actions::make([$this->cancelAction()])->fullWidth(),
                        ])->visible(fn (): bool => auth()->user()?->can('manual_placements.cancel') ?? false),
                    ])
                    ->visible(fn (): bool => auth()->user()?->canAny(['manual_placements.issue_invoice', 'manual_placements.release_credits', 'manual_placements.record_payment', 'manual_placements.cancel']) ?? false),
            ]);
        }

        return $schema->components($sections);
    }

    private function issueInvoiceAction(): Action
    {
        return Action::make('issueInvoice')
            ->label('Factuur registreren')
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading('Factuur registreren')
            ->schema([
                TextInput::make('external_invoice_reference')->label('Externe factuurreferentie')->required()->maxLength(255),
                DatePicker::make('invoice_date')->label('Factuurdatum')->default(now())->required(),
                DatePicker::make('payment_due_date')->label('Vervaldatum')->default(now()->addDays(30))->afterOrEqual('invoice_date')->required(),
            ])
            ->authorize(fn (): bool => auth()->user()?->can('manual_placements.issue_invoice') ?? false)
            ->disabled(fn (): bool => $this->record->manual_placement_status !== ManualPlacementStatus::Draft
                || $this->record->invoice_issued_at !== null
                || filled($this->record->external_invoice_reference))
            ->tooltip(fn (): ?string => $this->record->manual_placement_status === ManualPlacementStatus::Draft
                && $this->record->invoice_issued_at === null
                && blank($this->record->external_invoice_reference)
                    ? null
                    : 'De factuur is al geregistreerd of de bestelling is gesloten.')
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
            });
    }

    private function releaseCreditsAction(): Action
    {
        return Action::make('releaseCredits')
            ->label('Credits vrijgeven')
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading('Credits vrijgeven')
            ->modalDescription('Bevestig dat de externe factuur is aangemaakt en verzonden. Betaling kan later apart worden geregistreerd.')
            ->authorize(fn (): bool => auth()->user()?->can('manual_placements.release_credits') ?? false)
            ->disabled(fn (): bool => ! $this->canReleaseCredits())
            ->tooltip(fn (): ?string => $this->releaseCreditsDisabledReason())
            ->action(function (): void {
                try {
                    $released = app(ReleaseManualPlacementCredits::class)->execute(auth()->user(), $this->record);
                    $this->record->refresh();
                    Notification::make()
                        ->title('Credits vrijgegeven')
                        ->body('Factuur openstaand en credits vrijgegeven blijven afzonderlijke statussen. Beschikbaar: '.$released->whereNull('vacancy_id')->count().'.')
                        ->success()
                        ->send();
                } catch (InvalidArgumentException $exception) {
                    Notification::make()->title('Credits niet vrijgegeven')->body($exception->getMessage())->danger()->send();
                }
            });
    }

    private function recordPaymentAction(): Action
    {
        return Action::make('recordPayment')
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
            ->disabled(fn (): bool => ! in_array($this->record->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true)
                || $this->record->manual_placement_status === ManualPlacementStatus::PaymentRecorded
                || $this->record->invoice_issued_at === null
                || blank($this->record->external_invoice_reference))
            ->tooltip(fn (): ?string => $this->record->manual_placement_status === ManualPlacementStatus::PaymentRecorded
                ? 'De betaling is al geregistreerd.'
                : (blank($this->record->external_invoice_reference) || $this->record->invoice_issued_at === null
                    ? 'Registreer eerst de externe factuur.'
                    : match ($this->record->manual_placement_status) {
                        ManualPlacementStatus::Draft => 'Registreer eerst de externe factuur.',
                        ManualPlacementStatus::Cancelled => 'De bestelling is geannuleerd.',
                        default => null,
                    }))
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
            });
    }

    private function cancelAction(): Action
    {
        return Action::make('cancelManualPlacement')
            ->label('Bestelling annuleren')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Handmatige bestelling annuleren')
            ->schema([
                Textarea::make('reason')->label('Interne reden')->required()->minLength(5)->maxLength(2000)->rows(4),
            ])
            ->authorize(fn (): bool => auth()->user()?->can('manual_placements.cancel') ?? false)
            ->disabled(fn (): bool => $this->record->placement_credits_released_at !== null
                || ! in_array($this->record->manual_placement_status, [ManualPlacementStatus::Draft, ManualPlacementStatus::InvoiceIssued], true)
                || $this->record->manualPayments()->exists())
            ->tooltip(fn (): ?string => $this->record->placement_credits_released_at !== null
                ? 'Een bestelling met vrijgegeven credits kan niet worden geannuleerd.'
                : ($this->record->manualPayments()->exists()
                    ? 'Bij een geregistreerde betaling is annuleren niet toegestaan.'
                    : ($this->record->manual_placement_status === ManualPlacementStatus::Cancelled
                        ? 'De bestelling is al geannuleerd.'
                        : null)))
            ->action(function (array $data): void {
                try {
                    app(CancelManualPlacement::class)->execute(auth()->user(), $this->record, $data['reason']);
                    $this->record->refresh();
                    Notification::make()->title('Bestelling geannuleerd')->success()->send();
                } catch (InvalidArgumentException $exception) {
                    Notification::make()->title('Annulering niet uitgevoerd')->body($exception->getMessage())->danger()->send();
                }
            });
    }

    private function canReleaseCredits(): bool
    {
        return $this->record->placement_credits_released_at === null
            && filled($this->record->external_invoice_reference)
            && $this->record->invoice_issued_at !== null
            && in_array($this->record->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true);
    }

    private function releaseCreditsDisabledReason(): ?string
    {
        if ($this->record->placement_credits_released_at !== null) {
            return 'De credits zijn al vrijgegeven.';
        }

        if ($this->record->manual_placement_status === ManualPlacementStatus::Cancelled) {
            return 'De bestelling is geannuleerd.';
        }

        if (blank($this->record->external_invoice_reference) || $this->record->invoice_issued_at === null) {
            return 'Registreer eerst de externe factuur.';
        }

        return null;
    }
}
