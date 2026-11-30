<?php

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\ReconcileRefund;
use App\Actions\Payments\ConfirmPayment;
use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Enums\CompanyStatus;
use App\Enums\OrderOperationStatus;
use App\Enums\OrderOperationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlacementCreditStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Jobs\SendCommercialNotification;
use App\Mail\RefundConfirmationMail;
use App\Mail\VacancyPublicationConfirmationMail;
use App\Mail\VacancySubmissionConfirmationMail;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderOperation;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vacancy;
use App\Payments\PaymentOperationResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();
    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstance('mail.manager');
    Mail::fake();
    config([
        'commercial_mail.operations_bcc.enabled' => false,
        'commercial_mail.operations_bcc.email' => null,
        'commercial_mail.retry_delay_seconds' => 1,
    ]);
});

/** @return array{0: User, 1: Company, 2: Vacancy} */
function lifecycleNotificationVacancy(array $vacancyAttributes = [], array $companyAttributes = []): array
{
    $user = User::factory()->create([
        'name' => 'Sanne Werkgever',
        'email' => fake()->unique()->safeEmail(),
    ]);
    $company = Company::factory()->for($user)->create([
        'name' => 'Duurzame Sales BV',
        'status' => CompanyStatus::Active,
        ...$companyAttributes,
    ]);
    $vacancy = Vacancy::factory()->for($company)->create([
        'title' => 'Senior accountmanager',
        'source' => VacancySource::Manual,
        'status' => VacancyStatus::Draft,
        'is_filled' => false,
        'published_at' => null,
        'deadline_at' => now()->addMonth(),
        'expires_at' => now()->addMonths(2),
        ...$vacancyAttributes,
    ]);

    return [$user, $company, $vacancy];
}

/** @return array{0: Order, 1: Payment, 2: OrderOperation} */
function lifecycleRefundOperation(?Vacancy $vacancy = null): array
{
    $user = $vacancy?->company?->user ?? User::factory()->create([
        'name' => 'Ruben Werkgever',
        'email' => 'ruben@example.test',
    ]);
    $company = $vacancy?->company ?? Company::factory()->for($user)->create(['status' => CompanyStatus::Active]);
    $package = Package::factory()->create([
        'name' => 'Standaard plaatsing',
        'slug' => 'standard',
        'price_cents' => 18_900,
        'vat_rate_basis_points' => 2100,
        'placement_quantity' => 1,
    ]);
    $order = app(CreateOrder::class)->execute($user, $company, [[
        'package' => $package,
        'vacancy' => $vacancy,
    ]], OrderStatus::PendingPayment);
    $payment = Payment::factory()->for($order)->create([
        'provider' => 'stripe',
        'provider_payment_id' => 'pi_lifecycle_'.$order->id,
        'status' => PaymentStatus::Pending,
        'amount_cents' => $order->total_cents,
        'currency' => $order->currency,
    ]);
    app(ConfirmPayment::class)->execute($payment, providerAuthoritative: true);
    $operator = User::factory()->create();
    $operation = $order->operations()->create([
        'payment_id' => $payment->id,
        'operator_user_id' => $operator->id,
        'type' => OrderOperationType::Refund,
        'status' => OrderOperationStatus::Pending,
        'reason' => 'Bevestigde volledige terugbetaling.',
        'amount_cents' => $order->total_cents,
        'currency' => $order->currency,
        'provider' => 'stripe',
        'provider_reference' => 're_lifecycle_'.$order->id,
        'provider_status' => 'pending',
        'idempotency_key' => 'refund-lifecycle-'.$order->id,
        'requested_at' => now(),
    ]);

    return [$order, $payment->fresh(), $operation];
}

function successfulLifecycleRefund(OrderOperation $operation): OrderOperation
{
    return app(ReconcileRefund::class)->execute($operation, new PaymentOperationResult(
        status: OrderOperationStatus::Succeeded,
        provider: 'stripe',
        providerReference: $operation->provider_reference,
        providerStatus: 'succeeded',
    ));
}

