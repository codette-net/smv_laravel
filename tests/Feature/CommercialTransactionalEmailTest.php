<?php

use App\Actions\Orders\CreateOrder;
use App\Actions\Payments\ConfirmPayment;
use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\SendCommercialNotification;
use App\Mail\OrderConfirmationMail;
use App\Mail\PaymentConfirmationMail;
use App\Models\Application;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\NewApplicationNotification;
use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->dispatchErrors = [];
    Log::listen(function (MessageLogged $event): void {
        if ($event->message === 'Commercial mail dispatch failed; durable intent remains pending.') {
            $this->dispatchErrors[] = $event;
        }
    });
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

afterEach(function (): void {
    expect($this->dispatchErrors)->toBeEmpty();
});

/** @return array{0: User, 1: Company, 2: Package} */
function commercialMailFixture(): array
{
    $user = User::factory()->create([
        'name' => 'Ada Werkgever',
        'email' => 'werkgever@example.test',
    ]);
    $company = Company::factory()->for($user)->create();
    $package = Package::factory()->create([
        'name' => 'Superior plaatsing',
        'slug' => 'superior',
        'price_cents' => 20_000,
        'vat_rate_basis_points' => 2100,
        'placement_quantity' => 2,
    ]);

    return [$user, $company, $package];
}

test('commercial mail jobs use the Queueable after-commit dispatch contract', function (): void {
    $job = new SendCommercialNotification(123);

    expect($job->afterCommit)->toBeTrue();
});

test('an eligible order records one durable confirmation from immutable snapshots', function (): void {
    [$user, $company, $package] = commercialMailFixture();

    $order = app(CreateOrder::class)->execute(
        $user,
        $company,
        [['package' => $package, 'quantity' => 2]],
        OrderStatus::PendingPayment,
    );
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::Draft);

    $notification = CommercialNotification::query()->sole();

    expect($notification->type)->toBe(CommercialNotificationType::OrderConfirmation)
        ->and($notification->status)->toBe(CommercialNotificationStatus::Pending)
        ->and($notification->recipient_email)->toBe('werkgever@example.test')
        ->and($notification->payload['order_reference'])->toBe($order->order_number)
        ->and($notification->payload['purchaser_name'])->toBe('Ada Werkgever')
        ->and($notification->payload['items'][0]['title'])->toBe('Superior plaatsing')
        ->and($notification->payload['items'][0]['quantity'])->toBe(2)
        ->and($notification->payload['subtotal_cents'])->toBe(40_000)
        ->and($notification->payload['vat_cents'])->toBe(8_400)
        ->and($notification->payload['total_cents'])->toBe(48_400);
    Queue::assertPushed(SendCommercialNotification::class, 1);
    Queue::assertPushed(SendCommercialNotification::class, fn ($job) => $job->commercialNotificationId === $notification->id
        && $job->queue === 'commercial-mail' && $job->afterCommit === true);
});

test('an outer transaction rollback leaves no order or notification intent', function (): void {
    [$user, $company, $package] = commercialMailFixture();

    try {
        DB::transaction(function () use ($user, $company, $package): void {
            app(CreateOrder::class)->execute(
                $user,
                $company,
                [['package' => $package]],
                OrderStatus::PendingPayment,
            );

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
        // Expected test rollback.
    }

    expect(CommercialNotification::count())->toBe(0)
        ->and($user->orders()->count())->toBe(0);
    Queue::assertNothingPushed();
    Mail::assertNothingSent();
});

test('authoritative payment success records one logical paid confirmation after credits', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    $order = app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $payment = Payment::factory()->for($order)->create([
        'status' => PaymentStatus::Pending,
        'amount_cents' => $order->total_cents,
        'currency' => $order->currency,
    ]);

    app(ConfirmPayment::class)->execute($payment, providerAuthoritative: true);
    app(ConfirmPayment::class)->execute($payment->fresh(), providerAuthoritative: true);

    $paid = CommercialNotification::query()
        ->where('type', CommercialNotificationType::PaymentConfirmation->value)
        ->sole();

    expect($paid->payment_id)->toBe($payment->id)
        ->and($paid->payload['payment_amount_cents'])->toBe($order->total_cents)
        ->and($paid->payload['placement_rights']['available'])->toBe(2)
        ->and(CommercialNotification::query()->where('type', CommercialNotificationType::PaymentConfirmation->value)->count())->toBe(1)
        ->and($order->placementCredits()->count())->toBe(2);
    Queue::assertPushed(SendCommercialNotification::class, 2); // Order + one payment event, despite duplicate confirmation.
    Queue::assertPushed(SendCommercialNotification::class, fn ($job) => $job->commercialNotificationId === $paid->id
        && $job->queue === 'commercial-mail' && $job->afterCommit === true);
});

test('pending and failed payments never produce a paid confirmation', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    $order = app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    Payment::factory()->for($order)->create(['status' => PaymentStatus::Pending]);
    Payment::factory()->for($order)->create(['status' => PaymentStatus::Failed]);

    expect(CommercialNotification::query()
        ->where('type', CommercialNotificationType::PaymentConfirmation->value)
        ->count())->toBe(0);
});

