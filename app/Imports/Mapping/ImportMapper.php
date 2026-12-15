<?php

namespace App\Imports\Mapping;

use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Imports\Data\SourceRecord;
use App\Models\ImportMapping;
use App\Models\ImportSource;
use App\Support\Vacancies\VacancyDescription;
use Carbon\Carbon;
use DateTimeZone;
use InvalidArgumentException;

class ImportMapper
{
    public function __construct(private readonly DestinationRegistry $registry) {}

    public function map(SourceRecord $source, ImportMapping $mapping, ImportSource $importSource): NormalizationResult
    {
        $values = [];
        $warnings = [];
        $errors = [];
        foreach ($mapping->fields as $field) {
            $definition = $this->registry->get($field->destination_key);
            if (! in_array($field->operation, $definition->operations, true)) {
                throw new InvalidArgumentException("Unsupported operation for [{$definition->key}].");
            }
            $raw = $this->value($source, $field->source_paths ?? [], $field->operation, $field->configuration ?? []);
            if ($this->hasIncompatibleScalarShape($definition->key, $raw)) {
                $sourcePath = implode(', ', $field->source_paths ?? []) ?: 'vaste waarde';
                $errors[] = is_array($raw)
                    ? "Bronveld '{$sourcePath}' bevat meerdere waarden en kan niet direct aan '{$definition->label}' worden gekoppeld."
                    : "Bronveld '{$sourcePath}' bevat een samengestelde waarde en kan niet direct aan '{$definition->label}' worden gekoppeld.";

                continue;
            }
            if ($field->operation === 'transform') {
                $raw = $this->transform($raw, $field->configuration['transform'] ?? null, $field->configuration ?? [], $warnings, $errors, $definition->key);
            }
            if ($definition->key === 'vacancy.description' && $raw !== null) {
                $raw = app(VacancyDescription::class)->sanitize((string) $raw);
            }
            if ($raw !== null && $raw !== []) {
                data_set($values, $definition->key, $this->normalize($definition->key, $raw, $warnings, $errors, $field->configuration['number_format'] ?? 'auto'));
            }
        }
        foreach (['source_reference', 'vacancy.title'] as $required) {
            if (blank(data_get($values, $required))) {
                $errors[] = "Required mapping value [{$required}] is missing.";
            }
        }

        return new NormalizationResult(new NormalizedVacancyData($values), array_values(array_unique($warnings)), array_values(array_unique($errors)));
    }

    private function hasIncompatibleScalarShape(string $destination, mixed $value): bool
    {
        if ($destination === 'tags' || str_starts_with($destination, 'taxonomy.')) {
            return false;
        }

        return is_array($value) || is_object($value);
    }

    private function value(SourceRecord $source, array $paths, string $operation, array $config): mixed
    {
        if ($operation === 'default') {
            return $config['value'] ?? null;
        }
        $values = array_values(array_filter(array_map(fn ($path) => $source->get($path), $paths), fn ($value) => $value !== null && $value !== [] && $value !== ''));
        if ($operation === 'combine') {
            return implode($config['separator'] ?? "\n\n", array_merge(...array_map(fn ($value) => is_array($value) ? $value : [$value], $values)) ?: []);
        }

        return $values[0] ?? null;
    }

