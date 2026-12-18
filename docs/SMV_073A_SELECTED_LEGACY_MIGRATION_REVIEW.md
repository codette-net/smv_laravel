# SMV-073A — Draft-first legacy Vacancy import

**REVIEW — 16 December 2026. Real import NOT EXECUTED.**

The owner changed the business workflow to draft-first. Publication, Company visibility,
URL verification, images, taxonomy and contract evidence are editorial follow-up work,
not prerequisites for creating a private draft. This replaces the earlier publish-on-import
design and its 11-BLOCKED dry-run. No import command can now publish a Vacancy.

## Simple operator workflow

1. Run the default dry-run against the intended database. Check exactly 11 selected IDs,
   Company resolutions and warnings. Review the target connection and snapshot before
   execution. The raw CSV remains private and outside Git.
2. Separately authorize the real import, then run `--execute --drafts --actor=<existing
   admin ID>`. This creates drafts only. `--execute` without `--drafts` also creates drafts;
   the explicit flag simply makes the workflow clear. No publication evidence file is needed.
3. In Filament, open **Content & Vacatures → Vacatures**, filter concepts, and edit each
   imported record directly. Complete Companies, descriptions, locations, destinations,
   imagery, categories and other fields. An incomplete legacy draft can be saved without
   a description or application URL. The form explains that reruns preserve manual edits.
4. An **admin/super-admin** approves each Company and each Vacancy separately. In the
   existing per-record Vacancy edit form, select **Gepubliceerd** and save only after
   checking content, application journey, availability and remaining publication duration.
   No new paid credit is required. Editors can edit drafts but cannot publish them.
5. Verify the actual legacy permalink and the now-public Laravel destination, then review
   permanent redirects. No redirect is activated by importing or editing a draft.

Dry-run (no business/audit writes):

```bash
php artisan legacy:migrate-selected-vacancies \
  /home/sojos/Documents/smv/smv_legacy_selected_vacancies.csv \
  --manifest=docs/data/smv_073a_selection.json \
  --report=/private/new-smv-073a-dry-run.json
```

Future operator execution, **not run by this task**:

```bash
php artisan legacy:migrate-selected-vacancies \
  /private/smv_legacy_selected_vacancies.csv \
  --manifest=docs/data/smv_073a_selection.json \
  --execute --drafts --actor=EXISTING_ADMIN_ID \
  --report=/private/new-smv-073a-draft-import.json
```

The manifest is already usable for a draft dry-run; do not mechanically fill approval
flags. Optionally supply verified Laravel Company IDs before import. Otherwise the
operator can resolve Company assignments later in Filament. An optional older
`review.actor_id` restriction is honored when present; it is not required. Report paths
must be new and writable; existing files are never overwritten. Exit 0 means the plan/run
is structurally safe, even when warnings remain. Exit 1 means a structural/identity,
permission, lock or persistence failure, not merely incomplete publication content.

## Exact selection and Company handling

The input is the SHA-256-pinned 24-row CSV. Only these 11 WordPress IDs can import:

| WP Vacancy | Known/candidate Company | Default treatment without verified Laravel IDs |
| --- | --- | --- |
| 61079 | YER, WP Company 15188 confirmed | Reuse its verified mapping or create private YER |
| 61077 | 25Friday candidate; also mentions YER | Private `Legacy WordPress vacature 61077`; resolve later |
| 61007 | Sense for Sales candidate | Private `Legacy WordPress vacature 61007`; resolve later |
| 60246 | HCS Company, WP Company 60244 confirmed | Reuse its verified mapping or create private HCS Company |
| 60975 | Yaskawa candidate | Private `Legacy WordPress vacature 60975`; resolve later |
| 60973 | Yaskawa candidate | Private `Legacy WordPress vacature 60973`; resolve later |
| 60989 | MVR, WP Company 60214 confirmed | Reuse its verified mapping or create private MVR |
| 60457 | Exactpi, WP Company 60445 confirmed | Reuse/share the verified mapping or private Exactpi |
| 61018 | Exactpi, WP Company 60445 confirmed | Share the same Company as 60457 and 61010 |
| 61010 | Exactpi, WP Company 60445 confirmed | Share Exactpi; unsafe legacy application route omitted |
| 61009 | Exactpi candidate based on external link | Private `Legacy WordPress vacature 61009`; resolve later |

Excluded IDs: **60367, 60947, 61028, 61029, 61030, 61031, 61032, 61033, 61034,
61035, 61036, 60978, 60991**, including all Orange Career records in this snapshot.

`Company.user_id` is already nullable. Company name, slug and status remain authoritative
mandatory fields; no schema change or administrative/customer account is needed.
New records have **status=draft, user_id=null, is_featured=false and commercial priority=0**.
Their technical slugs are explicit or derived from the known legacy Company/post ID,
not a claim that a legacy public Company permalink has been verified.

