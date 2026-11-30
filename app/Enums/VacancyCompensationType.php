<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum VacancyCompensationType: string implements HasLabel
{
    case GrossMonthlySalary = 'gross_monthly_salary';
    case GrossHourlyWage = 'gross_hourly_wage';
    case FreelanceHourlyRate = 'freelance_hourly_rate';

    public function getLabel(): string
    {
        return match ($this) {
            self::GrossMonthlySalary => 'Bruto maandsalaris',
            self::GrossHourlyWage => 'Bruto uurloon',
            self::FreelanceHourlyRate => 'Freelance / ZZP-uurtarief',
        };
    }
}
