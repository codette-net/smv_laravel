<?php

// Required only by prepare-database.php after its disposable SQLite/environment guard.

use App\Enums\ApplicationMode;
use App\Enums\ImportFormat;
use App\Enums\ImportPublicationPolicy;
use App\Enums\ImportStatus;
use App\Enums\ImportTransport;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Import;
use App\Models\ImportMapping;
use App\Models\ImportMappingField;
use App\Models\ImportSource;

$previewSource = ImportSource::create([
    'company_id' => $source->company_id,
    'name' => 'SMV-124 browser importpreview',
    'slug' => 'browser-smv124-preview',
    'transport' => ImportTransport::Upload,
    'format' => ImportFormat::Json,
    'record_path' => 'jobs.*',
    'selection_rules' => null,
    'is_active' => true,
    'publication_policy' => ImportPublicationPolicy::ReviewRequired,
    'configuration' => ['sample_path' => base_path('tests/Fixtures/Imports/smv124-preview.json')],
]);
$previewMapping = ImportMapping::create(['import_source_id' => $previewSource->id, 'name' => 'SMV-124 browser mapping', 'is_active' => true]);
foreach ([
    ['source_reference', ['id']], ['vacancy.title', ['title']], ['vacancy.location', ['location']],
    ['vacancy.description', ['description']], ['vacancy.salary_min', ['salary']], ['taxonomy.function_area', ['function']],
] as $position => [$destination, $paths]) {
    ImportMappingField::create(['import_mapping_id' => $previewMapping->id, 'destination_key' => $destination, 'source_paths' => $paths, 'operation' => 'direct', 'position' => $position]);
}
ImportMappingField::create(['import_mapping_id' => $previewMapping->id, 'destination_key' => 'vacancy.application_mode', 'operation' => 'default', 'source_paths' => [], 'configuration' => ['value' => 'internal'], 'position' => 6]);

foreach (['eligible', 'archived', 'manual'] as $kind) {
    $vacancy = $source->replicate();
    $vacancy->forceFill([
        'slug' => 'browser-smv124-'.$kind,
        'reference' => 'browser-smv124-'.$kind,
        'title' => 'SMV-124 bulk '.$kind,
        'source' => $kind === 'manual' ? VacancySource::Manual : VacancySource::Import,
        'import_source_id' => $kind === 'manual' ? null : $previewSource->id,
        'source_reference' => $kind === 'manual' ? null : 'browser-smv124-'.$kind,
        'status' => match ($kind) {
            'archived' => VacancyStatus::Archived, 'manual' => VacancyStatus::Draft, default => VacancyStatus::Pending
        },
        'published_at' => null,
        'deadline_at' => now()->addMonth(),
        'expires_at' => null,
        'application_mode' => ApplicationMode::Internal,
        'is_filled' => false,
        'placement_package' => null,
    ]);
    $vacancy->save();
}

Import::create([
    'import_source_id' => $previewSource->id, 'status' => ImportStatus::Completed,
    'total_rows' => 47, 'imported_rows' => 0, 'updated_rows' => 47, 'skipped_rows' => 0, 'failed_rows' => 0,
    'started_at' => now()->subMinute(), 'finished_at' => now(),
    'mapping' => ['snapshot' => ['state' => 'not_configured']],
]);
