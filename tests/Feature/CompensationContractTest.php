<?php

use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use App\Support\Seo\StructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function compensationVacancy(array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => Company::factory(),
        'salary_min' => null,
        'salary_max' => null,
        'salary_currency' => null,
        'salary_period' => null,
        'salary_basis' => null,
        'rate_min' => null,
        'rate_max' => null,
        'rate_currency' => null,
        'rate_period' => null,
        ...$attributes,
    ]);
}

test('valid EUR monthly and annual salaries are searchable regardless of basis', function () {
    $comparable = collect([
        ['salary_min' => 3500],
        ['salary_max' => 5000],
        ['salary_min' => 4000, 'salary_max' => 4000],
        ['salary_min' => 3500, 'salary_max' => 5000],
    ])->map(fn (array $range): Vacancy => compensationVacancy([
        ...$range,
        'salary_currency' => 'eur',
        'salary_period' => CompensationPeriod::Month,
        'salary_basis' => SalaryBasis::GrossFullTimeEquivalent,
        'status' => VacancyStatus::Draft,
    ]));

    $comparable = $comparable->concat(collect([
        ['salary_min' => 3500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossOfferedHours],
        ['salary_min' => 3500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::Unknown],
        ['salary_min' => 3500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => null],
        ['salary_min' => 3500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Year, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
    ])->map(fn (array $attributes): Vacancy => compensationVacancy($attributes)));

    $incomparable = collect([
        ['salary_min' => 3500, 'salary_currency' => 'USD', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
        ['salary_min' => 3500, 'salary_currency' => null, 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
        ['salary_min' => 3500, 'salary_currency' => 'EUR', 'salary_period' => null, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
        ['salary_min' => 0, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
        ['salary_min' => -1, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
        ['salary_min' => 5000, 'salary_max' => 3500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
        ['salary_min' => 3500, 'salary_max' => 0, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent],
    ])->map(fn (array $attributes): Vacancy => compensationVacancy($attributes));

    expect(Vacancy::withComparableMonthlySalary()->pluck('id')->all())
        ->toEqualCanonicalizing($comparable->pluck('id')->all());

    $comparable->each(fn (Vacancy $vacancy) => expect($vacancy->fresh()->hasComparableMonthlySalary())->toBeTrue());
    $incomparable->each(fn (Vacancy $vacancy) => expect($vacancy->fresh()->hasComparableMonthlySalary())->toBeFalse());
});

test('only explicit valid EUR hourly rates are comparable', function () {
    $comparable = collect([
        ['rate_min' => 85],
        ['rate_max' => 125],
        ['rate_min' => 100, 'rate_max' => 100],
        ['rate_min' => 85, 'rate_max' => 125],
    ])->map(fn (array $range): Vacancy => compensationVacancy([
        ...$range,
        'rate_currency' => 'eur',
        'rate_period' => CompensationPeriod::Hour,
    ]));

    $incomparable = collect([
        ['rate_min' => 85, 'rate_currency' => 'USD', 'rate_period' => CompensationPeriod::Hour],
        ['rate_min' => 85, 'rate_currency' => null, 'rate_period' => CompensationPeriod::Hour],
        ['rate_min' => 85, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Day],
        ['rate_min' => 85, 'rate_currency' => 'EUR', 'rate_period' => null],
        ['rate_min' => 0, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour],
        ['rate_min' => -1, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour],
        ['rate_min' => 125, 'rate_max' => 85, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour],
    ])->map(fn (array $attributes): Vacancy => compensationVacancy($attributes));

    expect(Vacancy::withComparableHourlyRate()->pluck('id')->all())
        ->toEqualCanonicalizing($comparable->pluck('id')->all());

    $comparable->each(fn (Vacancy $vacancy) => expect($vacancy->fresh()->hasComparableHourlyRate())->toBeTrue());
    $incomparable->each(fn (Vacancy $vacancy) => expect($vacancy->fresh()->hasComparableHourlyRate())->toBeFalse());
});

test('gross hourly wages remain distinct from freelance hourly rates and are independently filterable', function () {
    $wage = compensationVacancy([
        'salary_min' => 18,
        'salary_max' => 24,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Hour,
    ]);
    $rate = compensationVacancy([
        'rate_min' => 65,
        'rate_max' => 95,
        'rate_currency' => 'EUR',
        'rate_period' => CompensationPeriod::Hour,
    ]);

    expect(Vacancy::withComparableHourlyWage()->pluck('id')->all())->toBe([$wage->id])
        ->and(Vacancy::withComparableHourlyRate()->pluck('id')->all())->toBe([$rate->id])
        ->and($wage->compensationLabel())->toContain('bruto per uur')
        ->and($rate->compensationLabel())->toContain('Uurtarief')->not->toContain('bruto');
});

test('existing compensation remains intact with unknown basis', function () {
    $vacancy = compensationVacancy([
        'salary_min' => 3200,
        'salary_max' => 4100,
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
    ])->fresh();

    expect($vacancy->salary_min)->toBe(3200)
        ->and($vacancy->salary_max)->toBe(4100)
        ->and($vacancy->salary_currency)->toBe('EUR')
        ->and($vacancy->salary_period)->toBe(CompensationPeriod::Month)
        ->and($vacancy->salary_basis)->toBeNull()
        ->and($vacancy->hasComparableMonthlySalary())->toBeTrue();
});

test('public labels distinguish salary basis without calling unknown salary FTE', function () {
    $fte = compensationVacancy(['salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent]);
    $offered = compensationVacancy(['salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossOfferedHours]);
    $unknown = compensationVacancy(['salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => null]);

    expect($fte->compensationLabel())->toContain('bruto per maand (o.b.v. fulltime)')
        ->and($offered->compensationLabel())->toContain('bruto per maand (voor aangeboden uren)')
        ->and($unknown->compensationLabel())->toContain('per maand')->not->toContain('fulltime', 'aangeboden uren');
});

test('vacancy cards use compact unambiguous compensation summaries', function () {
    $fte = compensationVacancy(['salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent]);
    $unknown = compensationVacancy(['salary_min' => 3500, 'salary_max' => 4500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => null]);
    $hourlyFrom = compensationVacancy(['rate_min' => 45, 'rate_max' => null, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour]);
    $hourlyUntil = compensationVacancy(['rate_min' => null, 'rate_max' => 85, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour]);

    expect($fte->compensationSummary())->toBe('Salaris: € 3.500 tot € 4.500 bruto per maand')
        ->and($unknown->compensationSummary())->toBe('Salaris: € 3.500 tot € 4.500 per maand')
        ->and($hourlyFrom->compensationSummary())->toBe('Uurtarief: Vanaf € 45 per uur')
        ->and($hourlyUntil->compensationSummary())->toBe('Uurtarief: Tot € 85 per uur')
        ->and($fte->compensationSummary())->not->toContain('–');
});

test('public compensation wording preserves one-sided non-EUR and ambiguous source context', function () {
    $minimum = compensationVacancy(['salary_min' => 3200, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month]);
    $maximum = compensationVacancy(['salary_max' => 5200, 'salary_currency' => 'USD', 'salary_period' => CompensationPeriod::Year]);
    $daily = compensationVacancy(['rate_min' => 650, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Day]);
    $none = compensationVacancy();

    expect($minimum->compensationLabel())->toBe('Salarisindicatie vanaf €3.200 per maand')
        ->and($maximum->compensationLabel())->toBe('Salarisindicatie tot USD 5.200 per jaar')
        ->and($daily->compensationLabel())->toBe('Tariefindicatie vanaf €650 per dag')
        ->and($none->compensationLabel())->toBeNull();
});

test('compensation wording stays truthful for employment and freelance vacancies', function () {
    $employment = Category::factory()->create(['name' => 'Loondienst', 'type' => CategoryType::employment_type]);
    $freelance = Category::factory()->create(['name' => 'Freelance', 'type' => CategoryType::employment_type]);
    $salary = compensationVacancy(['salary_min' => 4000, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent]);
    $rate = compensationVacancy(['rate_min' => 95, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour]);
    $salary->categories()->attach($employment);
    $rate->categories()->attach($freelance);

    expect($salary->compensationLabel())->toContain('Salarisindicatie', 'bruto per maand')
        ->and($rate->compensationLabel())->toContain('Uurtarief', 'per uur')
        ->and($salary->categories()->whereKey($employment)->exists())->toBeTrue()
        ->and($rate->categories()->whereKey($freelance)->exists())->toBeTrue();
});

test('JobPosting omits invalid legacy salary and preserves valid basis-neutral output', function () {
    $attributes = [
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'application_mode' => ApplicationMode::Internal,
        'workplace_city' => 'Utrecht',
        'workplace_country' => 'NL',
        'salary_currency' => 'EUR',
        'salary_period' => CompensationPeriod::Month,
        'salary_max' => 3500,
    ];
    $invalid = compensationVacancy([...$attributes, 'salary_min' => 0]);
    $offered = compensationVacancy([...$attributes, 'salary_min' => 3500, 'salary_basis' => SalaryBasis::GrossOfferedHours]);

    expect(StructuredData::jobPosting($invalid))->not->toHaveKey('baseSalary')
        ->and(StructuredData::jobPosting($offered)['baseSalary']['currency'])->toBe('EUR')
        ->and(StructuredData::jobPosting($offered)['baseSalary']['value']['value'])->toBe(3500)
        ->and(StructuredData::jobPosting($offered)['baseSalary']['value']['unitText'])->toBe('MONTH');
});
