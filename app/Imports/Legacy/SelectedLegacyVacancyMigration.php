<?php

namespace App\Imports\Legacy;

use App\Enums\ApplicationMode;
use App\Enums\CompanyStatus;
use App\Enums\ImportEmployerIdentityType;
use App\Enums\ImportFormat;
use App\Enums\ImportLogLevel;
use App\Enums\ImportPublicationPolicy;
use App\Enums\ImportStatus;
use App\Enums\ImportTransport;
use App\Enums\ImportType;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Imports\VacancyImportRunner;
use App\Models\Company;
use App\Models\Import;
use App\Models\ImportLog;
use App\Models\ImportSource;
use App\Models\ImportSourceEmployer;
use App\Models\User;
use App\Models\Vacancy;
use App\Rules\MeaningfulVacancyDescription;
use App\Support\Vacancies\VacancyDescription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

final class SelectedLegacyVacancyMigration
{
    public const SOURCE_SLUG = 'legacy-wordpress-selected-smv-073a';

    public const CONTRACT = 'smv-073a-selected-wordpress-v1';

    public function plan(array $input): array
    {
        $manifest = $input['manifest'];
        // Slugs and source settings are editable; neither may create a second WP identity namespace.
        $sources = ImportSource::withTrashed()->where(function ($query): void {
            $query->where('slug', self::SOURCE_SLUG)->orWhere('configuration->source_contract', self::CONTRACT)
                ->orWhereIn('id', Vacancy::withTrashed()->select('import_source_id')->where('source_product_code', self::CONTRACT))
                ->orWhereIn('id', Import::withTrashed()->select('import_source_id')->where('mapping->ticket', 'SMV-073A'));
        })->orderBy('id')->get();
        $source = $sources->first();
        $errors = [];
        if ($sources->count() > 1 || ($source !== null && $source->slug !== self::SOURCE_SLUG)) {
            $errors[] = 'Migration source identity is ambiguous or renamed; restore and review the original source instead of creating another.';
        }
        $anchorKey = $manifest['source_company_key'] ?? null;
        if (! is_string($anchorKey) || ! isset($manifest['companies'][$anchorKey])
            || ! in_array($anchorKey, array_column($manifest['records'], 'company_key'), true)) {
            $errors[] = 'Manifest must explicitly select a reviewed source-level Company from this selection.';
        }
        if ($source !== null && ($source->trashed() || data_get($source->configuration, 'source_contract') !== self::CONTRACT
            || $source->is_active || $source->automatic_import_enabled || $source->publication_policy !== ImportPublicationPolicy::ReviewRequired
            || $source->transport !== ImportTransport::Upload || $source->format !== ImportFormat::Csv)) {
            $errors[] = 'Reserved migration source is deleted, unrecognized or has unsafe execution policies.';
        }
        $actorId = data_get($manifest, 'review.actor_id');
        $actor = is_int($actorId) ? User::find($actorId) : null;
        if ($actorId !== null && ($actor === null || ! $actor->hasAnyRole(['admin', 'super-admin']))) {
            $errors[] = 'An optional manifest actor must identify an existing administrator.';
        }
        if ($source !== null && data_get($source->configuration, 'legacy.workflow') !== 'draft_first') {
            $errors[] = 'Existing migration uses a different workflow; review it before importing more records.';
        }
        if ($source !== null && data_get($source->configuration, 'legacy.csv_sha256') !== $manifest['csv_sha256']) {
            $errors[] = 'Source CSV differs from the durable migration provenance.';
        }
        if ($source !== null && data_get($source->configuration, 'legacy.source_company_key') !== $anchorKey) {
            $errors[] = 'Source-level Company selection differs from the durable provenance.';
        }
        $report = [
            'ticket' => 'SMV-073A', 'mode' => 'dry-run', 'workflow' => 'draft_first', 'csv_sha256' => $manifest['csv_sha256'],
            'manifest_sha256' => $input['manifest_sha256'], 'actor_id' => $actor?->id,
            'source_id' => $source?->id, 'source_rows' => 24, 'selected' => 11,
            'excluded_ids' => SelectedLegacyInput::EXCLUDED, 'errors' => $errors, 'rows' => [],
        ];
        foreach ($manifest['records'] as $entry) {
            $id = $entry['legacy_wp_id'];
            $report['rows'][] = $this->row($input['rows'][$id], $entry, $manifest, $source);
        }
        if ($source !== null && data_get($source->configuration, 'legacy.anchor_company_id') !== $source->company_id) {
            $report['errors'][] = 'Source-level Company FK differs from its reviewed employer mapping.';
        }
        $report['counts'] = ['create' => 0, 'update' => 0, 'skip' => 0, 'blocked' => 0];
        $companies = [];
        foreach ($report['rows'] as $row) {
            $report['counts'][$row['action']]++;
            if ($row['action'] === 'create' && $row['company_id'] === null) {
                $companies[$row['company_identity']] = true;
            }
        }
        $report['companies_to_create'] = array_keys($companies);
        $report['ready'] = $report['errors'] === [] && $report['counts']['blocked'] === 0;
        $report['redirects'] = array_map(fn (array $row): array => [
            'legacy_wp_id' => $row['legacy_wp_id'], 'legacy_path' => '/vacature/'.$row['legacy_slug'].'/',
            'vacancy_id' => $row['vacancy_id'], 'target_path' => $row['vacancy_id'] === null ? null : '/vacatures/'.$row['target_slug'],
            'state' => $row['vacancy_id'] === null ? 'not_created' : 'requires_visibility_and_SEO_review',
            'legacy_path_verified' => false, 'target_visibility_verified' => false,
        ], $report['rows']);

        return $report;
    }

