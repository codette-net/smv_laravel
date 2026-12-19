<?php

namespace App\Support\Vacancies;

use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Imports\VacancyImportRunner;
use App\Models\Category;
use App\Models\Company;
use App\Models\ImportSource;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class VacancyTaxonomyBackfill
{
    public const TYPES = ['function_area', 'sector'];

    public function read(string $path): array
    {
        if (! is_file($path) || ! is_readable($path) || filesize($path) > 1_048_576) {
            throw new InvalidArgumentException('Het manifest moet een leesbaar JSON-bestand van maximaal 1 MiB zijn.');
        }
        $json = file_get_contents($path);
        $manifest = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $validator = Validator::make(is_array($manifest) ? $manifest : [], [
            'schema_version' => ['required', 'integer', 'in:1'],
            'label' => ['required', 'string', 'max:120'],
            'categories' => ['required', 'array', 'min:1', 'max:100'],
            'categories.*' => ['required', 'array:key,type,name,slug,parent_key,expected_id,approved'],
            'categories.*.key' => ['required', 'string', 'distinct:strict', 'max:160'],
            'categories.*.type' => ['required', 'in:function_area,sector'],
            'categories.*.name' => ['required', 'string', 'max:100'],
            'categories.*.slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'categories.*.parent_key' => ['present', 'nullable', 'string'],
            'categories.*.expected_id' => ['present', 'nullable', 'integer', 'min:1'],
            'categories.*.approved' => ['required', 'boolean'],
            'records' => ['required', 'array', 'min:1', 'max:500'],
            'records.*' => ['required', 'array:vacancy_id,expected,assignments,holds,excluded_reason'],
            'records.*.vacancy_id' => ['required', 'integer', 'min:1', 'distinct'],
            'records.*.expected' => ['required', 'array:company_id,source,import_source_id,source_slug,source_reference,content_sha256,updated_at,status,is_filled,expires_at,function_area_ids,sector_ids'],
            'records.*.expected.company_id' => ['required', 'integer', 'min:1'],
            'records.*.expected.source' => ['required', 'in:manual,import,api'],
            'records.*.expected.import_source_id' => ['present', 'nullable', 'integer', 'min:1'],
            'records.*.expected.source_slug' => ['present', 'nullable', 'string', 'max:255'],
            'records.*.expected.source_reference' => ['present', 'nullable', 'string', 'max:255'],
            'records.*.expected.content_sha256' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'records.*.expected.updated_at' => ['required', 'date_format:Y-m-d H:i:s'],
            'records.*.expected.status' => ['required', 'in:draft,pending,published,expired,archived'],
            'records.*.expected.is_filled' => ['required', 'boolean'],
            'records.*.expected.expires_at' => ['present', 'nullable', 'date_format:Y-m-d H:i:s'],
            'records.*.expected.function_area_ids' => ['present', 'array'],
            'records.*.expected.function_area_ids.*' => ['integer', 'min:1'],
            'records.*.expected.sector_ids' => ['present', 'array'],
            'records.*.expected.sector_ids.*' => ['integer', 'min:1'],
            'records.*.assignments' => ['present', 'array:function_area,sector'],
            'records.*.assignments.*' => ['string', 'max:160'],
            'records.*.holds' => ['present', 'array:function_area,sector'],
            'records.*.holds.*' => ['string', 'max:500'],
            'records.*.excluded_reason' => ['sometimes', 'string', 'max:500'],
        ]);
        if ($validator->fails() || array_diff(array_keys($manifest), ['schema_version', 'label', 'categories', 'records']) !== []) {
            throw new InvalidArgumentException('Ongeldig backfillmanifest; controleer schema, types, unieke IDs en verplichte velden.');
        }
        $definitions = collect($manifest['categories'])->keyBy('key')->all();
        foreach ($definitions as $key => $definition) {
            if ($key !== $definition['type'].':'.$definition['slug']) {
                throw new InvalidArgumentException('Categoriekey moet overeenkomen met type en slug.');
            }
            $seen = [$key];
            $parent = $definition['parent_key'];
            while ($parent !== null) {
                if (! isset($definitions[$parent]) || in_array($parent, $seen, true) || $definitions[$parent]['type'] !== $definition['type']) {
                    throw new InvalidArgumentException('Categorieparent ontbreekt, heeft een verkeerd type of vormt een cyclus.');
                }
                $seen[] = $parent;
                $parent = $definitions[$parent]['parent_key'];
            }
        }
        foreach ($manifest['records'] as $record) {
            foreach (self::TYPES as $type) {
                $ids = array_map('intval', $record['expected'][$type.'_ids']);
                if (count($ids) !== count(array_unique($ids))) {
                    throw new InvalidArgumentException('Dubbele categorie-IDs binnen hetzelfde vacaturetype.');
                }
            }
            if (isset($record['excluded_reason']) && $record['assignments'] !== []) {
                throw new InvalidArgumentException('Uitgesloten vacatures mogen geen toewijzingen bevatten.');
            }
            foreach ($record['assignments'] as $type => $key) {
                if (! isset($definitions[$key]) || $definitions[$key]['type'] !== $type || isset($record['holds'][$type]) || $record['expected'][$type.'_ids'] !== []) {
                    throw new InvalidArgumentException('Toewijzingen moeten een leeg type met een geldig doel aanwijzen, zonder review-hold.');
                }
            }
            $expected = $record['expected'];
            if (($expected['import_source_id'] === null) !== ($expected['source_slug'] === null)) {
                throw new InvalidArgumentException('Bron-ID en bronslug moeten samen ingevuld of leeg zijn.');
            }
            if ($expected['source'] === 'import' && ($expected['import_source_id'] === null || blank($expected['source_reference']))) {
                throw new InvalidArgumentException('Geïmporteerde vacatures vereisen een bron-ID en oorspronkelijke bronreferentie.');
            }
        }

        return ['manifest' => $manifest, 'sha256' => hash('sha256', $json)];
    }

    public static function contentHash(string $title, string $description): string
    {
        return hash('sha256', strlen($title).':'.$title.strlen($description).':'.$description);
    }

    public function plan(array $input): array
    {
        return $this->buildPlan($input, false);
    }

    private function buildPlan(array $input, bool $lock): array
    {
        $manifest = $input['manifest'];
        $query = fn ($query) => $lock ? $query->lockForUpdate() : $query;
        $categories = $query(Category::withTrashed()->whereIn('type', self::TYPES)->orderBy('id'))->get()->keyBy('id');
        $vacancies = $query(Vacancy::withTrashed()->whereKey(array_column($manifest['records'], 'vacancy_id'))->orderBy('id'))->get()->keyBy('id');
        $sourceIds = array_values(array_unique(array_filter(array_column(array_column($manifest['records'], 'expected'), 'import_source_id'))));
        $sources = $query(ImportSource::withTrashed()->whereKey($sourceIds)->orderBy('id'))->get()->keyBy('id');
        $companies = $query(Company::withTrashed()->whereKey(array_column(array_column($manifest['records'], 'expected'), 'company_id'))->orderBy('id'))->get()->keyBy('id');
        $pivots = $query(DB::table('categoryables')->where('categoryable_type', (new Vacancy)->getMorphClass())
            ->whereIn('categoryable_id', array_column($manifest['records'], 'vacancy_id'))->orderBy('id'))->get()->groupBy('categoryable_id');
        $definitions = collect($manifest['categories'])->keyBy('key')->all();
        $categoryPlans = [];
        $errors = [];
        $resolve = function (string $key) use (&$resolve, &$categoryPlans, &$errors, $definitions, $categories): array {
            if (isset($categoryPlans[$key])) {
                return $categoryPlans[$key];
            }
            $definition = $definitions[$key];
            $parent = $definition['parent_key'] === null ? null : $resolve($definition['parent_key']);
            $matches = $categories->filter(fn (Category $category) => mb_strtolower($category->getRawOriginal('type').':'.$category->slug) === $key);
            $category = $matches->first();
            $issues = [];
            if (($parent['action'] ?? null) === 'blocked') {
                $issues[] = 'category_parent_conflict';
            }
            if ($matches->count() > 1 || ($category !== null && ($category->trashed() || $category->name !== $definition['name']
                || $category->slug !== $definition['slug'] || $category->parent_id !== ($parent['id'] ?? null)
                || ($parent !== null && $parent['id'] === null)))) {
                $issues[] = 'category_definition_conflict';
            }
            if ($definition['expected_id'] !== null && $category?->id !== (int) $definition['expected_id']) {
                $issues[] = 'expected_category_missing_or_changed';
            }
            if ($category === null && $definition['approved'] !== true) {
                $issues[] = 'new_category_not_approved';
            }
            if ($issues !== []) {
                $errors[] = $key.': '.implode(', ', $issues);
            }

            return $categoryPlans[$key] = [
                'key' => $key, 'type' => $definition['type'], 'name' => $definition['name'], 'slug' => $definition['slug'],
                'parent_key' => $definition['parent_key'], 'id' => $category?->id,
                'action' => $issues !== [] ? 'blocked' : ($category === null ? 'create' : 'reuse'),
            ];
        };
        $rows = [];
        foreach ($manifest['records'] as $record) {
            $expected = $record['expected'];
            $vacancy = $vacancies->get($record['vacancy_id']);
            $source = $sources->get($expected['import_source_id']);
            $issues = [];
            $current = array_fill_keys(self::TYPES, []);
            foreach ($pivots->get($record['vacancy_id'], collect()) as $pivot) {
                $category = $categories->get($pivot->category_id);
                if ($category !== null && in_array($category->getRawOriginal('type'), self::TYPES, true)) {
                    $current[$category->getRawOriginal('type')][] = (int) $category->id;
                    if ($category->trashed()) {
                        $issues[] = 'current_category_deleted';
                    }
                }
            }
            foreach ($current as &$ids) {
                sort($ids, SORT_NUMERIC);
            }
            unset($ids);
            if ($vacancy === null || $vacancy->trashed()) {
                $issues[] = 'vacancy_missing_or_deleted';
            } else {
                if ($vacancy->company_id !== (int) $expected['company_id'] || $companies->get($expected['company_id']) === null || $companies->get($expected['company_id'])->trashed()) {
                    $issues[] = 'company_identity_changed_or_deleted';
                }
                if ($vacancy->getRawOriginal('source') !== $expected['source'] || $vacancy->import_source_id !== $expected['import_source_id']
                    || $vacancy->source_reference !== $expected['source_reference']
                    || ($expected['import_source_id'] !== null && ($source === null || $source->trashed() || $source->slug !== $expected['source_slug']))) {
                    $issues[] = 'source_identity_changed_or_deleted';
                }
                if (self::contentHash($vacancy->title, $vacancy->description) !== $expected['content_sha256']
                    || $vacancy->getRawOriginal('updated_at') !== $expected['updated_at']) {
                    $issues[] = 'content_or_updated_at_changed';
                }
                if ($vacancy->getRawOriginal('status') !== $expected['status'] || (bool) $vacancy->is_filled !== (bool) $expected['is_filled']
                    || $vacancy->getRawOriginal('expires_at') !== $expected['expires_at']) {
                    $issues[] = 'lifecycle_changed';
                }
                if ($expected['source_slug'] === SelectedLegacyVacancyMigration::SOURCE_SLUG || $vacancy->source_product_code === SelectedLegacyVacancyMigration::CONTRACT) {
                    $vacancy->setRelation('importSource', $source);
                    if ($source?->slug !== SelectedLegacyVacancyMigration::SOURCE_SLUG
                        || data_get($source?->configuration, 'source_contract') !== SelectedLegacyVacancyMigration::CONTRACT
                        || ! SelectedLegacyVacancyMigration::isDraftFirst($vacancy)) {
                        $issues[] = 'legacy_provenance_conflict';
                    }
                }
            }
            $changes = [];
            foreach (self::TYPES as $type) {
                $original = array_map('intval', $expected[$type.'_ids']);
                sort($original, SORT_NUMERIC);
                if (isset($record['assignments'][$type])) {
                    $target = $resolve($record['assignments'][$type]);
                    $alreadyApplied = $target['id'] !== null && $current[$type] === [$target['id']];
                    if ($target['action'] === 'blocked') {
                        $issues[] = $type.'_target_conflict';
                    }
                    if (! $alreadyApplied && ($current[$type] !== $original || $current[$type] !== [])) {
                        $issues[] = $type.'_relations_changed';
                    }
                    $changes[] = ['type' => $type, 'target_key' => $target['key'], 'target_name' => $target['name'],
                        'target_id' => $target['id'], 'action' => $alreadyApplied ? 'noop' : 'attach'];
                } elseif ($current[$type] !== $original) {
                    $issues[] = $type.'_relations_changed';
                }
            }
            $issues = array_values(array_unique($issues));
            $attachCount = count(array_filter($changes, fn (array $change) => $change['action'] === 'attach'));
            $currentLabels = [];
            foreach ($current as $type => $ids) {
                $currentLabels[$type] = array_map(fn (int $id) => $categories->get($id)->name.' (#'.$id.')', $ids);
            }
            $rows[] = ['vacancy_id' => $record['vacancy_id'], 'title' => $vacancy?->title,
                'source_id' => $expected['import_source_id'], 'current' => $current, 'current_labels' => $currentLabels,
                'changes' => $changes, 'holds' => $record['holds'], 'errors' => $issues,
                'status' => $issues !== [] ? 'blocked' : (isset($record['excluded_reason']) ? 'excluded' : ($attachCount > 0 ? 'would_update' : ($changes !== [] ? 'noop' : 'held'))),
                'excluded_reason' => $record['excluded_reason'] ?? null,
            ];
        }
        ksort($categoryPlans);
        usort($rows, fn (array $a, array $b) => $a['vacancy_id'] <=> $b['vacancy_id']);
        $sourceState = $sources->map(fn (ImportSource $source) => hash('sha256', json_encode([
            $source->id, $source->slug, $source->getRawOriginal('configuration'), $source->getRawOriginal('deleted_at'),
        ], JSON_THROW_ON_ERROR)))->all();
        ksort($sourceState);
        $connection = DB::connection();
        $report = ['schema_version' => 1, 'mode' => 'dry-run', 'label' => $manifest['label'],
            'manifest_sha256' => $input['sha256'],
            'target_sha256' => hash('sha256', json_encode([$connection->getDriverName(), $connection->getDatabaseName(), $connection->getConfig('host'), $connection->getConfig('port'), $connection->getConfig('unix_socket')], JSON_THROW_ON_ERROR)),
            'source_state' => $sourceState, 'categories' => array_values($categoryPlans), 'rows' => $rows,
            'errors' => $errors, 'counts' => [
                'vacancies' => count($rows),
                'would_update' => count(array_filter($rows, fn (array $row) => $row['status'] === 'would_update')),
                'would_attach' => collect($rows)->sum(fn (array $row) => count(array_filter($row['changes'], fn (array $change) => $change['action'] === 'attach'))),
                'categories_to_create' => count(array_filter($categoryPlans, fn (array $category) => $category['action'] === 'create')),
                'blocked' => count(array_filter($rows, fn (array $row) => $row['status'] === 'blocked')),
                'held' => count(array_filter($rows, fn (array $row) => $row['status'] === 'held')),
                'excluded' => count(array_filter($rows, fn (array $row) => $row['status'] === 'excluded')),
                'noop' => count(array_filter($rows, fn (array $row) => $row['status'] === 'noop')),
            ]];
        $report['ready'] = $errors === [] && $report['counts']['blocked'] === 0;
        $report['plan_sha256'] = hash('sha256', json_encode($report, JSON_THROW_ON_ERROR));

        return $report;
    }

    public function execute(array $input, array $approvedPlan, User $actor): array
    {
        if (! $actor->hasAnyRole(['admin', 'super-admin'])) {
            throw new InvalidArgumentException('Uitvoering vereist een bestaande admin of super-admin.');
        }
        if (($approvedPlan['mode'] ?? null) !== 'dry-run' || ($approvedPlan['ready'] ?? false) !== true
            || ($approvedPlan['manifest_sha256'] ?? null) !== $input['sha256'] || ! is_string($approvedPlan['plan_sha256'] ?? null)
            || ! is_string($approvedPlan['target_sha256'] ?? null)) {
            throw new InvalidArgumentException('Gebruik een geslaagde dry-run van exact dit manifest als --approved-plan.');
        }
        $unsigned = $approvedPlan;
        unset($unsigned['plan_sha256']);
        if (! hash_equals(hash('sha256', json_encode($unsigned, JSON_THROW_ON_ERROR)), $approvedPlan['plan_sha256'])) {
            throw new InvalidArgumentException('Het dry-runrapport is gewijzigd of onvolledig.');
        }
        if (! app()->environment('testing') && in_array(Cache::getDefaultDriver(), ['array', 'null'], true)) {
            throw new InvalidArgumentException('Uitvoering vereist een gedeelde cache met echte proceslocks.');
        }
        $sourceIds = array_values(array_unique(array_filter(array_column(array_column($input['manifest']['records'], 'expected'), 'import_source_id'))));
        sort($sourceIds, SORT_NUMERIC);
        $keys = ['vacancies:taxonomy-backfill', 'imports:legacy-smv-073a', ...array_map(VacancyImportRunner::sourceLockKey(...), $sourceIds)];
        $locks = [];
        try {
            foreach ($keys as $key) {
                $lock = Cache::lock($key, VacancyImportRunner::SOURCE_LOCK_SECONDS);
                if (! $lock->get()) {
                    throw new InvalidArgumentException('Backfill gestopt: een backfill, migratie of import bezit al een benodigde bronlock.');
                }
                $locks[] = $lock;
            }

            return DB::transaction(function () use ($input, $approvedPlan, $actor): array {
                $plan = $this->buildPlan($input, true);
                $nothingToDo = $plan['counts']['would_attach'] === 0 && $plan['counts']['categories_to_create'] === 0;
                if (! $plan['ready'] || $plan['target_sha256'] !== $approvedPlan['target_sha256']
                    || ($plan['plan_sha256'] !== $approvedPlan['plan_sha256'] && ! $nothingToDo)) {
                    throw new InvalidArgumentException('Doelomgeving of gegevens zijn gewijzigd sinds de dry-run. Maak en beoordeel een nieuw rapport.');
                }
                $categoryPlans = collect($plan['categories'])->keyBy('key');
                $resolved = $categoryPlans->whereNotNull('id')->pluck('id', 'key')->all();
                $created = [];
                $create = function (string $key) use (&$create, &$resolved, &$created, $categoryPlans): int {
                    if (isset($resolved[$key])) {
                        return $resolved[$key];
                    }
                    $definition = $categoryPlans[$key];
                    $category = Category::create(['name' => $definition['name'], 'slug' => $definition['slug'], 'type' => $definition['type'],
                        'parent_id' => $definition['parent_key'] === null ? null : $create($definition['parent_key'])]);
                    $created[] = ['id' => $category->id, 'key' => $key, 'parent_id' => $category->parent_id];

                    return $resolved[$key] = $category->id;
                };
                $attached = [];
                foreach ($plan['rows'] as $row) {
                    if ($row['status'] !== 'would_update') {
                        continue;
                    }
                    $vacancy = Vacancy::findOrFail($row['vacancy_id']);
                    foreach ($row['changes'] as $change) {
                        if ($change['action'] !== 'attach') {
                            continue;
                        }
                        $categoryId = $create($change['target_key']);
                        $vacancy->categories()->syncWithoutDetaching([$categoryId]);
                        $attached[] = ['vacancy_id' => $vacancy->id, 'category_id' => $categoryId, 'type' => $change['type']];
                    }
                }
                $audit = null;
                if ($attached !== [] || $created !== []) {
                    $audit = activity('vacancy-taxonomy-backfill')->causedBy($actor)->event('backfilled')
                        ->withProperties(['manifest_sha256' => $input['sha256'], 'reviewed_plan_sha256' => $approvedPlan['plan_sha256'],
                            'target_sha256' => $plan['target_sha256'], 'created_categories' => $created, 'added_relations' => $attached])
                        ->log('Goedgekeurde ontbrekende vacaturetaxonomieën aangevuld');
                }

                return ['mode' => 'execute', 'ready' => true, 'audit_id' => $audit?->id,
                    'categories_created' => $created, 'relations_attached' => $attached, 'plan' => $plan];
            });
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }
    }
}
