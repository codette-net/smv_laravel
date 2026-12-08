<?php

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Actions\Orders\CreateOrder;
use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Jobs\SendCommercialNotification;
use App\Mail\ManualOrderOperationalMail;
use App\Models\CommercialNotification;
use App\Models\Company;
use App\Models\Order;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\ManualPlacementPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->dispatchErrors = [];
    $this->expectedDispatchErrors = 0;
    // Observe real log events without suppressing the production logger.
    Log::listen(function (MessageLogged $event): void {
        if ($event->message === 'Commercial mail dispatch failed; durable intent remains pending.') {
            $this->dispatchErrors[] = $event;
        }
    });
    Queue::fake();
    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstance('mail.manager');
    Mail::fake();
    $this->seed(ManualPlacementPermissionSeeder::class);
    $this->admin = User::factory()->create(['email' => 'operations@example.test'])->assignRole('admin');
    $this->sales = User::factory()->create(['email' => 'sales@example.test'])->assignRole('editor');
    $this->company = Company::factory()->create();
    $this->package = Package::factory()->create(['slug' => 'standard', 'price_cents' => 18900, 'placement_quantity' => 1]);
    config([
        'commercial_mail.manual_orders.operations_email' => $this->admin->email,
        'commercial_mail.manual_orders.safe_recipient' => null,
        'commercial_mail.operations_bcc.enabled' => true,
        'commercial_mail.operations_bcc.email' => 'unrelated@example.test',
    ]);
});

afterEach(function () {
    expect($this->dispatchErrors)->toHaveCount($this->expectedDispatchErrors);
});

function mailManualOrder($test, int $quantity = 2): Order
{
    return app(CreateOrder::class)->executeManual($test->sales, $test->company->user, $test->company, $test->package, $quantity, 'SECRET INTERNAL NOTE');
}

function mailRelease($test, $order): void
{
    app(IssueManualInvoice::class)->execute($test->admin, $order, 'SECRET-INVOICE-REFERENCE', now(), now()->addMonth());
    app(ReleaseManualPlacementCredits::class)->execute($test->admin, $order);
}

test('manual events commit one safe immutable recipient snapshot and send operational wording only', function () {
    $order = mailManualOrder($this);
    $created = CommercialNotification::query()->sole();
    expect($created->type)->toBe(CommercialNotificationType::ManualOrderCreated)
        ->and($created->recipient_email)->toBe($this->admin->email)
        ->and($created->payload['items'][0]['quantity'])->toBe(2)
        ->and($created->payload['creator_name'])->toBe($this->sales->name)
        ->and($created->payload['order_url'])->toBe(ManualPlacementResource::getUrl('view', ['record' => $order], panel: 'dashboard'));
    Queue::assertPushed(SendCommercialNotification::class, 1);
    Queue::assertPushed(SendCommercialNotification::class, fn ($job) => $job->queue === 'commercial-mail');
    app(RecordCommercialNotification::class)->manualOrderCreated($order);
    $this->package->update(['name' => 'Changed after order']);
    mailRelease($this, $order);
    app(ReleaseManualPlacementCredits::class)->execute($this->admin, $order->fresh());
    expect(CommercialNotification::count())->toBe(2)->and($order->placementCredits()->count())->toBe(2)
        ->and($order->manualPayments()->count())->toBe(0)->and($order->payments()->count())->toBe(0);
    Queue::assertPushed(SendCommercialNotification::class, 2);
    foreach (CommercialNotification::all() as $notification) {
        Queue::assertPushed(SendCommercialNotification::class, fn ($job) => $job->commercialNotificationId === $notification->id
            && $job->queue === 'commercial-mail' && $job->afterCommit === true);
    }
    $released = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    expect($released->recipient_email)->toBe($this->sales->email)->and($released->payload['granted_quantity'])->toBe(2);
    foreach ([$created, $released] as $notification) {
        $mail = new ManualOrderOperationalMail($notification);
        $html = $mail->render();
        $text = view('mail.commercial.manual-order-operational-text', ['commercialNotification' => $notification])->render();
        foreach ([$html, $text] as $body) {
            expect(html_entity_decode($body))->toContain($order->order_number, $this->company->name, 'bevestigt geen betaling')
                ->not->toContain('SECRET', 'Betaling ontvangen', 'Uw betaling is ontvangen', 'Changed after order');
        }
        expect($mail->envelope()->bcc)->toBe([]);
        (new SendCommercialNotification($notification->id))->handle();
        (new SendCommercialNotification($notification->id))->handle();
        expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::Sent);
    }
    Mail::assertSent(ManualOrderOperationalMail::class, 2);
});

