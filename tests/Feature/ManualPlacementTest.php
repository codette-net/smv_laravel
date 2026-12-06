<?php

use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\RecordManualPayment;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Actions\Orders\CancelUnpaidOrder;
use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\RequestFullRefund;
use App\Actions\Placements\AllocatePlacementCredit;
use App\Actions\Placements\GrantPaidOrderPlacementCredits;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Filament\Resources\ManualPlacements\Pages\CreateManualPlacement;
use App\Filament\Resources\ManualPlacements\Pages\ListManualPlacements;
use App\Filament\Resources\ManualPlacements\Pages\ViewManualPlacement;
use App\Models\Company;
use App\Models\Order;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PlacementCredit;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Commerce\OrderPresentation;
use Carbon\Carbon;
use Database\Seeders\ManualPlacementPermissionSeeder;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function manualStaff(array $permissions = [], string $roleName = 'admin'): User
{
    $role = Role::findOrCreate($roleName, 'web');
    foreach ($permissions as $permissionName) {
        $role->givePermissionTo(Permission::findOrCreate($permissionName, 'web'));
    }

    return User::factory()->create()->assignRole($role);
}

function manualAgreementData(?string $suffix = null): array
{
    $purchaser = User::factory()->create();
    $company = Company::factory()->for($purchaser, 'user')->create();
    $package = Package::factory()->create([
        'name' => 'Handmatig Superior',
        'slug' => 'superior'.($suffix === null ? '' : '-'.$suffix),
        'price_cents' => 39800,
        'placement_quantity' => 2,
        'vacancy_duration_days' => 60,
    ]);

    return compact('purchaser', 'company', 'package');
}

test('authorized staff can create a manual agreement with immutable package snapshots and no Stripe payment', function () {
    $staff = manualStaff(['manual_placements.create']);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();

    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package, 2, 'Salesafspraak');

    expect($order->channel)->toBe(OrderChannel::ManualInvoice)
        ->and($order->manual_placement_status)->toBe(ManualPlacementStatus::Draft)
        ->and($order->created_by_user_id)->toBe($staff->id)
        ->and($order->total_cents)->toBe(96316)
        ->and($order->orderItems->sole()->placement_quantity_snapshot)->toBe(2)
        ->and($order->orderItems->sole()->vacancy_duration_days_snapshot)->toBe(60)
        ->and($order->payments)->toBeEmpty()
        ->and($order->commercialNotifications)->toBeEmpty();
});

test('manual agreement creation requires staff permission and company ownership', function () {
    $staff = manualStaff([], 'editor');
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();

    expect(fn () => app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package))
        ->toThrow(InvalidArgumentException::class, 'geen handmatige plaatsingen');

    $authorized = manualStaff(['manual_placements.create']);
    $otherCompany = Company::factory()->create();
    expect(fn () => app(CreateOrder::class)->executeManual($authorized, $purchaser, $otherCompany, $package))
        ->toThrow(InvalidArgumentException::class, 'eigenaar');
});

test('invoice release is explicit, audited, idempotent and independent from payment', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package, 1);

    expect(fn () => app(ReleaseManualPlacementCredits::class)->execute($staff, $order))
        ->toThrow(InvalidArgumentException::class, 'factuur');

    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-123', Carbon::parse('2026-12-04'), Carbon::parse('2027-01-03'));
    $credits = app(ReleaseManualPlacementCredits::class)->execute($staff, $order);
    $again = app(ReleaseManualPlacementCredits::class)->execute($staff, $order);

    expect($credits)->toHaveCount(2)
        ->and($again)->toHaveCount(2)
        ->and(PlacementCredit::query()->where('order_id', $order->id)->count())->toBe(2)
        ->and($order->fresh()->placement_credits_released_by)->toBe($staff->id)
        ->and($order->fresh()->manual_placement_status)->toBe(ManualPlacementStatus::InvoiceIssued)
        ->and($credits->first()->events()->where('actor_user_id', $staff->id)->exists())->toBeTrue()
        ->and($credits->first()->events()->where('event_type', 'granted')->count())->toBe(1)
        ->and(OrderPresentation::paymentStatus($order->fresh())['label'])->toBe('Factuur openstaand');
});

test('authorized staff can allocate a released manual credit through the existing vacancy action', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.allocate',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package);
    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-ALLOC', Carbon::today(), Carbon::today()->addDays(30));
    $credit = app(ReleaseManualPlacementCredits::class)->execute($staff, $order)->firstOrFail();
    $vacancy = Vacancy::factory()->for($company)->create(['status' => 'draft', 'is_filled' => false]);

    app(AllocatePlacementCredit::class)->executeForStaff($staff, $credit, $vacancy);

    expect($credit->fresh()->vacancy_id)->toBe($vacancy->id)
        ->and($vacancy->fresh()->placement_package->value)->toBe('superior');
});

