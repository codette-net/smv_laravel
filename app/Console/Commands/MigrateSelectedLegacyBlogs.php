<?php

namespace App\Console\Commands;

use App\Imports\Legacy\Blog\SelectedBlogInput;
use App\Imports\Legacy\Blog\SelectedBlogMigration;
use App\Models\User;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;
use Throwable;

class MigrateSelectedLegacyBlogs extends Command
{
    protected $signature = 'legacy:migrate-selected-blogs
        {csv : Privaat pad naar de geselecteerde CSV met tien blogs}
        {--manifest= : Selectiemanifest; standaard docs/data/selected_legacy_blogs.json}
        {--uploads-dir= : Lokale WordPress wp-content/uploads-map voor optionele covers}
        {--execute : Maak de ontbrekende blogs als concept aan}
        {--actor= : Bestaande admin/super-admin en auteur van de nieuwe blogs}
        {--report= : Nieuw privaat JSON-rapport; bestaande bestanden worden nooit overschreven}';

    protected $description = 'Controleer of importeer tien geselecteerde WordPress-blogs als concept, zonder bestaande blogs te wijzigen';

    public function handle(SelectedBlogInput $reader, SelectedBlogMigration $migration): int
    {
        $reportFile = null;
        try {
            if ($this->option('report') !== null) {
                $reportFile = @fopen($this->option('report'), 'x');
                if ($reportFile === false) {
                    throw new InvalidArgumentException('Het rapportpad moet nieuw en schrijfbaar zijn.');
                }
                chmod($this->option('report'), 0600);
            }
            $input = $reader->read($this->argument('csv'), $this->option('manifest') ?? base_path('docs/data/selected_legacy_blogs.json'));
            if ($this->option('execute')) {
                $id = (string) $this->option('actor');
                $actor = ctype_digit($id) ? User::find((int) $id) : null;
                if ($actor === null) {
                    throw new InvalidArgumentException('Geef --actor met het ID van een bestaande admin/super-admin.');
                }
                $report = $migration->execute($input, $actor, $this->option('uploads-dir'));
            } else {
                $report = $migration->plan($input, $this->option('uploads-dir'));
            }
            foreach ($report['rows'] as &$row) {
                foreach (array_keys($row) as $key) {
                    if (str_starts_with($key, '_')) {
                        unset($row[$key]);
                    }
                }
            }
            unset($row);
        } catch (InvalidArgumentException|JsonException $exception) {
            $report = ['ready' => false, 'errors' => [$exception->getMessage()]];
        } catch (Throwable) {
            $report = ['ready' => false, 'errors' => ['Blogimport afgebroken. Databasewijzigingen van deze poging zijn teruggedraaid; controleer de configuratie en voer opnieuw een dry-run uit.']];
        }
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        $this->line($json);
        if (is_resource($reportFile)) {
            $written = fwrite($reportFile, $json);
            fclose($reportFile);
            if ($written !== strlen($json)) {
                $this->error('Rapport schrijven mislukt; controleer stdout en de blogs voordat je opnieuw uitvoert.');

                return self::FAILURE;
            }
        }

        return ($report['ready'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
