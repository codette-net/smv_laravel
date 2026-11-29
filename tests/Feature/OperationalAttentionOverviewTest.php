<?php

use App\Enums\CompanyStatus;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Vacancies\VacancyResource;
use App\Filament\Widgets\OperationalAttentionOverview;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function attentionStaff(string $role = 'admin'): User
{
    Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('the operational overview uses current canonical attention states', function (): void {
    $staff = attentionStaff();
    $company = Company::factory()->create(['status' => CompanyStatus::Pending]);
    Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Pending]);
    Vacancy::factory()->for($company)->create(['status' => VacancyStatus::Draft]);

    $this->actingAs($staff);

    Livewire::test(OperationalAttentionOverview::class)
        ->assertSee('Vacatures wachten op beoordeling')
        ->assertSee('Bedrijven wachten op goedkeuring')
        ->assertSee('Commerciële acties in behandeling')
        ->assertSee('Plaatsingsrechten: controle vereist')
        ->assertSee('Alleen de bestaande status In afwachting');

    expect(VacancyResource::getNavigationBadge())->toBe('1')
        ->and(CompanyResource::getNavigationBadge())->toBe('1');
});

test('operational attention indicators remain hidden from non-staff users', function (): void {
    $candidate = attentionStaff('candidate');
    $this->actingAs($candidate);

    expect(OperationalAttentionOverview::canView())->toBeFalse()
        ->and(VacancyResource::getNavigationBadge())->toBeNull()
        ->and(CompanyResource::getNavigationBadge())->toBeNull();
});
