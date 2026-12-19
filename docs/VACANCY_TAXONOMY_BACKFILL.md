# Controlled vacancy taxonomy backfill

## Scope and current status

`vacancies:backfill-taxonomies` fills reviewed, missing **function_area** and **sector**
relations through the existing `categories` / `categoryables` model. It does not infer
classifications at runtime and does not run imports. No dependencies or schema changes.

The operator approved seven new sectors and two function areas on 19 December 2026.
The private manifest prepared from the supplied 70-record export includes:

- 20 missing function areas: 18 existing terms and the approved Training & coaching /
  Tender- & bidmanagement terms;
- 52 well-supported sector proposals, using existing IT / Zakelijke dienstverlening
  where appropriate and the seven approved new sector definitions elsewhere;
- 16 sector holds: eight plausible candidates still requiring evidence and eight
  unspecified sectors. Approval of category names does not approve these assignments;
- two excluded, pending test records. Exclusion never deletes or edits them;
- preservation of all 48 existing VNOM function-area relations.

This gives **72 proposed added relations at 55 vacancies and nine new categories**.
Thirteen other records have no proposed changes, plus two excluded records. Some
records with a function-area addition also have a sector hold.

The export, production-ID manifest and reports stay **private and outside Git**.
No production connection or execution was used while building this feature. A local
reconstruction can show the intended changes, but cannot certify the current live
records, mappings, credentials or legacy provenance.

## First step: dry-run only

Copy the reviewed manifest to a private server directory outside the web root, using
normal secure file transfer. Keep the directory restricted and the file mode `0600`.
Do not paste credentials, descriptions or a database dump into Git. Use the actual
deployed PHP CLI and run from the Laravel application directory:

```bash
php artisan vacancies:backfill-taxonomies \
  /private/laravel-backfill-manifest.json \
  --dry-run \
  --report=/private/smv-taxonomy-dry-run-01.json
```

Omitting `--dry-run` has exactly the same read-only behavior. The command displays every
selected vacancy, current/target categories, new category definitions, holds and blockers.
The JSON report retains full titles, current IDs/labels, proposed changes, target keys,
holds and diagnostic codes, without descriptions, contact details or source credentials.
New categories have no invented ID; only an eventual database insert assigns an ID.

The dry-run takes **no cache or database locks and performs no database/audit writes**.
Its only optional write is the explicitly requested local report. Report creation is
exclusive: an existing file is never overwritten, and a new report receives mode `0600`.
Exit 0 means the plan passed structural/data checks, even when documented holds remain.
Exit 1 means a malformed manifest, identity/content/category conflict, inaccessible report
or other failure. A passing dry-run is not authorization to execute.

If the live import or editor changed records since the supplied export, expect blockers.
Do not remove the guards to get a green result. Obtain a fresh export of the original
selected IDs, review the changed content and regenerate the explicit manifest.
For subsequent verification, export the original IDs even if both taxonomies are now
filled; the original missing-taxonomy query would omit completed records.

## What is checked

- Exact Vacancy ID, Company ID, source enum, ImportSource ID and slug, original source
  reference, content hash, `updated_at`, status, filled state and expiry.
- Nondeleted Vacancy, Company, ImportSource and current/target Categories.
- Existing type-scoped relations: original relations must still match. An intended
  already-added relation is a noop; another existing set is a conflict, never overwritten.
- Legacy SMV-073A uses the existing draft-first recognizer plus source contract and
  source slug. `source_product_code`, selected WP ID, workflow and durable
  `configuration.legacy.records.<WP-ID>.vacancy_id` must agree. These checks use the
  actual target database; that provenance is not inferred from the CSV.
- Category key = type + slug; same type/name/parent and any pinned existing ID.
  A deleted or differently defined type/slug blocks creation. Identical slugs under
  other Category types do not conflict. Parents must have the same type; cycles fail.
- No default classification for unknown content, no Company-to-Vacancy inheritance,
  no automatic activation of held proposals, and no title-based identity matching.

The target database fingerprint includes driver, database, host, port and Unix socket,
without exposing those values. The report also fingerprints relevant source configuration
and the exact manifest. A report for another database or altered manifest cannot be reused.

