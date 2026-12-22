<?php

namespace App\Console\Commands;

use App\Enums\VacancySource;
use App\Imports\Preview\ImportPreview;
use App\Imports\VacancyImportRunner;
use App\Models\ImportMapping;
use App\Models\Vacancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BackfillImportTaxonomy extends Command
{
    protected $signature = 'imports:backfill-taxonomy {mapping : ID van de bestaande importmapping} {--apply= : Exact kenmerk uit de dry-run}';

    protected $description = 'Bekijk of voeg uitsluitend taxonomieën toe aan bestaande importvacatures';

    public function handle(ImportPreview $preview): int
    {
        $mapping = ImportMapping::query()->with(['importSource', 'fields'])->findOrFail($this->argument('mapping'));
        $source = $mapping->importSource;
        $token = $this->option('apply');
        $lock = $token === null ? null : Cache::lock(VacancyImportRunner::sourceLockKey($source->id), VacancyImportRunner::SOURCE_LOCK_SECONDS);

        if ($lock !== null && ! $lock->get()) {
            $this->error('Deze importbron wordt al verwerkt.');

            return self::FAILURE;
        }

        try {
            $records = collect($preview->build($source, $mapping, PHP_INT_MAX)['records']);
            $references = $records->map(fn ($record): string => trim((string) $record->outcome->data->get('source_reference')))->filter();
            if ($references->duplicates()->isNotEmpty()) {
                $this->error('Dubbele bronreferenties. Controleer de importmapping en het bronbestand.');

                return self::FAILURE;
            }
            $rows = [];
            $changes = [];
            foreach ($records as $record) {
                $reference = trim((string) $record->outcome->data->get('source_reference'));
                if (! $record->result->canContinue() || ! $record->outcome->canImport()) {
                    $issues = collect($record->outcome->unresolved)
                        ->map(fn (array $issue): string => ($issue['field'] ?? '').' '.($issue['source_value'] ?? $issue['message'] ?? ''))
                        ->implode(', ');
                    $rows[] = [$reference, 'Overgeslagen', trim($issues) ?: $record->status()];

                    continue;
                }

                $vacancy = Vacancy::query()->where('import_source_id', $source->id)
                    ->where('source', VacancySource::Import)->where('source_reference', $reference)->first();
                if ($vacancy === null) {
                    $rows[] = [$reference, 'Overgeslagen', 'Geen bestaande vacature bij deze bron'];

                    continue;
                }

                $existing = $vacancy->categories()->pluck('categories.id');
                $new = collect($record->outcome->resolved)->unique('category_id')->whereNotIn('category_id', $existing);
                if ($new->isNotEmpty()) {
                    $changes[$vacancy->id] = $new->pluck('category_id')->sort()->values()->all();
                    $rows[] = [$reference, 'Toevoegen', $new->map(fn (array $entry): string => $entry['type'].' · '.$entry['category'])->implode(', ')];
                }
            }

            $this->table(['Bronreferentie', 'Actie', 'Categorieën of reden'], $rows);
            ksort($changes);
            $fingerprint = hash('sha256', json_encode([$mapping->id, $source->id, $changes], JSON_THROW_ON_ERROR));
            $this->line(count($changes).' bestaande vacatures krijgen extra categorieën.');
            if ($token === null) {
                $this->info('Dry-run. Kenmerk: '.$fingerprint);

                return self::SUCCESS;
            }

            if (! $source->preservesExistingTaxonomies() || ! hash_equals($fingerprint, $token)) {
                $this->error('Activeer aanvullende taxonomiesynchronisatie en gebruik een actueel dry-runkenmerk.');

                return self::FAILURE;
            }

            DB::transaction(function () use ($changes, $source): void {
                foreach ($changes as $id => $categories) {
                    Vacancy::query()->where('import_source_id', $source->id)->where('source', VacancySource::Import)
                        ->lockForUpdate()->findOrFail($id)->categories()->syncWithoutDetaching($categories);
                }
            }, 3);
            $this->info('Taxonomieaanvulling toegepast.');

            return self::SUCCESS;
        } finally {
            $lock?->release();
        }
    }
}
