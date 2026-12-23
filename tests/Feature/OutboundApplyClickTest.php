<?php

use App\Enums\ApplicationMode;
use App\Enums\ApplyClickType;
use App\Enums\CompanyStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\OutboundApplyClick;
use App\Models\Vacancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-11-13 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function externallyApplicableVacancy(array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => Company::factory()->state(['status' => CompanyStatus::Active]),
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Import,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        'application_mode' => ApplicationMode::External,
        'application_url' => 'https://joobs.be/nl/jobs/k7Qd2XvP?utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=SM260142&utm_content=antwerpen',
        ...$attributes,
    ]);
}

test('an eligible external apply request records the vacancy attribution and preserves the stored URL exactly', function () {
    $source = ImportSource::factory()->create();
    $vacancy = externallyApplicableVacancy(['import_source_id' => $source]);
    $destination = $vacancy->application_url;

    $this->get(route('vacancies.apply.external', $vacancy))
        ->assertRedirect($destination);

    $click = OutboundApplyClick::query()->sole();

    expect($click->vacancy->is($vacancy))->toBeTrue()
        ->and($click->event_type)->toBe(ApplyClickType::External)
        ->and($click->vacancy->importSource->is($source))->toBeTrue()
        ->and($click->vacancy->company->is($vacancy->company))->toBeTrue()
        ->and($click->clicked_at->toDateTimeString())->toBe('2026-11-13 12:00:00')
        ->and(Application::query()->count())->toBe(0);
});

test('each successful repeated request is recorded as a separate raw outbound click', function () {
    $vacancy = externallyApplicableVacancy();

    $this->get(route('vacancies.apply.external', $vacancy))->assertRedirect($vacancy->application_url);
    $this->get(route('vacancies.apply.external', $vacancy))->assertRedirect($vacancy->application_url);

    expect($vacancy->outboundApplyClicks()->count())->toBe(2);
});

test('the endpoint never accepts a request supplied redirect target', function () {
    $vacancy = externallyApplicableVacancy();

    $this->get(route('vacancies.apply.external', $vacancy).'?url=https://attacker.example/phishing')
        ->assertRedirect($vacancy->application_url);

    expect(OutboundApplyClick::query()->count())->toBe(1);
});

test('non external application modes cannot create outbound click events', function (ApplicationMode $mode) {
    $vacancy = externallyApplicableVacancy(['application_mode' => $mode]);

    $this->get(route('vacancies.apply.external', $vacancy))->assertNotFound();

    expect(OutboundApplyClick::query()->count())->toBe(0);
})->with([
    'internal' => ApplicationMode::Internal,
    'email' => ApplicationMode::Email,
]);

test('missing or unsafe stored application URLs are rejected without recording', function (?string $destination) {
    $vacancy = externallyApplicableVacancy(['application_url' => $destination]);

    $this->get(route('vacancies.apply.external', $vacancy))->assertNotFound();

    expect(OutboundApplyClick::query()->count())->toBe(0);
})->with([
    'missing' => null,
    'malformed' => 'not-a-url',
    'non-http scheme' => 'ftp://partner.example/job/42',
    'protocol relative' => '//partner.example/job/42',
    'header control characters' => "https://partner.example/job/42\r\nX-Injected: yes",
    'credentials in URL' => 'https://user:secret@partner.example/job/42',
]);

test('vacancies outside the public lifecycle cannot create outbound click events', function (array $attributes) {
    $vacancy = externallyApplicableVacancy($attributes);

    $this->get(route('vacancies.apply.external', $vacancy))->assertNotFound();

    expect(OutboundApplyClick::query()->count())->toBe(0);
})->with([
    'draft' => [['status' => VacancyStatus::Draft]],
    'filled' => [['is_filled' => true]],
    'not published yet' => [['published_at' => Carbon::parse('2026-11-14 12:00:00')]],
    'deadline passed' => [['deadline_at' => Carbon::parse('2026-11-12 12:00:00')]],
    'expired' => [['expires_at' => Carbon::parse('2026-11-12 12:00:00')]],
]);

test('a vacancy for a non-public company cannot create an outbound click event', function () {
    $vacancy = externallyApplicableVacancy();
    $vacancy->company->update(['status' => CompanyStatus::Draft]);

    $this->get(route('vacancies.apply.external', $vacancy))->assertNotFound();

    expect(OutboundApplyClick::query()->count())->toBe(0);
});

test('outbound click storage contains only the vacancy key, event timestamp and event type', function () {
    expect(Schema::getColumnListing('outbound_apply_clicks'))->toBe([
        'id',
        'vacancy_id',
        'clicked_at',
        'event_type',
    ]);
});

test('a VNOM vacancy uses its source slug as the campaign without changing the saved destination', function () {
    $original = 'https://www.vnom.nl/voorbeeld/sollicitatie-start/';
    $vacancy = externallyApplicableVacancy([
        'import_source_id' => ImportSource::factory()->create(['slug' => 'vnom']),
        'application_url' => $original,
    ]);
    $target = $original.'?utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=vnom';

    $this->head(route('vacancies.apply.external', $vacancy))->assertRedirect($target);
    expect(OutboundApplyClick::query()->count())->toBe(0);

    $this->get(route('vacancies.apply.external', $vacancy).'?utm_campaign=visitor&url=https://other.example')
        ->assertRedirect($target);

    expect($vacancy->refresh()->application_url)->toBe($original)
        ->and(OutboundApplyClick::query()->sole()->event_type)->toBe(ApplyClickType::External);
});

