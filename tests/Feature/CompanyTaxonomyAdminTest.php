<?php

use App\Enums\CategoryType;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Companies\SyncCompanyTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);
});

test('authorized staff can manage multiple Company sectors independently from Company categories', function () {
    $company = Company::factory()->create();
    $companyCategory = Category::factory()->create(['type' => CategoryType::company_category]);
    $firstSector = Category::factory()->create(['type' => CategoryType::sector]);
    $secondSector = Category::factory()->create(['type' => CategoryType::sector]);
    $company->categories()->attach([$companyCategory->id, $firstSector->id]);

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->assertFormSet([
            'companyCategories' => [$companyCategory->id],
            'sectors' => [$firstSector->id],
        ])
        ->fillForm(['sectors' => [$firstSector->id, $secondSector->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($company->fresh()->sectors->modelKeys())->toEqualCanonicalizing([$firstSector->id, $secondSector->id])
        ->and($company->fresh()->companyCategories->modelKeys())->toBe([$companyCategory->id])
        ->and($firstSector->fresh()->companies->modelKeys())->toContain($company->id);

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['sectors' => [$secondSector->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($company->fresh()->sectors->modelKeys())->toBe([$secondSector->id])
        ->and($company->fresh()->companyCategories->modelKeys())->toBe([$companyCategory->id]);

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['sectors' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($company->fresh()->sectors)->toBeEmpty()
        ->and($company->fresh()->companyCategories->modelKeys())->toBe([$companyCategory->id]);
});

test('Company sector administration rejects forged IDs from every other taxonomy type', function (CategoryType $wrongType) {
    $company = Company::factory()->create();
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $wrong = Category::factory()->create(['type' => $wrongType]);
    $company->categories()->attach($sector);

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['sectors' => [$wrong->id]])
        ->call('save')
        ->assertHasFormErrors(['sectors.0']);

    expect($company->fresh()->sectors->modelKeys())->toBe([$sector->id])
        ->and($company->fresh()->categories->modelKeys())->not->toContain($wrong->id);
})->with([
    'function area' => CategoryType::function_area,
    'blog category' => CategoryType::blog_category,
    'Company category' => CategoryType::company_category,
]);

test('type scoped Company synchronization is idempotent and never propagates to Vacancies', function () {
    $company = Company::factory()->create();
    $vacancy = Vacancy::factory()->create(['company_id' => $company->id]);
    $companySector = Category::factory()->create(['type' => CategoryType::sector]);
    $vacancySector = Category::factory()->create(['type' => CategoryType::sector]);
    $functionArea = Category::factory()->create(['type' => CategoryType::function_area]);
    $companyCategory = Category::factory()->create(['type' => CategoryType::company_category]);
    $company->categories()->attach($companyCategory);
    $vacancy->categories()->attach([$vacancySector->id, $functionArea->id]);

    $sync = app(SyncCompanyTaxonomy::class);
    $sync($company, CategoryType::sector, [$companySector->id, $functionArea->id]);
    $sync($company, CategoryType::sector, [$companySector->id]);

    expect($company->fresh()->sectors->modelKeys())->toBe([$companySector->id])
        ->and($company->fresh()->companyCategories->modelKeys())->toBe([$companyCategory->id])
        ->and($company->fresh()->categories->modelKeys())->not->toContain($functionArea->id)
        ->and($vacancy->fresh()->categories->modelKeys())->toEqualCanonicalizing([$vacancySector->id, $functionArea->id]);
});

test('an employer cannot access the Filament Company taxonomy editor', function () {
    Role::firstOrCreate(['name' => 'employer', 'guard_name' => 'web']);
    $employer = User::factory()->create();
    $employer->assignRole('employer');
    $company = Company::factory()->create(['user_id' => $employer->id]);

    $this->actingAs($employer)
        ->get(CompanyResource::getUrl('edit', ['record' => $company]))
        ->assertForbidden();
});
