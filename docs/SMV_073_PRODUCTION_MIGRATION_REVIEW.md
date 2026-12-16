# SMV-073 — Production migration dry run and cutover readiness

**REVIEW — 15 December 2026. Production recommendation: NO-GO pending the gates below.**
This is a reviewed-code audit and a prepared rehearsal/handoff, not a completed
host backup/restore or authorization to deploy. No application behavior, migration,
redirect rule, environment file, remote data, DNS or WordPress installation was changed.

## 1. Release, evidence and scope

| Item | Evidence / boundary |
| --- | --- |
| Candidate R | `bd2c153226c005a27d72306fc902e0120e620474`; local main equals origin/main after `git fetch origin main` on 15 December |
| Working branch | `docs/smv-073-cutover-readiness`, created from R; initial tree clean |
| Previous SMV-091 candidate | `1ffc30a80650a212313011350b07fc26fd70562e` (9 December); historical evidence remains dated |
| Last documented staging baseline S | `69c2a8619056e40759680b8c3adb01e1b811081a`, operator-reported in SMV-091; **not the verified current deployment** |
| Staging server | `ssh -p 65002 u719102608@185.224.138.184`; `https://vacatures.marketing` |
| Production server | `ssh -p 65002 u478168778@46.202.156.96`, supplied by owner in this review; **different server/account from staging** |
| Production origin | `https://www.salesenmarketingvacatures.nl`; existing WordPress must stay intact |
| Remote verification attempted | Noninteractive read-only SSH with existing credentials and strict host-key checking: both servers reject authentication (`Permission denied (publickey,password)`). No remote command ran |
| Owner confirmation, 15 December | VNOM and Orange Career work on staging; repeat imports without duplication per ticket context; salary correction is good; verification and Stripe were tested on `vacatures.marketing`. Owner does not know of a newer written execution report and requests reassessment |

The owner's staging success confirmation is accepted as **reported functional evidence**.
It does not establish a deployed SHA, live Stripe reconciliation, restored backup,
recipient isolation, all negative paths or production-host behavior. SMV-091's original
open tables and SMV-126's OC04/OC05 are historical, not proof the reported correction
failed. Attach the current source IDs, mapping revision and corrected public/JobPosting
samples to close the missing traceability; do not blindly rerun a corrective import.

Read: [AGENTS.md](../AGENTS.md), [backlog](BACKLOG.md), [SMV-091](SMV_091_STAGING_ACCEPTANCE.md),
[deployment/workflow](DEVELOPMENT_WORKFLOW.md), [payments](PAYMENTS.md), [imports](IMPORTS.md),
[import operations](IMPORT_OPERATIONS.md), [SEO](SEO.md), [SEO migration](SEO_MIGRATION.md),
[browser smoke](BROWSER_SMOKE.md), [content status](CONTENT_STATUS.md),
[legacy scope](LEGACY_WORDPRESS.md), [acceptance dataset](ACCEPTANCE_DATASET.md),
and the SMV-124/125/126 review documents. Reviewed configuration, seeders, lifecycle
scopes, fetcher, outbox, scheduler and migration code. SMV-044/045 CSV/rules/tests
remain authoritative and unchanged. Older prose saying imports have no queue or Blog
is unfinished conflicts with current code; use the current code and operations notes.

### Current local validation (R, Linux, isolated testing configuration)

| Check | Result | Evidence / limit |
| --- | --- | --- |
| Full PHP 8.3.6 suite | PASS | **907 passed, 5,867 assertions, 93.22 s**; in-memory SQLite, array mail, Fake payments, synchronous test queue; 1 GB test-process limit |
| Historical SMV-091 D01/D02 | PASS locally | Import history and manual-copy tests now pass; no production fixture or entitlement guard was weakened |
| Vite build | PASS | `npm run build`, Vite 8.0.8; local Node 24.18.0 / npm 11.16.0, not claimed as host runtime |
| Composer manifest/platform | PASS with existing constraint warnings | PHP 8.3 `composer validate --no-check-publish`; `check-platform-reqs --lock --no-dev` succeeds locally |
| Routes and schedules | PASS locally | `route:list --except-vendor --json`; `schedule:list` shows imports, commercial mail and both analytics retention schedules; no jobs executed |
| Historical D03 staging selection | PASS locally | `SMV_STAGING_BASE_URL=https://vacatures.marketing npm run test:browser:staging -- --list` selects exactly 1 read-only test / 1 file; no browser/network execution. SMV-124 fixed the selector |
| Synthetic MariaDB rehearsal | PASS locally | MariaDB 10.11.14, Unix socket only in `/tmp`; historical S migrations, synthetic records, dump/restore, two forward migrations, generated SQL checks and baseline DB recovery; see section 4.5 |
| Documentation / artifacts | PASS locally | Seven Bash blocks pass `bash -n`; relative links resolve; Pint dirty check and `git diff --check` pass; 116 application routes, seven manifest entries/referenced files, none missing |
| Actual MySQL baseline, restore, constraints and host runtime | BLOCKED | No authenticated host access or deployment export; fresh SQLite tests cannot pass this gate |
| Staging browser / real mobile / production smoke | NOT TESTED in this review | Prior local browser evidence is in BROWSER_SMOKE.md; no new remote browser session |

Local logs: `/tmp/smv-073-pest.log`, `/tmp/smv-073-build.log`,
`/tmp/smv-073-routes.json`. Temporary logs are not durable release artifacts; retain
sanitized results in the operator's private evidence store for SMV-074.

## 2. Migration strategy — recommendation awaiting owner approval

**Recommend B: a separate Laravel installation and database on the production server,
populated with explicitly reviewed application data.** Preserve staging for acceptance
and WordPress for fallback. Two independent servers already exist; renaming staging
would also move the production hosting location and its operational dependencies.
This recommendation does not approve data transfer or choose a new hosting layout.