Reuse requires a verified manifest Company ID or the durable source-scoped employer
mapping. Existing public or private Companies are not altered. An unverified same-name
candidate is reported and uses a clearly labeled private Company placeholder instead of
attaching to an arbitrary profile. Unconfirmed relationships use a per-post placeholder;
proposed names/relationships remain in manifest provenance and are not asserted as fact.
These are bookkeeping records to resolve in Filament, not invented customer identities.
When selecting a different verified Company in Filament, retire any unused private stub
through the normal reviewed administration workflow; do not delete shared provenance.

On an empty database, the supplied manifest plans **nine private Company records**:
four known employer identities plus five unresolved per-post placeholders. Verified IDs
or existing durable mappings can reduce that count. This is not a target-DB inventory.
The source's mandatory Company FK is anchored to the manifest's `yer` row, independently
of later Vacancy employer edits; the source itself remains private/inactive and unscheduled.

## Content, warnings and follow-up

Drafts preserve titles, sanitized descriptions, original WP post IDs/slugs, valid original
publication/deadline/expiry dates, safe application destinations, validated compensation
and original featured metadata. Original publication timestamps remain on drafts; their
status prevents public visibility. Invalid optional dates/compensation are omitted with
warnings, never guessed. Expired source listings are still drafts and are flagged for review;
reruns do not reset dates or reactivate later expired/archived records.

Missing location, destination, Company relationship, imagery, taxonomy and publication
review generate warnings in the JSON report and durable per-row provenance. No attachments,
logos, photos, serialized metadata, private `_application` values, candidate records or
WordPress authentication data are imported. Rich text uses the existing application
sanitizer; unsafe destinations are omitted rather than carried into a live application field.
Titles, slugs, description storage bounds and CSV/manifest types still fail closed when
invalid. Structured salary values require strict positive whole amounts and an evidenced
period/basis; unsupported values stay unset for editorial review.

Important follow-up items:

- **61018 and 60989** have no exported location. Do not invent one. Exactpi's 61018 page
  uses Utrecht/Houten inconsistently; verify the intended workplace.
- **61010** points to another old SMV Vacancy. Its draft destination is blank. The description
  contains candidate `https://www.exactpi.nl/vacature/sales-coordinator-binnendienst-rotterdam-17315/#apply-row`.
  Verify the correct role, Rotterdam/Utrecht discrepancy and working application form in
  Filament before publishing; the candidate is not an automatically approved destination.
- **60975** is EUR 80,000–100,000 per year, not per month. The CSV description explicitly
  supports that period. Other supported ranges: 61079 EUR 5,500–6,500/month, 61077 EUR
  7,500–9,000/month, 60457 EUR 3,000–4,500/month. FTE basis remains unknown.
- Original expiry dates and seven featured flags are historical data, not proof of a new
  paid entitlement. Review the actual remaining duration when individually approving
  publication; import never restarts it. No fictitious Order, Payment, PlacementCredit or
  Superior package is created. No credit activation is called by draft import.

Timestamps normalize Europe/Amsterdam to UTC. Date-only ends use local 23:59:59.
The command performs no HTTP/DNS checks. An apparently valid URL still needs a human
application-journey check. Private/source-host, credential-bearing and malformed URLs
are not accepted as external destinations. All imagery and taxonomy remain manual work.

## Separate, authorized publication and normal editing

The existing path is the per-record Filament **EditVacancy → status Gepubliceerd → save**
as an admin/super-admin. This is not the bulk-publication action and does not require the
inactive one-time import source to be enabled. An added narrow check recognizes only
selected WP IDs with matching migration provenance and `workflow=draft_first`, then
requires a public approved Company, meaningful description, location, appropriate safe
application destination, current availability and no newly attached commercial credit/package.
It does not require an import-time contract/URL attestation manifest. The administrator's
individual review owns those decisions. New manual Vacancies keep the existing credit guard;
editors and other non-administrators cannot publish these legacy drafts.

Filament permits incomplete legacy drafts to be saved, while retaining normal validation
for publication and for non-legacy records. Description, Company, location, media, taxonomy,
application mode/destination, dates and featured presentation are editable. A manually
changed Company is validated through existing Company authorization. Reruns preserve all
those edits. There is no need to make a manual copy or change source ownership to edit.

The seven source featured markers remain in provenance and initially seed editable
editorial `is_featured` styling. In the draft-first workflow the form's featured toggle
works normally; historical contract evidence no longer suppresses that editorial choice.
It grants no paid entitlement, package/Company/Vacancy ranking adjustment or related-list
featured preference. Visibility and chosen dates determine availability after manual approval.
The earlier commercial-bound feature behavior is retained for any older non-draft workflow.

## Identity, repeatability, failures and recovery

