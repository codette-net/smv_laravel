<?php

namespace App\Support\Vacancies;

use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancyCompensationType;
use App\Models\Vacancy;

final class VacancyCompensationInput
{
    public function searchabilityMessage(?Vacancy $vacancy): string
    {
        if ($vacancy === null || ! $this->hasCompensation($vacancy)) {
            return 'Het salarisfilter gebruikt positieve hele bedragen in EUR per maand, jaar of uur. De salarisbasis is optioneel.';
        }
        if ($vacancy->hasComparableHourlyWage()) {
            return 'De opgeslagen salarisgegevens zijn doorzoekbaar als bruto uurloon.';
        }
        if ($vacancy->hasComparableMonthlySalary()) {
            return $vacancy->salary_period === CompensationPeriod::Year
                ? 'Het maandfilter gebruikt 1/12 van het jaarsalaris. De vacature toont het jaarbedrag.'
                : 'Het maandfilter gebruikt het opgegeven maandbedrag, ongeacht de salarisbasis.';
        }
        if ($vacancy->hasComparableHourlyRate()) {
            return 'De opgeslagen tariefgegevens zijn doorzoekbaar als ZZP-uurtarief.';
        }
        if (($vacancy->salary_min !== null || $vacancy->salary_max !== null) && blank($vacancy->salary_currency)) {
            return 'Salarisvaluta ontbreekt. EUR in het invoerveld is slechts een voorbeeld. Bevestig en sla de werkelijke valuta op om het salaris doorzoekbaar te maken.';
        }
        if (($vacancy->rate_min !== null || $vacancy->rate_max !== null) && blank($vacancy->rate_currency)) {
            return 'Tariefvaluta ontbreekt. Bevestig en sla de werkelijke valuta op om het tarief doorzoekbaar te maken.';
        }

        return 'Deze opgeslagen vergoeding is niet vergelijkbaar met het publieke EUR-bedragfilter. Controleer de valuta, de periode en of de bedragen positief en oplopend zijn.';
    }

    /** @return array{type: ?string, minimum: ?int, maximum: ?int, salary_basis: ?string, preserve_legacy: bool} */
    public function forVacancy(?Vacancy $vacancy): array
    {
        if ($vacancy === null || ! $this->hasCompensation($vacancy)) {
            return $this->empty();
        }

        if ($this->onlySalary($vacancy) && $vacancy->salary_currency === 'EUR') {
            if ($vacancy->salary_period === CompensationPeriod::Month
                && in_array($vacancy->salary_basis, [SalaryBasis::GrossFullTimeEquivalent, SalaryBasis::GrossOfferedHours], true)) {
                return $this->values(VacancyCompensationType::GrossMonthlySalary, $vacancy->salary_min, $vacancy->salary_max, $vacancy->salary_basis);
            }

            if ($vacancy->salary_period === CompensationPeriod::Hour) {
                return $this->values(VacancyCompensationType::GrossHourlyWage, $vacancy->salary_min, $vacancy->salary_max);
            }
        }

        if ($this->onlyRate($vacancy)
            && $vacancy->rate_currency === 'EUR'
            && $vacancy->rate_period === CompensationPeriod::Hour) {
            return $this->values(VacancyCompensationType::FreelanceHourlyRate, $vacancy->rate_min, $vacancy->rate_max);
        }

        return [...$this->empty(), 'preserve_legacy' => true];
    }

    /** @return array<string, mixed> */
    public function attributes(array $data, ?Vacancy $vacancy = null): array
    {
        $type = filled($data['compensation_type'] ?? null)
            ? VacancyCompensationType::from($data['compensation_type'])
            : null;

        if ($type === null && $vacancy !== null && $this->forVacancy($vacancy)['preserve_legacy']) {
            return [];
        }

        $minimum = $data['compensation_min'] ?? null;
        $maximum = $data['compensation_max'] ?? null;
        $hasAmounts = $minimum !== null || $maximum !== null;
        $cleared = [
            'salary_min' => null, 'salary_max' => null, 'salary_currency' => null,
            'salary_period' => null, 'salary_basis' => null,
            'rate_min' => null, 'rate_max' => null, 'rate_currency' => null, 'rate_period' => null,
        ];

        if ($type === null || ! $hasAmounts) {
            return $cleared;
        }

        return match ($type) {
            VacancyCompensationType::GrossMonthlySalary => [
                ...$cleared,
                'salary_min' => $minimum,
                'salary_max' => $maximum,
                'salary_currency' => 'EUR',
                'salary_period' => CompensationPeriod::Month,
                'salary_basis' => SalaryBasis::from($data['compensation_salary_basis']),
            ],
            VacancyCompensationType::GrossHourlyWage => [
                ...$cleared,
                'salary_min' => $minimum,
                'salary_max' => $maximum,
                'salary_currency' => 'EUR',
                'salary_period' => CompensationPeriod::Hour,
                'salary_basis' => null,
            ],
            VacancyCompensationType::FreelanceHourlyRate => [
                ...$cleared,
                'rate_min' => $minimum,
                'rate_max' => $maximum,
                'rate_currency' => 'EUR',
                'rate_period' => CompensationPeriod::Hour,
            ],
        };
    }

    private function hasCompensation(Vacancy $vacancy): bool
    {
        return $vacancy->salary_min !== null || $vacancy->salary_max !== null
            || $vacancy->rate_min !== null || $vacancy->rate_max !== null;
    }

    private function onlySalary(Vacancy $vacancy): bool
    {
        return ($vacancy->salary_min !== null || $vacancy->salary_max !== null)
            && $vacancy->rate_min === null && $vacancy->rate_max === null;
    }

    private function onlyRate(Vacancy $vacancy): bool
    {
        return ($vacancy->rate_min !== null || $vacancy->rate_max !== null)
            && $vacancy->salary_min === null && $vacancy->salary_max === null;
    }

    /** @return array{type: ?string, minimum: ?int, maximum: ?int, salary_basis: ?string, preserve_legacy: bool} */
    private function empty(): array
    {
        return ['type' => null, 'minimum' => null, 'maximum' => null, 'salary_basis' => null, 'preserve_legacy' => false];
    }

    /** @return array{type: string, minimum: ?int, maximum: ?int, salary_basis: ?string, preserve_legacy: false} */
    private function values(VacancyCompensationType $type, ?int $minimum, ?int $maximum, ?SalaryBasis $salaryBasis = null): array
    {
        return [
            'type' => $type->value,
            'minimum' => $minimum,
            'maximum' => $maximum,
            'salary_basis' => $salaryBasis?->value,
            'preserve_legacy' => false,
        ];
    }
}
