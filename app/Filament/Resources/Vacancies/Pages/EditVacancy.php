<?php

namespace App\Filament\Resources\Vacancies\Pages;

use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Actions\MakeManualCopyAction;
use App\Filament\Resources\Vacancies\Pages\Concerns\SynchronizesVacancyTaxonomies;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\Company;
use App\Support\Vacancies\VacancyPublicationEligibility;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditVacancy extends EditRecord
{
    use SynchronizesVacancyTaxonomies;

    protected static string $resource = VacancyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MakeManualCopyAction::make(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $this->syncTaxonomies($this->record);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);

        // A cover is saved through the media relationship. Media-only changes do
        // not run the vacancy model's publication and credit hooks.
        if (array_diff(array_keys($record->getDirty()), ['card_image_source']) === []) {
            if ($record->isDirty('card_image_source')) {
                $record->saveQuietly();
            }

            return $record;
        }

        return parent::handleRecordUpdate($record, $data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('company_id', $data)
            && (! is_scalar($data['company_id']) || (int) $data['company_id'] !== (int) $this->record->getRawOriginal('company_id'))) {
            if (! is_string($data['company_id']) && ! is_int($data['company_id'])) {
                throw ValidationException::withMessages(['data.company_id' => 'Selecteer een geldig bedrijf.']);
            }

            $company = Company::query()->find($data['company_id']);

            if ($company === null || ! auth()->user()?->can('view', $company)) {
                throw ValidationException::withMessages(['data.company_id' => 'Je mag deze vacature niet aan het gekozen bedrijf koppelen.']);
            }

            if ($this->record->placementCredits()->exists()) {
                throw ValidationException::withMessages(['data.company_id' => 'Wijzig het bedrijf niet zolang een credit aan deze vacature is gekoppeld.']);
            }
        }

        $publishing = ($data['status'] ?? $this->record->status->value) === VacancyStatus::Active->value;
        $wasActive = $this->record->status === VacancyStatus::Active;

        if ($publishing && ! $wasActive) {
            $candidate = clone $this->record;
            $candidate->fill($data);
            $eligibility = app(VacancyPublicationEligibility::class);
            if (SelectedLegacyVacancyMigration::isDraftFirst($candidate)) {
                if (! auth()->user()?->hasAnyRole(['admin', 'super-admin'])) {
                    throw ValidationException::withMessages(['data.status' => 'Een beheerder moet deze legacyvacature afzonderlijk goedkeuren.']);
                }
                if (($reason = app(SelectedLegacyVacancyMigration::class)->publicationBlockReason($candidate)) !== null) {
                    throw ValidationException::withMessages(['data.status' => $reason]);
                }
            }

            if (($candidate->source === VacancySource::Manual)
                && ($candidate->placement_package !== null || $this->record->status === VacancyStatus::Draft)
                && ! $eligibility->hasEligibleCredit($candidate)) {
                throw ValidationException::withMessages(['data.status' => $eligibility::EDITOR_BLOCKED_MESSAGE]);
            }

            if (auth()->user()?->hasRole('editor') && ! $eligibility->canEditorPublish($candidate, $this->record->status)) {
                throw ValidationException::withMessages(['data.status' => $eligibility->editorBlockMessage($candidate)]);
            }
        }

        if (auth()->user()?->hasRole('editor')
            && $this->record->status !== VacancyStatus::Pending
            && ($data['status'] ?? null) === VacancyStatus::Pending->value) {
            throw ValidationException::withMessages(['data.status' => 'Een redacteur kan alleen een door de werkgever ingediende vacature beoordelen.']);
        }

        if ($this->record->source_offlined_at !== null
            && ($data['status'] ?? null) === VacancyStatus::Archived->value) {
            $data['source_offlined_at'] = null;
        }

        return $data;
    }
}