test('manual payment registration is exact, audited and does not create a Payment attempt', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.record_payment',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package);
    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-456', Carbon::today(), Carbon::today()->addDays(30));

    expect(fn () => app(RecordManualPayment::class)->execute($staff, $order, Carbon::today(), $order->total_cents - 1, 'EUR', 'BANK-1'))
        ->toThrow(InvalidArgumentException::class, 'exact');

    $payment = app(RecordManualPayment::class)->execute($staff, $order, Carbon::today(), $order->total_cents, 'EUR', 'BANK-1');
    $same = app(RecordManualPayment::class)->execute($staff, $order, Carbon::today(), $order->total_cents, 'EUR', 'BANK-1');

    expect($payment->is($same))->toBeTrue()
        ->and($order->fresh()->manual_placement_status)->toBe(ManualPlacementStatus::PaymentRecorded)
        ->and(Payment::query()->where('order_id', $order->id)->count())->toBe(0)
        ->and($payment->recorded_by_user_id)->toBe($staff->id)
        ->and(OrderPresentation::paymentStatus($order->fresh())['label'])->toBe('Betaling geregistreerd');
});

test('manual release and payment actions reject unauthorized staff', function () {
    $creator = manualStaff(['manual_placements.create']);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($creator, $purchaser, $company, $package);
    $unauthorized = manualStaff([], 'editor');

    expect(fn () => app(IssueManualInvoice::class)->execute($unauthorized, $order, 'INV-789', Carbon::today(), Carbon::today()->addDay()))
        ->toThrow(InvalidArgumentException::class, 'factuurgegevens');
    expect(fn () => app(RecordManualPayment::class)->execute($unauthorized, $order, Carbon::today(), 1, 'EUR', 'BANK-2'))
        ->toThrow(InvalidArgumentException::class, 'externe betalingen');
});

test('manual agreements cannot enter Stripe cancellation or refund actions', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'orders.cancel',
        'orders.refund',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package);

    expect($staff->can('cancel', $order))->toBeFalse()
        ->and($staff->can('refund', $order))->toBeFalse()
        ->and(fn () => app(CancelUnpaidOrder::class)->execute($staff, $order, 'Niet Stripe'))
        ->toThrow(InvalidArgumentException::class, 'handmatige plaatsingsworkflow')
        ->and(fn () => app(RequestFullRefund::class)->execute($staff, $order, 'Niet Stripe'))
        ->toThrow(InvalidArgumentException::class, 'geen Stripe');
});

test('the owning employer sees manual order and placement-right state without Stripe controls', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package);
    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-ACCOUNT', Carbon::today(), Carbon::today()->addDays(30));
    app(ReleaseManualPlacementCredits::class)->execute($staff, $order);

    $this->actingAs($purchaser)
        ->get(route('account.orders.show', $order))
        ->assertSuccessful()
        ->assertSee('buiten Stripe om')
        ->assertDontSee('Veilig betalen via Stripe');

    $this->actingAs($purchaser)
        ->get(route('account.placements'))
        ->assertSuccessful()
        ->assertSee('Handmatig Superior');
});

test('paid Stripe fulfilment retains its paid guard', function () {
    $purchaser = User::factory()->create();
    $company = Company::factory()->for($purchaser, 'user')->create();
    $package = Package::factory()->create(['slug' => 'standard']);
    $order = Order::factory()->for($purchaser)->for($company)->create(['status' => OrderStatus::Pending]);
    $item = $order->orderItems()->create([
        'package_id' => $package->id,
        'product_code' => $package->slug,
        'title_snapshot' => $package->name,
        'package_type_snapshot' => $package->package_type->value,
        'placement_quantity_snapshot' => $package->placement_quantity,
        'vacancy_duration_days_snapshot' => $package->vacancy_duration_days,
        'commercial_priority_snapshot' => $package->commercial_priority,
        'entitlement_snapshot' => [],
        'price_cents' => $package->price_cents,
        'currency' => $package->currency,
        'vat_rate_basis_points' => $package->vat_rate_basis_points,
        'quantity' => 1,
        'subtotal_cents' => $package->price_cents,
        'vat_cents' => 0,
        'total_cents' => $package->price_cents,
    ]);

    app(GrantPaidOrderPlacementCredits::class)->execute($order);
    expect(PlacementCredit::query()->where('order_item_id', $item->id)->count())->toBe(0);

    $order->update(['status' => OrderStatus::Paid]);
    app(GrantPaidOrderPlacementCredits::class)->execute($order);
    expect(PlacementCredit::query()->where('order_item_id', $item->id)->count())->toBe(1);
});