test('manual outbox intent and dispatch share the creation and release transaction boundary', function () {
    DB::beginTransaction();
    $rolledBack = mailManualOrder($this);
    expect(CommercialNotification::count())->toBe(1);
    Queue::assertNothingPushed();
    DB::rollBack();
    expect($rolledBack->fresh())->toBeNull()->and(CommercialNotification::count())->toBe(0);
    Queue::assertNothingPushed();
    Mail::assertNothingSent();

    $order = mailManualOrder($this);
    app(IssueManualInvoice::class)->execute($this->admin, $order, 'INV-ROLLBACK', now(), now()->addMonth());
    Queue::fake();
    DB::beginTransaction();
    app(ReleaseManualPlacementCredits::class)->execute($this->admin, $order);
    expect(CommercialNotification::count())->toBe(2)->and($order->placementCredits()->count())->toBe(2);
    Queue::assertNothingPushed();
    DB::rollBack();
    expect($order->fresh()->placement_credits_released_at)->toBeNull()
        ->and($order->placementCredits()->count())->toBe(0)->and(CommercialNotification::count())->toBe(1);
    Queue::assertNothingPushed();
    Mail::assertNothingSent();
    app(ReleaseManualPlacementCredits::class)->execute($this->admin, $order->fresh());
    Queue::assertPushed(SendCommercialNotification::class, 1);
});

test('unconfigured invalid unverified or unauthorized operations recipients are blocked without affecting orders', function ($kind) {
    if ($kind === 'missing') {
        config(['commercial_mail.manual_orders.operations_email' => null]);
    }
    if ($kind === 'malformed') {
        config(['commercial_mail.manual_orders.operations_email' => 'bad address']);
    }
    if ($kind === 'unverified') {
        $this->admin->forceFill(['email_verified_at' => null])->save();
    }
    if ($kind === 'unauthorized') {
        $this->admin->syncRoles(['editor']);
    }
    $order = mailManualOrder($this);
    $notification = CommercialNotification::query()->sole();
    expect($order->exists)->toBeTrue()->and($notification->status)->toBe(CommercialNotificationStatus::PermanentlyFailed)
        ->and($notification->recipient_email)->toBe('');
    Queue::assertNothingPushed();
    Mail::assertNothingSent();
})->with(['missing', 'malformed', 'unverified', 'unauthorized']);

test('legacy role strings and a different admin never substitute for the original sales creator', function () {
    $order = mailManualOrder($this);
    $this->sales->syncRoles([]);
    $this->sales->update(['role' => 'editor']);
    mailRelease($this, $order);
    $released = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    expect($released->status)->toBe(CommercialNotificationStatus::PermanentlyFailed)
        ->and($released->recipient_email)->toBe('')->and($order->placementCredits()->count())->toBe(2);
    Mail::assertNothingSent();
});

test('delivery revalidates current authorization verification and snapshotted email', function ($change) {
    $order = mailManualOrder($this);
    mailRelease($this, $order);
    $notification = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    match ($change) {
        'role' => $this->sales->syncRoles([]),
        'email' => $this->sales->update(['email' => 'different@example.test']),
        'verification' => $this->sales->forceFill(['email_verified_at' => null])->save(),
    };
    (new SendCommercialNotification($notification->id))->handle();
    expect($notification->fresh()->failure_category)->toBe('recipient_not_authorized');
    Mail::assertNothingSent();
})->with(['role', 'email', 'verification']);

test('non-production safe recipient redirects only to a verified authorized account and never BCCs', function () {
    config(['commercial_mail.manual_orders.safe_recipient' => $this->admin->email]);
    $order = mailManualOrder($this);
    mailRelease($this, $order);
    $notification = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    expect($notification->recipient_email)->toBe($this->admin->email)
        ->and($notification->payload['audience_user_id'])->toBe($this->sales->id);
    (new SendCommercialNotification($notification->id))->handle();
    Mail::assertSent(ManualOrderOperationalMail::class, fn ($mail) => $mail->hasTo($this->admin->email) && ! $mail->hasTo($this->sales->email));
    config(['commercial_mail.manual_orders.safe_recipient' => 'unknown@example.test']);
    $blocked = mailManualOrder($this);
    expect($blocked->commercialNotifications()->sole()->status)->toBe(CommercialNotificationStatus::PermanentlyFailed);
});

test('transport failure retries the same intent and never changes order credit or payment state', function () {
    $order = mailManualOrder($this);
    mailRelease($this, $order);
    $notification = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('fake SMTP outage'));
    expect(fn () => (new SendCommercialNotification($notification->id))->handle())->toThrow(RuntimeException::class);
    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::RetryPending)
        ->and($notification->fresh()->failure_category)->toBe('transport_failure')
        ->and($order->fresh()->placement_credits_released_at)->not->toBeNull()
        ->and($order->placementCredits()->count())->toBe(2)->and($order->manualPayments()->count())->toBe(0);
    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstance('mail.manager');
    Mail::fake();
    (new SendCommercialNotification($notification->id))->handle();
    (new SendCommercialNotification($notification->id))->handle();
    expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::Sent)->and($notification->fresh()->attempt_count)->toBe(2);
    Mail::assertSent(ManualOrderOperationalMail::class, 1);
});

