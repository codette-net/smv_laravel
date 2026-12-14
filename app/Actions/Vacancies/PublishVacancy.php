<?php

namespace App\Actions\Vacancies;

use App\Enums\VacancyStatus;
use App\Imports\VacancyImportRunner;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\BulkPublicationEligibility;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PublishVacancy
{
    public function __construct(private readonly BulkPublicationEligibility $eligibility) {}

    /** Returns a safe skip reason, or null on success. */
    public function execute(User $actor, int $id): ?string
    {
        Gate::forUser($actor)->authorize('bulkPublish', Vacancy::class);

        // Share the runner's source lock, including its missing/restored reconciliation phase.
        $sourceId = Vacancy::withTrashed()->whereKey($id)->value('import_source_id');
        $sourceLock = $sourceId === null ? null : Cache::lock(VacancyImportRunner::sourceLockKey((int) $sourceId), VacancyImportRunner::SOURCE_LOCK_SECONDS);
        if ($sourceLock !== null && ! $sourceLock->get()) {
            return 'De importbron wordt al verwerkt. Probeer opnieuw nadat de import is afgerond.';
        }

        try {
            return DB::transaction(function () use ($actor, $id, $sourceId): ?string {
                $vacancy = Vacancy::withTrashed()->lockForUpdate()->find($id);

                if ($vacancy === null) {
                    return 'De vacature bestaat niet meer.';
                }

                if ($vacancy->import_source_id !== $sourceId) {
                    return 'De importbron is gewijzigd. Beoordeel de vacature opnieuw.';
                }

                Gate::forUser($actor)->authorize('update', $vacancy);
                $vacancy->setRelation('company', $vacancy->company()->lockForUpdate()->first());
                $vacancy->setRelation('importSource', $vacancy->importSource()->lockForUpdate()->first());
                $credits = $vacancy->placementCredits()->lockForUpdate()->get();
                foreach ($credits as $credit) {
                    $credit->setRelation('order', $credit->order()->lockForUpdate()->first());
                }
                $vacancy->setRelation('placementCredits', $credits);

                if (($reason = $this->eligibility->reason($vacancy)) !== null) {
                    return $reason;
                }

                $previous = $vacancy->status;
                // Model hooks own publication timestamps, mail intents and idempotent credit activation.
                $vacancy->status = VacancyStatus::Active;
                $vacancy->save();

                activity('vacancy-publication')->performedOn($vacancy)->causedBy($actor)
                    ->event('published')->withProperties([
                        'previous_status' => $previous->value,
                        'import_source_id' => $vacancy->import_source_id,
                        'publication_path' => $vacancy->import_source_id === null ? 'staff_moderation_or_credit' : 'administrative_import_review',
                    ])->log('Vacature gepubliceerd via bulkbeoordeling');

                return null;
            });
        } finally {
            $sourceLock?->release();
        }
    }
}
