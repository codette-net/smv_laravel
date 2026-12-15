<?php

namespace App\Imports\Mapping;

use App\Enums\CompensationPeriod;

class CompensationTextParser
{
    /** @return array{min: ?int, max: ?int, currency: ?string, period: ?string, warnings: list<string>, errors: list<string>} */
    public function parse(mixed $value, string $numberFormat = 'auto'): array
    {
        if ($value === null || trim((string) $value) === '') {
            return ['min' => null, 'max' => null, 'currency' => null, 'period' => null, 'warnings' => [], 'errors' => []];
        }

        $text = trim((string) $value);
        preg_match_all('/\d[\d.,]*/', $text, $matches, PREG_OFFSET_CAPTURE);
        $tokens = $matches[0] ?? [];
        $amounts = array_map(fn (array $token): ?int => $this->amount($token[0], $numberFormat), $tokens);
        $warnings = [];
        $errors = [];
        $invalid = $amounts === [] || count($amounts) > 2 || in_array(null, $amounts, true);
        if ($tokens !== []) {
            // A leading minus is not a range separator. Do not lose signs or unit suffixes.
            $prefix = substr($text, 0, $tokens[0][1]);
            $invalid = $invalid || preg_match('/[-−]/u', $prefix) === 1;
            foreach ($tokens as [$token, $offset]) {
                $suffix = substr($text, $offset + strlen($token));
                $invalid = $invalid || preg_match('/^[a-z]/i', $suffix) === 1;
            }
        }
        if (count($tokens) === 2) {
            $between = substr($text, $tokens[0][1] + strlen($tokens[0][0]), $tokens[1][1] - $tokens[0][1] - strlen($tokens[0][0]));
            $invalid = $invalid || preg_match('/^\s*(?:(?:EUR|USD|GBP|[€$£])\s*)?(?:-|–|—|tot|en)\s*(?:(?:EUR|USD|GBP|[€$£])\s*)?$/iu', $between) !== 1;
        }
        if ($invalid) {
            $errors[] = 'Compensatie bevat een ongeldig, dubbelzinnig of niet-geheel bedrag. Controleer het bronformaat in de mapping.';
            $amounts = [];
        }

        $currencies = [];
        foreach (['EUR' => '€', 'USD' => '$', 'GBP' => '£'] as $code => $symbol) {
            if (str_contains($text, $symbol) || preg_match('/\b'.$code.'\b/i', $text) === 1) {
                $currencies[] = $code;
            }
        }
        $currency = count($currencies) === 1 ? $currencies[0] : null;
        if ($currency === null) {
            $warnings[] = 'Compensatie heeft geen eenduidige herkenbare valuta.';
        }

        $period = $this->period($text);
        if ($period === null) {
            $warnings[] = 'Compensatie heeft geen eenduidige periode.';
        }

        return [
            'min' => $amounts[0] ?? null,
            'max' => $amounts[1] ?? null,
            'currency' => $currency,
            'period' => $period,
            'warnings' => $warnings,
            'errors' => $errors,
        ];
    }

    /** Whole major currency units only; no rounding or minor-unit conversion. */
    public function amount(mixed $value, string $numberFormat = 'auto'): ?int
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return null;
        }
        $value = trim((string) $value);
        if (! in_array($numberFormat, ['auto', 'decimal_dot', 'decimal_comma'], true)) {
            return null;
        }
        if (preg_match('/^\d+$/D', $value) === 1) {
            return $this->wholeAmount($value);
        }

        $formats = $numberFormat === 'auto' ? ['decimal_dot', 'decimal_comma'] : [$numberFormat];
        $candidates = [];
        foreach ($formats as $format) {
            $decimal = $format === 'decimal_dot' ? '.' : ',';
            $group = $format === 'decimal_dot' ? ',' : '.';
            $d = preg_quote($decimal, '/');
            $g = preg_quote($group, '/');
            if (preg_match('/^(?:\d+|[1-9]\d{0,2}(?:'.$g.'\d{3})+)(?:'.$d.'(\d+))?$/D', $value, $match) !== 1) {
                continue;
            }
            // A single separator followed by three digits needs an explicit contract.
            if ($numberFormat === 'auto' && preg_match('/^\d+[.,]\d{3}$/D', $value) === 1) {
                return null;
            }
            if (isset($match[1]) && trim($match[1], '0') !== '') {
                continue;
            }
            $whole = explode($decimal, $value)[0];
            $candidate = $this->wholeAmount(str_replace($group, '', $whole));
            if ($candidate !== null) {
                $candidates[] = $candidate;
            }
        }
        $candidates = array_values(array_unique($candidates));

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    private function wholeAmount(string $digits): ?int
    {
        $digits = ltrim($digits, '0') ?: '0';
        // Canonical amount columns are signed 32-bit integers.
        if (strlen($digits) > 10 || (strlen($digits) === 10 && strcmp($digits, '2147483647') > 0)) {
            return null;
        }

        return (int) $digits;
    }

    private function period(string $value): ?string
    {
        $periods = [
            CompensationPeriod::Hour->value => ['hour', 'hourly', 'uur'],
            CompensationPeriod::Day->value => ['day', 'daily', 'dag'],
            CompensationPeriod::Week->value => ['week', 'weekly'],
            CompensationPeriod::Month->value => ['month', 'monthly', 'maand'],
            CompensationPeriod::Year->value => ['year', 'yearly', 'annual', 'annually', 'jaar'],
        ];

        $matched = [];
        foreach ($periods as $period => $terms) {
            foreach ($terms as $term) {
                if (preg_match('/\b'.preg_quote($term, '/').'\b/iu', $value) === 1) {
                    $matched[] = $period;
                    break;
                }
            }
        }

        return count($matched) === 1 ? $matched[0] : null;
    }
}
