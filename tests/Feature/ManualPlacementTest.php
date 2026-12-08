<?php

use App\Actions\ManualPlacements\CancelManualPlacement;
use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\RecordManualPayment;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Actions\Orders\CancelUnpaidOrder;
use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\RequestFullRefund;
use App\Actions\Placements\AllocatePlacementCredit;
use App\Actions\Placements\GrantPaidOrderPlacementCredits;
use App\Enums\CommercialNotificationType;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Filament\Resources\ManualPlacements\Pages\CreateManualPlacement;
use App\Filament\Resources\ManualPlacements\Pages\ListManualPlacements;
use App\Filament\Resources\ManualPlacements\Pages\ViewManualPlacement;
use App\Filament\Resources\PlacementCredits\Pages\ListPlacementCredits;
use App\Filament\Resources\PlacementCredits\Pages\ViewPlacementCredit;
use App\Filament\Resources\Vacancies\Pages\CreateVacancy;
use App\Filament\Resources\Vacancies\Pages\ListVacancies;
use App\Filament\Resources\Vacancies\Pages\ViewVacancy;
use App\Filament\Resources\Vacancies\VacancyResource;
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
use Filament\Actions\Testing\TestAction;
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
        ->and($order->commercialNotifications)->toHaveCount(1)
        ->and($order->commercialNotifications->sole()->type)->toBe(CommercialNotificationType::ManualOrderCreated);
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

    Livewire::actingAs($staff)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertSee('Credits volgens bestelling')
        ->assertSee('Credits toegekend')
        ->assertSee('Credits beschikbaar')
        ->assertSee('Plaatsingsrecht #');

    Livewire::actingAs($staff)
        ->test(ViewPlacementCredit::class, ['record' => $credits->first()->id])
        ->assertSee('Handmatige factuur')
        ->assertSee($order->order_number)
        ->assertSee('#'.$order->orderItems->sole()->id)
        ->assertSee($company->name)
        ->assertSee('Toegekend');
});

test('manual release grants exactly the ordered quantity times the immutable package entitlement', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();

    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package, 2);
    $item = $order->orderItems->sole();
    $package->update(['price_cents' => 99999, 'placement_quantity' => 9]);

    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-QTY', Carbon::today(), Carbon::today()->addDays(30));
    $credits = app(ReleaseManualPlacementCredits::class)->execute($staff, $order);
    $again = app(ReleaseManualPlacementCredits::class)->execute($staff, $order);

    expect($item->quantity)->toBe(2)
        ->and($item->price_cents)->toBe(39800)
        ->and($item->placement_quantity_snapshot)->toBe(2)
        ->and($order->subtotal_cents)->toBe(79600)
        ->and($order->vat_rate_basis_points)->toBe(2100)
        ->and($order->vat_cents)->toBe(16716)
        ->and($order->total_cents)->toBe(96316)
        ->and($credits)->toHaveCount(4)
        ->and($again)->toHaveCount(4)
        ->and(PlacementCredit::query()->where('order_id', $order->id)->count())->toBe(4)
        ->and(PlacementCredit::query()->where('order_item_id', $item->id)->distinct('grant_sequence')->count('grant_sequence'))->toBe(4)
        ->and($credits->pluck('order_item_id')->unique()->all())->toBe([$item->id]);
});