    public function execute(array $input, User $actor): array
    {
        abort_unless($actor->hasAnyRole(['admin', 'super-admin'])
            && (data_get($input, 'manifest.review.actor_id') === null || $actor->id === data_get($input, 'manifest.review.actor_id')), 403);
        $lock = Cache::lock('imports:legacy-smv-073a', VacancyImportRunner::SOURCE_LOCK_SECONDS);
        if (! $lock->get()) {
            throw new InvalidArgumentException('Selected legacy migration is already running.');
        }
        $sourceLock = null;
        try {
            $plan = $this->plan($input);
            if (! $plan['ready']) {
                throw new InvalidArgumentException('Execution refused: resolve every manifest and row blocker first.');
            }
            $source = DB::transaction(function () use ($plan, $input, $actor): ImportSource {
                if ($plan['source_id'] !== null) {
                    return ImportSource::lockForUpdate()->findOrFail($plan['source_id']);
                }
                $existing = ImportSource::where('slug', self::SOURCE_SLUG)->first();
                if ($existing !== null) {
                    return $existing;
                }
                $anchor = collect($plan['rows'])->firstWhere('company_key', $input['manifest']['source_company_key']);
                $spec = $anchor['_company'];
                $company = $anchor['company_id'] === null ? $this->createCompany($spec) : Company::lockForUpdate()->findOrFail($anchor['company_id']);
                $source = ImportSource::create([
                    'slug' => self::SOURCE_SLUG, 'company_id' => $company->id,
                    'name' => 'Selected legacy WordPress — SMV-073A', 'type' => ImportType::csv,
                    'transport' => ImportTransport::Upload, 'format' => ImportFormat::Csv,
                    'is_active' => false, 'automatic_import_enabled' => false,
                    'publication_policy' => ImportPublicationPolicy::ReviewRequired,
                    'configuration' => ['source_contract' => self::CONTRACT, 'employer_resolution' => 'source_scoped', 'legacy' => ['workflow' => 'draft_first', 'csv_sha256' => $input['manifest']['csv_sha256'], 'source_company_key' => $anchor['company_key'], 'anchor_company_id' => $company->id, 'records' => []]],
                ]);
                $this->mapCompany($source, $company, $anchor, $spec, $actor);

                return $source;
            });
            $sourceLock = Cache::lock(VacancyImportRunner::sourceLockKey($source->id), VacancyImportRunner::SOURCE_LOCK_SECONDS);
            if (! $sourceLock->get()) {
                throw new InvalidArgumentException('Migration source is locked by another operation.');
            }
            $run = Import::create([
                'import_source_id' => $source->id, 'type' => ImportType::csv, 'status' => ImportStatus::Processing,
                'total_rows' => 11, 'started_at' => now(),
                'mapping' => ['ticket' => 'SMV-073A', 'workflow' => 'draft_first', 'csv_sha256' => $plan['csv_sha256'], 'manifest_sha256' => $plan['manifest_sha256'], 'actor_id' => $actor->id],
            ]);
            foreach ($plan['rows'] as $row) {
                try {
                    DB::transaction(function () use ($row, $source, $run, $input, $actor): void {
                        $lockedSource = ImportSource::lockForUpdate()->findOrFail($source->id);
                        // Recheck state under the database lock; an administrator may have edited it.
                        $current = $this->plan($input);
                        $freshRow = collect($current['rows'])->firstWhere('legacy_wp_id', $row['legacy_wp_id']);
                        if (! $current['ready'] || $freshRow['action'] !== $row['action']) {
                            throw new InvalidArgumentException('Plan changed during execution; rerun the dry-run.');
                        }
                        $row = $freshRow;
                        $entry = collect($input['manifest']['records'])->firstWhere('legacy_wp_id', $row['legacy_wp_id']);
                        $companySpec = $row['_company'];
                        if ($row['action'] === 'skip') {
                            $run->increment('skipped_rows');
                            $this->log($run, ImportLogLevel::Info, 'existing_preserved', $row['legacy_wp_id'], $row['vacancy_id']);

                            return;
                        }
                        $company = $row['company_id'] !== null
                            ? Company::lockForUpdate()->findOrFail($row['company_id'])
                            : $this->createCompany($companySpec);
                        if ($row['company_id'] === null && $company->slug !== $companySpec['slug']) {
                            throw new InvalidArgumentException('Company slug collided during execution.');
                        }
                        $this->mapCompany($source, $company, $row, $companySpec, $actor);
                        $vacancy = Vacancy::create([
                            ...$row['_attributes'], 'company_id' => $company->id, 'import_source_id' => $source->id,
                            'source_reference' => $row['legacy_wp_id'], 'source' => VacancySource::Import,
                            'placement_package' => null, 'commercial_priority_adjustment' => 0, 'source_product_code' => self::CONTRACT,
                        ]);
                        if ($vacancy->slug !== $row['legacy_slug']) {
                            throw new InvalidArgumentException('Vacancy slug collided during execution.');
                        }
                        $configuration = $lockedSource->configuration;
                        $configuration['legacy']['records'][$row['legacy_wp_id']] = [
                            'vacancy_id' => $vacancy->id, 'company_id' => $company->id,
                            'company_identity' => $row['company_identity'], 'legacy_company_id' => $companySpec['legacy_company_id'],
                            'legacy_slug' => $row['legacy_slug'], 'legacy_post_date' => $input['rows'][$row['legacy_wp_id']]['legacy_post_date'],
                            'legacy_featured' => in_array($row['legacy_wp_id'], SelectedLegacyInput::FEATURED, true),
                            'workflow' => 'draft_first', 'featured_until' => null,
                            'legacy_expires_at' => $input['rows'][$row['legacy_wp_id']]['expires_raw'],
                            'warnings' => $row['warnings'],
                            'source_sha256' => $row['_source_sha256'], 'approval_sha256' => $row['_approval_sha256'],
                            'manifest_sha256' => $input['manifest_sha256'], 'actor_id' => $actor->id,
                            'review' => $entry, 'company_review' => $companySpec,
                        ];
                        $lockedSource->update(['configuration' => $configuration]);
                        $run->increment('imported_rows');
                        $this->log($run, ImportLogLevel::Info, 'created', $row['legacy_wp_id'], $vacancy->id);
                    });
                } catch (Throwable $exception) {
                    $run->increment('failed_rows');
                    $this->log($run, ImportLogLevel::Error, 'row_rolled_back_stop_and_rerun', $row['legacy_wp_id'], null, $exception::class);
                    $run->update(['status' => ImportStatus::Failed, 'finished_at' => now()]);

                    return ['mode' => 'execute', 'ready' => false, 'run_id' => $run->id, 'failed_wp_id' => $row['legacy_wp_id'], 'created' => $run->fresh()->imported_rows, 'errors' => ['Row transaction rolled back. Earlier rows remain; inspect audit history and rerun.']];
                }
            }
            $run->update(['status' => ImportStatus::Completed, 'finished_at' => now()]);

            return [...$this->plan($input), 'mode' => 'execute', 'run_id' => $run->id, 'created' => $run->fresh()->imported_rows];
        } finally {
            $sourceLock?->release();
            $lock->release();
        }
    }