test('manual placement resource is staff-only and exposes a separate backoffice section', function () {
    $admin = manualStaff(['manual_placements.create']);
    $employer = User::factory()->create();

    $this->actingAs($admin)->get(ManualPlacementResource::getUrl())->assertSuccessful()->assertSee('Handmatige plaatsingen');
    $this->actingAs($employer)->get(ManualPlacementResource::getUrl())->assertForbidden();
});

test('manual placement permissions synchronize existing staff roles idempotently without widening action boundaries', function () {
    $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $editorRole = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'web']);
    Role::create(['name' => 'employer', 'guard_name' => 'web']);

    $admin = User::factory()->create()->assignRole($adminRole);
    $editor = User::factory()->create()->assignRole($editorRole);
    $superAdmin = User::factory()->create()->assignRole($superAdminRole);
    $employer = User::factory()->create()->assignRole('employer');

    expect($admin->can('manual_placements.create'))->toBeFalse();

    app(ManualPlacementPermissionSeeder::class)->run();
    app(ManualPlacementPermissionSeeder::class)->run();

    $this->actingAs($admin);
    expect(ManualPlacementResource::canViewAny())->toBeTrue()
        ->and(ManualPlacementResource::canCreate())->toBeTrue()
        ->and($admin->can('manual_placements.create'))->toBeTrue()
        ->and($admin->can('manual_placements.release_credits'))->toBeTrue()
        ->and($admin->can('manual_placements.record_payment'))->toBeTrue();
    $this->get(ManualPlacementResource::getUrl('create'))->assertSuccessful();

    $this->actingAs($superAdmin);
    expect(ManualPlacementResource::canCreate())->toBeTrue()
        ->and($superAdmin->can('manual_placements.release_credits'))->toBeTrue();

    $this->actingAs($editor);
    expect(ManualPlacementResource::canViewAny())->toBeTrue()
        ->and(ManualPlacementResource::canCreate())->toBeTrue()
        ->and($editor->can('manual_placements.allocate'))->toBeTrue()
        ->and($editor->can('manual_placements.release_credits'))->toBeFalse()
        ->and($editor->can('manual_placements.record_payment'))->toBeFalse();
    Livewire::actingAs($editor)
        ->test(ListManualPlacements::class)
        ->assertActionVisible('create')
        ->assertActionHasLabel('create', 'Nieuwe handmatige plaatsing')
        ->assertActionHasUrl('create', ManualPlacementResource::getUrl('create'));
    $this->get(ManualPlacementResource::getUrl('create'))->assertSuccessful();

    $this->actingAs($employer);
    expect(ManualPlacementResource::canViewAny())->toBeFalse()
        ->and(ManualPlacementResource::canCreate())->toBeFalse()
        ->and($employer->can('manual_placements.create'))->toBeFalse();
    $this->get(ManualPlacementResource::getUrl('create'))->assertForbidden();

    $editorWithoutCreate = manualStaff(['manual_placements.allocate'], 'editor');
    Role::findByName('editor')->revokePermissionTo('manual_placements.create');
    Livewire::actingAs($editorWithoutCreate)
        ->test(ListManualPlacements::class)
        ->assertActionHidden('create');
    $this->actingAs($editorWithoutCreate)->get(ManualPlacementResource::getUrl('create'))->assertForbidden();

    expect(Role::query()->where('name', 'admin')->firstOrFail()->permissions()->whereIn('name', [
        'manual_placements.create',
        'manual_placements.allocate',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.record_payment',
        'manual_placements.cancel',
    ])->count())->toBe(6);
});

