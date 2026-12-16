<?php

namespace App\Imports\Legacy;

use App\Imports\Data\SourcePayload;
use App\Imports\Readers\CsvReader;
use App\Models\ImportSource;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class SelectedLegacyInput
{
    public const SELECTED = ['61079', '61077', '61007', '60246', '60975', '60973', '60989', '60457', '61018', '61010', '61009'];

    public const FEATURED = ['61079', '61077', '61007', '60246', '60975', '60973', '60989'];

    public const EXCLUDED = ['60367', '60947', '61028', '61029', '61030', '61031', '61032', '61033', '61034', '61035', '61036', '60978', '60991'];

    public const HEADERS = ['legacy_wp_id', 'title', 'legacy_slug', 'legacy_status', 'legacy_post_date', 'legacy_modified_at', 'description', 'legacy_company_select', 'legacy_company_name', 'location', 'legacy_listing_featured', 'legacy_featured', 'salary_min_raw', 'salary_max_raw', 'rate_min_raw', 'rate_max_raw', 'apply_url', 'application_raw', 'deadline_raw', 'expires_raw', 'legacy_reference', 'legacy_cover_image'];

    public function read(string $csvPath, string $manifestPath): array
    {
        $csv = $this->file($csvPath);
        $manifestContents = $this->file($manifestPath);
        $manifest = json_decode($manifestContents, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ($manifest['ticket'] ?? null) !== 'SMV-073A'
            || ($manifest['timezone'] ?? null) !== 'Europe/Amsterdam'
            || ($manifest['csv_sha256'] ?? null) !== hash('sha256', $csv)) {
            throw new InvalidArgumentException('Manifest ticket, timezone or CSV SHA-256 does not match.');
        }
        if (array_diff(array_keys($manifest), ['ticket', 'csv_sha256', 'timezone', 'review', 'companies', 'records', 'source_company_key']) !== []) {
            throw new InvalidArgumentException('Manifest schema contains unexpected root keys.');
        }
        $rules = [
            'review' => ['sometimes', 'array:actor_id,reviewed_at,evidence'],
            'review.actor_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'review.reviewed_at' => ['sometimes', 'nullable', 'string'], 'review.evidence' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'source_company_key' => ['required', 'string'],
            'companies' => ['required', 'array:yer,hcs,mvr,exactpi,25friday,sense-for-sales,yaskawa'],
            'companies.*' => ['required', 'array:name,legacy_company_id,company_id,create,slug,website,visibility_approved,evidence'],
            'companies.*.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'companies.*.company_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'companies.*.legacy_company_id' => ['sometimes', 'nullable', 'string', 'regex:/^[1-9][0-9]*$/D'],
            'companies.*.slug' => ['sometimes', 'nullable', 'string', 'max:255'], 'companies.*.website' => ['sometimes', 'nullable', 'string', 'max:255'],
            'companies.*.create' => ['sometimes', 'boolean'], 'companies.*.visibility_approved' => ['sometimes', 'boolean'],
            'companies.*.evidence' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'records' => ['required', 'array', 'size:11'],
            'records.*' => ['required', 'array:legacy_wp_id,company_key,company_mapping_approved,location_override,location_evidence,application_url_override,application_url_candidate,url_review,publication_approved,publication_end,publication_evidence,featured_approved,featured_until,featured_evidence,salary_period,salary_currency,salary_basis,salary_evidence'],
            'records.*.legacy_wp_id' => ['required', 'string'], 'records.*.company_key' => ['sometimes', 'nullable', 'string'],
            'records.*.url_review' => ['sometimes', 'array:verified_url,final_url,verified_at,evidence'],
        ];
        foreach (['company_mapping_approved', 'publication_approved', 'featured_approved'] as $field) {
            $rules['records.*.'.$field] = ['sometimes', 'boolean'];
        }
        foreach (['location_override' => 255, 'location_evidence' => 2000, 'application_url_override' => 255,
            'publication_end' => 19, 'publication_evidence' => 2000, 'featured_until' => 19, 'featured_evidence' => 2000,
            'salary_period' => 16, 'salary_currency' => 3, 'salary_basis' => 32, 'salary_evidence' => 2000] as $field => $limit) {
            $rules['records.*.'.$field] = ['sometimes', 'nullable', 'string', 'max:'.$limit];
        }
        foreach (['verified_url' => 2048, 'final_url' => 2048, 'verified_at' => 19, 'evidence' => 2000] as $field => $limit) {
            $rules['records.*.url_review.'.$field] = ['sometimes', 'nullable', 'string', 'max:'.$limit];
        }
        $rules['records.*.application_url_candidate'] = ['sometimes', 'nullable', 'string', 'max:2048'];
        $validator = Validator::make($manifest, $rules);
        if ($validator->fails()) {
            throw new InvalidArgumentException('Manifest schema is invalid; unexpected keys or malformed values require review.');
        }
        $selection = $manifest['records'] ?? [];
        if (! is_array($selection) || count($selection) !== 11
            || ! $this->sameIds(array_column($selection, 'legacy_wp_id'), self::SELECTED)) {
            throw new InvalidArgumentException('Manifest must contain exactly the 11 unique approved WordPress IDs.');
        }
        $this->strictCsv($csv);
        $rows = [];
        // Retain the application's shared reader and SourceRecord boundary after strict preflight.
        $payloadPath = tempnam(sys_get_temp_dir(), 'smv-selected-');
        if ($payloadPath === false) {
            throw new InvalidArgumentException('Could not prepare the validated CSV snapshot.');
        }
        try {
            if (file_put_contents($payloadPath, $csv) !== strlen($csv)) {
                throw new InvalidArgumentException('Could not prepare the validated CSV snapshot.');
            }
            $source = new ImportSource(['configuration' => ['escape_character' => '']]);
            foreach (app(CsvReader::class)->records($source, SourcePayload::fromPath($payloadPath)) as $record) {
                $row = $record->data;
                $id = $row['legacy_wp_id'];
                if (! preg_match('/^[1-9][0-9]*$/D', $id) || isset($rows[$id])) {
                    throw new InvalidArgumentException('CSV contains an invalid or duplicate WordPress ID.');
                }
                $rows[$id] = $row;
            }
        } finally {
            unlink($payloadPath);
        }
        if (! $this->sameIds(array_map('strval', array_keys($rows)), [...self::SELECTED, ...self::EXCLUDED])) {
            throw new InvalidArgumentException('CSV must contain exactly the 24 reviewed source IDs; unexpected or missing IDs found.');
        }

        return ['manifest' => $manifest, 'manifest_sha256' => hash('sha256', $manifestContents), 'rows' => $rows];
    }

    private function file(string $path): string
    {
        if (! is_file($path) || ! is_readable($path) || filesize($path) > 2_097_152) {
            throw new InvalidArgumentException('Input must be a readable file of at most 2 MiB.');
        }
        $contents = file_get_contents($path);
        if ($contents === false || ! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidArgumentException('Input must be UTF-8 without NUL bytes.');
        }

        return $contents;
    }

    private function sameIds(array $actual, array $expected): bool
    {
        sort($actual);
        sort($expected);

        return $actual === $expected;
    }

    private function strictCsv(string $csv): void
    {
        // League CSV intentionally tolerates uneven rows. This one-time contract must not.
        $csv = str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;
        $state = 'start';
        $columns = 1;
        $records = 0;
        for ($i = 0, $length = strlen($csv); $i < $length; $i++) {
            $char = $csv[$i];
            if ($state === 'quoted') {
                if ($char === '"') {
                    $state = 'closed';
                }

                continue;
            }
            if ($state === 'closed' && $char === '"') {
                $state = 'quoted';

                continue;
            }
            if ($char === ',' || $char === "\n" || $char === "\r") {
                if ($char === ',') {
                    $columns++;
                } else {
                    if ($columns !== count(self::HEADERS)) {
                        throw new InvalidArgumentException('CSV record has an unexpected number of columns.');
                    }
                    $records++;
                    $columns = 1;
                    if ($char === "\r" && ($csv[$i + 1] ?? null) === "\n") {
                        $i++;
                    }
                }
                $state = 'start';

                continue;
            }
            if ($char === '"' && $state === 'start') {
                $state = 'quoted';
            } elseif ($char === '"' || $state === 'closed') {
                throw new InvalidArgumentException('CSV contains malformed quoting.');
            } else {
                $state = 'unquoted';
            }
        }
        if ($state === 'quoted') {
            throw new InvalidArgumentException('CSV contains an unterminated quoted field.');
        }
        if (! str_ends_with($csv, "\n") && ! str_ends_with($csv, "\r")) {
            if ($columns !== count(self::HEADERS)) {
                throw new InvalidArgumentException('CSV final record has an unexpected number of columns.');
            }
            $records++;
        }
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $headers = fgetcsv($stream, escape: '');
        fclose($stream);
        if ($records !== 25 || $headers !== self::HEADERS) {
            throw new InvalidArgumentException('CSV requires the exact reviewed header and 24 data records.');
        }
    }
}