test('cancelling an unreleased manual invoice never grants credits or permits a later release', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.cancel',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package, 2);
    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-CANCEL-UNRELEASED', Carbon::today(), Carbon::today()->addDays(30));

    app(CancelManualPlacement::class)->execute($staff, $order, 'Klant annuleerde voor vrijgave');

    expect($order->fresh()->manual_placement_status)->toBe(ManualPlacementStatus::Cancelled)
        ->and(PlacementCredit::query()->where('order_id', $order->id)->count())->toBe(0)
        ->and(fn () => app(ReleaseManualPlacementCredits::class)->execute($staff, $order))
        ->toThrow(InvalidArgumentException::class, 'geannuleerde');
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

test('Vacancy detail confirms a successful allocation and points Sales to direct publication', function () {
    $staff = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.allocate',
    ], 'editor');
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package);
    app(IssueManualInvoice::class)->execute($staff, $order, 'INV-ALLOC-UI', Carbon::today(), Carbon::today()->addDays(30));
    $credit = app(ReleaseManualPlacementCredits::class)->execute($staff, $order)->firstOrFail();
    $vacancy = Vacancy::factory()->for($company)->create(['status' => 'draft', 'is_filled' => false]);

    Livewire::actingAs($staff)
        ->test(ViewVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->assertActionVisible('allocatePlacementCredit')
        ->callAction('allocatePlacementCredit', ['placement_credit_id' => $credit->id]);

    Notification::assertNotified('Credit gekoppeld');

    expect($credit->fresh()->vacancy_id)->toBe($vacancy->id)
        ->and($vacancy->fresh()->status->value)->toBe('draft')
        ->and($vacancy->fresh()->placement_package->value)->toBe($credit->product_code);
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

    $this->actingAs($admin)->get(ManualPlacementResource::getUrl())->assertSuccessful()->assertSee('Handmatige bestellingen');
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
        ->assertActionHasLabel('create', 'Nieuwe handmatige bestelling')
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

    expect(session('filament.notifications.0.title'))->toBe('Handmatige bestelling aangemaakt')
        ->and(session('filament.notifications.0.body'))->toContain('Handmatige bestellingen')
        ->and($order->isManualPlacement())->toBeTrue();

    Notification::assertNotified('Handmatige bestelling aangemaakt');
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
        'manual_placements.cancel',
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

    $cancelledData = $agreement();
    $cancelled = app(CreateOrder::class)->executeManual($staff, $cancelledData['purchaser'], $cancelledData['company'], $cancelledData['package']);
    app(CancelManualPlacement::class)->execute($staff, $cancelled, 'Geannuleerd voor factuur');

    expect(OrderPresentation::manualPlacementWorkflowStatus($draft)['label'])->toBe('Factuur registreren')
        ->and(OrderPresentation::manualPlacementInvoiceStatus($draft)['label'])->toBe('Niet geregistreerd')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($issued->fresh())['label'])->toBe('Credits vrijgeven')
        ->and(OrderPresentation::manualPlacementInvoiceStatus($issued->fresh())['label'])->toBe('Factuur geregistreerd')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($released->fresh())['label'])->toBe('Betaling openstaand')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($paid->fresh())['label'])->toBe('Voltooid')
        ->and(OrderPresentation::manualPlacementWorkflowStatus($cancelled->fresh())['label'])->toBe('Geannuleerd')
        ->and($draft->needsManualPlacementAttention())->toBeTrue()
        ->and($issued->needsManualPlacementAttention())->toBeTrue()
        ->and($released->fresh()->needsManualPlacementAttention())->toBeFalse()
        ->and($paid->fresh()->needsManualPlacementAttention())->toBeFalse()
        ->and(Order::query()->needsManualPlacementAttention()->count())->toBe(2);

    $this->actingAs($staff);
    expect(ManualPlacementResource::getNavigationBadge())->toBe('2');

    Livewire::actingAs($staff)
        ->test(ListManualPlacements::class)
        ->assertCanSeeTableRecords([$draft, $issued], inOrder: true)
        ->assertCanNotSeeTableRecords([$released, $paid, $cancelled])
        ->assertTableFilterExists('workflow')
        ->assertTableFilterExists('manual_placement_status')
        ->assertTableFilterExists('company_id')
        ->assertTableFilterExists('invoice_state')
        ->assertTableFilterExists('release_state')
        ->filterTable('workflow', 'payment_outstanding')
        ->assertCanSeeTableRecords([$released])
        ->assertCanNotSeeTableRecords([$draft, $issued, $paid, $cancelled]);

    Livewire::actingAs($staff)
        ->test(ListManualPlacements::class)
        ->filterTable('workflow', 'all')
        ->filterTable('release_state', 'released')
        ->assertCanSeeTableRecords([$released, $paid])
        ->assertCanNotSeeTableRecords([$draft, $issued, $cancelled]);

    Livewire::actingAs($staff)
        ->test(ListManualPlacements::class)
        ->filterTable('workflow', 'all')
        ->filterTable('invoice_state', 'paid')
        ->assertCanSeeTableRecords([$paid])
        ->assertCanNotSeeTableRecords([$draft, $issued, $released, $cancelled]);
});

