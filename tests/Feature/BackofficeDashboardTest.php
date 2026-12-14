<?php

use App\Enums\CompanyStatus;
use App\Enums\ImportStatus;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\VacancyStatus;
use App\Filament\Widgets\ImportOverview;
use App\Filament\Widgets\OperationalAttentionOverview;
use App\Filament\Widgets\RecentImportRuns;
use App\Filament\Widgets\SavedContentStatisticsWidget;
use App\Filament\Widgets\TopSavedCompanies;
use App\Filament\Widgets\TopSavedVacancies;
use App\Models\Company;
use App\Models\Import;
use App\Models\ImportSource;
use App\Models\Order;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function backofficeStats(string $widget): array
{
    $instance = Livewire::test($widget)->instance();
    $stats = (new ReflectionMethod($widget, 'getStats'))->invoke($instance);

    return collect($stats)->mapWithKeys(fn ($stat): array => [$stat->getLabel() => $stat->getValue()])->all();
}

function backofficeUser(string $role = 'admin'): User
{
    Role::findOrCreate($role, 'web');

    return User::factory()->create()->assignRole($role);
}

test('import overview aggregates repeated runs as records with an explicit seven day window', function () {
    $this->travelTo(now()->startOfSecond());
    $this->actingAs(backofficeUser());
    $source = ImportSource::factory()->create();
    foreach (range(1, 2) as $number) {
        Import::create(['import_source_id' => $source->id, 'status' => ImportStatus::Completed, 'total_rows' => 47, 'imported_rows' => $number === 1 ? 47 : 0, 'updated_rows' => $number === 2 ? 47 : 0, 'started_at' => now()->subHour()]);
    }
    Import::create(['import_source_id' => $source->id, 'status' => ImportStatus::Failed, 'total_rows' => 3, 'failed_rows' => 3, 'started_at' => now()->subDay()]);
    Import::create(['import_source_id' => $source->id, 'status' => ImportStatus::Completed, 'total_rows' => 900, 'imported_rows' => 900, 'started_at' => now()->subDays(8)]);
    $deleted = Import::create(['import_source_id' => $source->id, 'status' => ImportStatus::Failed, 'total_rows' => 500, 'failed_rows' => 500, 'started_at' => now()]);
    $deleted->delete();

    expect(backofficeStats(ImportOverview::class))->toBe([
        'Gelezen records (7 dagen)' => 97,
        'Toegepast (7 dagen)' => 94,
        'Mislukte records (7 dagen)' => 3,
    ]);
    expect(backofficeStats(OperationalAttentionOverview::class)['Importruns met fouten (7 dagen)'])->toBe(1);
});

test('operational counts use pending and manual invoice release states rather than payment assumptions', function () {
    $this->actingAs(backofficeUser());
    $company = Company::factory()->create(['status' => CompanyStatus::Pending]);
    Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Pending]);
    Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Draft]);
    Order::factory()->for($company)->create(['channel' => OrderChannel::ManualInvoice, 'manual_placement_status' => ManualPlacementStatus::Draft]);
    Order::factory()->for($company)->create(['channel' => OrderChannel::ManualInvoice, 'manual_placement_status' => ManualPlacementStatus::InvoiceIssued]);
    Order::factory()->for($company)->create(['channel' => OrderChannel::ManualInvoice, 'manual_placement_status' => ManualPlacementStatus::Cancelled]);
    Order::factory()->for($company)->create(['channel' => OrderChannel::ManualInvoice, 'manual_placement_status' => ManualPlacementStatus::InvoiceIssued, 'placement_credits_released_at' => now()]);
    Order::factory()->for($company)->create(['channel' => OrderChannel::Stripe]);
    $stats = backofficeStats(OperationalAttentionOverview::class);
    expect($stats['Vacatures wachten op beoordeling'])->toBe(1)
        ->and($stats['Bedrijven wachten op goedkeuring'])->toBe(1)
        ->and($stats['Handmatige bestellingen: actie nodig'])->toBe(2);
});

test('dashboard visibility protects commercial and import data while retaining editorial and current save metrics', function (string $role, bool $staff, bool $admin) {
    $this->actingAs(backofficeUser($role));
    expect(OperationalAttentionOverview::canView())->toBe($staff)
        ->and(SavedContentStatisticsWidget::canView())->toBe($staff)
        ->and(TopSavedVacancies::canView())->toBe($staff)
        ->and(TopSavedCompanies::canView())->toBe($staff)
        ->and(ImportOverview::canView())->toBe($admin)
        ->and(RecentImportRuns::canView())->toBe($admin);
    if ($staff && ! $admin) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $stats = backofficeStats(OperationalAttentionOverview::class);
        $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
        DB::disableQueryLog();
        expect(array_keys($stats))->toBe(['Vacatures wachten op beoordeling', 'Bedrijven wachten op goedkeuring'])
            ->and($queries)->not->toContain('from "orders"', 'from "placement_credits"', 'from "imports"', 'from "order_operations"');
        Livewire::test(OperationalAttentionOverview::class)->assertDontSee('Handmatige bestellingen: actie nodig')->assertDontSee('Plaatsingsrechten: controle vereist');
    }
})->with([
    ['super-admin', true, true], ['admin', true, true], ['editor', true, false], ['employer', false, false], ['candidate', false, false],
]);

test('empty dashboard uses zero totals and useful empty tables without polling', function () {
    $this->actingAs(backofficeUser());
    expect(array_values(backofficeStats(ImportOverview::class)))->toBe([0, 0, 0])
        ->and(array_values(backofficeStats(SavedContentStatisticsWidget::class)))->toBe([0, 0]);
    Livewire::test(RecentImportRuns::class)->assertSee('Nog geen importruns')->assertDontSee('wire:poll', false);
    Livewire::test(TopSavedVacancies::class)->assertSee('Nog geen bewaarde vacatures')->assertDontSee('wire:poll', false);
    Livewire::test(TopSavedCompanies::class)->assertSee('Nog geen bewaarde bedrijven')->assertDontSee('wire:poll', false);
    Livewire::test(ImportOverview::class)->assertDontSee('wire:poll', false);
    Livewire::test(OperationalAttentionOverview::class)->assertDontSee('wire:poll', false);
});

test('large current save rankings and import history remain database paginated and sortable', function () {
    $admin = backofficeUser();
    $saver = User::factory()->create();
    $company = Company::factory()->create();
    $vacancies = Vacancy::factory()->count(120)->for($company)->create(['is_filled' => false]);
    $saver->savedVacancies()->attach($vacancies->modelKeys());
    $source = ImportSource::factory()->for($company)->create();
    foreach (range(1, 120) as $number) {
        Import::create(['import_source_id' => $source->id, 'status' => ImportStatus::Completed, 'total_rows' => 1, 'imported_rows' => 1, 'started_at' => now()->subMinutes($number)]);
    }
    $this->actingAs($admin);
    expect(backofficeStats(SavedContentStatisticsWidget::class)['Bewaarde vacatures'])->toBe(120)
        ->and(backofficeStats(ImportOverview::class)['Toegepast (7 dagen)'])->toBe(120);
    $component = Livewire::test(TopSavedVacancies::class)->sortTable('title', 'asc');
    expect($component->instance()->getTableRecords()->count())->toBe(5);
    $component->assertCanSeeTableRecords($vacancies->sortBy('title')->take(5), inOrder: true);
    $runs = Livewire::test(RecentImportRuns::class);
    expect($runs->instance()->getTableRecords()->count())->toBe(5);
    $runs->assertCanSeeTableRecords(Import::query()->orderByDesc('started_at')->limit(5)->get(), inOrder: true);
});
