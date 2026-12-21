<?php

use App\Enums\AdvertisingPackage;
use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\PlacementCreditEventType;
use App\Enums\SalaryBasis;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Vacancies\Pages\EditVacancy;
use App\Filament\Resources\Vacancies\Pages\ListVacancies;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlacementCredit;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyPublicationEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function smv128Staff(string $role): User
{
    Role::findOrCreate($role, 'web');

    return User::factory()->create()->assignRole($role);
}

function smv128Vacancy(string $source, VacancyStatus $status = VacancyStatus::Active): Vacancy
{
    $vacancy = Vacancy::factory()->create([
        'company_id' => Company::factory()->create(['status' => CompanyStatus::Active]),
        'status' => $status, 'source' => VacancySource::Manual,
        'import_source_id' => null, 'placement_package' => null,
        'published_at' => now()->subDay(), 'expires_at' => now()->addMonth(),
        'deadline_at' => now()->addMonth(), 'is_filled' => false,
    ]);
    if (in_array($source, ['feed', 'legacy'], true)) {
        $importSource = ImportSource::factory()->create(['is_active' => false]);
        $vacancy->update(['source' => VacancySource::Import, 'import_source_id' => $importSource->id]);
        if ($source === 'legacy') {
            $vacancy->update(['source_reference' => '61079', 'source_product_code' => SelectedLegacyVacancyMigration::CONTRACT]);
            $importSource->update(['configuration' => ['legacy' => ['workflow' => 'draft_first', 'records' => ['61079' => ['vacancy_id' => $vacancy->id]]]]]);
        }
    }

    return $vacancy->fresh();
}

function smv128Credit(Vacancy $vacancy, array $attributes = []): PlacementCredit
{
    $order = Order::factory()->create(['company_id' => $vacancy->company_id]);
    $credit = PlacementCredit::create([
        'order_id' => $order->id,
        'order_item_id' => OrderItem::factory()->for($order)->create()->id,
        'company_id' => $vacancy->company_id,
        'vacancy_id' => $vacancy->id,
        'product_code' => AdvertisingPackage::Standard->value,
        'package_name_snapshot' => 'Standaard', 'package_type_snapshot' => 'placement',
        'duration_days_snapshot' => 60, 'commercial_priority_snapshot' => 0,
        'benefits_snapshot' => [], 'grant_sequence' => 1,
        'granted_at' => now(), 'allocated_at' => now(),
        ...$attributes,
    ]);
    $vacancy->update(['placement_package' => AdvertisingPackage::Standard]);

    return $credit->fresh();
}

test('staff can save and resave a published vacancy without requesting a new publication', function (string $role, string $source) {
    $staff = smv128Staff($role);
    $vacancy = smv128Vacancy($source);
    $credit = $source === 'paid' ? smv128Credit($vacancy) : null;
    $before = $vacancy->fresh()->only(['status', 'published_at', 'expires_at', 'deadline_at', 'placement_package']);
    $creditBefore = $credit?->getAttributes();

    Livewire::actingAs($staff)->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->assertFormFieldExists('status', fn ($field): bool => array_key_exists(VacancyStatus::Active->value, $field->getOptions()))
        ->assertSet('data.status', VacancyStatus::Active->value)
        ->fillForm(['title' => 'Bewerkte vacature met behouden publicatie'])
        ->call('save')->assertHasNoFormErrors()
        ->assertSet('data.status', VacancyStatus::Active->value)
        ->call('save')->assertHasNoFormErrors();

    expect($vacancy->fresh()->only(array_keys($before)))->toEqual($before)
        ->and($vacancy->placementCredits()->count())->toBe($credit === null ? 0 : 1);
    if ($credit !== null) {
        expect($credit->fresh()->getAttributes())->toEqual($creditBefore)
            ->and($credit->events()->where('event_type', PlacementCreditEventType::Activated)->count())->toBe(1);
    }
})->with(['editor', 'admin', 'super-admin'])->with(['manual', 'paid', 'feed', 'legacy']);

test('saving content never restores invalid credits or changes private lifecycle states', function (string $state, string $role) {
    $vacancy = smv128Vacancy('manual', VacancyStatus::Archived);
    $attributes = match ($state) {
        'expired' => ['activated_at' => now()->subMonths(3), 'expires_at' => now()->subDay()],
        'reversed' => ['reversed_at' => now()],
        'review' => ['review_required_at' => now()],
    };
    $credit = smv128Credit($vacancy, $attributes);
    $before = $credit->getAttributes();
    $staff = smv128Staff($role);

    expect(app(VacancyPublicationEligibility::class)->hasEligibleCredit($vacancy))->toBeFalse();
    Livewire::actingAs($staff)->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['title' => 'Alleen inhoud aangepast'])
        ->call('save')->assertHasNoFormErrors();
    Livewire::actingAs($staff)->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['status' => VacancyStatus::Active->value])
        ->call('save')->assertHasFormErrors(['status']);

    expect($credit->fresh()->getAttributes())->toEqual($before)
        ->and($vacancy->fresh()->status)->toBe(VacancyStatus::Archived)
        ->and($credit->events()->count())->toBe(0);
})->with(['expired', 'reversed', 'review'])->with(['editor', 'admin', 'super-admin']);

