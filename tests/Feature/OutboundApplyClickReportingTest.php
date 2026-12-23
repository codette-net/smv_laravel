<?php

use App\Enums\ApplicationMode;
use App\Enums\ApplyClickType;
use App\Enums\VacancyStatus;
use App\Filament\Pages\OutboundApplyClickReporting;
use App\Models\Application;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\OutboundApplyClick;
use App\Models\User;
use App\Models\Vacancy;
use App\Models\VacancyDetailView;
use App\Support\Analytics\OutboundApplyClickCsv;
use App\Support\Analytics\OutboundApplyClickFilters;
use App\Support\Analytics\OutboundApplyClickReport;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-11-20 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function clickReportUser(string $role): User
{
    Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function clickReportVacancy(Company $company, ?ImportSource $source, string $title): Vacancy
{
    return Vacancy::factory()->for($company)->create([
        'title' => $title,
        'status' => VacancyStatus::Active,
        'import_source_id' => $source,
        'source_reference' => 'ref-'.str($title)->slug(),
    ]);
}

function recordOutboundClick(Vacancy $vacancy, string $clickedAt): OutboundApplyClick
{
    $click = new OutboundApplyClick;
    $click->vacancy()->associate($vacancy);
    $click->clicked_at = Carbon::parse($clickedAt, 'UTC');
    $click->save();

    return $click;
}

function recordVacancyDetailView(Vacancy $vacancy, string $viewedAt): VacancyDetailView
{
    $view = new VacancyDetailView;
    $view->vacancy()->associate($vacancy);
    $view->viewed_at = Carbon::parse($viewedAt, 'UTC');
    $view->save();

    return $view;
}

test('only administrators can access outbound click reporting', function (string $role, bool $allowed) {
    $this->actingAs(clickReportUser($role));

    expect(OutboundApplyClickReporting::canAccess())->toBe($allowed);

    $response = $this->get(OutboundApplyClickReporting::getUrl());
    $allowed ? $response->assertOk() : $response->assertForbidden();
})->with([
    'super admin' => ['super-admin', true],
    'admin' => ['admin', true],
    'editor' => ['editor', false],
]);

test('public and ordinary authenticated users cannot access outbound click reporting', function () {
    $this->get(OutboundApplyClickReporting::getUrl())->assertRedirect();

    $this->actingAs(clickReportUser('candidate'))
        ->get(OutboundApplyClickReporting::getUrl())
        ->assertForbidden();
});

test('report aggregates totals by vacancy company and import source including manual vacancies', function () {
    $companyA = Company::factory()->create(['name' => 'Alpha BV']);
    $companyB = Company::factory()->create(['name' => 'Beta BV']);
    $joobs = ImportSource::factory()->create(['name' => 'Joobs']);
    $vnom = ImportSource::factory()->create(['name' => 'VNOM']);
    $joobsVacancy = clickReportVacancy($companyA, $joobs, 'Joobs accountmanager');
    $manualVacancy = clickReportVacancy($companyA, null, 'Handmatige marketeer');
    $vnomVacancy = clickReportVacancy($companyB, $vnom, 'VNOM salesmanager');

    recordOutboundClick($joobsVacancy, '2026-11-01 10:00:00');
    recordOutboundClick($joobsVacancy, '2026-11-10 10:00:00');
    recordOutboundClick($joobsVacancy, '2026-10-01 10:00:00');
    recordOutboundClick($manualVacancy, '2026-11-11 10:00:00');
    recordOutboundClick($vnomVacancy, '2026-11-12 10:00:00');
    recordOutboundClick($vnomVacancy, '2026-11-13 10:00:00');

    $filters = OutboundApplyClickFilters::fromArray([]);
    $report = app(OutboundApplyClickReport::class);
    $vacancies = $report->vacancies($filters)->get()->keyBy('id');

    expect($report->total($filters))->toBe(5)
        ->and($vacancies[$joobsVacancy->id]->outbound_apply_clicks_count)->toBe(2)
        ->and($vacancies[$manualVacancy->id]->outbound_apply_clicks_count)->toBe(1)
        ->and($vacancies[$vnomVacancy->id]->outbound_apply_clicks_count)->toBe(2)
        ->and($report->companies($filters)->pluck('click_count', 'name')->all())->toBe([
            'Alpha BV' => 3,
            'Beta BV' => 2,
        ])
        ->and($report->importSources($filters)->pluck('click_count', 'name')->all())->toBe([
            'Joobs' => 2,
            'VNOM' => 2,
            '' => 1,
        ]);
});

test('date vacancy company source and combined filters constrain the same raw events', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $joobs = ImportSource::factory()->create(['name' => 'Joobs']);
    $vnom = ImportSource::factory()->create(['name' => 'VNOM']);
    $joobsA = clickReportVacancy($companyA, $joobs, 'Joobs A');
    $joobsB = clickReportVacancy($companyB, $joobs, 'Joobs B');
    $vnomA = clickReportVacancy($companyA, $vnom, 'VNOM A');

    recordOutboundClick($joobsA, '2026-11-05 08:00:00');
    recordOutboundClick($joobsA, '2026-11-15 08:00:00');
    recordOutboundClick($joobsB, '2026-11-16 08:00:00');
    recordOutboundClick($vnomA, '2026-11-17 08:00:00');

    $report = app(OutboundApplyClickReport::class);

    expect($report->total(OutboundApplyClickFilters::fromArray(['date_from' => '2026-11-15', 'date_to' => '2026-11-16'])))->toBe(2)
        ->and($report->total(OutboundApplyClickFilters::fromArray(['vacancy_id' => $joobsA->id])))->toBe(2)
        ->and($report->total(OutboundApplyClickFilters::fromArray(['company_id' => $companyA->id])))->toBe(3)
        ->and($report->total(OutboundApplyClickFilters::fromArray(['import_source_id' => $joobs->id])))->toBe(3)
        ->and($report->total(OutboundApplyClickFilters::fromArray([
            'date_from' => '2026-11-15',
            'date_to' => '2026-11-20',
            'company_id' => $companyA->id,
            'import_source_id' => $joobs->id,
        ])))->toBe(1);
});

