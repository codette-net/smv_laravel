<?php

use App\Actions\Vacancies\CreateManualVacancyCopy;
use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\ImportFormat;
use App\Enums\ImportStatus;
use App\Enums\ImportTransport;
use App\Enums\SalaryBasis;
use App\Enums\VacancyStatus;
use App\Filament\Resources\ImportMappings\Pages\PreviewImportMapping;
use App\Imports\Data\SourceRecord;
use App\Imports\Mapping\ImportMapper;
use App\Imports\Mapping\SourceFieldOptions;
use App\Imports\Preview\ImportPreview;
use App\Imports\VacancyImportRunner;
use App\Models\Application;
use App\Models\Category;
use App\Models\ImportMapping;
use App\Models\ImportMappingField;
use App\Models\ImportSource;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function salaryRegressionMapping(?array $jobs = null, array $fields = []): ImportMapping
{
    $settings = $jobs === null ? [
        'transport' => ImportTransport::Upload, 'format' => ImportFormat::Xml, 'record_path' => 'job',
        'configuration' => ['sample_path' => base_path('tests/Fixtures/Imports/orange-career/indeed-salary-sanitized.xml')],
    ] : [
        'transport' => ImportTransport::Http, 'format' => ImportFormat::Json, 'record_path' => 'jobs.*',
        'endpoint_url' => 'https://93.184.216.34/salary-regression.json', 'configuration' => [],
    ];
    if ($jobs !== null) {
        Http::fake(['https://93.184.216.34/salary-regression.json' => Http::response(['jobs' => $jobs])]);
    }
    $source = ImportSource::factory()->create(['selection_rules' => null, ...$settings]);
    $mapping = ImportMapping::factory()->create(['import_source_id' => $source->id]);
    $fields = $fields ?: [
        ['source_reference', ['referencenumber']], ['vacancy.title', ['title']],
        ...array_map(fn ($part) => ["vacancy.salary_{$part}", ['salary'], 'transform', ['transform' => "compensation_text_{$part}", 'number_format' => 'decimal_dot']], ['min', 'max', 'currency', 'period']),
    ];
    foreach ($fields as $position => $field) {
        ImportMappingField::factory()->create([
            'import_mapping_id' => $mapping->id, 'destination_key' => $field[0], 'source_paths' => $field[1],
            'operation' => $field[2] ?? 'direct', 'configuration' => $field[3] ?? [], 'position' => $position,
        ]);
    }

    return $mapping->fresh('fields', 'importSource');
}

test('current Orange Career XML salaries survive discovery preview persistence and public presentation', function () {
    $mapping = salaryRegressionMapping();
    $source = $mapping->importSource;
    $metadata = app(SourceFieldOptions::class)->refresh($source);
    expect($metadata['salary']['type'])->toBe('string')
        ->and($metadata['salary']['samples'])->toContain('€4000.00 - €4750.00 per month');
    $preview = app(ImportPreview::class)->build($source, $mapping);
    expect($preview['counts'])->toBe(['previewed' => 9, 'ready' => 9, 'warnings' => 0, 'needs_resolution' => 0, 'errors' => 0])
        ->and(Vacancy::count())->toBe(0);
    $run = app(VacancyImportRunner::class)->run($mapping);
    expect($run->status)->toBe(ImportStatus::Completed)->and($run->imported_rows)->toBe(9);
    $expected = [
        '1358174517' => [60000, 80000, 'year'], '478095680' => [4000, 4750, 'month'],
        '2063541994' => [40000, 85000, 'year'], '1623292649' => [40000, 85000, 'year'],
        '1904090749' => [50000, 100000, 'year'], '2063336492' => [50000, 100000, 'year'],
        '1590790477' => [100000, 300000, 'year'], '2031696326' => [50000, 100000, 'year'],
        '1032262805' => [50000, 100000, 'year'],
    ];
    foreach ($preview['records'] as $record) {
        $data = $record->outcome->data;
        $vacancy = Vacancy::where('import_source_id', $source->id)->where('source_reference', $data->get('source_reference'))->firstOrFail();
        expect([$vacancy->salary_min, $vacancy->salary_max, $vacancy->salary_period->value])->toBe($expected[$vacancy->source_reference])
            ->and([$data->get('vacancy.salary_min'), $data->get('vacancy.salary_max'), $data->get('vacancy.salary_period')])->toBe($expected[$vacancy->source_reference])
            ->and($vacancy->salary_currency)->toBe('EUR')->and($vacancy->salary_basis)->toBeNull()
            ->and($vacancy->status)->toBe(VacancyStatus::Pending);
    }
    expect(Vacancy::where('source_reference', '478095680')->first()->compensationSummary())->toBe('Salaris: € 4.000 tot € 4.750 per maand')
        ->and(Vacancy::where('source_reference', '1590790477')->first()->compensationLabel())->toBe('Salarisindicatie: €100.000 – €300.000 per jaar');

    $vacancy = Vacancy::where('source_reference', '478095680')->firstOrFail();
    $vacancy->company->update(['status' => CompanyStatus::Active]);
    $vacancy->update([
        'status' => VacancyStatus::Active, 'description' => 'Werk met klanten in een salesteam.',
        'application_mode' => ApplicationMode::Internal,
        'workplace_city' => 'Utrecht', 'workplace_country' => 'NL',
    ]);
    $url = route('vacancies.show', $vacancy);
    $this->get($url)->assertOk()
        ->assertSee('"@type":"JobPosting"', false)
        ->assertDontSee('"employmentType"', false)
        ->assertDontSee('"baseSalary"', false);

    $vacancy->categories()->attach(Category::factory()->create(['slug' => 'fulltime', 'type' => CategoryType::employment_type]));
    $vacancy->update(['salary_basis' => SalaryBasis::GrossOfferedHours]);
    $this->get($url)->assertOk()
        ->assertSee('"employmentType":"FULL_TIME"', false)
        ->assertSee('"minValue":4000,"maxValue":4750,"unitText":"MONTH"', false);
});