test('a genuinely submitted manual Vacancy records one pending moderation confirmation', function (): void {
    [$user, , $vacancy] = lifecycleNotificationVacancy(['status' => VacancyStatus::Pending]);

    $first = app(RecordCommercialNotification::class)->vacancySubmitted($vacancy);
    $second = app(RecordCommercialNotification::class)->vacancySubmitted($vacancy->fresh());

    expect($second?->id)->toBe($first?->id)
        ->and($first?->type)->toBe(CommercialNotificationType::VacancySubmissionConfirmation)
        ->and($first?->recipient_email)->toBe($user->email)
        ->and($first?->payload['vacancy_status_label'])->toBe('In afwachting')
        ->and($first?->payload['vacancy_title'])->toBe('Senior accountmanager')
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::VacancySubmissionConfirmation->value)->count())->toBe(1);

    $html = (new VacancySubmissionConfirmationMail($first))->render();
    expect($html)->toContain('nog niet publiek zichtbaar', 'Senior accountmanager', 'Duurzame Sales BV', route('account.vacancies'));
});

test('publication records only the first actual public visibility transition', function (): void {
    [$user, , $vacancy] = lifecycleNotificationVacancy(['status' => VacancyStatus::Pending]);

    $vacancy->update(['status' => VacancyStatus::Active]);
    $publication = CommercialNotification::query()->where('type', CommercialNotificationType::VacancyPublicationConfirmation->value)->sole();
    $vacancy->update(['title' => 'Senior accountmanager Benelux']);
    $vacancy->update(['status' => VacancyStatus::Archived]);
    $vacancy->update(['status' => VacancyStatus::Active, 'published_at' => now()]);

    expect(CommercialNotification::query()->where('type', CommercialNotificationType::VacancyPublicationConfirmation->value)->count())->toBe(1)
        ->and((new VacancyPublicationConfirmationMail($publication))->render())->toContain(
            'is nu publiek zichtbaar',
            route('vacancies.show', $vacancy),
        );
});

test('future publication and imported Vacancies do not generate employer lifecycle mail', function (): void {
    [, , $scheduled] = lifecycleNotificationVacancy(['status' => VacancyStatus::Pending]);
    $scheduled->update([
        'status' => VacancyStatus::Active,
        'published_at' => now()->addDay(),
    ]);
    $scheduled->update(['title' => 'Geplande vacature gewijzigd']);

    [, , $imported] = lifecycleNotificationVacancy([
        'source' => VacancySource::Import,
        'status' => VacancyStatus::Pending,
    ]);
    app(RecordCommercialNotification::class)->vacancySubmitted($imported);
    $imported->update(['status' => VacancyStatus::Active, 'published_at' => now()]);

    expect(CommercialNotification::query()->whereIn('type', [
        CommercialNotificationType::VacancySubmissionConfirmation->value,
        CommercialNotificationType::VacancyPublicationConfirmation->value,
    ])->count())->toBe(0);
});

test('Company approval can complete the canonical public visibility boundary once', function (): void {
    [, $company, $vacancy] = lifecycleNotificationVacancy([
        'status' => VacancyStatus::Active,
        'published_at' => now(),
    ], ['status' => CompanyStatus::Pending]);

    expect(Vacancy::query()->publiclyVisible()->whereKey($vacancy)->whereHas('company', fn ($query) => $query->publiclyVisible())->exists())->toBeFalse();

    $company->update(['status' => CompanyStatus::Active]);

    expect(CommercialNotification::query()->where('type', CommercialNotificationType::VacancyPublicationConfirmation->value)->count())->toBe(1);
});