test('report includes views-only clicks-only and combined Vacancies with explicit raw CTR semantics', function () {
    $company = Company::factory()->create(['name' => 'CTR Bedrijf']);
    $source = ImportSource::factory()->create(['name' => 'CTR Bron']);
    $viewsOnly = clickReportVacancy($company, null, 'Alleen views');
    $clicksOnly = clickReportVacancy($company, $source, 'Alleen clicks');
    $both = clickReportVacancy($company, $source, 'Views en clicks');

    recordVacancyDetailView($viewsOnly, '2026-11-01 00:00:00');
    recordVacancyDetailView($viewsOnly, '2026-11-20 23:59:59');
    recordOutboundClick($clicksOnly, '2026-11-10 10:00:00');
    foreach (range(1, 4) as $minute) {
        recordVacancyDetailView($both, "2026-11-12 10:0{$minute}:00");
    }
    recordOutboundClick($both, '2026-11-12 10:10:00');

    $filters = OutboundApplyClickFilters::fromArray([
        'date_from' => '2026-11-01',
        'date_to' => '2026-11-20',
    ]);
    $report = app(OutboundApplyClickReport::class);
    $vacancies = $report->vacancies($filters)->get()->keyBy('id');

    expect($vacancies)->toHaveCount(3)
        ->and($vacancies[$viewsOnly->id]->vacancy_detail_views_count)->toBe(2)
        ->and($vacancies[$viewsOnly->id]->outbound_apply_clicks_count)->toBe(0)
        ->and($vacancies[$clicksOnly->id]->vacancy_detail_views_count)->toBe(0)
        ->and($vacancies[$clicksOnly->id]->outbound_apply_clicks_count)->toBe(1)
        ->and($report->rawCtr(0, 2))->toBe(0.0)
        ->and($report->rawCtr(1, 0))->toBeNull()
        ->and($report->rawCtr(1, 4))->toBe(25.0)
        ->and($report->rawCtr(3, 2))->toBe(150.0)
        ->and($report->totalViews($filters))->toBe(6)
        ->and($report->total($filters))->toBe(2)
        ->and($report->companies($filters)->sole()->view_count)->toBe(6)
        ->and($report->companies($filters)->sole()->click_count)->toBe(2)
        ->and($report->importSources($filters)->pluck('view_count', 'name')->all())->toBe([
            'CTR Bron' => 4,
            '' => 2,
        ]);
});