The reserved source slug is `legacy-wordpress-selected-smv-073a`; the existing unique
`(import_source_id, source_reference)` pair binds each WP post ID to its Laravel Vacancy.
The source records `workflow=draft_first`, original CSV hash, anchor Company ID and durable
per-row Vacancy/Company IDs, original slug/date/featured/expiry metadata, source/manifest
hashes, creator actor and warnings. Known Companies use `wp-company:<id>`; unresolved
relationships use `wp-vacancy-company:<post_id>`, never invented WP Company IDs.

Reruns create missing selected drafts or skip existing records. Update count is always zero.
They do not overwrite reviewed Company assignments, text, URLs, dates, status, filled flags,
media, categories or featured styling. They do not restore soft-deleted records or downgrade
published/expired/archived records to drafts. Editorial changes to optional manifest fields
also do not update previously created records. Changed CSV identity/hash, slug collisions,
corrupt mapping/provenance and renamed/ambiguous source identity still require review.

The inactive upload-only source cannot be synchronized by the generic importer. Contract,
Vacancy marker and Import history independently protect it even if editable source settings
change. Do not enable schedules/automatic publication. Older publication-workflow sources
are not silently converted; the CLI stops for operator review if one is encountered.

A migration-wide cache lock serializes setup; the normal source lock protects row execution.
Source/Company mappings are locked and rechecked inside transactions. Bootstrap source,
anchor Company and mapping are atomic. Per-row Company/mapping/Vacancy/provenance/counter/log
writes are atomic. A failed row rolls back and stops; earlier rows stay committed. Run
another dry-run, inspect `run_id` and import logs, resolve the fault, and rerun the same
CSV. Completed rows are skipped, including any that an editor already changed. A hard
interruption can leave a processing audit row: stop the old process and reconcile committed
IDs/expired locks before retrying. Use shared locks and an approved quiet execution window.

For rollback, an authorized administrator archives only records identified by the run's
created logs and matching durable source/post/ID mapping. Preserve existing/shared Company
records, provenance and any later editorial work. Draft creation itself exposes nothing
publicly. For a full snapshot restore, coordinate concurrent writes and follow SMV-073/074;
never truncate tables or use schema rollback for content recovery. No rollback was executed.

## Legacy redirects

[`data/smv_073a_redirect_candidates.csv`](data/smv_073a_redirect_candidates.csv) holds exactly
11 slug-based candidates; they are not deployed rules. The CLI report includes actual
Laravel IDs/current slugs only after a future execution. Verify the old permalink and a
publicly visible target after individual approval; drafts are not redirect destinations.
Keep the original WP slug for provenance even if a later edit changes the Laravel slug.
Expired/unavailable jobs need a deliberate retirement decision, not a homepage redirect.

## Verification

### Pest

PHP 8.3 full suite: **947 tests / 6,050 assertions, zero failures/errors/skips**, 96.12 s.
Migration-specific coverage: **40 tests / 183 assertions**, including incomplete drafts,
missing/known Company relationships, private ownerless creation, no credit activation,
strict CSV/identity/sanitization, partial-failure recovery, concurrency guards, reruns,
Filament description/location/URL/media/taxonomy/featured edits, individual admin
publication, editor refusal and unchanged new-manual-Vacancy credit requirements.

Only sanitized fixtures were executed. Existing missing `.env` bootstrap warnings remain
(890 warned cases, 57 clean passes); no environment file was created or modified. Evidence:
`/tmp/smv-073a-draft-final-suite.log` and `/tmp/smv-073a-draft-final-junit.xml`.
The earlier MariaDB run belongs to the previous publication-gated review; this new draft
workflow was verified using isolated SQLite, not actual target MySQL or live host data.

### Supplied CSV dry-run

[`data/smv_073a_dry_run_review.json`](data/smv_073a_dry_run_review.json): **11 draft creates
planned, zero updates/skips/blocked rows**, nine private Companies planned on an empty
isolated DB. Warnings cover the unresolved editorial work. Actual Company, Vacancy, source,
Import, ImportLog, Order, Payment and PlacementCredit counts remained zero.

### Pint

Scoped `php8.3 vendor/bin/pint --test` passes for all changed/new PHP files. No unrelated
repository-wide formatting was applied.

### Syntax

`php8.3 -l` passes for all 11 changed/new PHP files.

### Diff and documentation

Tracked and new files pass whitespace/diff checks. Relative documentation links and exact
11-ID manifest/report/redirect parity pass. Original checkout remains clean at `fa8a62b`;
work stays in the isolated feature checkout. No dependencies or schema changes; no commit,
merge, push or deploy. Existing compiled assets support the server-rendered Filament tests;
no new browser or remote acceptance execution is claimed.

**Stop at REVIEW.** The new draft workflow has no publication-evidence blocker for creating
these 11 drafts. Execution authorization remains separate; Company/content/URL/duration,
public visibility and redirect approval remain pre-publication/launch work. The parent
SMV-073 host and cutover gates remain unchanged.