| Concern | A — promote existing staging installation | B — separate production with reviewed data |
| --- | --- | --- |
| Test users / personal data | Requires complete classification of users, role pivots, Companies, Applications, CVs, saves and analytics; deletion can break legitimate ownership/history | Start without synthetic/test accounts or candidate data; transfer only approved legitimate account/Company graphs with a lawful retention decision |
| Imported Vacancies / Companies | Preserves IDs, slugs, source identity and manual edits, but may expose fixture and inflated historical data | Keep approved genuine records with stable slugs/identity or reimport only after mapping/slug parity is rehearsed; do not regenerate URLs casually |
| Stripe test Orders / Payments | Test-paid credits can rank/publish as if commercially valid; live keys do not relabel old records | Exclude whole test Order/Payment/event/operation/credit graphs from the production package; retain audit evidence privately on staging |
| Manual Orders / credits | Cannot distinguish experiments from real agreements by appearance, prefix or paid flag | Sales approves exact agreement IDs, external invoice/payment references, quantities and remaining rights; retain full legitimate snapshots/events without extending validity |
| Uploads / media | Existing symlinks may point outside the archive; CVs and feed files are private | Transfer only files referenced by approved media rows/content, with hashes and disk/path mapping; omit unapproved CVs/uploads |
| Authentication / sessions | Shared key, cookie scope, remember tokens, password-reset links and sessions need deliberate invalidation | Fresh production key and cookie namespace; no sessions/reset tokens/cache/remember tokens transferred. Approved user password hashes/verification state only by explicit account decision |
| Jobs / outbox | Pending jobs and old recipient snapshots can send to real customers when SMTP/cron starts | Do not transfer jobs, failed jobs, batches or test outbox rows. Genuine unsent intents require a separate reviewed delivery list; no replay by default |
| Sources / credentials | Encrypted credentials require staging APP_KEY; endpoints/approvers may be stale | Recreate approved credentials privately under the production key; review source/mapping/alias/employer graph and approver IDs; all automatic schedules initially off |
| Legacy WordPress | Promotion to staging host needs a separately tested traffic switch and preserves no WP content by itself | WordPress stays on original host/path/DB until the approved traffic switch; same preservation requirement for content/redirect decisions |
| Effort / risk | Less copying, substantially harder proof that no test entitlement or notification remains; loses a stable staging target | More explicit transfer/reconciliation work, smaller approved data boundary and independent rollback; safest practical choice |

**Do not solve B by restoring all staging data and deleting “obvious” test rows.**
Build an approved dependency-closed data package on an isolated copy, then restore it
to a fresh target. No selective export/import utility currently establishes that package;
its ID allowlist, extraction method and reconciliation must be reviewed before execution.
Preserve IDs where practical. If remapping is necessary, record every FK and polymorphic
owner (`media`, taxonomy/tag pivots, activity/audit subjects), JSON snapshot reference,
source approver and user relation. Never classify fixtures by email suffix or Order
prefix alone: fixture Payment metadata and the complete provenance graph matter.

A legitimate manual Order is not a Stripe Payment; invoice, credit release and external
payment recording remain separate. Do not reconcile test-paid Orders to manufacture
production credits. Do not run `placements:reconcile-paid-orders` across a copied database.

### Decisions requiring approval (none executed)

| Decision | Proposed default | Approver / required evidence |
| --- | --- | --- |
| A or B and routing mechanism | B; separate root/DB, switch hosting destination only after rehearsal | Owner + hosting operator; exact path/routing sheet |
| Account and personal-data retention | No demo accounts, sessions, resets, Applications/CVs or raw acceptance analytics | Owner/privacy responsible person; approved legitimate IDs, retention/access/deletion date |
| Genuine feed data | Approved VNOM/Orange Career Company, Vacancy, mapping and history graph; preserve slugs and source references | Import owner (Jos temporarily) + SEO owner; source IDs and salary acceptance samples |
| Genuine commercial data | Test/fake Stripe graphs excluded; real manual agreements retained intact only after reconciliation | Sales/finance; invoice/payment evidence, credit states and immutable totals |
| Content / media | Approved Packages, categories/tags, native posts, Company media and explicitly referenced licensed assets | Content owner; ID/file manifest and current catalogue validity (prices approved through 2026-12-31) |
| WordPress content | Preserve existing selective migration and SMV-044/045 decisions; no blanket WP import | SEO/content owner; only unresolved editorial destinations need separate decisions |
| Backups and staging retention | Retain private encrypted/access-controlled originals and rollback copy for an owner-approved period | Owner; storage location, restore owner, retention deadline; no deletion in SMV-073 |
| Genuine pending notifications | Quarantine; reconcile recipients/business state and SMTP ambiguity before any delivery | Operations + commercial owner; per-intent ID and disposition |

## 3. Host inventory — exact known values and missing verification

| Surface | Known / documented path | Verification |
| --- | --- | --- |
| Staging Laravel root | `/home/u719102608/domains/vacatures.marketing/public_html` | SMV-091 operator-supplied; SSH still blocked |
| Staging backup sibling | `/home/u719102608/domains/vacatures.marketing/backup` | Operator-supplied; privacy/quota/symlinks not verified |
| Staging web arrangement | Root `.htaccess` forwards to `public` | Reported only; private-file denials must be tested |
| Production WordPress root / DB / upload targets | **UNKNOWN** | Do not infer from username/domain or staging layout |
| Production Laravel root / public root / backup root | **UNASSIGNED** | Must be separate from WordPress, staging and every existing document root; confirm hPanel supports approved routing |
| Absolute PHP / Composer / MySQL client paths on either server | **UNKNOWN** | CLI and web PHP, extensions, memory/timeouts, quota and DB version/charset require operator inventory |
| Rehearsal root / empty DB / restricted DB user | **UNASSIGNED** | Must have no access to the WordPress or active staging DB; no public alias/cron |

It is **not possible to label a complete production command set “exact verified paths”**
from this evidence. The following commands are concrete templates with required variables,
not an executable cutover approval. Stop if a value is missing. Do not substitute guessed
production paths. SMV-074 must attach a completed path sheet and tested routing reversal.

Read-only staging inventory (operator session):

```bash
ssh -p 65002 u719102608@185.224.138.184
cd /home/u719102608/domains/vacatures.marketing/public_html
pwd -P
git status --short --branch
git rev-parse HEAD
command -v php composer mysql mysqldump
php -v
php --ini
php -m
composer --version
ls -ld public storage storage/app/private storage/app/public bootstrap/cache
readlink -f public/storage
readlink -f public/resources
readlink -f storage
stat -c '%a %U:%G %n' .env storage bootstrap/cache
df -h . /home/u719102608/domains/vacatures.marketing/backup
```

On production, first run `ssh -p 65002 u478168778@46.202.156.96`, `pwd -P`,
`command -v php composer mysql mysqldump`, `php -v` and `php --ini`. Have the operator
identify WordPress/document roots from hPanel and confirm with `realpath`/`stat`; inspect
rewrite rules privately. Do not search/read `wp-config.php`, `.env` or credential contents
into shared output. Record DB identities privately, PHP web version and hPanel jobs,
domain aliases, TLS, redirects, DNS and current WP import/mail/payment integrations.