    public static function isDraftFirst(Vacancy $vacancy): bool
    {
        return $vacancy->source === VacancySource::Import
            && $vacancy->source_product_code === self::CONTRACT
            && in_array($vacancy->source_reference, SelectedLegacyInput::SELECTED, true)
            && data_get($vacancy->importSource?->configuration, 'legacy.workflow') === 'draft_first'
            && data_get($vacancy->importSource?->configuration, 'legacy.records.'.$vacancy->source_reference.'.vacancy_id') === $vacancy->id;
    }

    public function publicationBlockReason(Vacancy $vacancy): ?string
    {
        if (! self::isDraftFirst($vacancy) || $vacancy->company()->first()?->status !== CompanyStatus::Active) {
            return 'Keur eerst het gekoppelde bedrijf goed.';
        }
        if ($vacancy->is_filled || $vacancy->expires_at?->lte(now()) || $vacancy->deadline_at?->lte(now())) {
            return 'Controleer eerst de einddatum, sollicitatiedeadline en beschikbaarheid.';
        }
        if ($vacancy->placement_package !== null || $vacancy->placementCredits()->exists()) {
            return 'Een legacyvacature gebruikt geen nieuw betaald plaatsingsrecht.';
        }
        $validator = Validator::make($vacancy->attributesToArray(), [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', new MeaningfulVacancyDescription],
            'location' => ['required', 'string', 'max:255'],
            'application_mode' => ['required', 'in:internal,email,external'],
            'application_url' => ['nullable', 'required_if:application_mode,external', 'url:http,https', 'max:255'],
            'application_email' => ['nullable', 'required_if:application_mode,email', 'email:rfc', 'max:255'],
        ]);
        if ($validator->fails()) {
            return 'Vul de vacaturetekst, locatie en sollicitatiebestemming aan voordat je publiceert.';
        }
        if ($vacancy->application_mode === ApplicationMode::External && ! $this->externalUrl($vacancy->application_url)) {
            return 'Controleer de externe sollicitatielink; een oude SMV-route is geen sollicitatiebestemming.';
        }

        return null;
    }

