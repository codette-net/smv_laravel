<?php

namespace App\Support\Vacancies;

final class FilterAmount
{
    // Vacancy amounts are stored as signed whole-unit database integers.
    public const PATTERN = '(?:[0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+|[1-9][0-9]{0,2}(?:,[0-9]{3})+)';

    public const SPACES = '[\\s\\p{Z}]';

    public const MAXIMUM = 2147483647;

    public static function parse(string $value): ?int
    {
        $value = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value);
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/\A€[\s\p{Z}]*/u', '', $value);

        // In this public whole-amount field, dots/commas only group thousands.
        // Fractions, mixed separators, currency codes and periods are not inferred.
        if (! preg_match('/\A'.self::PATTERN.'\z/', $value)) {
            return null;
        }

        $digits = ltrim(str_replace(['.', ','], '', $value), '0');
        $maximum = (string) self::MAXIMUM;
        if ($digits === '' || strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            return null;
        }

        return (int) $digits;
    }
}
