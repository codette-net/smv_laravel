<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Vacancies\VacancyTaxonomyBackfill;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;

class BackfillVacancyTaxonomies extends Command
{
    protected $signature = 'vacancies:backfill-taxonomies
        {manifest : Privaat, beoordeeld JSON-manifest}
        {--dry-run : Expliciete alleen-lezen preview (ook de standaard)}
        {--report= : Nieuw privaat JSON-rapport; bestaande bestanden worden nooit overschreven}
        {--execute : Expliciete uitvoering, uitsluitend met beoordeelde dry-run en admin}
        {--approved-plan= : Het ongewijzigde dry-runrapport voor deze database en dit manifest}
        {--actor= : ID van de bestaande admin/super-admin die de uitvoering beoordeelt}';

    protected $description = 'Toon standaard alleen een dry-run van ontbrekende functiegebieden en sectoren; vul later expliciet en idempotent aan';

    public function handle(VacancyTaxonomyBackfill $backfill): int
    {
        $file = null;
        try {
            if ($this->option('execute') && $this->option('dry-run')) {
                throw new InvalidArgumentException('Kies dry-run of execute, niet beide.');
            }
            if (! $this->option('execute') && ($this->option('approved-plan') !== null || $this->option('actor') !== null)) {
                throw new InvalidArgumentException('Approved-plan en actor horen uitsluitend bij expliciete uitvoering.');
            }
            if ($this->option('execute') && ($this->option('report') === null || $this->option('approved-plan') === null)) {
                throw new InvalidArgumentException('Uitvoering vereist --approved-plan, --actor en een nieuw --report.');
            }
            if ($this->option('report') !== null) {
                $file = @fopen($this->option('report'), 'x');
                if ($file === false) {
                    throw new InvalidArgumentException('Rapportpad moet nieuw en schrijfbaar zijn.');
                }
                chmod($this->option('report'), 0600);
            }
            $input = $backfill->read($this->argument('manifest'));
            $report = $backfill->plan($input);
            if ($this->option('execute')) {
                $actorId = (string) $this->option('actor');
                $actor = ctype_digit($actorId) ? User::find((int) $actorId) : null;
                if ($actor === null) {
                    throw new InvalidArgumentException('Geef --actor met het ID van een bestaande administrator.');
                }
                $path = $this->option('approved-plan');
                if (! is_file($path) || ! is_readable($path) || filesize($path) > 5_242_880) {
                    throw new InvalidArgumentException('Het goedgekeurde dry-runrapport ontbreekt of is te groot.');
                }
                $approved = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($approved)) {
                    throw new InvalidArgumentException('Het goedgekeurde dry-runrapport moet een JSON-object zijn.');
                }
                $report = $backfill->execute($input, $approved, $actor);
            }
        } catch (InvalidArgumentException|JsonException $exception) {
            $report = ['mode' => $this->option('execute') ? 'execute' : 'dry-run', 'ready' => false, 'errors' => [$exception->getMessage()]];
        } catch (Throwable) {
            $report = ['mode' => $this->option('execute') ? 'execute' : 'dry-run', 'ready' => false,
                'errors' => ['Backfill gestopt. Controleer het private rapport en eventuele backfill-audit; technische verbindingsdetails en payloads worden niet afgedrukt.']];
        }
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        if (is_resource($file)) {
            $written = fwrite($file, $json);
            fclose($file);
            if ($written !== strlen($json)) {
                $this->error('Rapport kon niet volledig worden geschreven. Controleer bij uitvoering de duurzame backfill-audit voordat je opnieuw probeert.');

                return self::FAILURE;
            }
        }
        $view = $report['plan'] ?? $report;
        $this->info(($report['mode'] === 'dry-run' ? 'DRY-RUN — geen databasewijzigingen' : 'Uitvoering voltooid').' · '.(($report['ready'] ?? false) ? 'controle geslaagd' : 'geblokkeerd'));
        if (isset($report['relations_attached'])) {
            $this->line(count($report['relations_attached']).' koppelingen en '.count($report['categories_created']).' categorieën toegevoegd. Audit: '.($report['audit_id'] ?? 'geen wijzigingen'));
        }
        if (isset($view['rows'])) {
            $this->table(['ID', 'Vacature', 'Functiegebied', 'Sector', 'Status'], array_map(function (array $row): array {
                $types = [];
                foreach (VacancyTaxonomyBackfill::TYPES as $type) {
                    $change = collect($row['changes'])->firstWhere('type', $type);
                    $types[] = $change !== null ? ($change['action'] === 'attach' ? '— → ' : '').$change['target_name'].' ('.$change['action'].')'
                        : ($row['current'][$type] !== [] ? implode(', ', $row['current_labels'][$type]).' (behouden)' : (isset($row['holds'][$type]) ? 'open: review' : '—'));
                }

                return [$row['vacancy_id'], Str::limit($row['title'] ?? '(ontbreekt)', 58), ...$types,
                    $row['status'].($row['errors'] !== [] ? ': '.implode(', ', $row['errors']) : '')];
            }, $view['rows']));
            $this->line(json_encode($view['counts'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->line('Plan: '.$view['plan_sha256']);
            foreach ($view['categories'] as $category) {
                $this->line($category['action'].' · '.$category['type'].' · '.$category['name'].($category['id'] ? ' #'.$category['id'] : ' (nog geen ID)'));
            }
            foreach ($view['rows'] as $row) {
                foreach ($row['holds'] as $type => $reason) {
                    $this->line('#'.$row['vacancy_id'].' · '.$type.' blijft open: '.$reason);
                }
            }
        }
        foreach ($view['errors'] ?? [] as $error) {
            $this->error($error);
        }
        if ($this->option('report') !== null) {
            $this->line('Privaat rapport: '.$this->option('report'));
        }

        return ($report['ready'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