test('sales gets a durable available-credit handoff once and can find Company drafts', function () {
    $sales = manualStaff(['manual_placements.create', 'manual_placements.allocate'], 'editor');
    $admin = manualStaff([
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
    ]);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($sales, $purchaser, $company, $package, 1, 'SALES-PRIVATE-NOTE');
    $draft = Vacancy::factory()->for($company)->create(['title' => 'Concept voor dezelfde Company', 'status' => 'draft']);
    $foreignCompany = Company::factory()->create();
    $foreignDraft = Vacancy::factory()->for($foreignCompany)->create(['title' => 'Concept van ander bedrijf', 'status' => 'draft']);

    Livewire::actingAs($sales)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertSee('De bestelling is aangemaakt. Een beheerder moet de factuur registreren en de credits vrijgeven. Je kunt alvast een vacature als concept voorbereiden.')
        ->assertActionHasUrl('draftVacancies', VacancyResource::getUrl('index', ['company_id' => $company->id, 'vacancy_status' => 'draft']))
        ->assertActionHasUrl('vacancy', VacancyResource::getUrl('create', ['company_id' => $company->id, 'manual_placement_id' => $order->id]))
        ->assertDontSee('SALES-PRIVATE-NOTE');

    expect($order->vacancies()->exists())->toBeFalse()
        ->and(ManualPlacementResource::getNavigationBadge())->toBeNull();

    Livewire::actingAs($sales)
        ->withQueryParams(['company_id' => (string) $company->id, 'vacancy_status' => 'draft'])
        ->test(ListVacancies::class)
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$foreignDraft]);

    app(IssueManualInvoice::class)->execute($admin, $order, 'INV-SALES-HANDOFF', Carbon::today(), Carbon::today()->addDays(30));
    $firstRelease = app(ReleaseManualPlacementCredits::class)->execute($admin, $order);
    expect($firstRelease)->toHaveCount(2);

    $this->actingAs($sales);
    expect(ManualPlacementResource::getNavigationBadge())->toBe('1');

    Livewire::actingAs($sales)
        ->test(ListManualPlacements::class)
        ->assertCanSeeTableRecords([$order])
        ->assertSee('Credits beschikbaar');

    $waiting = app(CreateOrder::class)->executeManual($sales, $purchaser, $company, $package);
    Livewire::actingAs($sales)->test(ListManualPlacements::class)
        ->assertCanSeeTableRecords([$order, $waiting], inOrder: true);

    $secondRelease = app(ReleaseManualPlacementCredits::class)->execute($admin, $order->fresh());

    $this->actingAs($sales);
    expect($secondRelease)->toHaveCount(2)
        ->and($order->placementCredits()->count())->toBe(2)
        ->and(ManualPlacementResource::getNavigationBadge())->toBe('1');

    Livewire::actingAs($sales)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertSee('Credits vrijgegeven')
        ->assertSee('Credits beschikbaar')
        ->assertDontSee('INV-SALES-HANDOFF');
});

test('editors can only open their own manual orders while admins can review the admin queue', function () {
    $sales = manualStaff(['manual_placements.create'], 'editor');
    $otherSales = manualStaff(['manual_placements.create'], 'editor');
    $admin = manualStaff(['manual_placements.issue_invoice', 'manual_placements.release_credits']);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $own = app(CreateOrder::class)->executeManual($sales, $purchaser, $company, $package);
    $other = app(CreateOrder::class)->executeManual($otherSales, $purchaser, $company, $package);

    Livewire::actingAs($sales)
        ->test(ListManualPlacements::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other]);

    $this->actingAs($sales)->get(ManualPlacementResource::getUrl('view', ['record' => $other]))->assertNotFound();

    Livewire::actingAs($admin)
        ->test(ListManualPlacements::class)
        ->assertCanSeeTableRecords([$own, $other]);
});

