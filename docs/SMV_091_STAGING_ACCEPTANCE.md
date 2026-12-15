# SMV-091 — Staging release rehearsal and real-feed acceptance

**State: PREPARED FOR STAGING — 9 December 2026.** This is preparation and a local
release audit, not a deployment or completed staging acceptance. Production migration
target: week of 14 December 2026. Final public/Filament presentation polish is not a
prerequisite for the rehearsal.

## Release and evidence conventions

| Reference | Value |
| --- | --- |
| Release R | `1ffc30a80650a212313011350b07fc26fd70562e` |
| GitHub release commit | [R on GitHub](https://github.com/codette-net/smv_laravel/commit/1ffc30a80650a212313011350b07fc26fd70562e) |
| Reported deployed baseline S | `69c2a8619056e40759680b8c3adb01e1b811081a` — supplied by operator, not independently read from host |
| Staging | `https://vacatures.marketing` |
| Future production | `https://www.salesenmarketingvacatures.nl` |
| SSH supplied by operator | `ssh -p 65002 u719102608@185.224.138.184` |
| Domain directory | `/home/u719102608/domains/vacatures.marketing` |
| Laravel / Composer / Artisan root | `/home/u719102608/domains/vacatures.marketing/public_html` |
| Backup directory | `/home/u719102608/domains/vacatures.marketing/backup` |
| Web entry arrangement | Operator reports root `.htaccess` forwards to `/public`; rules and access protections have not been inspected |
| Temporary import monitoring owner | Jos, per `IMPORT_OPERATIONS.md`; final owner/alert destination still to be confirmed |
| Release/deployment operator; commercial acceptor | Unassigned; owner must name these before execution |

All result tables below inherit **release R**, date **2026-12-09**, and environment
**local audit** or **staging** from their section. This inheritance applies to every row.
When executing a row, record the actual deployed full SHA, timestamp/timezone, operator,
environment, evidence location, defect severity and named follow-up. If the SHA changes,
start a new result set rather than carrying passes forward silently.

Status vocabulary: **PASS**, **FAIL**, **BLOCKED**, **NOT TESTED**. PASS means the stated
check ran at its stated boundary. A local PASS never passes a staging runtime check.
`—` means no defect established, not an accepted waiver.

- **P0:** security, data loss, incorrect payment/credit behavior, production outage.
- **P1:** broken core workflow, invalid import, failed critical communication, major SEO migration problem.
- **P2:** cosmetic polish, minor spacing or noncritical presentation.

No deployment, server migration/seeding, SMTP delivery, Stripe request, staging browser
test, remote feed invocation, production/DNS/WordPress change, commit, push or merge was
performed. Read-only SSH was attempted with existing authentication and rejected:
`Permission denied (publickey,password)`. Do not put credentials in this report.

## 1. Repository audit — actual local results

Read `AGENTS.md`, `BACKLOG.md`, `IMPORT_MVP_PLAN.md`, `PAYMENTS.md`,
`BROWSER_SMOKE.md`, `SEO.md`, `CONTENT_STATUS.md`, `DEVELOPMENT_WORKFLOW.md`,
`IMPORT_OPERATIONS.md`, `IMPORTS.md`, `SEO_MIGRATION.md`, partner inventory and VNOM notes.
Reviewed implementation, migrations, configuration, seeders and browser runner.

| ID / check | Expected | Actual / evidence | Result | Severity / follow-up |
| --- | --- | --- | --- | --- |
| G01 release | Fetch origin and establish full main SHA | `git fetch origin`; advertised `refs/heads/main` from `git ls-remote --heads origin` equals R; local starting main equals R | PASS | — |
| G02 accepted fixes | F/H and authorization/handoff changes are ancestors of R | F `fbe2f96`, merged `f089250`; H `92662e5`, merged `3777178`; authorization/handoff `4cae819`, merged `ce194c8`; manual-placement foundation `b972ab8` also present | PASS | Staging behavior still NOT TESTED; backlog's IN REVIEW is not formal acceptance |
| G03 unmerged remote work | Identify advertised branches outside R | All advertised origin branch tips are ancestors of R, including retired `develop`; no unique `origin/develop` commit now | PASS | Preserve old branches; historical instruction about one unique develop commit is stale |
| G04 local remaining work | Identify local-only unmerged work | `git/pulling-smv-develop-branch` has one unique commit `9f49f72`; merge-base diff touches `resources/views/vacatures/show.blade.php` (109 additions / 338 deletions) | PASS | Jos to review separately; excluded from release |
| G05 open PRs | Identify pending PRs | `gh pr list --repo codette-net/smv_laravel --state open --json number,title,headRefName,baseRefName,url` returned `[]` | PASS | Snapshot only; recheck before release |
| G06 workspace safety | Preserve work; prepare off main | Starting tree clean; report branch `docs/smv-091-staging-rehearsal` from fetched main; no application edits | PASS | No commit/push requested |
| G07 full automated suite | Important domains pass under target PHP | PHP 8.3.6: **759 passed, 2 failed, 5057 assertions**, 75.84 s; PHP 8.5.0 reproduced same failures (80.87 s) | FAIL | D01/D02 below; full suite is not green |
| G08 production asset build | Build locked Vite assets and validate references | `npm run build`: Vite 8.0.8 success; manifest has 6 entries and all 6 referenced files exist | PASS | Local Node 24.18.0; host/browser asset delivery still NOT TESTED |
| G09 Composer | Valid manifest/lock and compatible installed non-dev platform | `composer validate --no-check-publish` exit 0 with existing version-constraint warnings; `composer check-platform-reqs --no-dev` passed on local PHP 8.5 | PASS | Host PHP/platform requirements still BLOCKED |
| G10 routes/schedules | Existing commands/routes inspectable without running jobs | 116 application routes; `route:list --except-vendor --json` and `schedule:list` succeeded in isolated testing config | PASS | No `schedule:run` invoked |
| G11 browser command selection | Staging command selects only read-only spec | `--list` default selects **13 tests / 3 files**, including save/publication scenarios; explicit file selects **1 test / 1 file** | FAIL | D03; listing only, no browser launched |
| G12 formatting/diff | Reviewable docs-only diff | PHP 8.3 Pint dirty check and `git diff --check` pass; 16 prepared Bash blocks pass `bash -n`; relative documentation links resolve | PASS | Shell blocks were parsed, not executed; no changed PHP |

Local full-suite evidence: `/tmp/smv-091-pest-php83.log` and
`/tmp/smv-091-pest.log`; route inventory `/tmp/smv-091-routes.json`. These are temporary
local files, not permanent staging evidence. Relevant failure text is retained below.
An initial run at the default **128 MB** CLI limit exhausted memory during private-CV
MIME detection in `ApplicationFlowTest`; the complete runs used a **1 GB test-process
limit**, without changing app configuration. This does not establish a required web-worker
memory size. Validate the real CV flow at hosting memory limits before acceptance.

### Release delta from reported staging baseline

S is an ancestor of R. The intervening release adds related-vacancy/Blog linking,
taxonomy ownership/archives/labels, SEO regression coverage, SMV-122 and SMV-123/F/G/H.
`composer.lock`, `package-lock.json`, `routes/console.php` and `bootstrap/` do not change
between S and R. Existing queue/scheduler requirements therefore still apply.

Two migration files were added between S and R:

1. `2026_12_03_120000_add_editorial_content_to_categories_table.php` — category editorial content.
2. `2026_12_04_120000_add_manual_placement_orders.php` — Order manual channel, invoice/release/actor fields, indexes and `manual_payments` with unique Order/external reference.

These are **expected pending candidates**, not observed pending migrations. Only host
`migrate:status` establishes the outstanding set. Review any earlier pending migrations
as well. SMV-123F/H add no additional schema migration. No historical migration is edited.

New environment keys since S: `SMV_MANUAL_ORDER_OPERATIONS_EMAIL` and
`SMV_MANUAL_ORDER_SAFE_RECIPIENT`. `.env.example` also changes the example
`SMV_OPERATIONS_EMAIL`; this is not permission to use a real operations mailbox on staging.
Do not copy the example over the deployed environment.

Only `ManualPlacementPermissionSeeder` is appropriate for this incremental permission
sync. It adds six `manual_placements.*` permissions: create/allocate for editor/admin/
super-admin; issue_invoice/release_credits/record_payment/cancel for admin/super-admin.
It is additive: it does not remove previously over-granted permissions. Audit actual
assignments and direct user permissions. **Do not run RoleSeeder, AdminUserSeeder or
DatabaseSeeder:** they provision/elevate accounts or change passwords; DatabaseSeeder
also invokes demo/content/catalogue seeders. AcceptanceDemoSeeder is not a shared-staging reset.

Older `IMPORT_MVP_PLAN.md` commerce/browser descriptions, October content status and
AGENTS domain progress paragraphs are historical. Current code implements those flows;
this report does not silently change their product approvals or declare staging acceptance.
Its old November launch date is superseded by the user's December target.

## 2. Hostinger inventory and deployment gates

Paths above are operator-supplied, not guessed Hostinger layouts. No server login
succeeded. Absolute CLI binaries, actual `.htaccess`, web PHP version, current status,
backups and permissions remain unverified. Run this read-only inventory in the supplied
SSH session. Commands deliberately avoid displaying `.env`, config dumps or credentials.

```bash
ssh -p 65002 u719102608@185.224.138.184
cd /home/u719102608/domains/vacatures.marketing/public_html
pwd -P
git status --short --branch
git rev-parse HEAD
git remote get-url origin
command -v php composer mysqldump mysql
php -v
composer --version
php --ini
php -m
ls -ld . public storage storage/app/private storage/app/public bootstrap/cache
ls -ld /home/u719102608/domains/vacatures.marketing/backup
readlink -f public/index.php
readlink -f storage
readlink -f public/storage
readlink -f public/resources
stat -c '%a %U:%G %n' .env storage bootstrap/cache
git status --short -- .htaccess public/.htaccess public/index.php
```

Inspect root/public `.htaccess` privately and compare public/index.php with the repo.
The operator confirms the website root forwards to `/public`; do not move directories
or replace those rules during this rehearsal. Forwarding alone does not prove that
existing files outside `public` are protected. A publicly downloadable environment,
Git object, private CV or backup is P0. Keep the backup sibling outside the web root and
verify no host alias/rewrite serves it. Confirm HTTPS forwarding/trusted-proxy behavior
using generated links and secure cookies rather than assuming it from APP_URL.

| ID / staging preflight | Expected | Actual | Result | Evidence needed / severity / owner |
| --- | --- | --- | --- | --- | --- |
| H01 host access/identity | Supplied path is the deployed Laravel root; SSH and hPanel operator available | Paths/baseline supplied; SSH auth rejected here | BLOCKED | Inventory and named deployment operator; P1 |
| H02 backups/restore | Private full file + consistent DB snapshot; restore tested to separate empty DB/path | Not executed | BLOCKED | Backup IDs, checksums, restore timing and restore owner; P0 gate |
| H03 Git release | Clean reviewed deployment, origin R fetched, old SHA recorded | Operator reports S only | BLOCKED | Host status, full SHA and ancestry; P1 |
| H04 PHP/Composer | Web and CLI PHP 8.3+; locked non-dev install/platform success | Binary paths/versions unknown | BLOCKED | Host version/platform output; P1 |
| H05 migrations/permissions | Reviewed forward migrations; six manual permissions; no unauthorized grants | Two expected new files; DB status unavailable | BLOCKED | Before/after migration names and permission matrix; P0 gate |
| H06 assets | R manifest and all assets served, including Filament; no hot file | Local build passed only | NOT TESTED | Manifest hash, asset HTTP statuses and browser evidence; P1 |
| H07 storage/permissions | Public symlink only to public media; CV/import uploads private; writable runtime dirs | Host symlinks/ownership unknown | BLOCKED | Link targets, modes and protected-download checks; P0 gate |
| H08 cache/logs | Config matches staging; caches rebuilt; protected logs readable by operator | Not inspected | NOT TESTED | Boolean configuration checks, deployment and app log locations; P1 |
| H09 rollback | Old code/assets/dependencies available; post-migration schema compatibility assessed | Procedure prepared only | NOT TESTED | Timed restore/rollback rehearsal; P0 gate |

### Exact manual deployment sequence — prepared, not executed

Use the existing in-place project, after the above gates and a separate deployment
authorization. Run in Bash; stop immediately on failure. Set binary variables from the
**server's** inventory; `command -v` resolves existing tools without guessing a PHP path.
If Composer is a wrapper using another PHP, have the operator select the verified
Composer launcher before continuing. Never use `composer update` or `--ignore-platform-reqs`.

```bash
set -euo pipefail
SMV_PROJECT_ROOT=/home/u719102608/domains/vacatures.marketing/public_html
SMV_BACKUP_ROOT=/home/u719102608/domains/vacatures.marketing/backup
SMV_RELEASE=1ffc30a80650a212313011350b07fc26fd70562e
cd "$SMV_PROJECT_ROOT"
SMV_PHP=$(command -v php)
SMV_COMPOSER=$(command -v composer)
test -x "$SMV_PHP"
test -x "$SMV_COMPOSER"
test "$(git rev-parse --show-toplevel)" = "$(pwd -P)"
test -z "$(git status --porcelain)"
git fetch origin
test "$(git rev-parse origin/main)" = "$SMV_RELEASE"
SMV_PREVIOUS_RELEASE=$(git rev-parse HEAD)
git merge-base --is-ancestor "$SMV_PREVIOUS_RELEASE" "$SMV_RELEASE"
git diff --name-status "$SMV_PREVIOUS_RELEASE" "$SMV_RELEASE" -- database/migrations
"$SMV_PHP" artisan migrate:status
"$SMV_PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'
"$SMV_COMPOSER" check-platform-reqs --lock --no-dev
```

A dirty tree is a stop, including an untracked hosting `.htaccess`. Review and preserve
hosting customizations; do not stash/reset/clean them automatically. If origin/main has
advanced, re-audit and explicitly repin; never replace the release with an unreviewed tip.
Record private environment and hosting-rule checksums privately for preservation checks.

**Quiesce before backup:** operator pauses this site's hPanel scheduler/other workers,
waits for existing imports/mail work to finish, then puts staging in maintenance. A
maintenance page alone does not stop jobs already running. Inspect import and mail queue
backlogs; no live source should be eligible. Do not clear cache/source locks to force progress.

```bash
"$SMV_PHP" artisan down --retry=60
test -d "$SMV_BACKUP_ROOT"
test -w "$SMV_BACKUP_ROOT"
test ! -L "$SMV_BACKUP_ROOT"
SMV_BACKUP_ROOT=$(realpath "$SMV_BACKUP_ROOT")
case "$SMV_BACKUP_ROOT/" in "$SMV_PROJECT_ROOT/"*) exit 1 ;; esac
umask 077
SMV_BACKUP="$SMV_BACKUP_ROOT/smv-091-$(date -u +%Y%m%dT%H%M%SZ)"
mkdir "$SMV_BACKUP"
git rev-parse HEAD > "$SMV_BACKUP/release-before.txt"
git bundle create "$SMV_BACKUP/repository.bundle" --all
tar -czpf "$SMV_BACKUP/project.tgz" --exclude=./.git --exclude=./node_modules -C "$SMV_PROJECT_ROOT" .
```

The archive retains `.env`, vendor, assets, hosting customizations and in-tree runtime
storage/uploads/private files. Verify resolved storage/media paths: tar preserves
symlinks without archiving external targets. If storage or any upload directory points
outside the project, archive each verified target separately while quiesced and record
its restore destination; do not mark the backup complete without the actual upload/CV
contents. Do not blindly dereference all links. It contains sensitive material: no web exposure, repository
upload or public evidence attachment. Check disk quota first. Record a provider snapshot
as well if hPanel offers it. For DB export, operator supplies an existing mode-600 MySQL
client option file and the verified **staging-only** DB name, without printing either
credential contents or putting passwords on a command line. Do not source `.env` as shell.

```bash
: "${SMV_MYSQL_OPTION_FILE:?Set verified private MySQL client option-file path}"
: "${SMV_STAGING_DATABASE:?Set verified isolated staging database name}"
SMV_DUMP=$(command -v mysqldump)
"$SMV_DUMP" --defaults-extra-file="$SMV_MYSQL_OPTION_FILE" \
  --single-transaction --routines --triggers --events --hex-blob --no-tablespaces \
  --result-file="$SMV_BACKUP/database.sql" "$SMV_STAGING_DATABASE"
test -s "$SMV_BACKUP/database.sql"
tar -tzf "$SMV_BACKUP/project.tgz" > "$SMV_BACKUP/files-inventory.txt"
sha256sum "$SMV_BACKUP/project.tgz" "$SMV_BACKUP/database.sql" "$SMV_BACKUP/repository.bundle" > "$SMV_BACKUP/SHA256SUMS"
sha256sum -c "$SMV_BACKUP/SHA256SUMS"
```

If export privileges/options differ, stop for the hosting-supported export and verify it;
do not continue with a partial backup. `--single-transaction` assumes transactional
tables; verify table engines and no concurrent DDL. Perform restore verification before
the release: restore the DB to a **new empty isolated database**, extract files into a
**new private directory**, keep networking/mail/cron disabled and compare migrations,
Company/Vacancy/Order/credit counts and upload samples. Record duration and recovery owner.

Build on the verified local release (not on the live host if Node is unavailable):

```bash
test "$(git rev-parse HEAD)" = 1ffc30a80650a212313011350b07fc26fd70562e
npm ci --ignore-scripts
npm run build
tar -czf /tmp/smv-091-assets-1ffc30a.tgz -C public build
sha256sum /tmp/smv-091-assets-1ffc30a.tgz
scp -P 65002 /tmp/smv-091-assets-1ffc30a.tgz u719102608@185.224.138.184:/home/u719102608/domains/vacatures.marketing/backup/
```

On staging, still quiesced, verify the uploaded archive hash against the local value.
Review configuration in section 3 privately through the normal hosting process. Keep the
same APP_KEY; do not regenerate credentials. Never copy production personal data.

```bash
git switch --detach "$SMV_RELEASE"
test "$(git rev-parse HEAD)" = "$SMV_RELEASE"
"$SMV_COMPOSER" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
"$SMV_COMPOSER" check-platform-reqs --no-dev
"$SMV_PHP" artisan config:clear
"$SMV_PHP" artisan migrate:status
"$SMV_PHP" artisan migrate --pretend --force --no-interaction
```

Review the pretend SQL and stop on unexpected schema/data work. The next block is the
actual reviewed forward migration and scoped permission synchronization, only for this
isolated staging deployment. No generic seeding or rollback of migration history.

```bash
"$SMV_PHP" artisan migrate --force --no-interaction
"$SMV_PHP" artisan db:seed --class='Database\Seeders\ManualPlacementPermissionSeeder' --force --no-interaction
"$SMV_PHP" artisan permission:cache-reset
tar -xzf /home/u719102608/domains/vacatures.marketing/backup/smv-091-assets-1ffc30a.tgz -C public
test -s public/build/manifest.json
test ! -e public/hot
"$SMV_PHP" artisan storage:link
readlink -f public/storage
readlink -f public/resources
"$SMV_PHP" artisan config:cache
"$SMV_PHP" artisan route:cache
"$SMV_PHP" artisan view:cache
"$SMV_PHP" artisan migrate:status
"$SMV_PHP" artisan schedule:list
"$SMV_PHP" artisan queue:restart
git status --short
```

`storage:link` also configures `public/resources -> resources/images`; verify both
targets. An existing regular file or wrong symlink is a stop for reviewed correction,
not permission to delete it. Composer post-autoload scripts perform package discovery
and `filament:upgrade`; inspect resulting Filament asset delivery too. No stale hot file
may point browsers at a developer Vite server; remove it only through a reviewed correction.

Run the boolean environment/security checks before `artisan up`. Host permissions must
allow the site's PHP user to write `storage` and `bootstrap/cache` and read public assets;
private storage and `.env` must remain inaccessible to HTTP and other hosting tenants.
Use existing owner/group permissions (typically 0755/0644 for public code and narrower
private modes); do not apply recursive 0777 or blind chown/chmod to uploads. Record current
owner/group before any necessary correction. Host web PHP must match CLI compatibility;
reload PHP through the hosting control only if needed for OPcache/config refresh.

```bash
"$SMV_PHP" artisan up
```

Resume the scheduler only after mail, source eligibility, queue backlogs and retention
tasks have been reviewed. Do not start workers merely to make a preflight table green.
Capture app logs privately at `storage/logs/laravel.log` with the default single channel;
if configured differently, use the actual operator-verified path. Deployment/scheduler
logs belong in the private backup directory. Share sanitized categories/IDs/times, never
raw payloads, environment contents, signed URLs, reset tokens or mail bodies containing PII.

### Restore and rollback procedure

There is no automatic rollback authorization. Stop cron/workers and requests again;
preserve the failed release logs and any data created after the backup. Do not run
`migrate:rollback`, `migrate:fresh`, `queue:flush`, `git reset --hard` or `git clean`.

For code rollback **only after reviewing backward schema/data compatibility**, use the
previous SHA saved in `release-before.txt`, restore its matching vendor/assets from the
private archive (extract to a new private directory first; review before replacing live
files), rebuild config/route/view caches, restart workers and rerun smoke checks before
`up`. Leave current DB and uploads in place. Do not overwrite `.env` or uploads from an
older snapshot during a code-only rollback. `git switch --detach "$SMV_PREVIOUS_RELEASE"`
is the Git step, not a complete rollback by itself. A restored vendor tree must match
that SHA's lockfile, including when Composer cannot reach its repository.

For incompatible schema/data, first restore to a newly provisioned empty recovery DB
with the hosting-supported import or the following **operator-only restore template**:

```bash
: "${SMV_RECOVERY_DATABASE:?Set a NEW EMPTY isolated recovery database}"
test "$SMV_RECOVERY_DATABASE" != "$SMV_STAGING_DATABASE"
SMV_MYSQL=$(command -v mysql)
"$SMV_MYSQL" --defaults-extra-file="$SMV_MYSQL_OPTION_FILE" --database="$SMV_RECOVERY_DATABASE" < "$SMV_BACKUP/database.sql"
```

Verify restored counts, constraints, permissions, credits, notification ledger and file
samples. Review database-qualified statements in the dump before importing. A full live
restore or DB switch needs an explicit recovery decision and reconciliation of all writes
since backup; it must not silently erase accepted Orders, imports or uploads. Record RTO,
data-loss window/RPO, owner and smoke evidence. Production rollback is a separate cutover gate.

## 3. Security and required environment

This is a reviewed target configuration, **not observed server values**. Do not print
secret values. `APP_ENV=staging` is required here: both robots.txt and HTML indexing
depend on exact production environment checks. Older advice to use a production-style
runtime means hardened settings, not literally `APP_ENV=production` on this hostname.

| Configuration | Staging requirement |
| --- | --- |
| APP_ENV / APP_DEBUG / APP_URL | `staging` / `false` / `https://vacatures.marketing` |
| APP_KEY | Preserve existing unique staging key; encrypted source credentials depend on it |
| APP_LOCALE / APP_FALLBACK_LOCALE | `nl` / `nl` |
| DB_* / DB_URL | Isolated staging MySQL and least-privilege account; verify effective connection, including any DB_URL override; never production |
| SESSION_DRIVER / CACHE_STORE / QUEUE_CONNECTION | `database` / `database` / `database`; verify tables and persistent shared locks |
| SESSION_COOKIE / SESSION_DOMAIN | Staging-specific name, e.g. `smv_staging_session`; host-only domain (`null`), not production cookie scope |
| SESSION_SECURE_COOKIE / SESSION_HTTP_ONLY / SESSION_SAME_SITE | `true` / `true` / `lax`; inspect actual Set-Cookie without retaining session values |
| DB_QUEUE_RETRY_AFTER | `960`; must exceed import timeout 600 and source lock 900 |
| FILESYSTEM_DISK | `local` for private CV/import storage; public media only via public disk |
| MAIL_MAILER | `log` initially; restrict log access. SMTP only for a separately approved controlled-mail test |
| CONTACT_MAIL_TO | Controlled test destination; example's sales mailbox must not receive rehearsal submissions |
| MAIL_HOST/PORT/SCHEME/USERNAME/PASSWORD/FROM_ADDRESS/FROM_NAME | Staging sink or approved test SMTP, verified sender/domain; keep credentials private |
| MAIL_URL / MAIL_EHLO_DOMAIN | Review any override/effective transport and sender domain; no production relay by accident |
| SMV_MANUAL_ORDER_OPERATIONS_EMAIL | Exact email of an existing verified authorized admin/super-admin test account |
| SMV_MANUAL_ORDER_SAFE_RECIPIENT | Optional controlled verified authorized admin; redirects only the two manual Order events in non-production |
| SMV_OPERATIONS_BCC_ENABLED | `false` initially; only enable with approved controlled SMV_OPERATIONS_EMAIL |
| COMMERCIAL_MAIL_QUEUE / MAX_ATTEMPTS / RETRY_DELAY_SECONDS / PROCESSING_TIMEOUT_MINUTES | `commercial-mail` / `3` / `300` / `15`; scheduler worker queue is fixed, so do not rename queue casually |
| PAYMENT_GATEWAY | For Stripe acceptance `stripe` with test keys; no real/live gateway activation. Local automated suite uses `fake` |
| STRIPE_SECRET_KEY / PUBLISHABLE_KEY / WEBHOOK_SECRET | Staging test-mode keys and staging endpoint's own secret; never local CLI/production signing secret |
| STRIPE_LIVE_MODE | `false`; inspect mode without disclosing keys |
| STRIPE_TIMEOUT_SECONDS / CONNECT_TIMEOUT_SECONDS / MAX_NETWORK_RETRIES | `20` / `10` / `2` |
| COMMERCIAL_DEFAULT_VAT_RATE_BASIS_POINTS | `2100` for approved MVP 21% case |
| COMMERCIAL_ALLOW_EXPIRED_PRICES | Prefer `false` for representative acceptance; do not let non-production grace mask expired catalogue prices |
| LOG_* / TELESCOPE_ENABLED / DEBUGBAR_ENABLED | Protected reviewed logging; debug tooling disabled/not publicly installed; non-dev Composer install |
| SMV_WHATSAPP_URL / SMV_CALENDLY_URL / SMV_LINKEDIN_URL | Existing approved destinations only; no invented links |

Check effective config via a private operator session; record booleans and transport/mode
names, not secrets. Do not publish `artisan about`/`config:show` dumps. Mail redirection is
not global: verification/reset are synchronous; Application/Contact and other commercial
mail require controlled addresses or a transport-level sink as well. A log transport
proves intent/rendering only, not delivered email. Never retry historical jobs into SMTP
without checking their snapshotted recipients.

| ID / staging security check | Expected | Actual | Result | Evidence / severity / follow-up |
| --- | --- | --- | --- | --- | --- |
| S01 HTTPS/URLs | Valid TLS, HTTPS links/assets, no mixed content or future-domain redirect | Not requested | NOT TESTED | HTTP/browser inspection; P0 for credential transport exposure; operator |
| S02 debug/config | Effective staging env, debug false, staging APP_URL | No server access | BLOCKED | Boolean config attestation; P0 if debug/secrets exposed; operator |
| S03 isolation | Effective DB/queue/cache/session are staging-only | Not inspected | BLOCKED | Owner compares privately with production; P0; operator |
| S04 cookies | Secure, HttpOnly, SameSite=Lax, host-only scope | Not inspected | NOT TESTED | Redacted cookie attributes; P0 if auth compromised; operator |
| S05 web boundary | `.env`, `.git`, vendor/source/private files/backup unavailable | `.htaccess` forwarding reported only | BLOCKED | Status-only HTTP checks and rule review; P0; operator |
| S06 accounts | No public known-password/demo privileged accounts; least privilege | Not inspected | BLOCKED | Private account review, rotate/revoke unsafe access without destructive seeding; P0; admin |
| S07 roles | Editors cannot invoice/release/pay or inspect another editor's manual Order; employer/candidate cannot enter Filament | Code/tests present; deployment grants unknown | NOT TESTED | Controlled accounts + forbidden direct URL/action evidence; P0; admin |
| S08 CV privacy | Stored on local private disk; no public storage URL; authorized handling only | ApplicationController stores `applications/{id}` on local disk rooted at storage/app/private | NOT TESTED | Synthetic CV under real host limits, HTTP negative checks; P0/P1; admin |
| S09 outgoing mail | All recipients/queued snapshots controlled; no customer invoice sent | Not inspected | BLOCKED | Sink/test-mailbox attestation + outbox audit; P0/P1; mail operator |
| S10 staging SEO | Noindex across public pages; robots disallow; sitemap/header policy checked | Static env protection exists; host not observed | NOT TESTED | SEO sequence below; P1; SEO owner |

## 4. Queue and scheduler operations

`routes/console.php` schedules these existing tasks; do not introduce a second scheduler
or persistent daemon without a hosting decision:

| Cadence | Task / bounds |
| --- | --- |
| Each minute | `imports:dispatch-due`, overlap lock 5 minutes |
| Each minute | `queue:work --queue=imports --stop-when-empty --max-time=600 --timeout=600 --tries=2`, overlap 15 minutes |
| Each minute | `commercial-mail:dispatch-pending --limit=100`, overlap 5 minutes |
| Each minute | `queue:work --queue=commercial-mail --stop-when-empty --max-time=50 --timeout=30 --tries=3`, overlap 5 minutes |
| 02:30 UTC daily | `analytics:prune-outbound-clicks`, approved 24-month retention |
| 02:35 UTC daily | `analytics:prune-vacancy-detail-views`, approved 24-month retention |

Imports use unique per-source jobs (960 s), shared runner source lock (900 s), two
attempts, 60 s retry backoff, 600 s timeout and fail-on-timeout. Remote GET timeout is
15 s, connect timeout 5 s; at most 3 redirects and a 10 MB response check. Fetcher reads
the body before its size check; these bounds do not establish large-feed memory safety.
Verify CLI `pcntl`, host execution/memory limits, PHP binary inherited by Artisan child
commands and cache/database availability. `--max-time` bounds the worker lifecycle;
it is not proof Hostinger permits a 10-minute job. Source frequency choices are hourly,
six-hourly and daily; the actual VNOM frequency is **not agreed**. Automatic execution
stays off throughout this rehearsal.

After all backlog/recipient/source checks and explicit scheduler authorization, the
operator constructs the hPanel custom cron line with the **verified absolute PHP path**:

```text
* * * * * cd /home/u719102608/domains/vacatures.marketing/public_html && /VERIFIED/ABSOLUTE/PHP artisan schedule:run >> /home/u719102608/domains/vacatures.marketing/backup/scheduler.log 2>&1
```

`/VERIFIED/ABSOLUTE/PHP` is deliberately not a guessed executable. Resolve `command -v php`
in the server inventory and replace it before saving cron. Confirm hPanel timezone,
minute cadence, PATH and output. This cron also runs retention and can drain existing
queues; review both before enabling. Web preview/manual imports run synchronously and
also need compatible web timeout/memory bounds.

Inspection commands (read-only except dry-run retention logging):

```bash
"$SMV_PHP" artisan schedule:list
"$SMV_PHP" artisan queue:monitor database:imports,database:commercial-mail --max=50
"$SMV_PHP" artisan queue:failed
"$SMV_PHP" artisan commercial-mail:status
"$SMV_PHP" artisan commercial-mail:status --failed
"$SMV_PHP" artisan analytics:prune-outbound-clicks --dry-run
"$SMV_PHP" artisan analytics:prune-vacancy-detail-views --dry-run
```

Supervised delivery/recovery commands, only after all queued jobs/recipients have been
reviewed (these are mutations and do send with SMTP):

```bash
"$SMV_PHP" artisan commercial-mail:dispatch-pending --limit=100
"$SMV_PHP" artisan queue:work --queue=commercial-mail --stop-when-empty --max-time=50 --timeout=30 --tries=3
```

Use `queue:retry <one-reviewed-failed-job-id>` only after fixing the cause and inspecting
the outbox. No retry-all/flush. Permanently blocked manual recipients require reviewed
repair, not config changes that silently rewrite snapshots. A failed enqueue can leave a
unique-job lock until its 900 s TTL; SMTP retry/backoff is separate. One logical intent
does not guarantee physically exactly-once SMTP delivery after an ambiguous timeout.
Jos monitors source history/health temporarily; confirm a named cover/alert destination.
The app's overdue/failure health is not proof an external alert is configured.

## 5. Human commercial acceptance — staging R, all NOT TESTED

Use newly controlled, verified editor/admin/employer accounts and two synthetic Companies
A/B with known ownership. Do not assume database IDs from guides. Start with log/sink mail;
SMTP delivery requires a controlled-mail approval. Use simulated external invoice references
such as `SMV091-TEST-<date>-<sequence>`: no accounting-system action or real customer invoice.
Select a reviewed active Standard Package at 18,900 cents, quantity 2, one right per unit,
21% VAT. If actual package terms differ, stop and record the approved expected snapshot.
Record IDs, before/after counts and timestamps without applicant/customer details.

| ID / action | Expected behavior | Actual | Result | Evidence / defect severity / follow-up |
| --- | --- | --- | --- | --- | --- |
| C01 login editor | Only preparation/authorized staff functions available | Unexecuted | NOT TESTED | Role/user test alias; P0; commercial acceptor |
| C02 create manual Order for A | Handmatige bestellingen; Company/authorized employer/package snapshot correct; creator saved | Unexecuted | NOT TESTED | Order/Item IDs, Company ID, creator alias; P0 |
| C03 inspect price/quantity/VAT | Unit €189.00, qty 2, net €378.00, VAT €79.38, gross €457.38; cents 18900/37800/7938/45738; two expected rights | Unexecuted | NOT TESTED | Redacted summary + immutable values; P0 |
| C04 admin notification | Exactly one logical `manual_order_created` intent; one controlled operations message with Company/reference/creator/qty; no BCC/payment claim | Unexecuted | NOT TESTED | Outbox ID/key/status + sink/provider message ID; P1 |
| C05 login admin | Invoice/release queue shows Order; editor cannot execute privileged actions | Unexecuted | NOT TESTED | Role boundary and queue badge; P0 |
| C06 register external invoice | Test reference/date/due date recorded; actor/time auditable; no credits/payment yet | Unexecuted | NOT TESTED | Order audit, zero grants; P0 |
| C07 release credits | Exactly two Company A rights, traceable to OrderItem; release actor/time; invoice/payment independent | Unexecuted | NOT TESTED | Credit IDs and grant events; P0 |
| C08 editor release notification | One `manual_credits_released` intent to original verified authorized creator, or configured safe admin override; allocation guidance, no paid claim | Unexecuted | NOT TESTED | Outbox key/status, intended/delivery aliases; P1 |
| C09 editor returns | Own Order shows credits and handoff badge; another editor's manual Order detail denied | Unexecuted | NOT TESTED | Authorized link and forbidden direct URL; P0 |
| C10 open/create draft | Existing Company A manual draft or New Vacancy link preselects A; creation does not allocate or establish an Order-to-draft relation | Unexecuted | NOT TESTED | Vacancy ID and Company; P1 |
| C11 allocate credit | Eligible released A credit selectable; B credit unavailable and forged mismatch rejected | Unexecuted | NOT TESTED | Allocation event + B negative case; P0 |
| C12 publish directly | Eligible editor publishes without another admin review/payment prerequisite; valid Company/destination/content/dates required | Unexecuted | NOT TESTED | Save, status, public URL; P1 |
| C13 active right | One allocated credit becomes active once with correct duration; remaining right available | Unexecuted | NOT TESTED | Activation event/count/dates; P0 |
| C14 public/ranking | Vacancy publicly visible; ranking uses active entitlement and immutable package priority; explicit user sorts still respected | Unexecuted | NOT TESTED | Public list/detail + comparison fixtures; P0 if wrong entitlement, otherwise P1 |
| C15 payment remains independent | Invoice still outstanding; no Stripe Payment/webhook synthesized; release/publication did not mark external payment received | Unexecuted | NOT TESTED | Manual status/payment row counts and audit; P0 |
| C16 record external payment | Admin records exactly €457.38 with test reference/date; payment-recorded state accurate; no new credits or Stripe changes | Unexecuted | NOT TESTED | Manual payment ID, actor/time, counts; P0 |
| C17 repeat/negative cases | Repeat release/refresh/save/payment cannot grant/activate/pay twice; wrong amount/company/unreleased/unauthorized operations fail safely | Unexecuted | NOT TESTED | Before/after IDs/counts, denied actions, audit; P0 |

For ranking, compare Standard and Superior with equal eligibility and reviewed Company/
Vacancy manual priorities; don't expect Standard to gain Superior priority or featured
styling merely from payment. Existing `CommercialVacancyRankingTest` and
`PlacementEntitlementTest` pass locally; their semantics still need the deployed sequence.
Inspect audit history on Order, manual payment and placement-credit events. No customer
invoice is generated or sent by this acceptance procedure. Keep P2 layout notes separate.

## 6. Stripe and mail — staging R, all NOT TESTED

Use `PAYMENT_GATEWAY=stripe`, matching **test** keys, `STRIPE_LIVE_MODE=false` and
the staging-specific destination **`https://vacatures.marketing/stripe/webhook`**.
Subscribe to `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
`checkout.session.async_payment_failed`, `checkout.session.expired`, `refund.created`,
`refund.updated`, `refund.failed`. Local CLI and production signing secrets are different.
If directory protection is active, review a narrowly accessible signed webhook path;
never disable signature verification or financial reconciliation to make testing pass.

| ID / check | Expected | Actual | Result | Evidence / severity / follow-up |
| --- | --- | --- | --- | --- | --- |
| P01 Checkout success | Start from staging-owned Order; provider total equals immutable cents/currency; test-mode success confirmed only by signed webhook | Unexecuted | NOT TESTED | Order/Payment/session/event IDs, mode and cents; P0; payment operator |
| P02 fulfilment | One confirmed payment yields exact expected credits, Company and OrderItem; no premature publication | Unexecuted | NOT TESTED | Grant IDs/counts; P0 |
| P03 duplicate/out-of-order | Redeliver same test event through Stripe Dashboard; unique event ledger, one grant set and logical mail; late failure cannot regress paid | Unexecuted | NOT TESTED | Same event ID and unchanged counts; P0 |
| P04 failed/pending/cancelled | Failed/expired/pending Checkout cannot grant or send paid confirmation; return page reflects persisted state; retries remain auditable | Unexecuted | NOT TESTED | Failure/pending test events, state/counts; P0 |
| P05 signature/isolation | Bad signature rejected; unrelated correctly signed cross-environment session rejected (422), no fabricated records | Unexecuted | NOT TESTED | Status/category/IDs only; P0 |
| P06 commercial mail | Pending Order and authoritative paid confirmations render correct Dutch HTML/text, amounts, HTTPS links; not invoices | Unexecuted | NOT TESTED | Two logical intents + controlled sink/message IDs; P1; mail operator |
| P07 failure/retry | Controlled transport failure leaves finances intact; retryable intent/failed job inspectable and recovered once safely | Unexecuted | NOT TESTED | Sanitized status/category, attempts and eventual delivery ID; P1 |
| P08 manual notifications | C04/C08 delivered safely, role/email revocation blocks stale recipient; no operations BCC | Unexecuted | NOT TESTED | Same logical keys, controlled destination, denial category; P0/P1 |
| P09 auth/application/contact mail | Controlled verification/reset/application/contact links/recipients safe; CV private; no accidental commercial BCC | Unexecuted | NOT TESTED | Redacted evidence, sender SPF/DKIM/DMARC and expiry; P1 |
| P10 scheduled workers | Database queues drain under actual hosting limits, failed work visible, no unattended external feed eligibility | Unexecuted | NOT TESTED | Cron output, history timestamps and queue/outbox counts; P1; Jos/operator |

Use Stripe Dashboard's current test-payment controls and event redelivery UI; do not
use a real card or make live-mode requests. Inspect both outbox status and failed jobs;
log-only mail does not pass SMTP acceptance. Follow `PAYMENTS.md` for controlled failure
testing and restore the safe transport/config cache afterwards. Optional full test refunds
remain covered by that runbook and must not be confused with manual external payments.

## 7. VNOM real-feed acceptance — prepared, not invoked

The user selected **VNOM** for rehearsal on 9 December because its documented feed is
public: `https://www.vnom.nl/feeds/jobs.xml`. This records approval of the test source;
no HTTP/DNS/preview/import call was made in this preparation. Execute the live-source
steps only during the explicitly authorized supervised acceptance session. Public
availability alone does not approve unattended feeds or partner billing/reporting claims.

Evidence: `tests/Fixtures/Imports/vnom/notes.md`, `VnomProductionConfigurationTest.php`,
`IMPORTS.md`, `PARTNER_INVENTORY.md`. VNOM has the strongest existing single-Company
configuration. Joobs has a two-ad contract fixture but unresolved activation inputs;
Michael Page's historical offline status and other unverified sources make them poorer
first choices. Actual deployed ImportSource/mapping rows have not been inspected.

Important implementation boundaries:

- `SourceFetcher` applies HTTPS/SSRF/redirect checks, but **does not consume stored
  encrypted credentials or add API authentication headers**. API transport currently uses
  the same GET. Authenticated API acceptance is blocked pending a separate implementation;
  do not place secrets in a URL to bypass this. VNOM has no documented auth requirement.
- `ImportPreview` shows at most **25** records. Discovery and opening/refreshing preview
  fetch remote input too; a preview limit is **not an execution limit**. Full remote
  input is fetched and execution processes all selected records.
- `RecordSelector` supports `equals`, `not_equals`, `contains`, `in`, `exists` with
  `and`/`or`. No generic import-limit feature exists. An allowlist restricts persistence,
  not download size. A private small upload is the preferred first persistence test.
- Upsert identity is `(import_source_id, source_reference)`. VNOM maps `identifier`,
  `record_path=job`, Company = the reviewed staging VNOM Company; it does not create
  a separate Company per source row. Company profiles are not overwritten.
- Mapped feed fields/taxonomies/tags remain feed-owned. Existing slugs/status/manual
  priority and unmapped fields are preserved within their documented boundaries;
  mapped editorial text is not protected from a later feed update. Use a separate manual
  copy for enduring editorial ownership, and resolve D02 before accepting its publication.

### A — Supervised remote preview

Create isolated source `SMV-091 VNOM <date>` and a dedicated mapping/Company after DB
backup/isolation checks. Set `automatic_import_enabled=false`, no automatic-run approval,
`publication_policy=review_required`, `missing_vacancy_policy=review_required` and
snapshot reconciliation **off** initially. Save configuration alone does not authorize
analysis/preview of a remote source. Do not modify a shared/production source.

At the live-source approval point record endpoint host/path, approver, time, source ID,
mapping ID and approved scope without secrets. Analyse the source, verify successful
HTTPS connectivity, no authorization required (401/403 is a stop), expected XML root
`source`, per-record `job`, stable opaque identifiers and usable application URLs.
Use documented Sales/Marketing selection and resolve every selected `function` to a
reviewed `function_area` Category; unresolved strings are not automatically Categories.

Mapping: `identifier -> source_reference`, `title -> vacancy.title`,
`description -> vacancy.description` (HTML sanitizer), `city -> vacancy.location`,
`date -> vacancy.published_at` (date transform), default application mode `external`,
`applyUrl -> vacancy.application_url`, `salary -> salary_min/max/currency/period` via
compensation-text transforms, `function -> taxonomy.function_area` via reviewed aliases.
Ignore source `company` for ownership. Do not infer sector, Fulltime or experience from
unapproved category/jobtype/experience strings. Verify application HTTPS host, full query
string and safe content without submitting an application or generating billable clicks.

### B — Bounded persistence

Preferred: start with repository `tests/Fixtures/Imports/vnom/jobs_for_test.xml`, then an
operator-reviewed, privately stored small real-source fixture (e.g. exactly two approved
IDs) captured only after live-source approval. Use a separate Upload ImportSource with
the same VNOM mapping semantics. Record fixture SHA-256, exact identifiers, selected count
and Company before executing. Preserve original full remote snapshot privately if needed;
never commit partner payloads or personal data. Do not turn a truncated fixture into a
claimed complete snapshot. Remote transport itself is accepted at A; upload persistence
does not establish unattended remote operational acceptance.

Alternatively, after approval, use a remote source with a verified explicit identifier
allowlist. Combine with the documented Sales/Marketing policy only if the resulting
selection has been verified; `RecordSelector` does not provide arbitrary nested logic.
The entire feed still downloads. Example with two **operator-substituted real IDs**:

```json
{"logic":"and","rules":[{"field":"identifier","operator":"in","value":["APPROVED-ID-A","APPROVED-ID-B"]}]}
```

Verify these IDs belong to the approved Sales/Marketing universe before using that
alternative. Never paste the placeholders into an operational source. Keep publication,
offline automation and snapshot reconciliation disabled. Existing public listings and
other sources must not change. Run via Filament's existing import action; record
`total_rows`, `imported_rows`, `updated_rows`, `skipped_rows`, `failed_rows`,
`missing_rows`, run status, execution origin and snapshot result. New records should be
pending review, not public. Inspect persisted sanitized text, cents/compensation meaning,
Company, IDs, destination URL and privacy. No assumed CLI `--limit` is provided.

### C — Repeat and lifecycle safety with private fixtures

Rerun the same input on the **same source ID**: Vacancy IDs/count stable, creates zero,
updates match selected existing IDs, Company identity/profile and manual fields stable.
Change one feed-owned title in a controlled fixture and verify only its intended row
updates; ensure mapped fields follow source ownership and manual copies remain independent.

For missing/restored tests use a separate isolated fixture source. After a successful
baseline and approval, enable verified reconciliation there only, keep `review_required`
missing policy and `allow_empty=false`. A complete fixture variant lacking one known
record may set `missing_since` and count missing, but must not delete/offline it. A
returning record clears missing state. A marked partial, malformed, duplicate-ID,
unresolved or invalid snapshot cannot reconcile absence. With verified mode the runner
preflights all selected rows before applying; per-record persistence failures can leave
partial upserts, but must never trigger missing reconciliation. Record the incomplete/
failed history and retry through the normal runner; no manual lock or lifecycle editing.

### D — Operations and import result ledger

Automatic cadence remains **disabled/unagreed**. Jos is temporary monitoring owner;
confirm a named operational backup and alert destination before any future activation.
Review `IMPORT_OPERATIONS.md`, source uniqueness/lock behavior, 600/900/960-second timeout/
lock/retry invariant, two attempts, database queue, stale-running history and host limits.
An operator can demonstrate lock rejection on an isolated fixture source under controlled
conditions; don't force overlap on a live provider or delete a source lock.

| ID / staging feed check | Expected | Actual | Result | Evidence / severity / follow-up |
| --- | --- | --- | --- | --- | --- |
| I01 source selection | Approved initial test provider with existing reproducible config | User selected VNOM; no invocation | PASS | User instruction + VNOM notes; execution remains separate |
| I02 connectivity/auth/root | HTTPS public XML, correct root/job records, stable IDs | Not invoked | NOT TESTED | Approval time, HTTP outcome/root, selected IDs; P1; Jos |
| I03 discovery/mapping | All intended destinations/ignored fields explicit; taxonomy and Company resolved; safe apply URL | Not invoked | NOT TESTED | Redacted preview, mapping ID/version, resolution counts; P1 |
| I04 bounded first import | Exact reviewed IDs only; expected counters/persisted pending records; no unrelated effects | No staging source created | NOT TESTED | Fixture hash/selection, run ID and before/after rows; P1/P0 |
| I05 repeat | Same Vacancy and Company IDs, zero duplicates; intended feed updates, editorial boundaries preserved | Not run | NOT TESTED | First/repeat counters, ID comparisons, manual fields; P1 |
| I06 missing/restored | Review-only missing state; invalid/partial input never changes lifecycle | Not run | NOT TESTED | Isolated fixture variants, history/snapshot codes; P0/P1 |
| I07 failures/locks/retries | Collision skipped; failures visible; safe fresh rerun; hosting limits sufficient | Code/tests exist only | NOT TESTED | History, cache/queue evidence, timestamps; P1 |
| I08 monitoring/frequency | Named operator/cover and intended cadence; unattended execution stays disabled | Jos temporary; frequency/alerts unapproved | BLOCKED | Owner decision before future activation; P1 |
| I09 authenticated API boundary | Selected source auth requirements actually supported | Fetcher stores but does not apply credentials; VNOM documented public | BLOCKED | D04; only blocks sources requiring auth, not VNOM public GET |

## 8. Browser and SEO acceptance commands

No browser tests were run. `--list` inspected selection only and launched no browser or
staging request. **Do not run the bare staging script at R**: D03 means it also includes
mutating `smv-118b` / `smv-123-publication` scenarios. Prepared authorized-only command:

```bash
SMV_STAGING_BASE_URL=https://vacatures.marketing npm run test:browser:staging -- tests/Browser/staging-readonly.spec.mjs
```

Safe selection inspection without execution (already verified locally):

```bash
SMV_STAGING_BASE_URL=https://vacatures.marketing npm run test:browser:staging -- tests/Browser/staging-readonly.spec.mjs --list
```

For a separately authorized **local disposable** browser run, use existing infrastructure:

```bash
SMV_PHP_BINARY=/usr/bin/php8.3 npm run test:browser -- tests/Browser/public.spec.mjs
SMV_PHP_BINARY=/usr/bin/php8.3 npm run test:browser -- tests/Browser/accounts.spec.mjs tests/Browser/staff.spec.mjs tests/Browser/smv-118b.spec.mjs tests/Browser/smv-123-publication.spec.mjs
```

That local path is verified on this workstation only. The runner owns a disposable SQLite
file under `storage/framework/testing` and internally resets that file. Never target it
at shared staging or manually copy its reset commands to hosting. No `migrate:fresh`
command was executed by this task. Reports/traces go to `playwright-report/` and
`test-results/`; review for private values before sharing. Cross-origin requests are
blocked by the suite, so it cannot prove real Stripe/SMTP/external feed delivery.

| ID / staging human browser check | Expected | Actual | Result | Evidence / severity / follow-up |
| --- | --- | --- | --- | --- | --- |
| B01 home/live search | Correct results; debounce retains scroll/focus, no stale result wins; clear/back/forward works | Unexecuted | NOT TESTED | Desktop + Chrome/Windows and 375 px; P1; browser acceptor |
| B02 directory/filters | GET filters/sort/pagination/reset agree; no reload/focus regressions | Unexecuted | NOT TESTED | Keyword/place/taxonomy/compensation combinations; P1 |
| B03 archives | Sector/function-area overview, typed links/breadcrumbs, empty and wrong-type behavior | Unexecuted | NOT TESTED | Routes with real staged slugs, 200/404; P1 |
| B04 detail/Company hero | Public Vacancy/Company content, hero/logo/fallback, taxonomy and related links; hidden records unavailable | Unexecuted | NOT TESTED | Representative Company profiles and private negatives; P1/P2 |
| B05 Blog | Published index/detail/category/tag links/images; draft/future excluded | Unexecuted | NOT TESTED | Approved article samples, filter/pagination; P1/P2 |
| B06 accounts/auth | Candidate/employer register/login/verification/reset work with controlled addresses and HTTPS links | Unexecuted | NOT TESTED | No token/password in evidence; P0/P1 |
| B07 employer/Vacancy | Owned Company/draft/application modes/submit/credit guidance; other Company denied | Unexecuted | NOT TESTED | Owned and foreign-ID scenarios; P0/P1 |
| B08 internal application | Synthetic form/CV, validation, success/history/private storage and notification | Unexecuted | NOT TESTED | Synthetic IDs and mailbox delivery only; P0/P1 |
| B09 saved Vacancies | Guest login redirect; authenticated save/remove/list; no duplicate or cross-user leak | Unexecuted | NOT TESTED | Two controlled users; P0/P1 |
| B10 Contact | Validation, rate limit, controlled internal message/ack, no unintended recipient | Unexecuted | NOT TESTED | Sink/message IDs and safe feedback; P1 |
| B11 Checkout/return | Controlled test Checkout, pending/paid/failed/return behavior matches P01–P04 | Unexecuted | NOT TESTED | Private Order links and provider IDs; P0 |
| B12 responsive/keyboard | 320/375/768/1024/1440 widths; menu/filter/listbox/tab order, Escape/focus, no overflow | Unexecuted | NOT TESTED | Browser/device/date and screenshots; P1 for unusable flow, P2 for polish |

### SEO checks and current implementation boundary

HTML layout forces `noindex, nofollow` outside production. `SeoController::robots`
returns `Disallow: /` outside production. **`/sitemap.xml` has no environment gate**:
it still generates public-record URLs on staging. It is not advertised by non-production
robots.txt. Do not mark the sitemap restricted or absent based on robots.txt alone.
Recommend a verified host-wide `X-Robots-Tag: noindex, nofollow` on staging (including XML)
and the existing access protection where compatible; the hosting configuration decision
and observation remain open. No header/routing change is made here.

Prepared HTTP commands for the human-approved staging check; no `-k`, automatic future
domain redirect following or output of sensitive response bodies:

```bash
curl --silent --show-error --head https://vacatures.marketing/
curl --silent --show-error https://vacatures.marketing/robots.txt
curl --silent --show-error --output /tmp/smv-091-home.html https://vacatures.marketing/
curl --silent --show-error --output /tmp/smv-091-sitemap.xml https://vacatures.marketing/sitemap.xml
rg -n 'robots|canonical|http://|salesenmarketingvacatures.nl' /tmp/smv-091-home.html /tmp/smv-091-sitemap.xml
```

Inspect only relevant URL attributes, not all production-domain occurrences: approved
contact/social links can legitimately contain the production name. Staging canonicals,
sitemap locs and assets must use the staging HTTPS origin; no `/public` prefix leak.
Check direct HTTP-to-HTTPS behavior separately. Inspect headers locally without copying
cookie values. For the special `.htaccess` layout, status-only sensitive-path checks:

```bash
for SMV_PRIVATE_PATH in /.env /.git/HEAD /composer.json /storage/app/private /backup/; do
  curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' "https://vacatures.marketing$SMV_PRIVATE_PATH"
done
```

Expected denied/unavailable (403/404), never file contents; follow up on redirects without
printing bodies. Use a known **synthetic** private CV path to verify storage protection.
No production candidate record may be used. Do not treat a directory's 403 as proof every
file beneath it is safe.

| ID / staging SEO check | Expected | Actual | Result | Evidence / severity / follow-up |
| --- | --- | --- | --- | --- | --- |
| E01 robots/HTML | Non-production disallow and noindex,nofollow on representative pages incl. auth/search | Code inspected only | NOT TESTED | Responses/meta + effective env; P1; SEO owner |
| E02 canonical/assets | Staging HTTPS self URLs/pagination rules; no future production redirects/mixed assets | Code present only | NOT TESTED | Headers, head tags, manifest requests; P1 |
| E03 sitemap | Public eligibility correct; staging output cannot become indexable/advertised accidentally | No app env gate; host headers unknown | BLOCKED | Host robots-header/access decision and XML crawl; P1; operator/SEO owner |
| E04 structured/status | Visible JobPosting/Organization/BlogPosting data truthful; hidden/expired/private records excluded; proper 404 | Local SEO tests pass within full run | NOT TESTED | Dated staging crawl/schema/status samples; P1 |
| E05 migration dependencies | SMV-044 inventory -> 045 reviewed redirects -> 046 staging crawl | Backlog says NOT STARTED; redirect CSVs are templates/inputs, not accepted mappings | BLOCKED | Approved legacy exports, URL decisions and before/after crawl; P1; SEO owner |

## 9. Separate production-domain cutover prerequisites

This is a planning checklist, not authorization to change production DNS/WordPress.
Each item is **NOT TESTED** on production. Assign a named launch commander, DNS/hosting
operator, SEO owner, commercial/mail operator and rollback owner, with a timed window.

1. Close staging P0/P1 gates or explicitly scope non-release issues; complete SMV-073
   backup/restore/migration rehearsal and SMV-074 sign-off. Approve current content and
   commercial terms; price validity currently ends 31 December 2026. P2 final UI polish
   stays separate unless it prevents a core journey.
2. Complete SMV-044 with live WordPress crawl, Search Console/Ahrefs inputs and high-value
   URL inventory. Approve KEEP/301/410/MERGE decisions; implement/test SMV-045 without
   chains or blanket home redirects. Complete SMV-046 staging crawl and content parity.
3. Inventory current DNS, apex/www behavior, TTL, SSL, hosting origin, mail records,
   analytics and WordPress state. Obtain an independent production backup/restore plan,
   old DNS values and a reversible traffic switch. Preserve mail MX/SPF/DKIM/DMARC.
4. Provision/verify SSL for `www.salesenmarketingvacatures.nl` and intended apex redirects
   before routing traffic. Agree canonical www host and single-hop HTTP/apex rules.
5. Prepare isolated production environment and least-privilege DB, correct APP_KEY,
   `APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://www.salesenmarketingvacatures.nl`, production cookie name/scope,
   public storage/media URLs and reviewed trusted-proxy/HTTPS behavior. Remove staging
   noindex/header/directory restrictions only on production; keep them on staging.
6. Configure separately approved live Stripe mode/keys and production webhook endpoint
   `/stripe/webhook` with its distinct signing secret and event set. Staging remains
   test-only. Live activation and a legitimate payment rehearsal require separate approval.
7. Verify SMTP sender domain/alignment and real recipient policy, remove staging manual
   override only on production, review operations BCC/manual recipients and verify accounts.
   Inspect queued recipient snapshots before first delivery; do not replay test messages.
8. Apply reviewed forward production migrations/permission sync only under a separately
   authorized runbook with backups. Deploy pinned assets, verify symlinks/private CV
   storage, rebuild config/route/view cache and recycle workers/OPcache as appropriate.
   Review cron tasks, queues, retry bounds, locks, retention and monitoring ownership.
9. Independently approve each future production feed, contract, taxonomy/employer identity,
   snapshot/publication/missing policy and cadence. Staging source approval never enables
   unattended production. Maintain alerts/failed-import cover.
10. Verify Search Console property ownership and sitemap origin, approved analytics
    configuration/consent behavior and baseline tracking. Do not assume either is installed.
11. At the authorized cutover, run immediate public/auth/commercial/upload/asset/webhook
    smoke, robots/indexability/canonical/sitemap checks, legacy URL matrix and logs.
    Submit the correct production sitemap only after verification. Crawl immediately
    after cutover, then monitor 404s/redirects/indexing/analytics/queues/payments at agreed
    intervals (including next-day review).
12. Roll back traffic/code only with the named owner and data reconciliation plan. DNS
    propagation is not instantaneous; avoid simultaneous financial/application writes to
    two databases. Retain WordPress recovery capability through the agreed observation
    period. Record stop triggers (P0 immediately; unresolved core P1 before opening sales),
    recovery time and who may authorize rollback.

## 10. Defects, blockers and recommendation

These findings predate the docs-only changes. No application fix is included.

| ID | Severity | Actual finding / evidence | Follow-up and release effect |
| --- | --- | --- | --- |
| D01 | P2 | `ImportHistoryTest.php:129` expects `Importmappings`; resource returns `Importmapping` after F display work | Jos/developer: agree label and update code/test in a focused fix; full suite remains red |
| D02 | P1 pending triage | `VacancyManualCopyTest.php:263` tries publishing a copied manual draft without allocated credit and now fails with the credit-required validation message | Jos/developer: reconcile historical fixture expectation with SMV-123's intended guard; test lawful credit allocation/copy publication. Do not weaken authorization merely to green the test |
| D03 | P1 | Staging `testIgnore` excludes only three older specs; default `--list` includes mutating specs despite read-only documentation | Jos/developer: constrain staging to a positive read-only match and test selection separately. Until fixed use only explicit staging-readonly spec; do not run bare staging script |
| D04 | P1 for authenticated feeds | SourceFetcher never applies `credentials` despite API/config surface | Import owner/developer: confirm provider auth needs and implement separately if required; public VNOM has no documented auth need |
| D05 | P1 environment gate | Sitemap has no app env restriction and host indexing headers unverified | Hosting/SEO owner: verify noindex protection on XML and other responses before public rehearsal acceptance |
| D06 | P1 environment gate | Default local 128 MB PHP process exhausted memory while sending synthetic CV mail; no failure at higher test limit | Hosting operator: exercise representative CV under real web/queue memory and timeout settings; determine needed limit from evidence |
| D07 | P0 gate, exposure not established | Laravel root is under public_html with forwarding .htaccess; private-file denial and backup isolation unverified | Hosting operator: review actual rules and deny-path/file checks before any personal data; do not infer a leak occurred |
| D08 | P1 blocker | SSH authentication unavailable; DB migration status, binaries, backups, runtime and real recipients not inspected | Deployment operator: complete inventory/runbook gates; no deployment from this session |
| D09 | P1 production blocker | SMV-044/045/046 inputs/redirect acceptance/crawl still outstanding; owners/sign-off not assigned | Jos/SEO owner: finish independently of visual polish before cutover |

**Recommendation:** GO for reviewing this prepared rehearsal package and arranging
supervised staging execution. **NO-GO for declaring staging accepted, unattended feed
activation or production cutover.** Unexecuted checks remain unexecuted; local code,
tests and a successful build cannot pass the hosting/Stripe/mail/import/browser gates.

Final handoff remains **PREPARED FOR STAGING**. Before execution, fill in verified CLI
binary paths, deployment/commercial/SEO/rollback owners, DB/restore evidence and approved
controlled mail recipients; triage D01/D02/D03. VNOM is selected, automation stays off.

### Execution evidence template

Append one record per executed check; retain the initial results above as audit history.

```text
Check ID:
Expected behavior:
Actual result:
Status: PASS / FAIL / BLOCKED / NOT TESTED
Release full SHA:
Environment and hostname:
Timestamp/timezone; operator; browser/device where relevant:
Evidence (redacted log category / IDs / counts / screenshot or private artifact location):
Defect severity: P0 / P1 / P2 / none
Assigned follow-up (named person, issue, retest deadline):
Acceptor and explicit waiver, if any:
```

## 11. SMV-126 — Orange Career compensation investigation, 15 December 2026

This addendum preserves the original rehearsal ledger above. The owner subsequently
reported Orange Career public salaries of EUR 4,000,000–8,500,000/year,
400,000–475,000/month and 10,000,000–30,000,000/year; VNOM appeared normal.
These reports are not a new automated staging acceptance run.

**D10 — P1 pre-launch blocker: confirmed decimal-digit concatenation in the shared
compensation text parser.** A read-only fetch of the owner-supplied
[Orange Career Indeed XML feed](https://app.8vance.com/api/feed/indeed/?company_id=34198)
at 16:40 UTC returned nine records. Its salary strings include
`€40000.00 - €85000.00 per year`, `€4000.00 - €4750.00 per month` and
`€100000.00 - €300000.00 per year`. The pre-fix parser reproduces the reported inflated
values exactly. Reader/discovery preserve the text; persistence and public formatting
add no multiplication. The older provisional JSON fixture and explicit annual-conversion
test do not establish this current XML contract.

SMV-126 now contains strict whole-major-unit parsing, an explicit mapping number-format
choice, preview/count/history diagnostics and normal-run mapping-error guards. It does
not change public markup, infer FTE/bonus semantics, divide existing rows by 100 or
convert annual to monthly salaries. See [the complete root-cause table, regression
evidence and remediation procedure](SMV_126_COMPENSATION_REVIEW.md).

| Check | Expected | Actual | Result / next gate |
| --- | --- | --- | --- |
| OC01 source/discovery | Actual source representation established without relying on provisional fixtures | Nine XML `salary` strings with `.00` decimals and explicit month/year labels; raw response hash and sanitized references recorded | PASS for dated source observation; not a provider guarantee of future formats |
| OC02 parser/persistence/display | No fractional-digit inflation; period/currency retained | Pre-fix parser reproduces all three symptoms; fixed local pipeline persists/displays correct values for all nine references | PASS locally; tests use disposable SQLite, not staging |
| OC03 reruns/ownership | Stable identity; no unintended publication, editorial/manual-copy, application or commercial changes | Local regression exercises correction/repeat on published, pending, archived and draft records, protected metadata and other-provider isolation | PASS locally; actual staging mapping/manual ownership still uninspected |
| OC04 existing staging rows | Backed-up authoritative comparison, dry-run review, controlled correction and public/JobPosting retest | No staging database access, preview/import action, publication action or correction executed | NOT TESTED — P1 blocks public-salary acceptance |
| OC05 mapping/semantic agreement | Correct source ID/ref paths, transforms, per-record period and confirmed salary basis | Actual saved staging mapping/history not inspected; live feed supports decimal-dot text and explicit periods but not inferred gross FTE/OTE semantics | BLOCKED pending operator/provider review |

**SMV-126 status: REVIEW. NO-GO for Orange Career public-salary acceptance** until OC04
and OC05 are closed. Existing staging data remains untouched. Follow the SMV-126
provider-scoped backup/dry-run/ownership procedure; an application deployment alone
cannot correct previously persisted salaries. No new staging or production run is
implicitly authorized by these local tests. Original broader SMV-091 release gates
remain open independently.

Local validation for SMV-126 on PHP 8.3.6: **301 tests passed, 1,914 assertions**
(imports, VNOM/Joobs, compensation, manual copies, public Vacancy index/detail and SEO).
Pint `--dirty --test` and `git diff --check` passed. No public assets or routes changed;
no browser, MySQL or staging acceptance run is claimed.