## 4. Prepared backup and isolated rehearsal runbook

**All blocks below are future operator steps, not commands executed in this review.**
Backups of active systems require a separately agreed consistent-snapshot procedure;
this review does not pause requests, WordPress cron or writes. Never copy a live DB
without checking engine/DDL/write consistency. WordPress MyISAM tables, if present,
need a provider-supported consistent snapshot/locking window, not a false claim that
`--single-transaction` protects them.

### 4.1 Snapshot each installation independently

For Laravel: capture current SHA, migration ledger and aggregate counts; pause this site's
scheduler/workers under operator authorization, wait for in-flight work, inspect queue
reservations/source locks and only then use `artisan down --retry=60`. This does not
stop existing workers or webhook retries. Record freeze timestamps. WordPress backup
must separately include DB, plugins/themes, uploads, private configuration, rewrite rules,
scheduled tasks and any external upload targets; preserve its existing live behavior.

Run the following separately on the appropriate server for each verified installation.
Credential option files must be mode 600 and DB-specific; passwords stay off the CLI.
`SMV_BACKUP_PARENT` is an existing private directory, inaccessible through every web alias.

```bash
set -euo pipefail
umask 077
: "${SMV_SOURCE_ROOT:?Verified existing installation root}"
: "${SMV_BACKUP_PARENT:?Verified existing private backup parent}"
: "${SMV_SOURCE_DATABASE:?Verified source database name}"
: "${SMV_SOURCE_MYSQL_OPTIONS:?Private source-only client option file}"
: "${SMV_MYSQL:?Verified absolute mysql client}"
: "${SMV_DUMP:?Verified absolute compatible mysqldump client}"
SMV_SOURCE_ROOT=$(realpath -e "$SMV_SOURCE_ROOT")
SMV_BACKUP_PARENT=$(realpath -e "$SMV_BACKUP_PARENT")
case "$SMV_BACKUP_PARENT/" in "$SMV_SOURCE_ROOT/"*) exit 1 ;; esac
test "$(stat -c %a "$SMV_SOURCE_MYSQL_OPTIONS")" = 600
test -w "$SMV_BACKUP_PARENT"
SMV_BACKUP="$SMV_BACKUP_PARENT/smv-073-$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -m 700 "$SMV_BACKUP"
"$SMV_MYSQL" --defaults-extra-file="$SMV_SOURCE_MYSQL_OPTIONS" "$SMV_SOURCE_DATABASE" \
  --batch --execute='SELECT VERSION(), DATABASE(); SELECT ENGINE, COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() GROUP BY ENGINE;' \
  > "$SMV_BACKUP/db-engine.txt"
# Stop here unless consistency/engines and no concurrent DDL have been confirmed.
"$SMV_DUMP" --defaults-extra-file="$SMV_SOURCE_MYSQL_OPTIONS" \
  --single-transaction --routines --triggers --events --hex-blob --no-tablespaces \
  --result-file="$SMV_BACKUP/database.sql" "$SMV_SOURCE_DATABASE"
test -s "$SMV_BACKUP/database.sql"
tar -czpf "$SMV_BACKUP/installation.tgz" -C "$SMV_SOURCE_ROOT" .
tar -tzf "$SMV_BACKUP/installation.tgz" > "$SMV_BACKUP/file-list.txt"
sha256sum "$SMV_BACKUP/database.sql" "$SMV_BACKUP/installation.tgz" > "$SMV_BACKUP/SHA256SUMS"
sha256sum -c "$SMV_BACKUP/SHA256SUMS"
```

Stop on export warnings, privilege/client incompatibility or quota failure; use a verified
provider export instead of dropping options until errors disappear. Archive contains secrets
and PII; no web directory or Git attachment. `tar` preserves symlinks, not their external
contents. Inventory each link/disk; separately archive every resolved external upload/media
target and hash it, recording original destinations. Include external object storage versions
if configured. Copy encrypted backups off-host and verify hashes after transfer. Record
current Git SHA/bundle when applicable, locked vendor/build assets and provider snapshot ID.

### 4.2 Restore to an empty isolated database and private directory

Create the empty rehearsal DB/user in hPanel with grants **only** to that DB. SQL dumps
can contain `USE`, `CREATE DATABASE`, DEFINER, events or routines: privately review the
dump, do not execute its events, and keep the DB event scheduler off in the isolated
environment. Reject anything that targets the source database. Check MySQL version,
SQL mode, charset/collation and timezone parity. Do not restore into WordPress or staging.

```bash
: "${SMV_REHEARSAL_ROOT:?New private path approved in the path sheet}"
: "${SMV_REHEARSAL_DATABASE:?New empty isolated database}"
: "${SMV_RESTORE_MYSQL_OPTIONS:?Client option file restricted to rehearsal DB}"
test "$SMV_REHEARSAL_DATABASE" != "$SMV_SOURCE_DATABASE"
test ! -e "$SMV_REHEARSAL_ROOT"
SMV_TABLES=$("$SMV_MYSQL" --defaults-extra-file="$SMV_RESTORE_MYSQL_OPTIONS" \
  "$SMV_REHEARSAL_DATABASE" --batch --skip-column-names \
  --execute='SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE();')
test "$SMV_TABLES" = 0
sha256sum -c "$SMV_BACKUP/SHA256SUMS"
mkdir -m 700 "$SMV_REHEARSAL_ROOT"
tar -xzpf "$SMV_BACKUP/installation.tgz" -C "$SMV_REHEARSAL_ROOT"
"$SMV_MYSQL" --defaults-extra-file="$SMV_RESTORE_MYSQL_OPTIONS" \
  "$SMV_REHEARSAL_DATABASE" < "$SMV_BACKUP/database.sql"
```

**Do not boot the restored application yet.** Its archived `.env`, config cache, storage
links and session files can still point at active systems. Keep no HTTP route or cron to
this directory. Use SQL-only comparison first. The operator must replace the clone's
environment privately, remove inherited compiled configuration from the isolated copy
through a reviewed procedure, and rewire **every** storage/media/cache/session/queue
connection and link before Composer scripts or Artisan run. No link may resolve to
live storage. Set mail to `array` or a local sink, disable outbound SMTP/Stripe/feed
network access, give the clone no live secrets and keep automatic imports disabled.
Disable development telemetry (including `TELESCOPE_ENABLED=false`) in the clone;
instrumentation writes are not business-record changes and must not contaminate comparisons.
No `schedule:run`, dispatch or worker starts on an unsanitized restored DB. This review
does not modify any `.env`; clone provisioning is a later operator action.