test('the Filament report supports filtering sorting zero results and raw repeat semantics', function () {
    $admin = clickReportUser('admin');
    $companyA = Company::factory()->create(['name' => 'A-bedrijf']);
    $companyB = Company::factory()->create(['name' => 'B-bedrijf']);
    $sourceA = ImportSource::factory()->create(['name' => 'A-bron']);
    $sourceZ = ImportSource::factory()->create(['name' => 'Z-bron']);
    $low = clickReportVacancy($companyA, $sourceZ, 'Weinig clicks');
    $high = clickReportVacancy($companyB, $sourceA, 'Veel clicks');

    recordOutboundClick($low, '2026-11-18 10:00:00');
    recordOutboundClick($high, '2026-11-18 10:00:00');
    recordOutboundClick($high, '2026-11-18 10:00:00');

    Livewire::actingAs($admin)
        ->test(OutboundApplyClickReporting::class)
        ->assertSee('Externe sollicitatie-CTR (ruw)')
        ->assertSee('unieke bezoekers of kandidaten', false)
        ->assertSee('maximaal 24 maanden')
        ->sortTable('outbound_apply_clicks_count', 'asc')
        ->assertCanSeeTableRecords([$low, $high], inOrder: true)
        ->sortTable('title', 'asc')
        ->assertCanSeeTableRecords([$high, $low], inOrder: true)
        ->sortTable('company.name', 'asc')
        ->assertCanSeeTableRecords([$low, $high], inOrder: true)
        ->sortTable('importSource.name', 'asc')
        ->assertCanSeeTableRecords([$high, $low], inOrder: true)
        ->filterTable('company', $companyA->id)
        ->assertCanSeeTableRecords([$low])
        ->assertCanNotSeeTableRecords([$high])
        ->filterTable('period', ['from' => '2026-10-01', 'to' => '2026-10-02'])
        ->assertCountTableRecords(0);
});

test('CSV exports deterministic aggregate rows for the selected period without personal data', function () {
    $company = Company::factory()->create(['name' => 'Acme Sales', 'email' => 'private-company@example.test']);
    $joobs = ImportSource::factory()->create(['name' => 'Joobs']);
    $joobsVacancy = clickReportVacancy($company, $joobs, 'Accountmanager Antwerpen');
    $manualVacancy = clickReportVacancy($company, null, 'Marketingmanager Utrecht');
    recordOutboundClick($joobsVacancy, '2026-11-10 09:00:00');
    recordOutboundClick($joobsVacancy, '2026-11-10 09:00:01');
    recordOutboundClick($manualVacancy, '2026-11-11 09:00:00');
    recordVacancyDetailView($joobsVacancy, '2026-11-10 08:00:00');
    recordVacancyDetailView($joobsVacancy, '2026-11-10 08:01:00');
    recordVacancyDetailView($joobsVacancy, '2026-11-10 08:02:00');
    recordVacancyDetailView($joobsVacancy, '2026-11-10 08:03:00');

    $filters = OutboundApplyClickFilters::fromArray([
        'date_from' => '2026-11-01',
        'date_to' => '2026-11-20',
    ]);
    $csv = app(OutboundApplyClickCsv::class)->generate($filters);
    $lines = preg_split('/\r\n|\r|\n/', trim($csv));

    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF")))->toBe([
            'vacancy_id',
            'source_reference',
            'vacancy_title',
            'company',
            'import_source',
            'vacancy_status',
            'raw_vacancy_detail_views',
            'raw_outbound_apply_clicks',
            'raw_outbound_apply_ctr_percent',
            'period_from_utc',
            'period_to_utc',
            'raw_email_apply_clicks',
            'raw_email_apply_ctr_percent',
            'internal_applications',
            'raw_apply_intent_clicks',
            'configured_utm_campaign',
        ])
        ->and($lines[1])->toContain('Accountmanager Antwerpen', 'Joobs', ',4,2,50.00,2026-11-01,2026-11-20')
        ->and($lines[2])->toContain('Marketingmanager Utrecht', 'Geen importbron', ',0,1,N/A,2026-11-01,2026-11-20')
        ->and($csv)->not->toContain('private-company@example.test', 'ip_address', 'user_agent', 'candidate');
});