test('manual placement detail actions and next-step guidance respect staff permissions', function () {
    $admin = manualStaff([
        'manual_placements.create',
        'manual_placements.issue_invoice',
        'manual_placements.release_credits',
        'manual_placements.record_payment',
        'manual_placements.cancel',
    ]);
    $editor = manualStaff(['manual_placements.create', 'manual_placements.allocate'], 'editor');
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($editor, $purchaser, $company, $package);

    expect(OrderPresentation::manualPlacementNextAction($order, $admin)['label'])->toContain('factuur')
        ->and(OrderPresentation::manualPlacementNextAction($order, $editor)['label'])->toBe('De bestelling is aangemaakt. Een beheerder moet de factuur registreren en de credits vrijgeven. Je kunt alvast een vacature als concept voorbereiden.');

    Livewire::actingAs($admin)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionVisible(TestAction::make('issueInvoice')->schemaComponent(true))
        ->assertActionDisabled(TestAction::make('releaseCredits')->schemaComponent(true))
        ->assertSee('Registreer eerst de externe factuur.');

    Livewire::actingAs($admin)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionHasUrl('vacancy', VacancyResource::getUrl('create', [
            'company_id' => $company->id,
            'manual_placement_id' => $order->id,
        ]));

    Livewire::actingAs($admin)
        ->withQueryParams([
            'company_id' => (string) $company->id,
            'manual_placement_id' => (string) $order->id,
        ])
        ->test(CreateVacancy::class)
        ->assertSet('data.company_id', $company->id)
        ->assertSee($order->order_number)
        ->assertSee('De bestelling koppelt geen vacature; Sales koppelt een beschikbaar credit later afzonderlijk.');

    Livewire::actingAs($editor)
        ->withQueryParams([
            'company_id' => (string) $company->id,
            'manual_placement_id' => (string) $order->id,
        ])
        ->test(CreateVacancy::class)
        ->fillForm([
            'title' => 'Niet geautoriseerd via agreement query',
            'description' => 'Een vacaturetekst die niet gepubliceerd mag worden op basis van alleen query parameters.',
            'status' => 'published',
            'application_email' => 'sales@example.test',
        ])
        ->call('create')
        ->assertHasFormErrors();

    expect($order->placementCredits()->count())->toBe(0);

    Livewire::actingAs($editor)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertDontSee('Administratieve acties');

    app(IssueManualInvoice::class)->execute($admin, $order, 'INV-UX-ACTIONS', Carbon::today(), Carbon::today()->addDays(30));

    Livewire::actingAs($admin)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertActionVisible(TestAction::make('releaseCredits')->schemaComponent(true))
        ->assertActionVisible(TestAction::make('recordPayment')->schemaComponent(true))
        ->callAction(TestAction::make('releaseCredits')->schemaComponent(true))
        ->assertNotified('Credits vrijgegeven')
        ->assertActionDisabled(TestAction::make('releaseCredits')->schemaComponent(true))
        ->assertActionDisabled(TestAction::make('cancelManualPlacement')->schemaComponent(true));

    expect($order->placementCredits()->count())->toBe(2);

    Livewire::actingAs($editor)
        ->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertDontSee('Administratieve acties');
});