test('commercial mail includes valid operations bcc without coupling customer delivery', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    config([
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'operations@example.test',
    ]);
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();

    (new SendCommercialNotification($notification->id))->handle();

    Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail
        ->hasTo('werkgever@example.test') && $mail->hasBcc('operations@example.test'));
    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::Sent);
});

test('Dutch html and plain text templates render immutable commercial details and private links', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    $vacancy = Vacancy::factory()->for($company)->create(['title' => 'Senior accountmanager']);
    $order = app(CreateOrder::class)->execute($user, $company, [[
        'package' => $package,
        'vacancy' => $vacancy,
    ]], OrderStatus::PendingPayment);
    $orderNotification = CommercialNotification::query()->sole();
    $orderHtml = (new OrderConfirmationMail($orderNotification))->render();
    $orderText = view('mail.commercial.order-confirmation-text', [
        'commercialNotification' => $orderNotification,
    ])->render();

    expect($orderHtml)->toContain('Uw bestelling is ontvangen', 'Beste Ada Werkgever', 'wacht nog op betaling', $order->order_number, 'Superior plaatsing', 'Senior accountmanager')
        ->and($orderText)->toContain('Beste Ada Werkgever', 'is dus nog niet betaald', 'Senior accountmanager', route('account.orders.show', $order));

    $payment = Payment::factory()->for($order)->create([
        'status' => PaymentStatus::Pending,
        'amount_cents' => $order->total_cents,
        'currency' => $order->currency,
    ]);
    app(ConfirmPayment::class)->execute($payment, providerAuthoritative: true);
    $paidNotification = CommercialNotification::query()->where('type', CommercialNotificationType::PaymentConfirmation->value)->sole();
    $paymentHtml = (new PaymentConfirmationMail($paidNotification))->render();

    expect($paymentHtml)->toContain(
        'Uw betaling is ontvangen',
        'Beste Ada Werkgever',
        'Netto',
        'Btw',
        '€ 242,00',
        'Beschikbaar',
        'Toegewezen',
        'Actief',
        'geen btw-factuur',
    );
});

test('commercial templates render from snapshots when optional source relations and VAT rate are absent', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    $order = app(CreateOrder::class)->execute($user, $company, [[
        'package' => $package,
        'vat_rate_basis_points' => null,
    ]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();

    $package->delete();
    $order->refresh()->load('orderItems.package', 'orderItems.vacancy');

    expect($order->orderItems->sole()->package)->toBeNull()
        ->and($order->orderItems->sole()->vacancy)->toBeNull()
        ->and($notification->payload['vat_rate_basis_points'])->toBeNull()
        ->and((new OrderConfirmationMail($notification))->render())->toContain(
            'Superior plaatsing',
            'Btw',
            '€ 200,00',
            route('account.orders.show', $order),
        )->not->toContain('(21,00%)');
});

test('the purchaser address is deliberately snapshotted for later delivery', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();
    $user->update(['email' => 'gewijzigd@example.test']);

    (new SendCommercialNotification($notification->id))->handle();

    Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->hasTo('werkgever@example.test') && ! $mail->hasTo('gewijzigd@example.test'));
});