test('external attribution appends only missing parameters and preserves the exact partner query', function (string $suffix, string $expected) {
    $base = 'https://partner.example/jobs/apply';
    $vacancy = externallyApplicableVacancy(['import_source_id' => null, 'application_url' => $base.$suffix]);

    $this->get(route('vacancies.apply.external', $vacancy))->assertRedirect($base.$expected);

    expect($vacancy->refresh()->application_url)->toBe($base.$suffix)
        ->and(OutboundApplyClick::query()->sole()->event_type)->toBe(ApplyClickType::External);
})->with([
    'manual without query' => ['', '?utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=handmatig'],
    'empty query and fragment' => ['?#apply', '?utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=handmatig#apply'],
    'encoded duplicate keys and click IDs' => [
        '?tag=hello%20world&tag=hello+world&click_id=Ab%2Fc%3D&gclid=ABC#apply%20now',
        '?tag=hello%20world&tag=hello+world&click_id=Ab%2Fc%3D&gclid=ABC&utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=handmatig#apply%20now',
    ],
    'existing encoded UTM name and empty UTM' => [
        '?ut%6D_source=partner&utm_campaign=&city=Den+Haag',
        '?ut%6D_source=partner&utm_campaign=&city=Den+Haag&utm_medium=jobboard',
    ],
    'signed' => [
        '?job=42&X-Amz-Signature=illustrative%2Bvalue#apply',
        '?job=42&X-Amz-Signature=illustrative%2Bvalue#apply',
    ],
    'sensitive encoded key' => [
        '?access%5ftoken=example&ref=partner',
        '?access%5ftoken=example&ref=partner',
    ],
    'partner authentication flow' => [
        '?authState=register&applyToJobID=example',
        '?authState=register&applyToJobID=example',
    ],
]);

test('source attribution settings add a stable vacancy reference while preserving partner UTMs', function () {
    $original = 'https://partner.example/apply?utm_medium=feed';
    $source = ImportSource::factory()->create(['configuration' => [
        'application_attribution' => [
            'utm_source' => 'smv',
            'utm_medium' => 'jobs',
            'utm_campaign' => 'orange-career',
            'include_vacancy_id' => true,
        ],
    ]]);
    $vacancy = externallyApplicableVacancy(['import_source_id' => $source, 'application_url' => $original]);

    $this->get(route('vacancies.apply.external', $vacancy))
        ->assertRedirect($original.'&utm_source=smv&utm_campaign=orange-career&utm_content=smv-'.$vacancy->id);
});

test('source opt-outs preserve the complete URL and still record a click', function (array $settings) {
    $original = 'https://partner.example/apply?ref=A%2Fb#formulier';
    $source = ImportSource::factory()->create(['configuration' => ['application_attribution' => $settings]]);
    $vacancy = externallyApplicableVacancy(['import_source_id' => $source, 'application_url' => $original]);

    $this->get(route('vacancies.apply.external', $vacancy))->assertRedirect($original);

    expect(OutboundApplyClick::query()->sole()->event_type)->toBe(ApplyClickType::External);
})->with([
    'disabled' => [['enabled' => false]],
    'original URL' => [['preserve_url' => true]],
]);

test('the email entry point records one event and serves a mail link using only the stored destination', function () {
    $vacancy = externallyApplicableVacancy([
        'application_mode' => ApplicationMode::Email,
        'application_email' => 'recruitment+vacatures@example.test',
        'title' => 'Commercieel medewerker & sales',
    ]);
    $url = route('vacancies.apply.email', $vacancy);

    $this->head($url)->assertOk();
    expect(OutboundApplyClick::query()->count())->toBe(0);

    $subject = rawurlencode("Sollicitatie: Commercieel medewerker & sales (SMV-{$vacancy->id})");
    $this->get($url.'?email=visitor@example.test&subject=ignored')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('href="mailto:recruitment%2Bvacatures@example.test?subject='.$subject.'"', false)
        ->assertSeeText('recruitment+vacatures@example.test')
        ->assertDontSee('visitor@example.test');

    $click = OutboundApplyClick::query()->sole();

    expect($click->vacancy_id)->toBe($vacancy->id)
        ->and($click->event_type)->toBe(ApplyClickType::Email)
        ->and(Application::query()->count())->toBe(0);
});

test('the email entry point refuses unavailable or invalid vacancies without recording', function (array $attributes) {
    $vacancy = externallyApplicableVacancy([
        'application_mode' => ApplicationMode::Email,
        'application_email' => 'recruitment@example.test',
        ...$attributes,
    ]);

    $this->get(route('vacancies.apply.email', $vacancy))->assertNotFound();

    expect(OutboundApplyClick::query()->count())->toBe(0);
})->with([
    'draft vacancy' => [['status' => VacancyStatus::Draft]],
    'hidden company' => [['company_id' => fn () => Company::factory()->create(['status' => CompanyStatus::Draft])->id]],
    'external mode' => [['application_mode' => ApplicationMode::External]],
    'internal mode' => [['application_mode' => ApplicationMode::Internal]],
    'invalid email' => [['application_email' => 'invalid']],
    'injected header' => [['application_email' => 'recruitment@example.test?bcc=other@example.test']],
]);
