<?php

namespace App\Imports\Legacy\Blog;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use League\Csv\Reader;

final class SelectedBlogInput
{
    public const IDS = ['61080', '61071', '61021', '61012', '60981', '60936', '4257', '3954', '3884', '3006'];

    public const HEADERS = ['legacy_wp_id', 'title', 'slug', 'excerpt', 'content_html', 'published_at', 'updated_at', 'status', 'categories', 'tags', 'featured_image_guid', 'featured_image_path'];

    public function read(string $csvPath, string $manifestPath): array
    {
        $csv = $this->file($csvPath);
        $manifestJson = $this->file($manifestPath);
        $manifest = json_decode($manifestJson, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1
            || ($manifest['timezone'] ?? null) !== 'Europe/Amsterdam'
            || ($manifest['csv_sha256'] ?? null) !== hash('sha256', $csv)) {
            throw new InvalidArgumentException('Manifestversie, tijdzone of CSV SHA-256 komt niet overeen.');
        }
        $validator = Validator::make($manifest, [
            'records' => ['required', 'array', 'size:10'],
            'records.*' => ['required', 'array:legacy_wp_id,slug,categories,tags,function_areas'],
            'records.*.legacy_wp_id' => ['required', 'string', 'distinct', 'in:'.implode(',', self::IDS)],
            'records.*.slug' => ['required', 'string', 'distinct', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'records.*.categories' => ['required', 'array', 'min:1', 'max:2'],
            'records.*.categories.*' => ['required', 'string', 'in:Sales,Marketing,Carrière,Sollicitatietips,Persoonlijke Ontwikkeling'],
            'records.*.tags' => ['required', 'array', 'min:1', 'max:4'],
            'records.*.tags.*' => ['required', 'string', 'max:100'],
            'records.*.function_areas' => ['required', 'array', 'min:1', 'max:3'],
            'records.*.function_areas.*' => ['required', 'string', 'in:Sales,Marketing,Business Development,Accountmanagement,Communicatie'],
        ]);
        if ($validator->fails()) {
            throw new InvalidArgumentException('Het manifest moet precies de tien geselecteerde blogs met geldige taxonomie bevatten.');
        }
        $specs = array_column($manifest['records'], null, 'legacy_wp_id');
        $reader = Reader::createFromString($csv);
        $reader->setEscape('');
        $rows = [];
        foreach ($reader->getRecords() as $index => $record) {
            if ($index === 0) {
                if ($record !== self::HEADERS) {
                    throw new InvalidArgumentException('De CSV-kolommen komen niet overeen met de geselecteerde blogexport.');
                }

                continue;
            }
            if (count($record) !== count(self::HEADERS)) {
                throw new InvalidArgumentException('De CSV bevat een rij met een ongeldig aantal kolommen.');
            }
            $row = array_combine(self::HEADERS, $record);
            $id = $row['legacy_wp_id'];
            if (! isset($specs[$id]) || isset($rows[$id]) || $row['slug'] !== $specs[$id]['slug']) {
                throw new InvalidArgumentException('De CSV bevat een onbekend/dubbel WordPress-ID of een afwijkende slug.');
            }
            foreach ($row as &$value) {
                $value = $value === 'NULL' ? '' : $value;
            }
            unset($value);
            if (Validator::make($row, [
                'title' => ['required', 'string', 'max:255'],
                'content_html' => ['required', 'string', 'max:200000'],
                'excerpt' => ['present', 'string', 'max:10000'],
                'status' => ['required', 'in:publish'],
                'featured_image_path' => ['present', 'string', 'max:255', 'not_regex:~(?:^|/)\.\.(?:/|$)|\\\\|^/~'],
            ])->fails()) {
                throw new InvalidArgumentException('Ongeldige bronvelden voor WordPress-blog '.$id.'.');
            }
            $row['published_utc'] = $this->date($row['published_at']);
            $row['updated_utc'] = $this->date($row['updated_at']);
            $rows[$id] = $row;
        }
        if (count($rows) !== 10) {
            throw new InvalidArgumentException('De CSV moet precies de tien geselecteerde blogs bevatten.');
        }

        return ['rows' => $rows, 'specs' => $specs, 'csv_sha256' => hash('sha256', $csv), 'manifest_sha256' => hash('sha256', $manifestJson)];
    }

    private function file(string $path): string
    {
        if (! is_file($path) || ! is_readable($path) || filesize($path) > 2_097_152) {
            throw new InvalidArgumentException('Gebruik een leesbaar lokaal invoerbestand van maximaal 2 MiB.');
        }
        $contents = file_get_contents($path);
        if ($contents === false || ! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidArgumentException('Invoer moet UTF-8 zonder NUL-bytes zijn.');
        }

        return $contents;
    }

    private function date(string $value): string
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $value, 'Europe/Amsterdam');
        } catch (\Throwable) {
            throw new InvalidArgumentException('Ongeldige WordPress-datum.');
        }
        if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
            throw new InvalidArgumentException('Ongeldige WordPress-datum.');
        }

        return $date->utc()->format('Y-m-d H:i:s');
    }
}
