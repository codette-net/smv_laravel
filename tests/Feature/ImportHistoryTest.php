<?php

use App\Enums\ImportLogLevel;
use App\Enums\ImportStatus;
use App\Filament\Resources\ImportMappings\ImportMappingResource;
use App\Filament\Resources\ImportMappings\Pages\EditImportMapping;
use App\Filament\Resources\Imports\ImportResource;
use App\Filament\Resources\Imports\Pages\ListImports;
use App\Filament\Resources\ImportSources\ImportSourceResource;
use App\Models\Import;
use App\Models\ImportLog;
use App\Models\ImportMapping;
use App\Models\ImportSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function importHistoryUser(string $role): User
{
    Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function recordedImportRun(): Import
{
    $source = ImportSource::factory()->create(['name' => 'Veilige bron']);
    $source->company->update(['name' => 'Historisch bedrijf']);
    $run = Import::create([
        'import_source_id' => $source->id,
        'status' => ImportStatus::Completed,
        'total_rows' => 5,
        'imported_rows' => 2,
        'updated_rows' => 1,
        'skipped_rows' => 1,
        'failed_rows' => 1,
        'missing_rows' => 2,
        'restored_rows' => 1,
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
    ]);
    ImportLog::create([
        'import_id' => $run->id,
        'level' => ImportLogLevel::Warning,
        'message' => 'Record veilig overgeslagen.',
        'context' => ['position' => 3, 'source_reference' => 'safe-3', 'code' => 'validation_or_resolution', 'authorization' => 'Bearer history-secret', 'raw_payload' => ['private' => true], 'trace' => 'internal stack'],
    ]);
    ImportLog::create([
        'import_id' => $run->id,
        'level' => ImportLogLevel::Warning,
        'message' => 'Vacature ontbreekt voor het eerst in de importbron.',
        'context' => ['source_reference' => 'missing-safe-4', 'vacancy_id' => 44, 'code' => 'missing_from_source'],
    ]);

    return $run->fresh(['importSource.company', 'importLogs']);
}

test('execution authorization is enforced by policy and the Filament action', function () {
    $mapping = ImportMapping::factory()->create();
    $users = collect(['super-admin', 'admin', 'editor', 'employer', 'candidate'])
        ->mapWithKeys(fn (string $role): array => [$role => importHistoryUser($role)]);

    expect(Gate::forUser($users['super-admin'])->allows('execute', $mapping))->toBeTrue()
        ->and(Gate::forUser($users['admin'])->allows('execute', $mapping))->toBeTrue()
        ->and(Gate::forUser($users['editor'])->allows('execute', $mapping))->toBeFalse()
        ->and(Gate::forUser($users['employer'])->allows('execute', $mapping))->toBeFalse()
        ->and(Gate::forUser($users['candidate'])->allows('execute', $mapping))->toBeFalse();

    foreach (['super-admin', 'admin'] as $role) {
        Livewire::actingAs($users[$role])->test(EditImportMapping::class, ['record' => $mapping->id])->assertActionVisible('execute');
    }

    Livewire::actingAs($users['editor'])->test(EditImportMapping::class, ['record' => $mapping->id])->assertActionHidden('execute');
});

test('only administrators can list and view safe read-only import history', function () {
    $run = recordedImportRun();
    $users = collect(['super-admin', 'admin', 'editor', 'employer', 'candidate'])
        ->mapWithKeys(fn (string $role): array => [$role => importHistoryUser($role)]);

    foreach (['super-admin', 'admin'] as $role) {
        $this->actingAs($users[$role])->get(ImportResource::getUrl())
            ->assertSuccessful()
            ->assertSee('Veilige bron')
            ->assertSee('Overgeslagen')
            ->assertSee('Mislukt')
            ->assertSee('Toegepast');

        $this->actingAs($users[$role])->get(ImportResource::getUrl('view', ['record' => $run]))
            ->assertSuccessful()
            ->assertSee('Historisch bedrijf')
            ->assertSee('Nieuw ontbrekend')
            ->assertSee('Teruggekeerd')
            ->assertSee('Record veilig overgeslagen.')
            ->assertSee('safe-3')
            ->assertSee('validation_or_resolution')
            ->assertSee('Vacature ontbreekt voor het eerst in de importbron.')
            ->assertSee('missing-safe-4')
            ->assertSee('missing_from_source')
            ->assertDontSee('Bearer')
            ->assertDontSee('authorization')
            ->assertDontSee('history-secret')
            ->assertDontSee('raw_payload')
            ->assertDontSee('internal stack');
    }

    foreach (['editor', 'employer', 'candidate'] as $role) {
        $this->actingAs($users[$role])->get(ImportResource::getUrl())->assertForbidden();
        $this->actingAs($users[$role])->get(ImportResource::getUrl('view', ['record' => $run]))->assertForbidden();
    }

    $this->actingAs($users['admin']);
    expect(ImportResource::canCreate())->toBeFalse()
        ->and(ImportResource::canEdit($run))->toBeFalse()
        ->and(ImportResource::canDelete($run))->toBeFalse()
        ->and(array_keys(ImportResource::getPages()))->toBe(['index', 'view']);
});

test('import navigation has one ordered group with sources mappings and history', function () {
    expect(ImportSourceResource::getNavigationGroup())->toBe('Imports')
        ->and(ImportSourceResource::getNavigationSort())->toBe(1)
        ->and(ImportSourceResource::getNavigationLabel())->toBe('Importbronnen')
        ->and(ImportMappingResource::getNavigationGroup())->toBe('Imports')
        ->and(ImportMappingResource::getNavigationSort())->toBe(2)
        ->and(ImportMappingResource::getNavigationLabel())->toBe('Importmapping')
        ->and(ImportResource::getNavigationGroup())->toBe('Imports')
        ->and(ImportResource::getNavigationSort())->toBe(4)
        ->and(ImportResource::getNavigationLabel())->toBe('Importhistorie');
});

test('old processing runs show a non-mutating duration warning', function () {
    $run = recordedImportRun();
    $run->update([
        'status' => ImportStatus::Processing,
        'started_at' => now()->subHour(),
        'finished_at' => null,
    ]);

    $this->actingAs(importHistoryUser('admin'))
        ->get(ImportResource::getUrl())
        ->assertSuccessful()
        ->assertSee('Deze import lijkt langer te duren dan verwacht.');

    expect($run->fresh()->status)->toBe(ImportStatus::Processing);
});

test('history orders newest first with stable ties and filters actual source and outcome', function () {
    $this->actingAs(importHistoryUser('admin'));
    $old = recordedImportRun();
    $old->update(['started_at' => now()->subDays(2)]);
    $failed = recordedImportRun();
    $failed->update(['status' => ImportStatus::Failed, 'started_at' => now()->subDay()]);
    $new = recordedImportRun();
    $new->update(['started_at' => $failed->started_at]);

    Livewire::test(ListImports::class)
        ->assertCanSeeTableRecords([$new, $failed, $old], inOrder: true)
        ->assertTableColumnStateSet('accepted_rows', 3, $new)
        ->assertTableColumnStateSet('rejected_rows', 2, $new)
        ->assertTableColumnStateSet('total_rows', 5, $new)
        ->assertTableColumnStateSet('imported_rows', 2, $new)
        ->assertTableColumnStateSet('updated_rows', 1, $new)
        ->filterTable('status', ImportStatus::Failed->value)
        ->assertCanSeeTableRecords([$failed])->assertCanNotSeeTableRecords([$old, $new])
        ->removeTableFilter('status')
        ->filterTable('import_source_id', $new->import_source_id)
        ->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old, $failed]);
});
