<?php

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Enums\ApplicationMode;
use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Enums\CompanyStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Jobs\SendCommercialNotification;
use App\Mail\ApplicationReceivedConfirmationMail;
use App\Mail\EmployerNewApplicationMail;
use App\Models\Application;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();
    Mail::fake();
    config([
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'operations@example.test',
        'commercial_mail.retry_delay_seconds' => 1,
    ]);
});

/** @return array{0: Vacancy, 1: User} */
function applicationMailVacancy(array $companyAttributes = []): array
{
    $owner = User::factory()->create(['email' => 'owner@example.test']);
    $company = Company::factory()->for($owner)->create([
        'name' => 'Voorbeeld Werkgever',
        'email' => 'sollicitaties@example.test',
        'status' => CompanyStatus::Active,
        ...$companyAttributes,
    ]);
    $vacancy = Vacancy::factory()->for($company)->create([
        'title' => 'Senior accountmanager',
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        'application_mode' => ApplicationMode::Internal,
    ]);

    return [$vacancy, $owner];
}

function applicationMailData(array $overrides = []): array
{
    return [
        'candidate_name' => 'Sanne Sollicitant',
        'candidate_email' => 'sanne@example.test',
        'candidate_phone' => '0612345678',
        'candidate_location' => 'Utrecht',
        'motivation' => 'Ik licht mijn motivatie graag toe.',
        ...$overrides,
    ];
}

test('accepted internal application records one durable applicant and employer intent', function (): void {
    [$vacancy] = applicationMailVacancy();

    $this->post(route('applications.store', $vacancy), applicationMailData())
        ->assertRedirect(route('applications.success', $vacancy));

    $application = Application::query()->sole();
    $applicant = CommercialNotification::query()->where('type', CommercialNotificationType::ApplicationReceivedConfirmation->value)->sole();
    $employer = CommercialNotification::query()->where('type', CommercialNotificationType::EmployerNewApplication->value)->sole();

    expect($applicant->logical_key)->toBe("application:{$application->id}:received")
        ->and($applicant->application_id)->toBe($application->id)
        ->and($applicant->recipient_email)->toBe('sanne@example.test')
        ->and($applicant->payload)->toHaveKeys(['candidate_name', 'vacancy_title', 'company_name', 'submitted_at', 'account_applications_url'])
        ->and($applicant->payload)->not->toHaveKeys(['candidate_email', 'candidate_phone', 'motivation', 'cv_path'])
        ->and($employer->recipient_email)->toBe('sollicitaties@example.test')
        ->and(CommercialNotification::count())->toBe(2);
});

test('application mails render Dutch details and never receive operations bcc', function (): void {
    [$vacancy] = applicationMailVacancy();
    $application = $vacancy->applications()->create(applicationMailData());
    app(RecordCommercialNotification::class)->applicationAccepted($application);

    $applicant = CommercialNotification::query()->where('type', CommercialNotificationType::ApplicationReceivedConfirmation->value)->sole();
    $employer = CommercialNotification::query()->where('type', CommercialNotificationType::EmployerNewApplication->value)->sole();
    $applicantText = view('mail.applications.received-confirmation-text', ['commercialNotification' => $applicant])->render();
    $employerText = view('mail.applications.employer-notification-text', ['commercialNotification' => $employer])->render();
    (new SendCommercialNotification($applicant->id))->handle();
    (new SendCommercialNotification($employer->id))->handle();

    expect($applicantText)->toContain('Uw sollicitatie is ontvangen', 'Senior accountmanager', 'Voorbeeld Werkgever')
        ->not->toContain('0612345678', 'Ik licht mijn motivatie graag toe.')
        ->and($employerText)->toContain('Nieuwe sollicitatie ontvangen', 'sanne@example.test', 'Ik licht mijn motivatie graag toe.');

    Mail::assertSent(ApplicationReceivedConfirmationMail::class, function (ApplicationReceivedConfirmationMail $mail): bool {
        expect($mail->render())->toContain('Uw sollicitatie is ontvangen', 'Senior accountmanager', 'Voorbeeld Werkgever', 'geen marketingtracking')
            ->not->toContain('0612345678', 'Ik licht mijn motivatie graag toe.');

        return $mail->hasTo('sanne@example.test') && ! $mail->hasBcc('operations@example.test');
    });
    Mail::assertSent(EmployerNewApplicationMail::class, function (EmployerNewApplicationMail $mail): bool {
        expect($mail->render())->toContain('Nieuwe sollicitatie ontvangen', 'Sanne Sollicitant', 'sanne@example.test', '0612345678')
            ->toContain('Ik licht mijn motivatie graag toe.')
            ->not->toContain('cv_path');

        return $mail->hasTo('sollicitaties@example.test') && ! $mail->hasBcc('operations@example.test');
    });
});