test('editing a closed published record preserves dates filled state and credit expiry', function (string $state) {
    $vacancy = smv128Vacancy('manual');
    $credit = smv128Credit($vacancy);
    $credit->update(['expires_at' => now()->subDay()]);
    $vacancy->updateQuietly(match ($state) {
        'filled' => ['is_filled' => true],
        'expired' => ['expires_at' => now()->subDay()],
        'deadline' => ['deadline_at' => now()->subDay()],
    });
    $before = $vacancy->fresh()->only(['status', 'is_filled', 'deadline_at', 'expires_at']);
    Livewire::actingAs(smv128Staff('editor'))->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['title' => 'Gesloten vacature bewerkt'])->call('save')->assertHasNoFormErrors();
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Active)
        ->and($vacancy->fresh()->is_filled)->toBe($before['is_filled'])
        ->and($vacancy->fresh()->deadline_at)->toEqual($before['deadline_at'])
        ->and($credit->fresh()->expires_at->isPast())->toBeTrue()
        ->and(Vacancy::publiclyVisible()->whereKey($vacancy)->exists())->toBeFalse();
})->with(['filled', 'expired', 'deadline']);

test('salary and rate edits preserve the other compensation independently', function (string $edited) {
    $vacancy = smv128Vacancy('manual', VacancyStatus::Draft);
    $vacancy->update(['salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
        'rate_min' => 90, 'rate_max' => 120, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour]);
    $other = $edited === 'salary' ? 'rate' : 'salary';
    $fields = array_map(fn ($suffix) => $other.'_'.$suffix, ['min', 'max', 'currency', 'period']);
    $before = $vacancy->fresh()->only($fields);
    Livewire::actingAs(smv128Staff('editor'))->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm([$edited.'_min' => $edited === 'salary' ? 3600 : 95])
        ->call('save')->assertHasNoFormErrors();
    expect($vacancy->fresh()->only($fields))->toEqual($before);
})->with(['salary', 'rate']);

test('vacancy and company identifiers copy their prefixes and creation dates sort in SQL', function () {
    $staff = smv128Staff('admin');
    $old = smv128Vacancy('manual', VacancyStatus::Draft);
    $new = smv128Vacancy('feed', VacancyStatus::Draft);
    $old->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();
    $old->refresh();
    $new->forceFill(['created_at' => now()->subDay()])->saveQuietly();
    $new->refresh();
    $old->company->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();
    $new->company->forceFill(['created_at' => now()->subDay()])->saveQuietly();

    Livewire::actingAs($staff)->test(ListVacancies::class)
        ->assertSee('V-'.$old->id)->assertSee('Handmatig')->assertSee('Feed')
        ->sortTable('created_at', 'desc')->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->sortTable('created_at', 'asc')->assertCanSeeTableRecords([$old, $new], inOrder: true)
        ->assertTableColumnExists('id', fn ($column): bool => $column->isCopyable($old->id) && $column->getCopyableState($old->id) === 'V-'.$old->id);
    Livewire::actingAs($staff)->test(ListCompanies::class)
        ->assertSee('B-'.$old->company_id)
        ->sortTable('created_at', 'desc')->assertCanSeeTableRecords([$new->company, $old->company], inOrder: true)
        ->sortTable('created_at', 'asc')->assertCanSeeTableRecords([$old->company, $new->company], inOrder: true);
});

test('editor can publish a reviewed employer vacancy and keep editing in the same form', function () {
    $vacancy = smv128Vacancy('manual', VacancyStatus::Pending);
    Livewire::actingAs(smv128Staff('editor'))->test(EditVacancy::class, ['record' => $vacancy->getRouteKey()])
        ->fillForm(['status' => VacancyStatus::Active->value])
        ->call('save')->assertHasNoFormErrors()
        ->assertFormFieldExists('status', fn ($field): bool => array_key_exists(VacancyStatus::Active->value, $field->getOptions()))
        ->fillForm(['title' => 'Vervolg na redactionele goedkeuring'])
        ->call('save')->assertHasNoFormErrors();
    expect($vacancy->fresh()->status)->toBe(VacancyStatus::Active)
        ->and($vacancy->placementCredits()->count())->toBe(0);
});

test('a Filament image-only save does not activate a previously unactivated credit', function () {
    $vacancy = smv128Vacancy('manual', VacancyStatus::Draft);
    $credit = smv128Credit($vacancy);
    $vacancy->updateQuietly(['status' => VacancyStatus::Active]);
    $before = $vacancy->fresh()->only(['status', 'published_at', 'expires_at']);

    Livewire::actingAs(smv128Staff('admin'))->test(EditVacancy::class, ['record' => $vacancy->slug])
        ->fillForm(['card_image_source' => 'company_logo'])
        ->call('save')->assertHasNoFormErrors()
        ->call('save')->assertHasNoFormErrors();

    expect($vacancy->fresh()->card_image_source->value)->toBe('company_logo')
        ->and($vacancy->fresh()->only(array_keys($before)))->toEqual($before)
        ->and($credit->fresh()->activated_at)->toBeNull()
        ->and($credit->events()->count())->toBe(0);
});