test('disabled missing invalid and duplicate operations bcc values are omitted', function (array $settings): void {
    [$user, $company, $package] = commercialMailFixture();
    config($settings);
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();

    (new SendCommercialNotification($notification->id))->handle();

    Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail
        ->hasTo('werkgever@example.test') && ! $mail->hasBcc('werkgever@example.test') && ! $mail->hasBcc('invalid'));
})->with([
    'disabled' => [[
        'commercial_mail.operations_bcc.enabled' => false,
        'commercial_mail.operations_bcc.email' => 'operations@example.test',
    ]],
    'missing' => [[
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => null,
    ]],
    'invalid' => [[
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'invalid',
    ]],
    'same as customer' => [[
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'werkgever@example.test',
    ]],
]);

test('operations bcc configuration never leaks into account or application notifications', function (): void {
    config([
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'operations@example.test',
    ]);
    [$user, $company] = commercialMailFixture();
    $vacancy = Vacancy::factory()->create(['company_id' => $company->id]);
    $application = Application::factory()->create(['vacancy_id' => $vacancy->id]);

    expect((new VerifyEmailAddress)->toMail($user)->bcc)->toBe([])
        ->and((new ResetAccountPassword('test-token'))->toMail($user)->bcc)->toBe([])
        ->and((new NewApplicationNotification($application))->toMail($user)->bcc)->toBe([]);
});

test('a mail transport failure remains retryable and never changes paid commerce state', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    $order = app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $payment = Payment::factory()->for($order)->create([
        'status' => PaymentStatus::Pending,
        'amount_cents' => $order->total_cents,
        'currency' => $order->currency,
    ]);
    app(ConfirmPayment::class)->execute($payment, providerAuthoritative: true);
    $notification = CommercialNotification::query()->where('type', CommercialNotificationType::PaymentConfirmation->value)->sole();

    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp unavailable'));
    expect(fn () => (new SendCommercialNotification($notification->id))->handle())
        ->toThrow(RuntimeException::class, 'smtp unavailable');

    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::RetryPending)
        ->and($notification->fresh()->failure_category)->toBe('transport_failure')
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->placementCredits()->count())->toBe(2);

    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstance('mail.manager');
    Mail::fake();
    $notification->update(['next_attempt_at' => now()->subSecond()]);
    (new SendCommercialNotification($notification->id))->handle();
    Mail::assertSent(PaymentConfirmationMail::class);
    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::Sent)
        ->and($notification->fresh()->attempt_count)->toBe(2);
});

test('duplicate dispatch and a recent processing claim do not duplicate mail', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();

    (new SendCommercialNotification($notification->id))->handle();
    (new SendCommercialNotification($notification->id))->handle();
    Mail::assertSent(OrderConfirmationMail::class, 1);

    $notification->update([
        'status' => CommercialNotificationStatus::Processing,
        'sent_at' => null,
        'last_attempt_at' => now(),
    ]);
    (new SendCommercialNotification($notification->id))->handle();
    Mail::assertSent(OrderConfirmationMail::class, 1);
});

test('the bounded dispatcher uses the dedicated commercial mail queue and recovers stale work', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();
    $notification->update([
        'status' => CommercialNotificationStatus::Processing,
        'last_attempt_at' => now()->subHour(),
    ]);

    Artisan::call('commercial-mail:dispatch-pending');

    Queue::assertPushed(SendCommercialNotification::class, fn (SendCommercialNotification $job): bool => $job->commercialNotificationId === $notification->id && $job->queue === 'commercial-mail');
});

test('exhausted delivery is retained as permanently failed for operations', function (): void {
    [$user, $company, $package] = commercialMailFixture();
    app(CreateOrder::class)->execute($user, $company, [['package' => $package]], OrderStatus::PendingPayment);
    $notification = CommercialNotification::query()->sole();

    (new SendCommercialNotification($notification->id))->failed(new RuntimeException('transport detail must not be stored'));

    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::PermanentlyFailed)
        ->and($notification->fresh()->failure_category)->toBe('retry_exhausted')
        ->and($notification->fresh()->failure_message)->not->toContain('transport detail');
});