test('authoritative full refund records one confirmation with accurate credit consequences', function (): void {
    [$order, $payment, $operation] = lifecycleRefundOperation();

    $confirmed = successfulLifecycleRefund($operation);
    successfulLifecycleRefund($confirmed);
    $notification = CommercialNotification::query()->where('type', CommercialNotificationType::RefundConfirmation->value)->sole();

    expect($confirmed->status)->toBe(OrderOperationStatus::Succeeded)
        ->and($notification->order_operation_id)->toBe($operation->id)
        ->and($notification->payload['refund_kind'])->toBe('full')
        ->and($notification->payload['refund_amount_cents'])->toBe($order->total_cents)
        ->and($notification->payload['payment_reference'])->toBe($payment->provider_payment_id)
        ->and($notification->payload['placement_rights']['reversed'])->toBe(1)
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::RefundConfirmation->value)->count())->toBe(1)
        ->and((new RefundConfirmationMail($notification))->render())->toContain(
            'volledige terugbetaling',
            'Niet-gebruikte plaatsingsrechten',
            'geen plaatsingsrechten hersteld',
        );
});

test('pending failed and unsupported partial refunds never produce a confirmation', function (): void {
    [$order, , $operation] = lifecycleRefundOperation();

    expect(app(RecordCommercialNotification::class)->refundConfirmed($operation))->toBeNull();

    $operation->update(['provider_status' => 'failed', 'status' => OrderOperationStatus::Failed]);
    expect(app(RecordCommercialNotification::class)->refundConfirmed($operation->fresh()))->toBeNull();

    $operation->update([
        'provider_status' => 'succeeded',
        'status' => OrderOperationStatus::Succeeded,
        'amount_cents' => $order->total_cents - 1,
    ]);
    expect(app(RecordCommercialNotification::class)->refundConfirmed($operation->fresh()))->toBeNull()
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::RefundConfirmation->value)->count())->toBe(0);
});

test('confirmed refund wording preserves requires-review placement state', function (): void {
    [, , $vacancy] = lifecycleNotificationVacancy([
        'status' => VacancyStatus::Pending,
        'placement_package' => 'standard',
    ]);
    [$order, , $operation] = lifecycleRefundOperation($vacancy);

    $confirmed = successfulLifecycleRefund($operation);
    $notification = CommercialNotification::query()->where('type', CommercialNotificationType::RefundConfirmation->value)->sole();

    expect($confirmed->status)->toBe(OrderOperationStatus::RequiresReview)
        ->and($order->placementCredits()->sole()->status())->toBe(PlacementCreditStatus::RequiresReview)
        ->and($notification->payload['placement_rights']['requires_review'])->toBe(1)
        ->and((new RefundConfirmationMail($notification))->render())->toContain(
            'vereisen handmatige controle',
            'wijzigt de publicatiestatus',
        )->not->toContain('plaatsingsrechten hersteld');
});

test('lifecycle mail supports operations BCC and transport retry without state changes', function (): void {
    config([
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'operations@example.test',
    ]);
    [$user, , $vacancy] = lifecycleNotificationVacancy(['status' => VacancyStatus::Pending]);
    $notification = app(RecordCommercialNotification::class)->vacancySubmitted($vacancy);

    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp unavailable'));
    expect(fn () => (new SendCommercialNotification($notification->id))->handle())->toThrow(RuntimeException::class);
    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::RetryPending)
        ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Pending);

    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstance('mail.manager');
    Mail::fake();
    $notification->update(['next_attempt_at' => now()->subSecond()]);
    (new SendCommercialNotification($notification->id))->handle();
    Mail::assertSent(VacancySubmissionConfirmationMail::class, fn (VacancySubmissionConfirmationMail $mail): bool => $mail
        ->hasTo($user->email) && $mail->hasBcc('operations@example.test'));
    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::Sent);
});

test('Vacancies without an employer recipient do not leak lifecycle notifications', function (): void {
    $company = Company::factory()->create(['user_id' => null, 'status' => CompanyStatus::Active]);
    $vacancy = Vacancy::factory()->for($company)->create([
        'source' => VacancySource::Manual,
        'status' => VacancyStatus::Pending,
    ]);

    expect(app(RecordCommercialNotification::class)->vacancySubmitted($vacancy))->toBeNull();
    $vacancy->update(['status' => VacancyStatus::Active, 'published_at' => now()]);
    expect(CommercialNotification::query()->whereIn('type', [
        CommercialNotificationType::VacancySubmissionConfirmation->value,
        CommercialNotificationType::VacancyPublicationConfirmation->value,
    ])->count())->toBe(0);
});
