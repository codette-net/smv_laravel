<?php

namespace App\Actions\Vacancies;

use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\BulkPublicationEligibility;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class BulkPublishVacancies
{
    public const LIMIT = 100;

    public function __construct(private readonly PublishVacancy $publish, private readonly BulkPublicationEligibility $eligibility) {}

    public function preflight(User $actor, array $ids): array
    {
        $ids = $this->selection($actor, $ids);
        $records = Vacancy::withTrashed()->with(['company', 'importSource', 'placementCredits.order'])->whereKey($ids)->get()->keyBy('id');
        $rows = [];
        foreach ($ids as $id) {
            $vacancy = $records->get($id);
            try {
                $reason = $vacancy === null ? 'De vacature bestaat niet meer.' : $this->eligibility->reason($vacancy);
            } catch (Throwable) {
                $reason = 'De gegevens kunnen niet veilig worden beoordeeld. Open de vacature voor controle.';
            }
            $rows[] = ['id' => $id, 'title' => $vacancy?->title ?? "Vacature #{$id}", 'reason' => $reason];
        }

        $eligible = count(array_filter($rows, fn (array $row): bool => $row['reason'] === null));

        return ['eligible' => $eligible, 'ineligible' => count($rows) - $eligible, 'rows' => $rows];
    }

    public function execute(User $actor, array $ids): array
    {
        $ids = $this->selection($actor, $ids);
        $result = ['successful' => 0, 'skipped' => 0, 'failed' => 0, 'messages' => []];
        foreach ($ids as $id) {
            try {
                $reason = $this->publish->execute($actor, $id);
                $result[$reason === null ? 'successful' : 'skipped']++;
                if ($reason !== null) {
                    $result['messages'][] = "#{$id}: {$reason}";
                }
            } catch (Throwable $exception) {
                // Never expose exception messages or record payloads in the UI/log.
                logger()->error('Bulk publication failed for Vacancy.', ['vacancy_id' => $id, 'exception_type' => $exception::class]);
                $result['failed']++;
                $result['messages'][] = "#{$id}: Publicatie mislukt. Open de vacature voor controle en probeer opnieuw.";
            }
        }

        return $result;
    }

    private function selection(User $actor, array $ids): array
    {
        Gate::forUser($actor)->authorize('bulkPublish', Vacancy::class);
        if (count($ids) > self::LIMIT) {
            throw ValidationException::withMessages(['selection' => 'Selecteer maximaal 100 vacatures per publicatieactie.']);
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