test('reprocessing corrects only source owned mapped fields and preserves editorial copies and lifecycle', function (VacancyStatus $status) {
    $mapping = salaryRegressionMapping();
    $source = $mapping->importSource;
    $source->update(['selection_rules' => ['logic' => 'and', 'rules' => [['field' => 'referencenumber', 'operator' => 'equals', 'value' => '478095680']]]]);
    $first = app(VacancyImportRunner::class)->run($mapping);
    expect($first->imported_rows)->toBe(1);
    $vacancy = Vacancy::sole();
    $vacancy->update([
        'salary_min' => 400000, 'salary_max' => 475000, 'title' => 'Oude feedtitel',
        'status' => $status, 'published_at' => now()->subWeek(), 'description' => '<p>Handmatig beheerd</p>',
        'location' => 'Handmatige locatie', 'salary_basis' => SalaryBasis::GrossOfferedHours,
        'commercial_priority_adjustment' => 12, 'is_featured' => true,
        'promotional_banner_enabled' => true, 'promotional_banner_text' => 'Handmatige banner',
    ]);
    $copy = app(CreateManualVacancyCopy::class)->handle($vacancy);
    $copy->update(['salary_min' => 4321, 'title' => 'Redactionele kopie']);
    $copyBefore = $copy->refresh()->getRawOriginal();
    $application = Application::factory()->create(['vacancy_id' => $vacancy->id]);
    $applicationBefore = $application->refresh()->getRawOriginal();
    $otherSource = ImportSource::factory()->create();
    $other = Vacancy::factory()->create(['company_id' => $otherSource->company_id, 'import_source_id' => $otherSource->id, 'source_reference' => '478095680', 'salary_min' => 12345]);
    $otherBefore = $other->refresh()->getRawOriginal();
    $protected = ['id', 'slug', 'status', 'published_at', 'description', 'location', 'salary_basis', 'company_id', 'source_reference', 'import_source_id', 'commercial_priority_adjustment', 'is_featured', 'promotional_banner_enabled', 'promotional_banner_text'];
    $before = $vacancy->only($protected);
    $companyBefore = $source->company->getRawOriginal();
    $this->travel(1)->hours();
    foreach (range(1, 2) as $repeat) {
        $run = app(VacancyImportRunner::class)->run($mapping);
        expect($run->imported_rows)->toBe(0)->and($run->updated_rows)->toBe(1)->and($run->failed_rows)->toBe(0)
            ->and($vacancy->fresh()->only($protected))->toEqual($before)
            ->and($vacancy->fresh()->title)->toBe('SMV-126 salary regression')
            ->and($vacancy->fresh()->salary_min)->toBe(4000)->and($vacancy->fresh()->salary_max)->toBe(4750)
            ->and($copy->fresh()->getRawOriginal())->toBe($copyBefore)
            ->and($application->fresh()->getRawOriginal())->toBe($applicationBefore)
            ->and($other->fresh()->getRawOriginal())->toBe($otherBefore)
            ->and($source->company->fresh()->getRawOriginal())->toBe($companyBefore);
    }
    expect(Vacancy::count())->toBe(3);
})->with([VacancyStatus::Active, VacancyStatus::Pending, VacancyStatus::Archived, VacancyStatus::Draft]);