test('employer mail attaches only an existing optional private cv', function (): void {
    Storage::fake('local');
    [$vacancy] = applicationMailVacancy();
    Storage::disk('local')->put('applications/cv.pdf', 'safe test cv');
    $application = $vacancy->applications()->create(applicationMailData(['cv_path' => 'applications/cv.pdf']));
    app(RecordCommercialNotification::class)->applicationAccepted($application);
    $intent = CommercialNotification::query()->where('type', CommercialNotificationType::EmployerNewApplication->value)->sole();

    expect((new EmployerNewApplicationMail($intent))->attachments())->toHaveCount(1);
    Storage::disk('local')->delete('applications/cv.pdf');
    expect((new EmployerNewApplicationMail($intent))->attachments())->toBe([]);
});

test('application intents are idempotent and employer address falls back to the owning user', function (): void {
    [$vacancy] = applicationMailVacancy(['email' => null]);
    $application = $vacancy->applications()->create(applicationMailData());

    app(RecordCommercialNotification::class)->applicationAccepted($application);
    app(RecordCommercialNotification::class)->applicationAccepted($application->fresh());

    expect(CommercialNotification::count())->toBe(2)
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::EmployerNewApplication->value)->sole()->recipient_email)->toBe('owner@example.test');
});

test('missing employer recipient does not suppress the applicant receipt or create a failed employer intent', function (): void {
    $company = Company::factory()->create([
        'user_id' => null,
        'email' => null,
        'status' => CompanyStatus::Active,
    ]);
    $vacancy = Vacancy::factory()->for($company)->create(['title' => 'Accountmanager']);
    $application = $vacancy->applications()->create(applicationMailData());

    $result = app(RecordCommercialNotification::class)->applicationAccepted($application);

    expect($result['applicant'])->not->toBeNull()
        ->and($result['employer'])->toBeNull()
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::ApplicationReceivedConfirmation->value)->count())->toBe(1)
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::EmployerNewApplication->value)->count())->toBe(0);
});

test('validation failure external apply and transaction rollback create no application mail', function (): void {
    [$vacancy] = applicationMailVacancy();

    $this->post(route('applications.store', $vacancy), applicationMailData(['candidate_email' => 'ongeldig']))
        ->assertSessionHasErrors('candidate_email');
    expect(Application::count())->toBe(0)->and(CommercialNotification::count())->toBe(0);

    $external = Vacancy::factory()->for($vacancy->company)->create([
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        'application_mode' => ApplicationMode::External,
        'application_url' => 'https://example.test/apply',
    ]);
    $this->get(route('vacancies.apply.external', $external))
        ->assertRedirect('https://example.test/apply?utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=handmatig');
    expect(CommercialNotification::count())->toBe(0);

    try {
        DB::transaction(function () use ($vacancy): void {
            $application = $vacancy->applications()->create(applicationMailData());
            app(RecordCommercialNotification::class)->applicationAccepted($application);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
        // Expected rollback.
    }

    expect(Application::count())->toBe(0)->and(CommercialNotification::count())->toBe(0);
});

test('smtp failure preserves the application and retry succeeds once', function (): void {
    [$vacancy] = applicationMailVacancy();
    $application = $vacancy->applications()->create(applicationMailData());
    app(RecordCommercialNotification::class)->applicationAccepted($application);
    $intent = CommercialNotification::query()->where('type', CommercialNotificationType::ApplicationReceivedConfirmation->value)->sole();

    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp unavailable'));
    expect(fn () => (new SendCommercialNotification($intent->id))->handle())->toThrow(RuntimeException::class);
    expect($application->fresh())->not->toBeNull()
        ->and($intent->fresh()->status)->toBe(CommercialNotificationStatus::RetryPending);

    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstance('mail.manager');
    Mail::fake();
    $intent->update(['next_attempt_at' => now()->subSecond()]);
    (new SendCommercialNotification($intent->id))->handle();
    (new SendCommercialNotification($intent->id))->handle();

    Mail::assertSent(ApplicationReceivedConfirmationMail::class, 1);
    expect($intent->fresh()->status)->toBe(CommercialNotificationStatus::Sent)
        ->and($intent->fresh()->attempt_count)->toBe(2);
});
