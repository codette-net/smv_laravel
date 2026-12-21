<?php

namespace App\Enums;

enum VacancyCardImageSource: string
{
    case Auto = 'auto';
    case VacancyCover = 'vacancy_cover';
    case CompanyLogo = 'company_logo';
    case CompanyCover = 'company_cover';

    public const HELP = 'Automatisch kiest eerst de vacatureafbeelding, daarna het bedrijfslogo en dan de bedrijfscover. Ontbreekt de gekozen afbeelding, dan volgt deze volgorde. Zonder afbeelding verschijnt de beginletter.';

    public static function options(): array
    {
        return [
            self::Auto->value => 'Automatisch kiezen',
            self::VacancyCover->value => 'Eigen vacatureafbeelding',
            self::CompanyLogo->value => 'Bedrijfslogo gebruiken',
            self::CompanyCover->value => 'Bedrijfscover gebruiken',
        ];
    }
}