## Later execution — separate operator action, not run for production

Only after reviewing the target database dry-run, confirming the intended environment
and snapshot/recovery procedure, and arranging a quiet editorial window:

```bash
php artisan vacancies:backfill-taxonomies \
  /private/laravel-backfill-manifest.json \
  --execute \
  --approved-plan=/private/smv-taxonomy-dry-run-01.json \
  --actor=EXISTING_ADMIN_ID \
  --report=/private/smv-taxonomy-execution-01.json
```

The actor must be an existing admin/super-admin; editors, employers and unknown users
cannot execute. `--execute` cannot be combined with `--dry-run`. Execution requires an
unchanged, successful dry-run report and a new execution-report path.

Execution shares the existing importer source locks and legacy migration lock, serializes
backfills and rechecks the full plan under database row/pivot/category locks. Use the same
shared cache as the importer; `array`/`null` caches are refused outside testing. Import
activity on any selected source blocks the whole apply instead of racing it. Locks are
released on success and failure. Normal administrator edits must also be quiescent during
the short apply; this feature does not change Filament's general save/locking policy.

All category inserts, additive pivots and the backfill activity log are **one transaction**.
A stale plan or persistence error rolls back the complete operation; no partial apply.
`syncWithoutDetaching` adds only approved targets to empty types. There is no detach,
replacement, soft-delete restoration, Vacancy save, publication, mail dispatch or credit
activation. Slugs, Companies, descriptions, salaries, dates, status, tags, unrelated
taxonomies, feed mappings, schedules, Orders, Payments and PlacementCredits are untouched.

The `vacancy-taxonomy-backfill` activity event stores only the actor, manifest/plan/target
fingerprints, newly created category IDs/keys/parents and exact added Vacancy/category/type
relations. It contains no vacancy description or source credentials. A wholly completed
repetition is a noop: no extra categories, pivots, Vacancy timestamps or activity rows.
Partial or independently changed state requires a fresh reviewed dry-run.

If the execution report cannot be written completely after commit, the command returns
failure and explicitly directs the operator to the durable activity log. Do not assume
that a report error means the transaction did not commit, and do not blindly retry.

For recovery, inspect the event and reverse only its exact additions after confirming they
have not subsequently been edited or reused. Do not delete shared Categories or restore
a broad database snapshot over concurrent production work. No rollback command is supplied.

## Manifest format

The manifest is JSON, maximum 1 MiB, with exactly `schema_version`, `label`, `categories`
and `records`. It supports at most 100 category definitions and 500 explicit Vacancy IDs.
All identifiers are JSON integers and absent IDs/references/dates are JSON `null`.
See the synthetic fixture builder in `tests/Feature/VacancyTaxonomyBackfillTest.php`
for a complete runnable format example without production data.

Each Category definition contains `key`, `type`, `name`, `slug`, `parent_key`,
`expected_id` (null only for a proposed new term) and boolean `approved`. Only referenced
assignment targets and their parents are resolved/created. Unused definitions create nothing.

Each record contains `vacancy_id`, `expected`, `assignments`, `holds` and optionally
`excluded_reason`. Assignments map `function_area`/`sector` to a defined Category key.
They must target originally empty types. A type cannot be both assigned and held.
Excluded records cannot have assignments. Holds contain a short review reason.

Expected fields are `company_id`, `source`, `import_source_id`, `source_slug`,
`source_reference`, `content_sha256`, `updated_at`, `status`, `is_filled`, `expires_at`,
`function_area_ids` and `sector_ids`. Timestamps use stored UTC `Y-m-d H:i:s` values.
The content hash is SHA-256 over UTF-8 byte lengths and original stored text:

```php
VacancyTaxonomyBackfill::contentHash($vacancy->title, $vacancy->description);
// hash('sha256', strlen($title).':'.$title.strlen($description).':'.$description)
```

Do not sanitize or reformat source descriptions before computing this hash. A manifest
is a reviewed snapshot, not an instruction to replace text or resolve unknown sectors.