Raw restore validation uses the original key only in a sealed clone if decryptability
must be tested. For scenario B, use a fresh production key and re-enter credentials;
copying encrypted `import_sources.credentials` under a different key will fail.
Never run `key:generate` on staging or an existing installation. No WP password hash
conversion or automatic WP account migration is assumed.

### 4.3 Actual baseline forward migrations

After clone isolation, use **R's code and lockfile** in a separate candidate directory
bound to the restored rehearsal DB. Keep an untouched baseline restore for comparison
and rollback rehearsal. The actual `migrations` table, not a guessed Git SHA, defines
the starting schema. Review a schema diff against that ledger, including data backfills.

Between reported S and R, only these migrations are added:

1. `2026_12_03_120000_add_editorial_content_to_categories_table.php`.
2. `2026_12_04_120000_add_manual_placement_orders.php` (Order manual fields/indexes,
   nullable staff FKs and `manual_payments` with unique Order/external reference).

There are no migration/lockfile/scheduler changes between SMV-091's candidate and R.
This is **not** a claim that two migrations are pending on today's staging. Stop on
missing/unknown applied migrations or schema drift. MySQL DDL is not a transactional
rollback guarantee; `--pretend` does not prove a migration succeeds and is only run
against the clone after review. Historical migration files stay unchanged.

```bash
: "${SMV_CANDIDATE_ROOT:?Verified isolated R checkout}"
: "${SMV_PHP:?Verified absolute PHP 8.3+ binary}"
: "${SMV_COMPOSER:?Verified absolute Composer launcher}"
cd "$SMV_CANDIDATE_ROOT"
test "$(git rev-parse HEAD)" = bd2c153226c005a27d72306fc902e0120e620474
"$SMV_PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'
"$SMV_COMPOSER" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
"$SMV_COMPOSER" check-platform-reqs --no-dev
"$SMV_PHP" artisan migrate:status
"$SMV_PHP" artisan migrate --pretend --force --no-interaction
# Review the pending set and SQL before the next command; rehearsal DB only.
"$SMV_PHP" artisan migrate --force --no-interaction
"$SMV_PHP" artisan db:seed --class='Database\Seeders\ManualPlacementPermissionSeeder' --force --no-interaction
"$SMV_PHP" artisan permission:cache-reset
"$SMV_PHP" artisan migrate:status
```

Composer's launcher must use the verified PHP version (including its `@php` scripts).
If the discovered executable wraps a different PHP, use the verified PHAR through
`"$SMV_PHP" /verified/path/composer.phar` instead. Never `composer update`,
`composer setup`, `--ignore-platform-reqs`, generic `db:seed`, `migrate:fresh` or a
default/demo/admin seeder. The scoped manual-permission sync is additive; it does not
revoke accidental grants. A clean DB additionally needs reviewed base staff permissions,
Package/taxonomy/content data and an approved administrator provisioning procedure.
`DatabaseSeeder` invokes role/admin/demo seeders and is unsuitable for production.
No complete safe clean-production bootstrap is claimed to exist yet.

### 4.4 Integrity evidence before and after