test('manual placement creation redirects to its detail page with a Dutch handoff notification', function () {
    $staff = manualStaff(['manual_placements.create']);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();

    $component = Livewire::actingAs($staff)
        ->test(CreateManualPlacement::class)
        ->fillForm([
            'user_id' => $purchaser->id,
            'company_id' => $company->id,
            'package_id' => $package->id,
            'quantity' => 1,
            'internal_commercial_note' => 'Handoff test',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = Order::query()->sole();

    $component->assertRedirect(ManualPlacementResource::getUrl('view', ['record' => $order]));

    expect(session('filament.notifications.0.title'))->toBe('Handmatige plaatsing aangemaakt')
        ->and(session('filament.notifications.0.body'))->toContain('Handmatige plaatsingen')
        ->and($order->isManualPlacement())->toBeTrue();

    Notification::assertNotified('Handmatige plaatsing aangemaakt');
});

test('editor with create permission can submit a manual placement through the create page', function () {
    $editor = manualStaff(['manual_placements.create', 'manual_placements.allocate'], 'editor');
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();

    $component = Livewire::actingAs($editor)
        ->test(CreateManualPlacement::class)
        ->fillForm([
            'user_id' => $purchaser->id,
            'company_id' => $company->id,
            'package_id' => $package->id,
            'quantity' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = Order::query()->sole();

    $component->assertRedirect(ManualPlacementResource::getUrl('view', ['record' => $order]));
    expect($order->created_by_user_id)->toBe($editor->id)
        ->and($order->isManualPlacement())->toBeTrue();
});

test('manual placement workflow labels and pending count derive from state and release timestamp', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.record_payment',
    ]);

    $package = Package::factory()->create([
        'name' => 'Handmatig Superior',
        'slug' => 'superior',
        'price_cents' => 39800,
        'placement_quantity' => 2,
        'vacancy_duration_days' => 60,
    ]);
    $agreement = function () use ($package): array {
        $purchaser = User::factory()->create();
        $company = Company::factory()->for($purchaser, 'user')->create();

        return compact('purchaser', 'company', 'package');
    };

    $draftData = $agreement();
    $draft = app(CreateOrder::class)->executeManual($staff, $draftData['purchaser'], $draftData['company'], $draftData['package']);

    $issuedData = $agreement();
    $issued = app(CreateOrder::class)->executeManual($staff, $issuedData['purchaser'], $issuedData['company'], $issuedData['package']);
    app(IssueManualInvoice::class)->execute($staff, $issued, 'INV-UX-1', Carbon::today(), Carbon::today()->addDays(30));

    $releasedData = $agreement();
    $released = app(CreateOrder::class)->executeManual($staff, $releasedData['purchaser'], $releasedData['company'], $releasedData['package']);
    app(IssueManualInvoice::class)->execute($staff, $released, 'INV-UX-2', Carbon::today(), Carbon::today()->addDays(30));
    app(ReleaseManualPlacementCredits::class)->execute($staff, $released);

    $paidData = $agreement();
    $paid = app(CreateOrder::class)->executeManual($staff, $paidData['purchaser'], $paidData['company'], $paidData['package']);
    app(IssueManualInvoice::class)->execute($staff, $paid, 'INV-UX-3', Carbon::today(), Carbon::today()->addDays(30));
    app(RecordManualPayment::class)->execute($staff, $paid, Carbon::today(), $paid->total_cents, $paid->currency, 'BANK-UX-1');
    app(ReleaseManualPlacementCredits::class)->execute($staff, $paid);

    expect(OrderPresentation::manualPlacementWorkflowStatus($draft)['label'])->toBe('Concept')
        ->and(OrderPresentation::manualPlacementInvoiceStatus($draft)['label'])->toBe('Factuur nog registreren')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($issued->fresh())['label'])->toBe('Factuur geregistreerd / rechten nog vrijgeven')
        ->and(OrderPresentation::manualPlacementInvoiceStatus($issued->fresh())['label'])->toBe('Factuur geregistreerd / rechten nog vrijgeven')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($released->fresh())['label'])->toBe('Plaatsingsrechten vrijgegeven')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($paid->fresh())['label'])->toBe('Factuur betaald')
        ->and($draft->needsManualPlacementAttention())->toBeTrue()
        ->and($issued->needsManualPlacementAttention())->toBeTrue()
        ->and($released->fresh()->needsManualPlacementAttention())->toBeTrue()
        ->and($paid->fresh()->needsManualPlacementAttention())->toBeFalse()
        ->and(Order::query()->needsManualPlacementAttention()->count())->toBe(3);

    $this->actingAs($staff);
    expect(ManualPlacementResource::getNavigationBadge())->toBe('3');

    Livewire::actingAs($staff)
        ->test(ListManualPlacements::class)
        ->assertCanSeeTableRecords([$draft, $issued, $released])
        ->assertCanNotSeeTableRecords([$paid]);
});

test('manual placement detail actions and next-step guidance respect staff permissions', function () {
    $admin = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.record_payment',
    ]);
    $editor = manualStaff(['manual_placements.create', 'manual_placements.allocate'], 'editor');
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($admin, $purchaser, $company, $package);

    expect(OrderPresentation::manualPlacementNextAction($order, $admin)['label'])->toContain('factuurgegevens registreren')
        ->and(OrderPresentation::manualPlacementNextAction($order, $editor)['label'])->toContain('Wacht op een beheerder');

    Livewire::actingAs($admin)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionVisible('issueInvoice');

    Livewire::actingAs($editor)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionHidden('issueInvoice');

    app(IssueManualInvoice::class)->execute($admin, $order, 'INV-UX-ACTIONS', Carbon::today(), Carbon::today()->addDays(30));

    Livewire::actingAs($admin)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionVisible('releaseCredits')
        ->assertActionVisible('recordPayment');

    Livewire::actingAs($editor)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionHidden('releaseCredits')
        ->assertActionHidden('recordPayment');
});