    private function transform(mixed $value, ?string $transform, array $configuration, array &$warnings, array &$errors, string $destination): mixed
    {
        if (str_starts_with((string) $transform, 'compensation_text_')) {
            $part = substr((string) $transform, strlen('compensation_text_'));
            if (! in_array($part, ['min', 'max', 'currency', 'period'], true)) {
                throw new InvalidArgumentException('Unknown compensation text transform.');
            }

            $parsed = app(CompensationTextParser::class)->parse($value, $configuration['number_format'] ?? 'auto');
            $warnings = array_merge($warnings, $parsed['warnings']);
            $errors = array_merge($errors, $parsed['errors']);

            return $parsed[$part];
        }

        if ($this->isCompensationAmount($destination) && in_array($transform, ['integer', 'annual_salary_to_monthly'], true)) {
            $amount = $this->normalize($destination, $value, $warnings, $errors, $configuration['number_format'] ?? 'auto');

            return $transform === 'annual_salary_to_monthly' && $amount !== null ? (int) round($amount / 12) : $amount;
        }

        if ($transform === 'date_end_of_day') {
            return $this->dateEndOfDay($value, $configuration['timezone'] ?? null);
        }
        if ($transform === 'date_with_offset') {
            return $this->dateWithOffset($value);
        }

        return match ($transform) {
            'trim' => trim((string) $value), 'string' => (string) $value, 'integer' => (int) $value, 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE), 'date' => $value === null || $value === '' ? null : Carbon::parse($value)->toIso8601String(), 'annual_salary_to_monthly' => is_numeric($value) ? (int) round($value / 12) : throw new InvalidArgumentException('Annual salary must be numeric.'), default => throw new InvalidArgumentException('Unknown import transform.')
        };
    }

    private function dateEndOfDay(mixed $value, mixed $timezone): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($timezone) || $timezone === '') {
            throw new InvalidArgumentException('An explicit timezone is required for an inclusive end-of-day transform.');
        }

        try {
            $zone = new DateTimeZone($timezone);
            $date = Carbon::createFromFormat('Y-m-d', (string) $value, $zone);
        } catch (\Throwable) {
            throw new InvalidArgumentException('The inclusive end-of-day date or timezone is invalid.');
        }

        if ($date === false || $date->format('Y-m-d') !== (string) $value) {
            throw new InvalidArgumentException('The inclusive end-of-day transform requires a valid YYYY-MM-DD date.');
        }

        return $date->endOfDay()->utc()->toIso8601String();
    }

    private function dateWithOffset(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_scalar($value) || preg_match('/(?:Z|[+-]\d{2}:\d{2})$/', (string) $value) !== 1) {
            throw new InvalidArgumentException('The date transform requires an explicit timezone offset.');
        }

        try {
            return Carbon::parse((string) $value)->utc()->toIso8601String();
        } catch (\Throwable) {
            throw new InvalidArgumentException('The offset date is invalid.');
        }
    }

    private function isCompensationAmount(string $key): bool
    {
        return in_array($key, ['vacancy.salary_min', 'vacancy.salary_max', 'vacancy.rate_min', 'vacancy.rate_max'], true);
    }

    private function normalize(string $key, mixed $value, array &$warnings, array &$errors, string $numberFormat = 'auto'): mixed
    {
        if ($this->isCompensationAmount($key)) {
            if ($value === null || $value === '') {
                return null;
            }
            $amount = app(CompensationTextParser::class)->amount($value, $numberFormat);
            if ($amount === null) {
                $errors[] = "Compensatieveld [{$key}] bevat een ongeldig, dubbelzinnig of niet-geheel bedrag. Controleer het bronformaat in de mapping.";
            }

            return $amount;
        }
        if ($key === 'source_reference') {
            return (string) $value;
        }
        if (str_ends_with($key, '_period')) {
            $normalized = match (mb_strtolower(trim((string) $value))) {
                'hourly', 'uur' => CompensationPeriod::Hour->value,
                'daily', 'dag' => CompensationPeriod::Day->value,
                'weekly' => CompensationPeriod::Week->value,
                'monthly', 'maand' => CompensationPeriod::Month->value,
                'yearly', 'annual', 'annually', 'jaar' => CompensationPeriod::Year->value,
                default => mb_strtolower(trim((string) $value)),
            };
            $period = CompensationPeriod::tryFrom($normalized);
            if (! $period) {
                $warnings[] = "Unknown compensation period [{$value}].";

                return null;
            }

            return $period->value;
        }
        if (str_ends_with($key, '_currency')) {
            $currency = match (mb_strtolower(trim((string) $value))) {
                '€', 'eur', 'euro' => 'EUR',
                '$', 'usd' => 'USD',
                '£', 'gbp' => 'GBP',
                default => strtoupper(trim((string) $value)),
            };
            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                $warnings[] = "Unknown compensation currency [{$value}].";

                return null;
            }

            return $currency;
        }
        if ($key === 'vacancy.salary_basis') {
            $basis = SalaryBasis::tryFrom(mb_strtolower(trim((string) $value)));
            if (! $basis) {
                $warnings[] = "Unknown salary basis [{$value}].";

                return null;
            }

            return $basis->value;
        }

        return $value;
    }
}