Run [the read-only SQL inventory](sql/smv_073_integrity.sql) before and after on
the clone with the same frozen comparison timestamp (set `@smv_073_as_of` through the
client's `--init-command` in both runs). It assumes the documented S-era tables/columns;
for an older actual baseline, review and adapt the inventory before execution. All FK-orphan and duplicate
queries must return zero, with documented exceptions investigated rather than suppressed.
The SQL file generates read-only queries for **all** real FKs; execute that generated
output with the restricted clone client. Restoring a dump often disables FK checks;
successful restore alone does not prove orphan absence.

```bash
"$SMV_MYSQL" --defaults-extra-file="$SMV_RESTORE_MYSQL_OPTIONS" \
  "$SMV_REHEARSAL_DATABASE" --batch --raw --skip-column-names \
  --init-command="SET @smv_073_as_of = '2026-12-15 12:00:00'" \
  < docs/sql/smv_073_integrity.sql \
  > "$SMV_BACKUP/rehearsal-integrity-after.txt"
awk '/^SELECT / { print }' "$SMV_BACKUP/rehearsal-integrity-after.txt" \
  > "$SMV_BACKUP/generated-checks.sql"
# Privately inspect generated-checks.sql; it must contain only the generated SELECTs.
"$SMV_MYSQL" --defaults-extra-file="$SMV_RESTORE_MYSQL_OPTIONS" \
  "$SMV_REHEARSAL_DATABASE" --batch < "$SMV_BACKUP/generated-checks.sql" \
  > "$SMV_BACKUP/generated-checks-results.txt"
```

Replace the example comparison timestamp with the agreed snapshot time. Also save
sorted eligible Vacancy IDs/slugs and file hashes privately for exact comparison;
the aggregate SQL does not prove set equality or polymorphic owner integrity.

| Area | Required reconciliation |
| --- | --- |
| Record identity | Exact counts/ID sets for all retained tables, including soft-deleted rows; count deltas only from reviewed migration/selection changes; capture migration ledger and full schema/index/FK metadata |
| Unique / FK | All FK orphan counts zero; source/ref pair, slugs, payment/event/idempotency keys, credit `(order_item_id, grant_sequence)` and linked Vacancy, manual invoice/payment references and outbox logical keys retain unique indexes; inspect polymorphic relations separately |
| Public eligibility | Compare full sorted eligible Vacancy/Company IDs and slugs, not status alone: active Company, published Vacancy, not deleted/filled, publication not future, deadline/expiry not elapsed; compare detail/list/sitemap and hidden/future/expired samples |
| Import identity | Preserve `(import_source_id, source_reference)`, source Company/employer resolution, mapping/default profile, taxonomy aliases, ownership/manual-copy separation and missing-state history; repeat an isolated approved snapshot twice, no duplicate IDs or unintended offline/publication changes |
| Compensation | Current Orange Career mapping and representative visible + JSON-LD month/year values agree with approved source data; no historical divide-by-100 update; follow SMV-126 only if a discrepancy remains |
| Commercial | Immutable Order/OrderItem totals/currency/VAT, manual external references, grant quantities, Company ownership, allocation/activation/expiry and audit trail agree; no test-paid rights, invented payments, reset durations or double grants |
| Media | Every retained Media Library original/conversion and explicit content asset has matching disk/path/hash; no symlink points at staging/WP; public links work, private CV/feed files stay denied |
| Runtime state | Sessions/resets/cache excluded from B; jobs/failed jobs/outbox disposition recorded by ID and status without payloads; zero unreviewed mail/import backlog before cron |
| Rollback | Restore untouched baseline again into another empty DB/private path; boot compatible old code under isolation; compare the same counts, files and checks; record elapsed backup/restore/smoke times |

This rehearsal remains **BLOCKED** without a real export and verified host path sheet.
Synthetic SMV-109/local tests are useful supplementary checks, not a substitute for
the actual deployed baseline. No host backup/restore duration or RPO/RTO has been invented.

### 4.5 Executed synthetic check — limited supplementary evidence

On 15 December, a temporary **MariaDB 10.11.14** instance under
`/tmp/smv-073-mariadb` was started with networking and DB event scheduling disabled.
Copies of migration files from S established a synthetic schema baseline. SQL-only
fixtures added one synthetic user/Company/source/Order/Payment/credit/outbox intent,
two Vacancies (published imported and hidden manual), and one OrderItem. No application
worker, mail, payment API or feed was invoked. This is not a full acceptance dataset.

The audit SQL and its generated queries executed successfully before and after restore
and migration: **192 generated checks before, 202 after**. All generated FK/unique
violation counts were zero. A dump restored to a new empty DB matched baseline counts;
exactly the two December migrations ran, existing table counts were preserved except
the expected two migration-ledger rows, the old Order acquired the expected `stripe`
channel default, and `manual_payments` was empty. Restoring the original dump to a
third empty DB reproduced the baseline again. The successful combined synthetic
dump/restore/migrate/audit/recovery sequence took **1.75 seconds**, excluding initial
schema setup; it is **not a production RTO**.

An initial count comparison detected Telescope's CLI diagnostic writes. Repeating in
new empty databases with telemetry disabled preserved the counts; no business data or
query was changed to suppress a violation. Temporary script/logs and the synthetic dump
remain under `/tmp`; the temporary DB server was stopped after verification.
This check validates query syntax and a small S-shaped data graph, **not** actual MySQL
hosting parity, real deployment schema drift, private/public media restore, production
data volume, mail isolation on the host or traffic-routing rollback. Those gates remain open.

## 5. Production candidate assembly and cutover sequence for SMV-074

These are later, separately approved execution steps. They must be rehearsed on the
isolated host first. Before running any candidate assembly command, the path sheet must
prove candidate and shared storage/backup paths are outside **all** WordPress roots,
staging roots and active document roots, with no symlink overlap. Production DB grants
must exclude the WP DB. Never upload into the current WordPress `public_html`, run a
Hostinger auto-installer there, replace its `.htaccess` or use an `rsync --delete` copy.

1. Approve scenario/data manifest, named operator/rollback owner, maintenance window,
   verified old routing/TLS/DNS snapshot and reversal, and measured acceptable RTO/RPO.
   Freeze changes in each system that contributes launch data; agree how any final
   WordPress applications/content/agreements arriving after the snapshot are reconciled.
2. Snapshot both systems independently with section 4.1; validate a restore and hashes.
   Keep WordPress serving until the approved switch; no overwrite is needed. If the
   provider cannot route to a separate safe root, stop and agree hosting topology first.
3. Install R into the empty approved candidate root; production-private config, DB,
   APP_KEY and writable disks are provisioned by the operator. Run section 4.3 only
   against that isolated candidate DB. For B's empty DB, review **all** migrations and
   populate only the approved clean package using the separately reviewed transfer method.
   Run integrity and counts again. No staging sessions/jobs/test outbox are transferred.
4. Build locked assets from R locally/CI, hash and transfer to the private production
   backup location; verify hash before extraction into the candidate `public` directory.
   Never extract over WordPress. Commands below build a reviewable asset artifact:

```bash
test "$(git rev-parse HEAD)" = bd2c153226c005a27d72306fc902e0120e620474
npm ci --ignore-scripts
npm run build
tar -czf /tmp/smv-073-assets-bd2c153.tgz -C public build
sha256sum /tmp/smv-073-assets-bd2c153.tgz
```

5. On the candidate, after archive verification and environment/path checks, execute:

```bash
cd "$SMV_CANDIDATE_ROOT"
: "${SMV_ASSET_ARCHIVE:?Verified production-private artifact path}"
tar -xzf "$SMV_ASSET_ARCHIVE" -C public
test -s public/build/manifest.json
test ! -e public/hot
test -w storage
test -w bootstrap/cache
"$SMV_PHP" artisan storage:link
readlink -f public/storage
readlink -f public/resources
"$SMV_PHP" artisan config:cache
"$SMV_PHP" artisan route:cache
"$SMV_PHP" artisan view:cache
"$SMV_PHP" artisan schedule:list
"$SMV_PHP" artisan commercial-mail:status
```

   `public/storage` must resolve to candidate `storage/app/public`, and `public/resources`
   to candidate `resources/images`. Existing wrong links/files are a stop; do not delete
   them automatically. Composer scripts run package discovery and `filament:upgrade`;
   verify Filament CSS/JS and manifest asset responses as well as Vite. Public code/assets
   commonly use 0755 directories / 0644 files, but apply only host-confirmed owner/group
   modes. Private files/config/backups must be narrower and HTTP-denied. PHP must write
   `storage/app/{private,public}`, `storage/framework/{cache,sessions,views}`,
   `storage/logs`, `bootstrap/cache`; no recursive 0777/chown. An actual write/remove
   probe belongs only in the candidate runtime directories under the PHP execution user.
6. Preflight candidate behind host-level access restrictions and global noindex headers,
   including XML/error/redirect responses. Use the canonical production Host/SNI through
   an operator-approved preview/hosts override; do not change public DNS for a preview.
   Validate TLS for www/apex, generated HTTPS URLs, proxy behavior, cookies and asset/media
   links. No payment test event or mail may reach real users. Keep workers/cron off until
   their backlog and destination review is signed.
7. **Approval boundary: stop at REVIEW in SMV-073.** SMV-074 records the explicit cutover
   approval. Only then change the verified hosting/DNS routing to the new public entry,
   enforce canonical HTTPS/www preserving paths/query strings, remove production-only
   access/noindex restrictions, refresh reviewed config/caches and host OPcache as needed,
   and open the application (`artisan up` if maintenance was used). Retain staging's
   restrictions. Do not erase WordPress or repoint its database.
8. Run final production smoke, redirects, robots/sitemap/canonical checks before opening
   sales/worker processing broadly. Enable reviewed SMTP/live webhook and jobs in a
   controlled sequence; first verify the signed live callback and mail recipient boundary.
   Record the approved live transaction and financial reconciliation before general checkout.
   No test-card transaction on live Stripe.
9. Enable exactly one scheduler after queue/source approval. Observe real execution and
   mail state, not just cron registration. Monitor immediately, at +1 hour, +24 hours
   and +7 days: 5xx, auth, webhook failures, mail retry/outbox, queue lag, import health,
   counts, 404/redirects and indexing. Assign named primary/backup owners and evidence links.

### Exact scheduler contract, path binding still blocked

After substituting and verifying **absolute** PHP/candidate/private-log paths, hPanel
must run this once per minute (custom shell cron if redirection is required):

```text
* * * * * cd <VERIFIED_PRODUCTION_LARAVEL_ROOT> && <VERIFIED_PHP> artisan schedule:run >> <VERIFIED_PRIVATE_LOG_PATH> 2>&1
```

Do not install this placeholder. Record the final literal line and test output in the
path sheet. [Hostinger's cron guidance](https://www.hostinger.com/support/1583514-troubleshooting-cron-jobs-at-hostinger/)
requires correct paths and plan resources and explains custom shell handling of redirection.
The [Laravel hosting example](https://www.hostinger.com/support/6152127-how-to-deploy-laravel-8-at-hostinger/)
is generic Laravel 8 guidance, not proof of this site's PHP path or safe document root.

Current `routes/console.php` already schedules bounded workers: imports 600-second
max/timeout, two tries, 15-minute scheduler overlap; commercial-mail 50-second max,
30-second timeout, three tries. Database `retry_after=960` must exceed worker timeout;
source/unique-job locks are 15 minutes. Commercial delivery has its own outbox retry/
stale-processing policy. Verify PHP CLI timeout/resource allowance on Hostinger supports
the import job, and confirm the single scheduler also reaches mail work under feed load.
Both daily analytics pruning tasks run in UTC. Do not duplicate workers with a second
cron or run `schedule:run` merely as an inventory check. Never clear locks to force a run.

## 6. Environment and external-service differences

| Setting / service | Staging / isolated rehearsal | Production requirement |
| --- | --- | --- |
| Environment / URL | `APP_ENV=staging` (rehearsal `testing`), HTTPS staging/isolated URL; noindex/access protection | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://www.salesenmarketingvacatures.nl`, Dutch locale/fallback; correct runtime cache |
| Keys / DB | Separate staging key/DB; isolated clone has restricted grants | Fresh key for B; do not copy old ciphertext; separate DB/user and backup recovery key custody |
| Sessions | Separate cookie namespace; no shared session/cache backend | Unique `SESSION_COOKIE`, host-only `SESSION_DOMAIN=null`, `/`, Secure true, HttpOnly true, SameSite lax; verify actual Set-Cookie/CSRF/login across HTTPS and Stripe return |
| SMTP | `array` or controlled sink; real SMTP only for reviewed controlled recipients | Approved sender, host/port/scheme, credentials, SPF/DKIM/DMARC and mailbox delivery evidence; refresh config cache |
| General recipients | Test users, Company application addresses and contact destinations controlled | Review `CONTACT_MAIL_TO`, Company application recipients, customer addresses and staff creator accounts separately |
| Operations recipients | BCC off; manual safe recipient verified and authorized; not a global override | `SMV_MANUAL_ORDER_OPERATIONS_EMAIL`: one verified authorized admin/super-admin; release mail to verified original authorized staff creator. BCC only if explicitly approved with `SMV_OPERATIONS_BCC_ENABLED` and `SMV_OPERATIONS_EMAIL` |
| Outbox / queue | No worker on raw restored data; network isolation covers synchronous verification/reset/contact too | `QUEUE_CONNECTION=database`, `COMMERCIAL_MAIL_QUEUE=commercial-mail`; review all pending/processing/failed rows and failed jobs before starting workers |
| Stripe | Matching test keys, `STRIPE_LIVE_MODE=false`, staging-only signing secret; rehearsal no network | Matching live secret/publishable keys, `STRIPE_LIVE_MODE=true`, production endpoint's own secret; Fake gateway is rejected in production |
| Source configs | Active test sources are not a launch allowlist; automation initially off | Review ImportSource IDs, HTTPS endpoint, transport/XML paths, mapping version/default, aliases, employer resolution, publication/missing policy, credentials and approver; source schedules independently approved |
| Indexing | Keep noindex HTML **and host header coverage** including sitemap/XML/errors | Remove only production's temporary restrictions during approved switch; app environment alone does not remove a server X-Robots-Tag or authentication wall |
| Public storage / assets | Staging URLs and symlinks must not be copied as live references | Public disk URL derives from APP_URL; correct production media URLs, canonical Host, Vite and Filament assets; no developer hot file |
| Packages / operations | Test catalogue prices can outlive approval | Reconfirm persisted production price/VAT/validity and operational fulfilment, especially if launching after 2026-12-31; no snapshot rewrites |

### Stripe

Production destination is `POST https://www.salesenmarketingvacatures.nl/stripe/webhook`.
Use the existing snapshot-event handler contract and a reviewed compatible API version,
not a new thin-event implementation. Subscribe to `checkout.session.completed`,
`checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`,
`checkout.session.expired`, `refund.created`, `refund.updated`, `refund.failed`.
Keep the endpoint public over HTTPS, signed, outside CSRF/login; do not leave hosting
Basic Auth blocking it. Browser success is not payment evidence. Confirm amount,
currency, live-mode, Order/Payment IDs, event uniqueness and single credit grant; test
duplicate/out-of-order and refund/cancel behavior in isolated test mode first.
Stripe documents HTTPS event destinations and raw-body signature verification in its
[webhook guide](https://docs.stripe.com/webhooks). Follow [PAYMENTS.md](PAYMENTS.md)
for SMV's mode/key guard and reconciliation; test-mode success is not a live-mode pass.

### Mail and outbox recovery

Prevent old staging messages reaching real recipients by transport/network isolation
before application boot, no copied jobs and an approved pending-intent disposition.
`SMV_MANUAL_ORDER_SAFE_RECIPIENT` covers only manual creation/release mail and is ignored
in production. Array/log transports are not proof of delivery; log transport can contain
PII/tokens and must remain private. Synchronous auth/contact mail also needs isolation.

Read first with `commercial-mail:status`, `commercial-mail:status --failed` and
`queue:failed`. Only after fixing the cause and approving recipient snapshots:

```text
php artisan commercial-mail:dispatch-pending --limit=100
php artisan queue:retry <one-reviewed-failed-job-id>
php artisan queue:work --queue=commercial-mail --stop-when-empty --max-time=50 --timeout=30 --tries=3
```

Use the verified PHP/candidate path when executing; these commands send mail and are
**not** rehearsal inventory commands. No `queue:flush`, retry-all or outbox deletion.
Keep original logical keys/statuses. SMTP accepted-but-response-lost needs investigation
before resend: physical exactly-once delivery is not guaranteed. Manual recipient denial
is a durable failure requiring reviewed repair, not automatic recipient rewriting.
Controlled acceptance must include verification/reset, contact, Application/CV and all
commercial/manual messages; BCC must never leak applicant or authentication mail.

### Imports

`SourceFetcher` currently does not apply `auth_type`/`credentials` to HTTP requests;
the configuration surface is not implemented authentication. Public VNOM and the
owner-observed Orange Career feed may not require it; any authenticated source is a
**conditional P1 blocker**, not an invitation to add credentials to logs or URLs.
Joobs remains separately gated and must not be activated by this migration.
Validate current production source profiles through normalized preview and a supervised
isolated repeat run before scheduling. Imported source references, manual overrides,
publication approval, verified-snapshot safeguards and missing behavior remain intact.
Assign final monitoring/backup owner and alert destination; Jos is temporary owner only,
email alerts are not established by that assignment.

### SEO and Search Console

Preserve SMV-044/045's existing rules and tests; do not reopen their URL decisions.
Track any remaining editorial approvals in their own register. SMV-046's host crawl
still needs retained evidence. Verify staging HTML and XML protection, production
canonical host, robots and sitemap contain only eligible production URLs, and visible
salary agrees with JobPosting. No new generic `SEO_NOINDEX` switch exists: app robots
behavior depends on `APP_ENV`, while server protections are separate.

```text
python3 tests/Smoke/legacy_redirects.py https://vacatures.marketing
python3 tests/Smoke/legacy_redirects.py https://www.salesenmarketingvacatures.nl
```

First command is a future staging check, second **after cutover only**; neither was run
against the legacy production site in this review. Also check HTTP, apex and slash/query
entry points for chains, 404/410 behavior and high-value destinations. Crawl immediately
before/after the switch, retain existing Search Console verification, verify canonical
property access, submit `https://www.salesenmarketingvacatures.nl/sitemap.xml`, and monitor
coverage/crawl/404s. The canonical domain remains the same, so this is not a Search
Console domain-change request. Preserve analytics/verification records without exposing IDs
or credentials. Assign SEO owner and monitoring times before approval.

## 7. Rollback and recovery runbook

| Phase / trigger | Response | Data boundary |
| --- | --- | --- |
| Before routing switch; failed rehearsal/migration/assets | Keep WordPress serving. Stop candidate jobs/requests, retain failed state and logs; rebuild a new isolated candidate from the verified package | No WP or staging restore required; do not retry failed MySQL DDL blindly |
| Immediately after switch, no accepted Laravel writes/payment | Operator reverses the **recorded and rehearsed** domain/web-root routing to intact WP, preserves TLS and purges relevant host/CDN caches; disable candidate jobs/access | Verify both www/apex/HTTP and return page behavior; DNS caches can still route traffic to both servers |
| After registration, Application, Order, import, payment or sent mail | First close new Laravel writes/checkout and stop scheduler/workers; preserve DB/media and Stripe/outbox evidence; incident owner chooses forward repair versus routing fallback | No restore may erase accepted data; quarantine the failed Laravel instance privately for reconciliation |
| Compatible Laravel code-only rollback | Use the saved prior reviewed Laravel SHA and matching vendor/assets in a separate root, verify schema/data compatibility and rebind candidate runtime; rebuild caches, restart approved workers, smoke before opening | Never replace DB/uploads/key with older copies merely to roll code back |
| DB recovery genuinely required | Restore verified DB + matching files into **another empty DB/new private root**, inspect integrity and reconcile every post-snapshot change; only incident owner authorizes traffic binding | No `migrate:rollback`, fresh/reset, table truncation or in-place blind restore |

At production's first Laravel launch there is no previous production Laravel SHA;
WordPress is the initial traffic fallback, not an application-compatible Laravel database.
WordPress cannot consume Laravel registrations, Applications, Orders or credits.
Returning traffic to WP does not refund Stripe or cancel accepted Orders. Pause new sales,
retain webhook failure/retry visibility and reconcile live events against the preserved
Laravel DB. Never acknowledge/discard a provider event just to silence an incident.
Preserve sent-mail/outbox status and do not replay all intents after recovery.

For an approved recovery restore, repeat section 4.2 with a **new empty recovery DB and
new root**, its own restricted option file and the verified backup hashes. Use the saved
compatible code/vendor/assets and original key needed for that DB; run section 4.4 and
host smoke. Only then bind routing. The exact reversal control (hPanel root, DNS records,
proxy/CDN or other mechanism), old values and command/UI steps remain **BLOCKED** until
the hosting operator supplies and rehearses them; no fabricated `mv`/symlink/DNS command
is safe here. Keep the WP tree and database unchanged throughout.

P0 triggers: data exposure/loss, duplicate/wrong financial rights, unusable authentication,
HTTPS failure or broad outage. Unresolved core P1 triggers stop sales/cutover. Record
incident decision maker, timing, preserved post-freeze IDs and reconciliation owner.
RPO is the last verified snapshot **plus a reconciled change ledger**, not assumed zero;
RTO requires timed rehearsal including DNS/cache effects. Both values and the allowed
write-free verification window require owner approval in SMV-074.

## 8. Final acceptance matrix and blocker register

PASS means the specified boundary succeeded; FAIL means an observed check failed;
BLOCKED means a prerequisite is missing; NOT TESTED means no execution evidence.
All rows below apply to this 15 December audit of R unless explicitly owner-reported.
Each SMV-074 execution needs full deployed SHA, environment/host, UTC time, operator,
redacted evidence/record IDs, expected/actual result, severity and acceptor. Do not carry
local or old-release passes into a host row without qualification.

| Gate | Current result | Evidence / remaining acceptance | Release effect |
| --- | --- | --- | --- |
| G01 release reference | PASS locally / BLOCKED remotely | Fetched R verified; both live deployment SHAs and production runtime path sheet unknown | P1 |
| G02 authentication / verification | PASS (owner-reported staging paths) | Registration/verification reported successful; current SHA, reset/resend/throttling and production cookie/HTTPS test not retained | P1 for final host gate |
| G03 employer profile / ownership | NOT TESTED for final host release | Local suite passes; verify owner access, profile/media and cross-account denial on candidate | P1 |
| G04 Vacancy publication / entitlements | PASS (owner-reported core commercial placement) | Verify current candidate actor roles, manual/import/employer guards, dates, allocation/activation and public visibility | P0 for incorrect rights |
| G05 manual sales | PASS (owner-reported core flow) | Invoice/release/allocation/publication/payment independence and negative authorization; no duplicate grant; actual retained agreement ledger pending | P0 data / P1 operation |
| G06 mail notifications | NOT TESTED for complete host contract | Verification reported working; SMTP destination isolation, manual mail, application/CV/contact, retries and outbox recovery unproven | P0 privacy / P1 delivery |
| G07 Stripe test checkout | PASS (owner-reported staging success) | Signed event, exact amount, duplicate/delayed/cancel/refund evidence and credit history for candidate still need retained traceability | P0 finance |
| G08 Stripe live | NOT TESTED | Production keys/destination/API version/live transaction reconciliation unverified; separate SMV-074 controlled activation | P0 |
| G09 VNOM / Orange Career | PASS (owner-reported staging imports/reruns) | Current source IDs/profiles, production identity, schedule execution and snapshot/no-duplicate evidence required | P1 |
| G10 Orange Career correction | PASS (owner-reported staging salary correction) | Attach saved mapping and corrected visible + JSON-LD samples; no new historical mutation approved | P1 traceability |
| G11 SEO / redirects | BLOCKED for host acceptance | Preserve SMV-044/045 done work; deployed smoke, SMV-046 crawl, production noindex removal and canonical/SC checks outstanding | P1 |
| G12 public pages / content | PASS locally / BLOCKED final approval | Public tests pass; final content approval and media manifest absent | P1 if misleading/missing launch content |
| G13 browser / mobile | NOT TESTED for current host candidate | Local historic evidence separate; desktop/mobile, real device, Safari/Firefox/Chrome, keyboard/zoom and critical auth/checkout navigation | P1 critical usability |
| G14 private web boundary / roles | BLOCKED | WordPress/new roots unknown; deny .env/.git/source/private CV/feed/backup HTTP access, staff/tenant authorization and DEBUG checks | P0 gate; no exposure established |
| G15 backup / restore / rollback | BLOCKED | No actual exports, hashes, timed restore or tested route reversal; no named rollback operator | P0 |
| G16 MySQL / data integrity | BLOCKED | Actual migration ledger, retained-record manifest, FK/unique/media/commercial reconciliation absent | P0 |
| G17 scheduler / queues / operations | BLOCKED | Host capacity, literal cron line, controlled recipients, backlogs, owner/alerts and recovery drill unverified | P1 |
| G18 current local regression/build | PASS | 907 tests, Composer platform, Vite, safe staging selector and limited synthetic MariaDB backup/restore/forward/recovery; no current failing automated test found | Does not clear host gates |

Additional unresolved conditional P1s: authenticated feed support (if required), adequate
web/queue memory and timeout for CV and import flow (SMV-091 D06 was local 128 MB exhaustion),
and production catalogue price validity at launch. SMV-124/125 remain REVIEW for their
own product/browser acceptance; scope is not silently expanded here. Cosmetic P2 work
alone is not a reason to block a safe cutover.

## 9. SMV-074 handoff and review outcome

**Recommended strategy: B, subject to owner approval of the concrete retained-data
manifest and hosting/routing sheet. NO-GO for production cutover now.**
No known local suite failure remains; the blocker is missing production operational,
data and recovery evidence, not an assertion that the owner's staging successes failed.

Before a GO decision, SMV-074 must attach:

1. Named release operator, hosting operator, commercial acceptor, SEO owner and rollback
   owner/backup, plus actual current staging SHA and pinned candidate SHA.
2. Verified production/WP/candidate/public/private-storage/backup paths, isolated DB grants,
   absolute runtime tools, TLS/routing reversal and a literal tested cron line.
3. Approved scenario and retained/excluded ID/file/credential manifests, including any
   genuine manual agreements and post-snapshot WordPress intake handling.
4. Actual baseline restore, forward migration and integrity results, timings/RPO/RTO,
   backup checksums/off-host copy and a successful private rollback rehearsal.
5. Retained reported staging evidence plus completion of the missing mail/browser/SEO/
   live-activation checks; all P0/P1 gates closed or explicitly scoped out by named owner
   where launch capability truly does not need them (never waive unsafe data exposure).
6. Separate explicit approval for routing/DNS/production activation. SMV-073 stops at
   **REVIEW**; this document does not grant that approval.

Execution record template:

```text
Gate / run ID:
Expected / actual / PASS | FAIL | BLOCKED | NOT TESTED:
Full deployed SHA / host / environment:
UTC timestamp / operator / device:
Backup or approved manifest ID / private sanitized evidence location:
Before / after counts and elapsed time where relevant:
Defect severity / named owner / retest deadline:
Acceptor / approval reference:
```


## 10. SMV-073A — selected legacy Vacancy preparation

16 December 2026: owner selected local main `fa8a62b` to preserve this report, then
explicitly replaced the publication-gated migration with **draft-first import**. The
[current workflow](SMV_073A_SELECTED_LEGACY_MIGRATION_REVIEW.md) prepares exactly 11
selected drafts, private ownerless Companies/placeholders, warning-based editorial
follow-up, direct Filament editing and individual admin publication without fabricated
credits. No schema or customer account is needed. Reruns preserve manual edits and
identity; generic feed synchronization remains excluded. Earlier publication-evidence
requirements and the earlier 11-BLOCKED report are superseded for draft creation.

The supplied 24-row CSV now dry-runs as 11 draft creates, zero blockers, with warnings;
no domain, audit or commercial records were created. Only sanitized fixtures exercise
actual persistence and publication. Historical local MariaDB evidence belongs to the
previous safety review; current draft tests and final checks are in the linked handoff.
No staging/production import, WordPress change or deployment was performed. SMV-073A
stops at REVIEW. Actual execution, publication/content approval, URLs, redirects and all
parent actual-host/backup/routing/cutover gates remain separate. Parent NO-GO is unchanged.


Draft-first verification: 947 tests / 6,050 assertions, zero failures/errors/skips;
40 migration-specific cases / 183 assertions cover incomplete drafts, editable Filament
content/media/featured fields, rerun preservation and separate admin publication. Syntax,
Pint and diff checks pass; local missing `.env` warnings remain documented. The previous
MariaDB review is historical, not claimed as execution evidence for this new workflow.
Real import and staging/production/WordPress state remain untouched. Stop at REVIEW.
