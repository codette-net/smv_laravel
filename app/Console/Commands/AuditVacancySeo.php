<?php

namespace App\Console\Commands;

use App\Enums\CategoryType;
use App\Enums\VacancySource;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\Vacancy;
use App\Support\Seo\EmploymentType;
use App\Support\Seo\StructuredData;
use App\Support\Vacancies\VacancyDescription;
use Illuminate\Console\Command;

class AuditVacancySeo extends Command
{
    protected $signature = 'seo:audit-vacancies';

    protected $description = 'Tel actieve vacatures per bron en toon ontbrekende JobPosting-gegevens (alleen lezen)';

    public function handle(VacancyDescription $description): int
    {
        $columns = [
            'Actief', 'JobPosting ja', 'JobPosting nee', 'Werkland', 'Werkplaats', 'Remote onbevestigd',
            'Dienstverband ontbreekt', 'Dienstverband ongemapt', 'Sollicitatiebestemming',
        ];
        $empty = array_fill_keys($columns, 0);
        $counts = array_fill_keys(['VNOM', 'Orange Career', 'Handmatig', 'Legacy'], $empty);

        $this->line("ID\tSlug\tHerkomst\tJobPosting\tDienstverband");

        foreach (Vacancy::query()
            ->publiclyVisible()
            ->with(['categories', 'company', 'importSource:id,slug'])
            ->lazyById(250) as $vacancy) {
            $source = $this->source($vacancy);
            $counts[$source] ??= $empty;
            $issues = StructuredData::jobPostingIssues($vacancy, $description->sanitize($vacancy->description));
            if (! $vacancy->company?->isPubliclyVisible()) {
                $issues['employer'] = 'bedrijf is niet publiek';
            }
            $categories = $vacancy->categories->where('type', CategoryType::employment_type);
            $unmapped = $categories->filter(fn ($category) => EmploymentType::forCategory($category) === null);
            $missingEmployment = $categories->isEmpty();
            $employmentIssue = $missingEmployment ? 'niet opgegeven' : $unmapped->pluck('slug')->implode(', ');

            $counts[$source]['Actief']++;
            $counts[$source][$issues === [] ? 'JobPosting ja' : 'JobPosting nee']++;
            $counts[$source]['Werkland'] += (int) isset($issues['work_country']);
            $counts[$source]['Werkplaats'] += (int) isset($issues['workplace']);
            $counts[$source]['Remote onbevestigd'] += (int) isset($issues['remote']);
            $counts[$source]['Sollicitatiebestemming'] += (int) isset($issues['application']);
            $counts[$source]['Dienstverband ontbreekt'] += (int) $missingEmployment;
            $counts[$source]['Dienstverband ongemapt'] += (int) $unmapped->isNotEmpty();

            if ($issues !== [] || $employmentIssue !== '') {
                $this->line(implode("\t", [
                    $vacancy->id,
                    $vacancy->slug,
                    $source,
                    implode(', ', $issues) ?: '-',
                    $employmentIssue ?: '-',
                ]));
            }
        }

        $this->table(['Bron', ...$columns], collect($counts)
            ->map(fn (array $totals, string $source): array => [$source, ...array_values($totals)])
            ->values()
            ->all());

        return self::SUCCESS;
    }

    private function source(Vacancy $vacancy): string
    {
        $slug = $vacancy->importSource?->slug ?? '';

        return match (true) {
            $vacancy->source === VacancySource::Manual => 'Handmatig',
            $vacancy->source_product_code === SelectedLegacyVacancyMigration::CONTRACT,
            $slug === SelectedLegacyVacancyMigration::SOURCE_SLUG => 'Legacy',
            $slug === 'vnom', str_starts_with($slug, 'vnom-') => 'VNOM',
            $slug === 'orange-career', str_starts_with($slug, 'orange-career-') => 'Orange Career',
            default => 'Overig ('.($slug ?: ($vacancy->source?->value ?? 'onbekend')).')',
        };
    }
}