test('vacancy and source engagement count historical clicks, email clicks, and internal applications independently', function () {
    $company = Company::factory()->create();
    $source = ImportSource::factory()->create([
        'name' => 'Partner A',
        'configuration' => ['application_attribution' => ['utm_campaign' => 'partner-a']],
    ]);
    $vacancy = clickReportVacancy($company, $source, 'Accountmanager');
    $vacancy->update(['application_mode' => ApplicationMode::Email]);
    $internal = clickReportVacancy($company, $source, 'Interne sollicitaties');
    $other = clickReportVacancy($company, null, 'Andere bron');
    foreach ([$vacancy, $other] as $record) {
        // Existing rows have the database default and retain their external meaning after a mode change.
        recordOutboundClick($record, '2026-11-18 10:00:00');
    }
    foreach (['2026-11-18 11:00:00', '2026-11-18 11:02:00', '2026-11-19 10:00:00'] as $date) {
        $vacancy->outboundApplyClicks()->create(['event_type' => ApplyClickType::Email])
            ->forceFill(['clicked_at' => $date])->save();
    }
    foreach (range(1, 4) as $minute) {
        recordVacancyDetailView($vacancy, "2026-11-18 10:0{$minute}:00");
    }
    Application::factory()->for($internal)->create(['created_at' => '2026-11-18 12:00:00']);
    Application::factory()->for($internal)->create(['created_at' => '2026-11-19 12:00:00']);
    Application::factory()->for($internal)->create([
        'created_at' => '2026-11-18 14:00:00',
        'deleted_at' => '2026-11-18 15:00:00',
    ]);

    $filters = OutboundApplyClickFilters::fromArray([
        'date_from' => '2026-11-18',
        'date_to' => '2026-11-18',
        'company_id' => $company->id,
        'import_source_id' => $source->id,
    ]);
    $report = app(OutboundApplyClickReport::class);
    $vacancies = $report->vacancies($filters)->get()->keyBy('id');
    $partner = $report->importSources($filters)->sole();

    expect($vacancies)->toHaveCount(2)
        ->and($vacancies[$vacancy->id]->outbound_apply_clicks_count)->toBe(1)
        ->and($vacancies[$vacancy->id]->email_apply_clicks_count)->toBe(2)
        ->and($vacancies[$vacancy->id]->applications_count)->toBe(0)
        ->and($vacancies[$internal->id]->applications_count)->toBe(1)
        ->and($report->total($filters))->toBe(1)
        ->and($report->totalViews($filters))->toBe(4)
        ->and($report->totalClicks($filters, ApplyClickType::Email))->toBe(2)
        ->and($report->totalApplications($filters))->toBe(1)
        ->and($partner->click_count)->toBe(1)
        ->and($partner->email_click_count)->toBe(2)
        ->and($partner->view_count)->toBe(4)
        ->and($partner->campaign)->toBe('partner-a')
        ->and(app(OutboundApplyClickCsv::class)->generate($filters))
        ->toContain(',4,1,25.00,2026-11-18,2026-11-18,2,50.00,0,3,partner-a')
        ->toContain(',0,0,N/A,2026-11-18,2026-11-18,0,N/A,1,0,partner-a');

    Livewire::actingAs(clickReportUser('admin'))
        ->test(OutboundApplyClickReporting::class)
        ->filterTable('import_source', $source->id)
        ->filterTable('period', ['from' => '2026-11-18', 'to' => '2026-11-18'])
        ->assertSee('UTM-campagne partner-a')
        ->assertSee('E-mailklikken')
        ->assertSee('Interne sollicitaties')
        ->assertCanSeeTableRecords([$vacancy, $internal])
        ->assertCanNotSeeTableRecords([$other]);
});

test('the admin CSV download uses the current table filters', function () {
    $admin = clickReportUser('admin');
    $includedCompany = Company::factory()->create();
    $excludedCompany = Company::factory()->create();
    $included = clickReportVacancy($includedCompany, null, 'In CSV');
    $excluded = clickReportVacancy($excludedCompany, null, 'Niet in CSV');
    recordOutboundClick($included, '2026-11-18 10:00:00');
    recordOutboundClick($excluded, '2026-11-18 10:00:00');

    $expected = app(OutboundApplyClickCsv::class)->generate(OutboundApplyClickFilters::fromArray([
        'date_from' => '2026-10-22',
        'date_to' => '2026-11-20',
        'company_id' => $includedCompany->id,
    ]));

    Livewire::actingAs($admin)
        ->test(OutboundApplyClickReporting::class)
        ->filterTable('company', $includedCompany->id)
        ->call('downloadCsv')
        ->assertFileDownloaded('outbound-apply-clicks-2026-10-22-2026-11-20.csv', $expected);
});

test('reporting indexes support date-first and per-vacancy date-range queries', function () {
    $indexColumns = collect(Schema::getIndexes('outbound_apply_clicks'))->pluck('columns');
    $viewIndexColumns = collect(Schema::getIndexes('vacancy_detail_views'))->pluck('columns');

    expect($indexColumns)->toContain(['clicked_at'])
        ->and($indexColumns)->toContain(['vacancy_id', 'clicked_at'])
        ->and($viewIndexColumns)->toContain(['viewed_at'])
        ->and($viewIndexColumns)->toContain(['vacancy_id', 'viewed_at']);
});
