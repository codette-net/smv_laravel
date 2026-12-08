<?php

namespace App\Filament\Resources\Vacancies\Pages;

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Pages\Concerns\SynchronizesVacancyTaxonomies;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Models\Company;
use App\Models\Order;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyPublicationEligibility;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateVacancy extends CreateRecord
{
    use SynchronizesVacancyTaxonomies;

    protected static string $resource = VacancyResource::class;

    public static function authorizedCompanyIdFromRequest(): ?int
    {
        $companyId = self::validatedQueryId(request()->query('company_id'));
        $user = auth()->user();

        if ($companyId === null || $user === null || ! $user->can('create', Vacancy::class)) {
            return null;
        }

        $company = Company::query()->find($companyId);

        return $company !== null && $user->can('view', $company)
            ? (int) $company->getKey()
            : null;
    }

    public static function manualPlacementContextFromRequest(): ?string
    {
        $companyId = self::authorizedCompanyIdFromRequest();
        $placementId = self::authorizedManualPlacementIdFromRequest($companyId);

        if ($placementId === null || $companyId === null) {
            return null;
        }

        $order = Order::query()->find($placementId);

        if ($order === null) {
            return null;
        }

        return sprintf(
            'Deze conceptvacature wordt voorbereid voor bestelling %s (%s). De bestelling koppelt geen vacature; Sales koppelt een beschikbaar credit later afzonderlijk.',
            $order->order_number,
            $order->manual_placement_status?->getLabel() ?? 'status onbekend',
        );
    }

    public static function authorizedManualPlacementIdFromRequest(?int $companyId = null): ?int
    {
        $placementId = self::validatedQueryId(request()->query('manual_placement_id'));
        $companyId ??= self::authorizedCompanyIdFromRequest();
        $user = auth()->user();

        if ($placementId === null || $companyId === null || $user === null) {
            return null;
        }

        $order = Order::query()->find($placementId);

        return $order !== null
            && $order->isManualPlacement()
            && $order->company_id === $companyId
            && $user->can('view', $order)
                ? (int) $order->getKey()
                : null;
    }

    private static function validatedQueryId(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = (string) $value;

        if (preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    protected function afterCreate(): void
    {
        $this->syncTaxonomies($this->record);
        app(RecordCommercialNotification::class)->vacancyPublished($this->record->refresh());
    }

    protected function getRedirectUrl(): string
    {
        $manualPlacementId = self::authorizedManualPlacementIdFromRequest((int) $this->record->company_id);

        return $manualPlacementId === null
            ? parent::getRedirectUrl()
            : VacancyResource::getUrl('view', [
                'record' => $this->record,
                'manual_placement_id' => $manualPlacementId,
            ]);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (auth()->user()?->hasRole('editor') && ($data['status'] ?? VacancyStatus::Draft->value) !== VacancyStatus::Draft->value) {
            throw ValidationException::withMessages(['data.status' => 'Een redacteur maakt een vacature eerst als concept aan.']);
        }

        if (($data['source'] ?? VacancySource::Manual->value) === VacancySource::Manual->value
            && filled($data['placement_package'] ?? null)
            && ($data['status'] ?? null) === VacancyStatus::Active->value) {
            throw ValidationException::withMessages(['data.status' => VacancyPublicationEligibility::EDITOR_BLOCKED_MESSAGE]);
        }

        return $data;
    }
}