test('mapping diagnostics block ambiguous salary writes and preserve existing imported amounts', function (string $salary) {
    $mapping = salaryRegressionMapping([['referencenumber' => 'pay-1', 'title' => 'Salaristest', 'salary' => $salary]]);
    $mapping->fields()->each(fn ($field) => $field->update(['configuration' => array_merge($field->configuration, ['number_format' => 'auto'])]));
    $mapping = $mapping->fresh('fields', 'importSource');
    $existing = Vacancy::factory()->create(['company_id' => $mapping->importSource->company_id, 'import_source_id' => $mapping->import_source_id, 'source_reference' => 'pay-1', 'salary_min' => 3000]);
    $before = $existing->refresh()->getRawOriginal();
    $preview = app(ImportPreview::class)->build($mapping->importSource, $mapping);
    expect($preview['counts']['errors'])->toBe(1)->and($preview['records'][0]->result->errors)->not->toBeEmpty();
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create()->assignRole('admin');
    Livewire::actingAs($admin)->test(PreviewImportMapping::class, ['record' => $mapping->id])
        ->assertSet('preview.counts.errors', 1)
        ->assertSet('preview.records.0.can_import', false);
    $run = app(VacancyImportRunner::class)->run($mapping);
    expect($run->skipped_rows)->toBe(1)->and($run->updated_rows)->toBe(0)
        ->and($existing->fresh()->getRawOriginal())->toBe($before)
        ->and($run->importLogs->contains(fn ($log) => data_get($log->context, 'reason') === 'mapping_invalid'))->toBeTrue();
    $mapping->importSource->update(['configuration' => ['snapshot_reconciliation' => ['enabled' => true]]]);
    $snapshot = app(VacancyImportRunner::class)->run($mapping);
    expect($snapshot->status)->toBe(ImportStatus::Incomplete)
        ->and(data_get($snapshot->mapping, 'snapshot.state'))->toBe('snapshot_mapping_invalid')
        ->and($snapshot->missing_rows)->toBe(0)->and($existing->fresh()->getRawOriginal())->toBe($before);
})->with(['€4.000 - €8500 per month', '€4000.50 - €8500 per month']);

test('mapping warnings are counted in preview and retained safely in import history', function () {
    $mapping = salaryRegressionMapping([['referencenumber' => 'pay-1', 'title' => 'Salaristest', 'salary' => '4000.00']]);
    $preview = app(ImportPreview::class)->build($mapping->importSource, $mapping);
    expect($preview['counts']['warnings'])->toBe(1)->and($preview['records'][0]->result->warnings)->toHaveCount(2);
    $run = app(VacancyImportRunner::class)->run($mapping);
    expect($run->importLogs->contains(fn ($log) => data_get($log->context, 'code') === 'mapping_warning'))->toBeTrue()
        ->and(Vacancy::sole()->salary_period)->toBeNull()->and(Vacancy::sole()->salary_basis)->toBeNull();
});

test('numeric destinations use strict parsing even with integer transforms while keeping salary and rate metadata', function (string $operation) {
    $input = ['id' => 'structured', 'title' => 'Titel', 'min' => '4.000', 'max' => '4750.00', 'currency' => 'gbp', 'period' => 'year', 'basis' => 'gross_offered_hours', 'rate' => '125,00'];
    $mapping = salaryRegressionMapping([$input], [
        ['source_reference', ['id']], ['vacancy.title', ['title']],
        ['vacancy.salary_min', ['min'], $operation, ['transform' => 'integer', 'number_format' => 'decimal_comma']],
        ['vacancy.salary_max', ['max']], ['vacancy.salary_currency', ['currency']],
        ['vacancy.salary_period', ['period']], ['vacancy.salary_basis', ['basis']],
        ['vacancy.rate_min', ['rate']], ['vacancy.rate_currency', [], 'default', ['value' => 'USD']],
        ['vacancy.rate_period', [], 'default', ['value' => 'hour']],
    ]);
    $result = app(ImportMapper::class)->map(new SourceRecord(1, $input), $mapping, $mapping->importSource);
    expect($result->errors)->toBe([])->and($result->data->get('vacancy.salary_min'))->toBe(4000);
    $run = app(VacancyImportRunner::class)->run($mapping);
    $vacancy = Vacancy::sole();
    expect($run->imported_rows)->toBe(1)->and($vacancy->salary_min)->toBe(4000)->and($vacancy->salary_max)->toBe(4750)
        ->and($vacancy->salary_currency)->toBe('GBP')->and($vacancy->salary_period)->toBe(CompensationPeriod::Year)
        ->and($vacancy->salary_basis)->toBe(SalaryBasis::GrossOfferedHours)
        ->and($vacancy->rate_min)->toBe(125)->and($vacancy->rate_currency)->toBe('USD')->and($vacancy->rate_period)->toBe(CompensationPeriod::Hour);
    $input['min'] = '4.000,50';
    $invalid = app(ImportMapper::class)->map(new SourceRecord(2, $input), $mapping, $mapping->importSource);
    expect($invalid->errors)->not->toBeEmpty()->and($invalid->data->get('vacancy.salary_min'))->toBeNull();
})->with(['direct', 'transform']);
