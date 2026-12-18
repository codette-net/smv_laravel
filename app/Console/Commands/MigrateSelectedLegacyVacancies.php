<?php

namespace App\Console\Commands;

use App\Imports\Legacy\SelectedLegacyInput;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\User;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;
use Throwable;

class MigrateSelectedLegacyVacancies extends Command
{
    protected $signature = 'legacy:migrate-selected-vacancies
        {csv : Private path to the exact reviewed 24-row CSV}
        {--manifest= : Explicit reviewed SMV-073A JSON selection manifest}
        {--execute : Import the approved selection as drafts after structural preflight}
        {--drafts : Explicit draft-first mode (also the default; this command never publishes)}
        {--actor= : Existing admin/super-admin performing the draft import}
        {--report= : New private JSON report path; existing files are never overwritten}';

    protected $description = 'Dry-run the 11 selected legacy WordPress vacancies; explicit execution imports drafts only and is idempotent';

    public function handle(SelectedLegacyInput $reader, SelectedLegacyVacancyMigration $migration): int
    {
        $reportFile = null;
        try {
            if (! is_string($this->option('manifest')) || $this->option('manifest') === '') {
                throw new InvalidArgumentException('An explicit --manifest path is required.');
            }
            // Reserve the report before execution so an invalid output path cannot hide a successful write.
            if ($this->option('report') !== null) {
                $reportFile = @fopen($this->option('report'), 'x');
                if ($reportFile === false) {
                    throw new InvalidArgumentException('Report path must be new and writable.');
                }
                chmod($this->option('report'), 0600);
            }
            $input = $reader->read($this->argument('csv'), $this->option('manifest'));
            $report = $migration->plan($input);
            if ($this->option('execute')) {
                $id = (string) $this->option('actor');
                $actor = ctype_digit($id) ? User::find((int) $id) : null;
                if ($actor === null || ! $actor->hasAnyRole(['admin', 'super-admin']) || ($report['actor_id'] !== null && $actor->id !== $report['actor_id'])) {
                    throw new InvalidArgumentException('Draft import requires --actor for an existing administrator; any explicit manifest actor must match.');
                }
                $report = $migration->execute($input, $actor);
            }
            if (isset($report['rows'])) {
                foreach ($report['rows'] as &$row) {
                    // Content and model payloads belong only to the transaction, never to CLI/audit output.
                    foreach (array_keys($row) as $key) {
                        if (str_starts_with($key, '_')) {
                            unset($row[$key]);
                        }
                    }
                }
            }
            unset($row);
        } catch (InvalidArgumentException|JsonException $exception) {
            $report = ['ticket' => 'SMV-073A', 'ready' => false, 'errors' => [$exception->getMessage()]];
        } catch (Throwable) {
            $report = ['ticket' => 'SMV-073A', 'ready' => false, 'errors' => ['Migration stopped. Inspect the migration audit; connection details and payloads are intentionally omitted.']];
        }
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        $this->line($json);
        if (is_resource($reportFile)) {
            $written = fwrite($reportFile, $json);
            fclose($reportFile);
            if ($written !== strlen($json)) {
                $this->error('Report write failed; stdout and database audit remain authoritative.');

                return self::FAILURE;
            }
        }

        return ($report['ready'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