test('commercial money renders cents accurately and never rewrites historical snapshots', function () {
    $staff = manualStaff(['manual_placements.create']);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $package->update(['price_cents' => 18900, 'placement_quantity' => 1, 'vat_rate_basis_points' => 2100]);
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package, 2);
    expect($order->subtotal_cents)->toBe(37800)->and($order->vat_cents)->toBe(7938)->and($order->total_cents)->toBe(45738);
    $snapshot = $order->orderItems->sole();
    $package->update(['price_cents' => 20000]);
    Livewire::actingAs($staff)->test(ViewManualPlacement::class, ['record' => $order->id])
        ->assertSee('€ 189,00')->assertSee('€ 378,00')->assertSee('€ 79,38')->assertSee('€ 457,38');
    expect($snapshot->fresh()->price_cents)->toBe(18900)->and($order->fresh()->total_cents)->toBe(45738);
    // Historical high values must also render literally, never be silently corrected.
    $order->update(['total_cents' => 4573800]);
    Livewire::actingAs($staff)->test(ViewManualPlacement::class, ['record' => $order->id])->assertSee('€ 45.738,00');
    expect($order->fresh()->total_cents)->toBe(4573800)->and($order->placementCredits()->count())->toBe(0);
});

test('credit list sorts newest first with stable ties and filters canonical status company and source', function () {
    $staff = manualStaff(['manual_placements.create', 'manual_placements.issue_invoice', 'manual_placements.release_credits']);
    ['purchaser' => $purchaser, 'company' => $company, 'package' => $package] = manualAgreementData();
    $order = app(CreateOrder::class)->executeManual($staff, $purchaser, $company, $package, 4);
    app(IssueManualInvoice::class)->execute($staff, $order, 'FILTER-123F', Carbon::today(), Carbon::today()->addDays(30));
    $credits = app(ReleaseManualPlacementCredits::class)->execute($staff, $order)->sortBy('id')->values();
    $credits->each(fn ($credit) => $credit->forceFill(['created_at' => '2026-12-01 12:00:00'])->save());
    $vacancy = Vacancy::factory()->for($company)->create();
    $credits[0]->update(['vacancy_id' => $vacancy->id, 'allocated_at' => now()]);
    $credits[1]->update(['reversed_at' => now(), 'review_required_at' => now()]);
    $credits[2]->update(['review_required_at' => now()]);
    $credits[4]->update(['vacancy_id' => Vacancy::factory()->for($company)->create()->id, 'activated_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
    $credits[5]->update(['vacancy_id' => Vacancy::factory()->for($company)->create()->id, 'activated_at' => now()->subDays(3), 'expires_at' => now()->subDay()]);
    $credits[6]->update(['vacancy_id' => Vacancy::factory()->for($company)->create()->id, 'activated_at' => now()->addDay()]);
    Livewire::actingAs($staff)->test(ListPlacementCredits::class)
        ->assertCanSeeTableRecords($credits->reverse()->values(), inOrder: true)
        ->filterTable('credit_status', 'available')->assertCanSeeTableRecords([$credits[3], $credits[7]])->assertCanNotSeeTableRecords([$credits[0], $credits[1], $credits[2]])
        ->filterTable('credit_status', 'allocated')->assertCanSeeTableRecords([$credits[0]])->assertCanNotSeeTableRecords([$credits[3]])
        ->filterTable('credit_status', 'reversed')->assertCanSeeTableRecords([$credits[1]])->assertCanNotSeeTableRecords([$credits[2]])
        ->filterTable('credit_status', 'requires_review')->assertCanSeeTableRecords([$credits[2]])->assertCanNotSeeTableRecords([$credits[1]])
        ->filterTable('credit_status', 'active')->assertCanSeeTableRecords([$credits[4]])->assertCanNotSeeTableRecords([$credits[5], $credits[6]])
        ->filterTable('credit_status', 'expired')->assertCanSeeTableRecords([$credits[5]])->assertCanNotSeeTableRecords([$credits[4], $credits[6]])
        ->filterTable('credit_status', 'scheduled')->assertCanSeeTableRecords([$credits[6]])->assertCanNotSeeTableRecords([$credits[4], $credits[5]])
        ->removeTableFilter('credit_status')->filterTable('company', $company->id)->assertCanSeeTableRecords($credits)
        ->filterTable('source_channel', 'stripe')->assertCanNotSeeTableRecords($credits)
        ->filterTable('source_channel', 'manual_invoice')->assertCanSeeTableRecords($credits)
        ->assertSee('01-12-2026');
    expect($order->placementCredits()->count())->toBe(8);
});
