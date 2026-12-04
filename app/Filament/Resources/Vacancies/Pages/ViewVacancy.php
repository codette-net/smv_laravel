<?php

namespace App\Filament\Resources\Vacancies\Pages;

use App\Actions\Placements\AllocatePlacementCredit;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Actions\MakeManualCopyAction;
use App\Filament\Resources\Vacancies\VacancyResource;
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
                ->label('Plaatsingsrecht toewijzen')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Plaatsingsrecht toewijzen')
                ->schema([
                    Select::make('placement_credit_id')
                        ->label('Beschikbaar plaatsingsrecht')
                        ->options(fn (): array => PlacementCredit::query()
                            ->available()
                            ->where('company_id', $this->record->company_id)
                            ->when($this->record->placement_package, fn ($query, $package) => $query->where('product_code', $package->value))
                            ->orderBy('granted_at')
                            ->get()
                            ->mapWithKeys(fn (PlacementCredit $credit): array => [$credit->id => sprintf('%s #%d · %d dagen', $credit->package_name_snapshot, $credit->grant_sequence, $credit->duration_days_snapshot)])
                            ->all())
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
                        Notification::make()->title('Plaatsingsrecht toegewezen')->success()->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()->title('Plaatsingsrecht niet toegewezen')->body($exception->getMessage())->danger()->send();
                    }
                }),
            EditAction::make(),
        ];
    }
}