    private function row(array $raw, array $entry, array $manifest, ?ImportSource $source): array
    {
        $id = $entry['legacy_wp_id'];
        $issues = [];
        $warnings = ['publication_review_required', 'images_and_taxonomy_not_imported'];
        $companyKey = $entry['company_key'] ?? '';
        $spec = $manifest['companies'][$companyKey] ?? [];
        $confirmed = ($entry['company_mapping_approved'] ?? false) === true && filled($spec['name'] ?? null);
        $identity = $confirmed
            ? (filled($spec['legacy_company_id'] ?? null) ? 'wp-company:'.$spec['legacy_company_id'] : 'reviewed-company:'.$companyKey)
            : 'wp-vacancy-company:'.$id;
        $safeRaw = array_intersect_key($raw, array_flip(['legacy_wp_id', 'title', 'legacy_slug', 'legacy_status', 'legacy_post_date', 'description', 'location', 'legacy_featured', 'salary_min_raw', 'salary_max_raw', 'rate_min_raw', 'rate_max_raw', 'apply_url', 'deadline_raw', 'expires_raw']));
        $sourceHash = hash('sha256', json_encode($safeRaw, JSON_THROW_ON_ERROR));
        $existing = $source?->vacancies()->withTrashed()->where('source_reference', $id)->first();
        $provenance = data_get($source?->configuration, 'legacy.records.'.$id);
        if ($existing !== null) {
            // Company, content, status, media, URLs and featured styling are editorially owned after creation.
            if (! is_array($provenance) || ($provenance['vacancy_id'] ?? null) !== $existing->id
                || ($provenance['source_sha256'] ?? null) !== $sourceHash || $existing->source !== VacancySource::Import
                || $existing->source_product_code !== self::CONTRACT) {
                $issues[] = 'existing_identity_or_provenance_conflict';
            }

            return [
                'legacy_wp_id' => $id, 'legacy_slug' => $raw['legacy_slug'], 'target_slug' => $existing->slug,
                'vacancy_id' => $existing->id, 'company_key' => $companyKey, 'company_identity' => $identity,
                'company_id' => $existing->company_id, 'action' => $issues === [] ? 'skip' : 'blocked',
                'issues' => $issues, 'warnings' => ['existing_record_preserved'], 'diagnostics' => ['status' => $existing->status->value],
                '_company' => [],
            ];
        }
        if ($provenance !== null) {
            $issues[] = 'durable_mapping_exists_but_vacancy_is_missing';
        }
        [$companyId, $company, $companyWarnings, $companyIssues] = $this->company($spec, $source, $identity, $confirmed, $id);
        $warnings = [...$warnings, ...$companyWarnings];
        $issues = [...$issues, ...$companyIssues];
        $featured = in_array($id, SelectedLegacyInput::FEATURED, true);
        if ($raw['legacy_status'] !== 'publish' || $raw['legacy_featured'] !== ($featured ? '1' : '0')) {
            $issues[] = 'legacy_status_or_featured_mismatch';
        }
        $description = app(VacancyDescription::class)->sanitize($raw['description']);
        if (strlen($description) > 65_535) {
            $issues[] = 'description_exceeds_mysql_text_storage';
        }
        if (app(VacancyDescription::class)->plainText($description) === '') {
            $warnings[] = 'description_incomplete';
        }
        $location = $this->value($entry['location_override'] ?? null) ?? $this->value($raw['location']);
        if ($location === null) {
            $warnings[] = 'location_missing';
        }
        $url = $this->value($entry['application_url_override'] ?? null) ?? $this->value($raw['apply_url']);
        if (! $this->externalUrl($url) || mb_strlen((string) $url) > 255) {
            $url = null;
            $warnings[] = 'application_destination_missing_or_unsafe_omitted';
        } else {
            $warnings[] = 'application_destination_requires_manual_review';
        }
        $dates = [];
        foreach (['published_at' => 'legacy_post_date', 'deadline_at' => 'deadline_raw', 'expires_at' => 'expires_raw'] as $field => $legacyField) {
            try {
                $dates[$field] = $this->date($raw[$legacyField], $field !== 'published_at');
            } catch (InvalidArgumentException) {
                $dates[$field] = null;
                $warnings[] = $field.'_invalid_omitted';
            }
        }
        if ($dates['expires_at'] === null || $dates['expires_at']->lte(now())) {
            $warnings[] = 'expiry_requires_manual_review';
        }
        $attributes = [
            'title' => $this->value($raw['title']), 'slug' => $raw['legacy_slug'], 'description' => $description,
            'location' => $location, ...$dates, 'application_mode' => ApplicationMode::External,
            'application_url' => $url, 'application_email' => null, 'is_featured' => $featured, 'status' => VacancyStatus::Draft,
        ];
        $validator = Validator::make($attributes, [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9][a-z0-9_-]*$/D'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);
        foreach ($validator->errors()->keys() as $field) {
            $issues[] = $field.'_invalid_or_missing';
        }
        try {
            $attributes = [...$attributes, ...$this->compensation($raw, $entry)];
        } catch (InvalidArgumentException) {
            $warnings[] = 'compensation_requires_manual_review_omitted';
        }
        if (Vacancy::withTrashed()->where('slug', $raw['legacy_slug'])->exists()) {
            $issues[] = 'legacy_slug_collision';
        }

        return [
            'legacy_wp_id' => $id, 'legacy_slug' => $raw['legacy_slug'], 'target_slug' => $raw['legacy_slug'], 'vacancy_id' => null,
            'company_key' => $companyKey, 'company_identity' => $identity, 'company_id' => $companyId,
            'company_name' => $company['name'], 'company_placeholder' => $company['placeholder'],
            'action' => $issues === [] ? 'create' : 'blocked', 'issues' => array_values(array_unique($issues)),
            'warnings' => array_values(array_unique($warnings)), 'application_url' => $url,
            'diagnostics' => ['status' => 'draft', 'salary_min' => $attributes['salary_min'] ?? null,
                'salary_max' => $attributes['salary_max'] ?? null, 'salary_period' => $attributes['salary_period'] ?? null,
                'published_at' => $dates['published_at']?->toIso8601String(), 'expires_at' => $dates['expires_at']?->toIso8601String()],
            '_attributes' => $attributes, '_company' => $company, '_source_sha256' => $sourceHash,
            '_approval_sha256' => hash('sha256', json_encode([$entry, $spec], JSON_THROW_ON_ERROR)),
        ];
    }

    private function company(array $spec, ?ImportSource $source, string $identity, bool $confirmed, string $id): array
    {
        $warnings = [];
        $issues = [];
        $mapping = $source?->employerMappings()->where('identity_type', ImportEmployerIdentityType::ProviderId)
            ->where('identity_key', ImportSourceEmployer::providerKey($identity))->first();
        $explicit = $confirmed && is_int($spec['company_id'] ?? null) ? Company::find($spec['company_id']) : null;
        if ($mapping !== null) {
            $company = Company::find($mapping->company_id);
            if ($company === null || ! $mapping->is_active || ($explicit !== null && $explicit->id !== $mapping->company_id)) {
                $issues[] = 'company_durable_mapping_conflict';
            }
        } else {
            $company = $explicit;
        }
        if (! $confirmed) {
            $warnings[] = 'company_relationship_unconfirmed_private_placeholder';
        } elseif (($spec['company_id'] ?? null) !== null && $explicit === null) {
            $warnings[] = 'company_target_missing_private_creation';
        }
        $placeholder = ! $confirmed || ! filled($spec['name'] ?? null);
        $name = $placeholder ? 'Legacy WordPress vacature '.$id : $spec['name'];
        $slug = $confirmed && filled($spec['slug'] ?? null) ? $spec['slug']
            : ($confirmed && filled($spec['legacy_company_id'] ?? null) ? 'legacy-wordpress-company-'.$spec['legacy_company_id'] : 'legacy-wordpress-vacancy-'.$id);
        if ($company === null && ! $placeholder && Company::withTrashed()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->exists()) {
            $placeholder = true;
            $name = 'Legacy WordPress bedrijf '.($spec['legacy_company_id'] ?? $id);
            $warnings[] = 'existing_company_candidate_requires_verified_id';
        }
        if ($company === null && (Company::withTrashed()->where('slug', $slug)->exists() || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,254}$/D', $slug))) {
            $issues[] = 'company_slug_identity_collision';
        }
        $website = $confirmed ? ($spec['website'] ?? null) : null;
        if ($website !== null && (! $this->externalUrl($website) || mb_strlen($website) > 255)) {
            $website = null;
            $warnings[] = 'unsafe_company_website_omitted';
        }
        if ($company === null) {
            $warnings[] = 'new_company_non_public_ownerless';
        }

        return [$company?->id, ['name' => $company?->name ?? $name, 'slug' => $company?->slug ?? $slug,
            'website' => $company?->website ?? $website, 'legacy_company_id' => $confirmed ? ($spec['legacy_company_id'] ?? null) : null,
            'placeholder' => $placeholder], $warnings, $issues];
    }

    private function compensation(array $raw, array $entry): array
    {
        $amounts = [];
        foreach (['salary_min', 'salary_max', 'rate_min', 'rate_max'] as $field) {
            $value = $this->value($raw[$field.'_raw']);
            if ($value !== null && (! preg_match('/^[1-9][0-9]{0,8}(?:\.00)?$/D', $value) || (int) $value > 100_000_000)) {
                throw new InvalidArgumentException($field.'_invalid_strict_whole_amount');
            }
            $amounts[$field] = $value === null ? null : (int) $value;
        }
        foreach (['salary', 'rate'] as $kind) {
            if ($amounts[$kind.'_min'] !== null && $amounts[$kind.'_max'] !== null && $amounts[$kind.'_min'] > $amounts[$kind.'_max']) {
                throw new InvalidArgumentException($kind.'_range_reversed');
            }
        }
        $salary = $amounts['salary_min'] !== null || $amounts['salary_max'] !== null;
        $rate = $amounts['rate_min'] !== null || $amounts['rate_max'] !== null;
        if ($salary && (! in_array($entry['salary_period'] ?? null, ['month', 'year', 'hour'], true)
            || ($entry['salary_currency'] ?? null) !== 'EUR' || ! in_array($entry['salary_basis'] ?? null, ['unknown', 'gross_fte', 'gross_offered_hours'], true)
            || ! $this->evidence($entry['salary_evidence'] ?? null))) {
            throw new InvalidArgumentException('salary_period_currency_and_basis_require_evidence');
        }
        if ($rate) {
            throw new InvalidArgumentException('unexpected_rate_requires_separate_review');
        }

        return [...$amounts, 'salary_period' => $salary ? $entry['salary_period'] : null, 'salary_currency' => $salary ? 'EUR' : null, 'salary_basis' => $salary ? $entry['salary_basis'] : null];
    }

    private function createCompany(array $spec): Company
    {
        $company = Company::create([
            'name' => $spec['name'], 'slug' => $spec['slug'], 'website' => $spec['website'] ?? null,
            'user_id' => null, 'status' => CompanyStatus::Draft, 'is_featured' => false, 'commercial_priority' => 0,
        ]);
        if ($company->slug !== $spec['slug']) {
            throw new InvalidArgumentException('Company slug collided during execution.');
        }

        return $company;
    }

    private function mapCompany(ImportSource $source, Company $company, array $row, array $spec, User $actor): void
    {
        $mapping = ImportSourceEmployer::where('import_source_id', $source->id)
            ->where('identity_type', ImportEmployerIdentityType::ProviderId)
            ->where('identity_key', ImportSourceEmployer::providerKey($row['company_identity']))->lockForUpdate()->first();
        if ($mapping !== null) {
            if ($mapping->company_id !== $company->id || ! $mapping->is_active) {
                throw new InvalidArgumentException('Reviewed Company mapping changed during execution.');
            }

            return;
        }
        $mapping = new ImportSourceEmployer([
            'import_source_id' => $source->id, 'identity_type' => ImportEmployerIdentityType::ProviderId,
            'company_id' => $company->id, 'external_employer_id' => $row['company_identity'], 'source_name' => $spec['name'], 'is_active' => true,
        ]);
        $mapping->forceFill(['reviewed_by' => $actor->id])->save();
    }

    private function date(?string $value, bool $endOfDay = false): ?Carbon
    {
        $value = $this->value($value);
        if ($value === null) {
            return null;
        }
        $format = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? 'Y-m-d' : 'Y-m-d H:i:s';
        try {
            $date = Carbon::createFromFormat('!'.$format, $value, 'Europe/Amsterdam');
        } catch (Throwable) {
            throw new InvalidArgumentException('invalid_strict_legacy_date');
        }
        if ($date === false || $date->format($format) !== $value) {
            throw new InvalidArgumentException('invalid_strict_legacy_date');
        }
        if ($format === 'Y-m-d' && $endOfDay) {
            $date->setTime(23, 59, 59);
        }

        return $date->utc();
    }

    private function externalUrl(?string $url): bool
    {
        if ($url === null || strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $appHost = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));

        return in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && (! isset($parts['port']) || in_array($parts['port'], [80, 443], true))
            && preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/D', $host) === 1
            && ! in_array($host, [$appHost, 'localhost.localdomain', 'vacatures.marketing'], true)
            && ! str_ends_with($host, '.local') && ! str_ends_with($host, '.localhost')
            && $host !== 'salesenmarketingvacatures.nl' && ! str_ends_with($host, '.salesenmarketingvacatures.nl');
    }

    private function value(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' || $value === 'NULL' ? null : $value;
    }

    private function evidence(mixed $value): bool
    {
        return is_string($value) && mb_strlen(trim($value)) >= 8;
    }

    private function log(Import $run, ImportLogLevel $level, string $event, string $wpId, ?int $vacancyId, ?string $exception = null): void
    {
        ImportLog::create(['import_id' => $run->id, 'level' => $level, 'message' => 'SMV-073A: '.$event, 'context' => ['legacy_wp_id' => $wpId, 'vacancy_id' => $vacancyId, 'exception_type' => $exception]]);
    }
}