test('queue dispatch failure leaves a durable pending intent without rolling back business events', function () {
    $this->expectedDispatchErrors = 2;
    $queueFake = Queue::getFacadeRoot();
    // BusServiceProvider resolves a connection before Dispatcher pushes a queued job.
    Queue::shouldReceive('connection')->with(null)->twice()->andReturnSelf();
    Queue::shouldReceive('push')
        ->with(Mockery::type(SendCommercialNotification::class), '', 'commercial-mail')
        ->twice()->andThrow(new RuntimeException('fake queue outage'));
    $order = mailManualOrder($this);
    mailRelease($this, $order);
    expect($order->fresh()->placement_credits_released_at)->not->toBeNull()
        ->and($order->placementCredits()->count())->toBe(2)
        ->and(CommercialNotification::where('status', CommercialNotificationStatus::Pending)->count())->toBe(2);
    Mail::assertNothingSent();
    expect(array_column(array_map(fn ($event) => $event->context, $this->dispatchErrors), 'commercial_notification_id'))
        ->toBe(CommercialNotification::orderBy('id')->pluck('id')->all());
    foreach ($this->dispatchErrors as $event) {
        expect($event->level)->toBe('error')->and($event->context['exception'])->toBe(RuntimeException::class);
    }

    Queue::swap($queueFake);
    // A failed push retains Laravel's unique-dispatch lock until its 900-second TTL expires.
    // Verify that the existing scheduled outbox dispatcher recovers after that bounded delay.
    $this->artisan('commercial-mail:dispatch-pending')->assertSuccessful();
    Queue::assertNothingPushed(); // The failed pushes still hold their unique locks.
    $this->travel(901)->seconds();
    $this->artisan('commercial-mail:dispatch-pending')->assertSuccessful();
    Queue::assertPushed(SendCommercialNotification::class, 2);
    foreach (CommercialNotification::orderBy('id')->get() as $notification) {
        Queue::assertPushed(SendCommercialNotification::class, fn ($job) => $job->commercialNotificationId === $notification->id
            && $job->queue === 'commercial-mail' && $job->afterCommit === true);
        (new SendCommercialNotification($notification->id))->handle();
        (new SendCommercialNotification($notification->id))->handle();
        expect($notification->fresh()->status)->toBe(CommercialNotificationStatus::Sent);
    }
    Mail::assertSent(ManualOrderOperationalMail::class, 2);
    app(ReleaseManualPlacementCredits::class)->execute($this->admin, $order->fresh());
    $this->artisan('commercial-mail:dispatch-pending')->assertSuccessful();
    Queue::assertPushed(SendCommercialNotification::class, 2);
    expect(CommercialNotification::count())->toBe(2)->and($order->placementCredits()->count())->toBe(2);
});

test('mail links retain existing role and Company access boundaries and release remains authorized', function () {
    $order = mailManualOrder($this);
    $this->actingAs($this->sales);
    expect(ManualPlacementResource::canView($order))->toBeTrue();
    $stranger = User::factory()->create()->assignRole('editor');
    $this->actingAs($stranger);
    expect(ManualPlacementResource::canView($order))->toBeFalse();
    $this->actingAs($this->company->user);
    expect(ManualPlacementResource::canView($order))->toBeFalse();
    expect(fn () => app(ReleaseManualPlacementCredits::class)->execute($this->sales, $order))->toThrow(InvalidArgumentException::class);
    expect($order->placementCredits()->count())->toBe(0)->and(CommercialNotification::count())->toBe(1);
});

test('an unverified sales creator receives no release message while the release still succeeds', function () {
    $order = mailManualOrder($this);
    $this->sales->forceFill(['email_verified_at' => null])->save();
    mailRelease($this, $order);
    $notification = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    expect($notification->failure_category)->toBe('manual_recipient_unavailable')
        ->and($notification->recipient_email)->toBe('')
        ->and($order->placementCredits()->count())->toBe(2);
    Mail::assertNothingSent();
});

test('production delivery ignores the non-production safe override', function () {
    app()->instance('env', 'production');
    config(['commercial_mail.manual_orders.safe_recipient' => 'unknown@example.test']);
    $order = mailManualOrder($this);
    mailRelease($this, $order);
    expect(CommercialNotification::where('type', CommercialNotificationType::ManualOrderCreated)->sole()->recipient_email)->toBe($this->admin->email)
        ->and(CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole()->recipient_email)->toBe($this->sales->email);
});

test('enabling a staging safety recipient blocks older queued mail to a real creator', function () {
    $order = mailManualOrder($this);
    mailRelease($this, $order);
    $notification = CommercialNotification::where('type', CommercialNotificationType::ManualCreditsReleased)->sole();
    config(['commercial_mail.manual_orders.safe_recipient' => $this->admin->email]);
    (new SendCommercialNotification($notification->id))->handle();
    expect($notification->fresh()->failure_category)->toBe('recipient_not_authorized')
        ->and($notification->fresh()->recipient_email)->toBe($this->sales->email);
    Mail::assertNothingSent();
});