## Validation evidence

Before implementation: 49 existing taxonomy/legacy tests, 219 assertions, no failures.
Relevant final SQLite subset: 130 tests, 603 assertions, no failures/errors/skips.
MariaDB: 42 backfill tests, 146 assertions, no failures/errors/skips, on a fresh isolated
local instance without a network listener. Tests use synthetic records, not production.
Missing `.env` warnings occur in these isolated test copies; no `.env` was created or edited.

Coverage includes no-write default dry-run and no cache locks, CLI guards, existing report
protection, admin authorization, whole-operation rollback, source-lock collision/release,
new function and sector creation, typed parent relations, reuse/soft-delete conflicts,
legacy provenance, source/content/lifecycle drift, held/excluded records, other morph/type
relations, no commercial/lifecycle effects, target/report mismatch and idempotent repeats.

The actual 70-record export was reconstructed only in a local in-memory SQLite fixture:
dry-run planned 55 updates / 72 relations / nine Categories, with zero write queries and
unchanged table counts. Legacy provenance in that fixture was reconstructed for testing;
its real production counterpart still requires the live read-only preflight above. A separate local in-memory execution of all 72 assignments created nine Categories and left every Vacancy attribute unchanged; repeating it added zero relations, Categories or audit rows.

Scoped Pint and PHP syntax checks pass. Validation did not deploy or execute anything
on production. Repository commit/push is separate from deployment and database execution.

## Hostinger: upload only the command code and run the preview

The observed live Laravel root from the operator's December 2026 session is
`/home/u478168778/domains/salesenmarketingvacatures.nl/smv`. The old cutover paths in
SMV-074 were proposals for the earlier launch; do not use them in place of this live root.
Use the existing verified SSH/SFTP connection rather than assuming an old SSH IP still applies.

The handoff archive is built from the committed release and contains exactly:

```text
app/Console/Commands/BackfillVacancyTaxonomies.php
app/Support/Vacancies/VacancyTaxonomyBackfill.php
```

It excludes the manifest, environment, dependencies, storage and frontend assets. It
does not replace the site's existing release tree or change a server Git branch.
If the installation is Git-managed, these two uploaded files are initially untracked;
before a later Git deployment, compare and reconcile them with the same committed
files through the normal release workflow. Do not force a pull over local changes.

1. Create `/home/u478168778/domains/salesenmarketingvacatures.nl/smv-taxonomy-private`
   with mode `0700`. Upload the exact handoff archive and the separate private manifest
   there, outside `public_html` and `smv/public`.
2. Verify both SHA-256 values against the handoff. Inspect the archive member list;
   require exactly the two paths above. Keep the uploaded files mode `0600`.
3. From the live Laravel root, check `artisan`, `vendor/autoload.php` and both existing
   destination directories. Require both new PHP paths to be absent. Extract using
   `tar --keep-old-files --no-same-owner`; stop if a path already exists rather than
   overwriting a local version. Use normal `0644` permissions on the installed PHP files.
4. Refresh only Composer's autoload map, with scripts disabled:

```bash
cd /home/u478168778/domains/salesenmarketingvacatures.nl/smv
/usr/bin/php /usr/local/bin/composer dump-autoload --no-dev --optimize --no-scripts --no-interaction
/usr/bin/php artisan help vacancies:backfill-taxonomies
```

No dependency install, schema migration, frontend build or cache-clearing command is
required for these two PHP files. Do not use the project's Composer `setup` script.

5. Run only the preview, using a fresh report filename:

```bash
/usr/bin/php artisan vacancies:backfill-taxonomies \
  /home/u478168778/domains/salesenmarketingvacatures.nl/smv-taxonomy-private/laravel-backfill-manifest.json \
  --dry-run \
  --report=/home/u478168778/domains/salesenmarketingvacatures.nl/smv-taxonomy-private/taxonomy-dry-run-01.json
```

Download the JSON report through SFTP for review. A zero-blocker result is expected
only if the live snapshot and provenance still match. Blocks are a request for review,
not an instruction to loosen checks or proceed to execution. This handoff stops here.
