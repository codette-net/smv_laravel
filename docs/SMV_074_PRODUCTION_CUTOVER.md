# SMV-074 — Production cutover and go-live preparation

**REVIEW — 16 December 2026. Recommendation: NO-GO for production cutover.**
This document prepares execution; it does not authorize it. No deployment, database
provisioning/migration, import, Stripe activation, DNS/routing change, commit, merge or
push was performed. Both live systems remain unchanged. All remote mutation commands
below are future operator instructions, to be run only after separate approval.

## 1. Release and evidence boundary

| Item | Recorded value / evidence |
| --- | --- |
| Local application candidate R | `5789647664c45e4fd677ff0c6b6d1d6b1422058b`; existing local `main`, also equals the locally stored `origin/main` ref. No fresh remote Git verification claimed |
| Integration prerequisite | SMV-073 report commit `d32c4a86e775649f354f1c1ff07e2f1e29bcafdd` is an ancestor of main, merged at `fa8a62b`; SMV-073A implementation/review is commit R and is an ancestor of main |
| Working branch | `release/smv-074-production-cutover`, normal branch from clean local main; no worktree or additional checkout created |
| Staging, supplied last inspection | `https://vacatures.marketing`; SSH `u719102608@185.224.138.184:65002`; Laravel root `/home/u719102608/domains/vacatures.marketing/public_html`; CLI PHP 8.5.13; deployed `bd2c153226c005a27d72306fc902e0120e620474`; migrations applied at that inspection |
| Staging deployment customizations | Previously ` M public/resources`, `?? .htaccess`, `?? build/`; Git plus separately uploaded Vite assets. Preserve and inspect these; do not reset, clean, replace links or assume root `build/` is redundant |
| Existing production, supplied last inspection | WordPress, SSH `u478168778@46.202.156.96:65002`; root `/home/u478168778/domains/salesenmarketingvacatures.nl/public_html`; CLI PHP 8.3.37 at `/usr/bin/php`; Composer `/usr/local/bin/composer` |
| Existing backup location | `/home/u478168778/domains/salesenmarketingvacatures.nl/backups`; existing 2025 archives are insufficient for current rollback |
| Access during this review | Read-only noninteractive SSH attempted to each host with strict host-key checking; both rejected authentication: `Permission denied (publickey,password)`. No remote command ran |
| Approved planning choices | Owner selected a separate Laravel root with direct routing to `public/`, conditional on host support and verified reversal; canonical `https://www.salesenmarketingvacatures.nl` |
| Execution identity | Operator must recheck remote main, pin the approved full deploy SHA and artifact hashes after review. If application code changes, repeat acceptance on that SHA; never substitute latest main silently |

Read together: [SMV-073](SMV_073_PRODUCTION_MIGRATION_REVIEW.md),
[SMV-073A](SMV_073A_SELECTED_LEGACY_MIGRATION_REVIEW.md),
[SMV-091](SMV_091_STAGING_ACCEPTANCE.md), [deployment guide](DEVELOPMENT_WORKFLOW.md),
[payments](PAYMENTS.md), [import operations](IMPORT_OPERATIONS.md), [imports](IMPORTS.md),
[SEO](SEO.md), [SEO migration](SEO_MIGRATION.md), [browser smoke](BROWSER_SMOKE.md),
and the SMV-124/125/126 reviews. Current configuration, seeders, migrations, public
entry/rewrite rules, Filament user command, feed fetcher and scheduler were inspected.

Evidence precedence: SMV-091's original tables describe its December 9 release, including
then-failing tests. SMV-073 records those local defects resolved and the owner's later
staging successes. Those are historical observations, not failures to reopen or passes
for R. The supplied host inspection supersedes SMV-073's unknown paths/runtime/SHA, but
does not establish the hosting control, restore or production acceptance gates below.

## 2. Proposed hosting layout and routing decision

Use the approved **clean Laravel production installation with selected data**, on the
existing production server. Do not promote the staging database. Proposed paths below
are reservations to approve, **not observed directories or permission to create them**:

```text
/home/u478168778/domains/salesenmarketingvacatures.nl/
  public_html/                          existing WordPress, kept intact
  backups/                              private current backups + off-host copy
  laravel-production/                   proposed single Laravel application root
    app/, bootstrap/, config/, vendor/, .env, ...
    public/                             proposed production document root
      index.php, .htaccess, build/
      storage -> ../storage/app/public
      resources -> ../resources/images
    storage/app/private/                CVs / private import files, never web-linked
    storage/app/public/                 approved public media
    storage/framework/, storage/logs/
  cutover-private/                      proposed artifacts, evidence, scheduler log
  restore-tests/<run-id>/               proposed isolated restore, no public alias
```

No shared staging disk, DB, key, session or cache. This first installation keeps storage
inside its own root for simpler backup accounting. Future release rotation must explicitly
preserve that storage and DB; it is not permission to replace this populated root.

| Option | Preparation / reversibility | Decision |
| --- | --- | --- |
| Direct domain routing to `laravel-production/public` | Leaves WP tree and DB untouched; save and rehearse old/new virtual-host targets for www and apex | Preferred conditional plan approved for documentation; hosting support still BLOCKED |
| Provider-supported alternate origin/public-only bridge when primary root is fixed | Needs a concrete provider-approved routing design, public path binding, private-file protection and tested reversal; may require another website slot | Fallback for owner selection after host inventory; do not invent `mv`, symlink replacement or proxy commands |
| Put complete Laravel tree in current WP `public_html` and add a root rewrite | Conflicts with preserving WP, mixes entry files/configuration and increases private-file exposure risk | Rejected for this plan; no auto-installer, overlay upload or WP `.htaccess` replacement |

Hostinger's [Laravel guide](https://www.hostinger.com/support/6152127-how-to-deploy-laravel-at-hostinger/)
describes a full-tree `public_html` installation with a forwarding `.htaccess`; it does
not verify this account can bind the main domain to an arbitrary sibling public directory.
Its installer can replace same-name files. Obtain account-specific confirmation before
selecting routing. The repository has only `public/.htaccess`; staging's root rewrite is
a hosting customization, not a production template. Direct `public/` routing still must
execute the reviewed legacy rules in that public file.

### Host/path sheet — complete before any preparation execution

| Required observation | Current state / acceptor |
| --- | --- |
| Host plan, free disk/inodes/quota, candidate root outside every active alias/root and no symlink overlap with WP | BLOCKED; hosting operator |
| hPanel/support control permitting direct `public/` routing, old and new exact targets, save/apply/revert steps and propagation time | BLOCKED; hosting operator + owner |
| www/apex HTTP/HTTPS virtual hosts, certificate SANs/renewal, CDN/proxy/cache rules, current A/AAAA/CNAME/TTL/nameservers | BLOCKED; hosting/SEO operator. Preserve MX, SPF, DKIM, DMARC, CAA and verification records |
| PHP web **and** CLI version/extensions, memory/timeouts, OPcache recycle method | CLI supplied only; web unknown. PHP `^8.3` allows supplied 8.3.37; actual locked-platform check and web/CV/import smoke required. Do not globally upgrade WP's PHP |
| Composer launcher type/runtime, MySQL client/dump paths, DB version/mode/charset/collation, restricted grants | BLOCKED; do not infer from staging PHP 8.5 |
| Existing WP root `.htaccess`, `wp-config.php` location, uploads/external disks, cron/jobs/payment/mail intake | Private operator review; no configuration contents in shared evidence |
| Staging SHA/status/link targets, root rewrite, root `build/` and `public/build` delivery, private-file denials | Supplied prior observations only; preserve differences |
| Production candidate/public/private-backup/artifact/restore paths and runtime ownership | Proposed only; check no public alias exposes siblings or backup files |
| Release, host, finance, SEO/content, mail/import and incident/rollback owners plus deputies | UNASSIGNED; Jos remains temporary import monitor, not final on-call coverage |
| Approved RTO, maximum interrupted intake window, snapshot RPO/change-ledger coverage, retention deadline | UNAPPROVED; measured restore/routing rehearsal required, no assumed zero data loss |

Read-only production inventory for the operator's private terminal; no credential reads:

```bash
ssh -p 65002 u478168778@46.202.156.96
cd /home/u478168778/domains/salesenmarketingvacatures.nl/public_html
pwd -P
/usr/bin/php -v
/usr/bin/php --ini
/usr/bin/php -m
/usr/local/bin/composer --version
command -v mysql mysqldump git tar realpath
ls -ld . ../backups wp-content wp-content/uploads
stat -c '%a %U:%G %n' . .htaccess wp-config.php
readlink -f wp-content/uploads
df -h . ../backups
```

Use SMV-073's read-only staging inventory on the separate staging SSH host; add
`git rev-parse HEAD`, `git status --short --branch`, `readlink -f public/resources`
and private inspection of both build locations. Do not use dirty-tree cleanup as a
deployment prerequisite. Review MySQL grants without sharing credential/host identities.
Confirm web PHP through a protected provider diagnostic and remove it after the check;
never leave public `phpinfo()` output.

## 3. Exact preparation sequence — future approved operator execution only

These are ordered Bash blocks with required variables, not a one-click deployment.
Run each phase separately; inspect output and stop on failure. Paths become executable
only after section 2 is signed. No separate local repository/checkout is needed: build
and package the pinned commit from this repository. hPanel Git deployment is optional;
manual hashed artifacts avoid an unreviewed branch-tip deployment.

### A. Build the pinned application and assets locally

Require a clean approved checkout of R and reviewed dependency locks. Existing installed
dependencies can be used for this review; at execution `npm ci` installs only the locked
set. No dependency is being added by this ticket. Do not copy a workstation `.env`, vendor,
sessions, caches, uploaded files or a local hot file into the package.

```bash
set -euo pipefail
SMV_RELEASE=5789647664c45e4fd677ff0c6b6d1d6b1422058b
test "$(git rev-parse HEAD)" = "$SMV_RELEASE"
test -z "$(git status --porcelain)"
npm ci --ignore-scripts
npm run build
test -s public/build/manifest.json
test ! -e public/hot
SMV_PACKAGE=$(mktemp -d /tmp/smv-074-package.XXXXXX)
git archive --format=tar.gz --output="$SMV_PACKAGE/application.tgz" "$SMV_RELEASE"
tar -czf "$SMV_PACKAGE/assets.tgz" -C public build
git rev-parse HEAD > "$SMV_PACKAGE/RELEASE"
sha256sum "$SMV_PACKAGE/application.tgz" "$SMV_PACKAGE/assets.tgz"
```

Record hashes and manifest entries in private release evidence. Inspect archive members:
only tracked application files and the build are intended; no `.git`, secrets or business
payloads. Transfer those three files to the newly approved private artifact directory,
using `scp -P 65002` to `u478168778@46.202.156.96`; verify both hashes independently
after transfer. Do not upload into WP `public_html`. If hPanel Git is chosen instead,
record repo/branch/deployment SHA, destination and scripts and disable automatic deployment
before it can touch production. A Git deployment directory is not a document-root setting.
[Hostinger Git controls](https://www.hostinger.com/support/1583302-how-to-deploy-a-git-repository-in-hostinger/)
include target directories, deployment history and auto-deployment controls; inspect the
actual account UI and pin R rather than accepting an advancing branch.

### B. Assemble only the approved empty candidate root

First verify backups and routing rehearsal prerequisites in section 6. The operator
sets absolute paths from the signed sheet, archive hashes from A, and the fresh DB identity.
These checks do not replace the alias/symlink containment review.

```bash
set -euo pipefail
umask 077
SMV_DOMAIN_ROOT=/home/u478168778/domains/salesenmarketingvacatures.nl
SMV_WP_ROOT="$SMV_DOMAIN_ROOT/public_html"
SMV_CANDIDATE_ROOT="$SMV_DOMAIN_ROOT/laravel-production"
SMV_PHP=/usr/bin/php
SMV_COMPOSER=/usr/local/bin/composer
: "${SMV_ARTIFACT_DIR:?Approved existing private artifact directory}"
: "${SMV_APPLICATION_SHA256:?Approved application archive hash}"
: "${SMV_ASSETS_SHA256:?Approved asset archive hash}"
: "${SMV_EXPECTED_DATABASE:?New approved Laravel database name}"
export SMV_EXPECTED_DATABASE
test -d "$SMV_WP_ROOT"
test ! -e "$SMV_CANDIDATE_ROOT"
test ! -L "$SMV_CANDIDATE_ROOT"
test "$(cat "$SMV_ARTIFACT_DIR/RELEASE")" = 5789647664c45e4fd677ff0c6b6d1d6b1422058b
printf '%s  %s\n' "$SMV_APPLICATION_SHA256" "$SMV_ARTIFACT_DIR/application.tgz" | sha256sum -c -
printf '%s  %s\n' "$SMV_ASSETS_SHA256" "$SMV_ARTIFACT_DIR/assets.tgz" | sha256sum -c -
mkdir -m 750 "$SMV_CANDIDATE_ROOT"
tar -xzf "$SMV_ARTIFACT_DIR/application.tgz" -C "$SMV_CANDIDATE_ROOT"
tar -xzf "$SMV_ARTIFACT_DIR/assets.tgz" -C "$SMV_CANDIDATE_ROOT/public"
cd "$SMV_CANDIDATE_ROOT"
"$SMV_PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'
```

Before Composer scripts boot Laravel, operator provisions `.env` privately using section 4:
new restricted DB, no production mail/payment/feed egress yet, no cron/HTTP alias,
no staging secrets. Keep `.env` mode 600 with verified PHP-user read access. Do not run
`composer setup`, auto-installers, `composer update` or ignore platform requirements.
Inspect `/usr/local/bin/composer` privately: following commands assume a PHP-compatible
launcher; otherwise use the verified wrapper with proof it invokes the same PHP runtime.

```bash
"$SMV_PHP" "$SMV_COMPOSER" check-platform-reqs --lock --no-dev
"$SMV_PHP" "$SMV_COMPOSER" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
"$SMV_PHP" "$SMV_COMPOSER" check-platform-reqs --no-dev
test -f .env
test "$(stat -c %a .env)" = 600
test ! -f bootstrap/cache/config.php
"$SMV_PHP" <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('production') || filled(config('app.key'))
    || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== getenv('SMV_EXPECTED_DATABASE')
    || Illuminate\Support\Facades\DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->n != 0) {
    throw new RuntimeException('Key generation requires the verified empty candidate and no existing key.');
}
PHP
"$SMV_PHP" artisan key:generate --force
```

Generate a key **once only**, on this fresh, empty installation; stop if a key already
exists or any encrypted data has been written. The operator checks that condition before
the final command. No `--show`, key in shell history or staging `APP_PREVIOUS_KEYS`.
Back up the new key privately before writing encrypted source credentials. Composer's
package-discovery/`filament:upgrade` scripts are expected and may publish assets; validate
them along with Vite. Public code/assets need host-approved readable modes (typically
directories 755/files 644); restrictive extraction umask must not make assets unreadable.
Runtime directories must be writable by the actual PHP user: `storage/app/{private,public}`,
`storage/framework/{cache,sessions,views}`, `storage/logs`, `bootstrap/cache`. Use scoped
permissions after ownership inspection, never recursive 777 or changes to WordPress.

### C. Fresh database and minimal bootstrap

Through hPanel, provision a **new empty MySQL DB and dedicated DB user**, separate from
WP and staging; grants must allow Laravel migrations only on that DB, with no WP/staging
access. Confirm engine/version/SQL mode/utf8mb4/collation/timezone and backup client
compatibility. No real DB was created during this ticket. There is no schema change in
SMV-074: run the existing migration history, including import ownership and manual Order
tables. Empty sources avoid the historical ownership migration's explicit existing-row stop.

Before `migrate --pretend`, verify the chosen DB is empty using a DB-specific private
client option file (mode 600, never source `.env` in Bash). Migration commands can create
the migration repository; even pretend is not assumed purely read-only on a fresh DB.

```bash
: "${SMV_MYSQL:?Verified absolute compatible mysql client}"
: "${SMV_MYSQL_OPTIONS:?Private candidate-only client option file}"
test "$(stat -c %a "$SMV_MYSQL_OPTIONS")" = 600
test "$("$SMV_MYSQL" --defaults-extra-file="$SMV_MYSQL_OPTIONS" "$SMV_EXPECTED_DATABASE" --batch --skip-column-names --execute='SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE();')" = 0
"$SMV_PHP" <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('production') || config('app.debug') !== false
    || config('database.default') !== 'mysql'
    || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== getenv('SMV_EXPECTED_DATABASE')) {
    throw new RuntimeException('Candidate configuration identity check failed.');
}
echo "Candidate identity verified.\n";
PHP
"$SMV_PHP" artisan migrate --pretend --force --no-interaction
```

Review proposed SQL and stop on surprises, then run only against that candidate DB:

```bash
"$SMV_PHP" artisan migrate --force --no-interaction
"$SMV_PHP" artisan migrate:status
"$SMV_PHP" <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('production')
    || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== getenv('SMV_EXPECTED_DATABASE')
    || App\Models\User::query()->exists()) {
    throw new RuntimeException('Fresh bootstrap boundary failed; review before rerun.');
}
Illuminate\Support\Facades\DB::transaction(function (): void {
    foreach (['super-admin', 'admin', 'editor', 'employer', 'candidate'] as $name) {
        Spatie\Permission\Models\Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    foreach (['orders.cancel', 'orders.refund'] as $name) {
        $permission = Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        foreach (['super-admin', 'admin', 'editor'] as $role) {
            Spatie\Permission\Models\Role::findByName($role, 'web')->givePermissionTo($permission);
        }
    }
});
PHP
"$SMV_PHP" artisan db:seed --class='Database\Seeders\ManualPlacementPermissionSeeder' --force --no-interaction
"$SMV_PHP" artisan db:seed --class='Database\Seeders\CategorySeeder' --force --no-interaction
"$SMV_PHP" artisan db:seed --class='Database\Seeders\PackageSeeder' --force --no-interaction
"$SMV_PHP" artisan permission:cache-reset
```

The role-only snippet mirrors existing `RoleSeeder` permissions **without its development
user side effect**; it is a one-time operator bootstrap, not a new application service.
Rehearse it first and review resulting role/permission pivots. `ManualPlacementPermissionSeeder`
is additive, not a permission revocation tool. Taxonomy/tag defaults in `CategorySeeder`
need content approval. `PackageSeeder` uses `firstOrCreate`, so verify persisted catalogue
terms, VAT, quantity, duration, fulfilment and price validity; current config ends
**2026-12-31** and rerunning does not renew prices.

Never run `DatabaseSeeder`, `RoleSeeder`, `AdminUserSeeder`, `DemoSeeder`,
`AcceptanceDemoSeeder`, `CompanySeeder`, `VacancySeeder`, `ImportSourceSeeder`, commercial
fixture seeders or unreviewed Blog seeders in production. General seeders provision/elevate
development accounts or insert demo data; `AdminUserSeeder` can replace a password.

Secure initial access, with an approved real administrator identity and password manager:

```bash
"$SMV_PHP" artisan make:filament-user --panel=dashboard
```

Use interactive name/email and hidden password prompts; never `--password`, default
credentials or secrets in a recorded terminal. This creates a User, **not a staff role**.
Then grant only that newly created, owner-approved account:

```bash
read -r -p 'New approved administrator ID: ' SMV_ADMIN_ID
export SMV_ADMIN_ID
"$SMV_PHP" <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$id = filter_var(getenv('SMV_ADMIN_ID'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (! $app->environment('production') || ! $id
    || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== getenv('SMV_EXPECTED_DATABASE')
    || App\Models\User::query()->count() !== 1) {
    throw new RuntimeException('Initial administrator boundary failed.');
}
$user = App\Models\User::query()->findOrFail($id);
if ($user->roles()->exists()) {
    throw new RuntimeException('Account already has roles; inspect instead of replacing.');
}
$user->assignRole('super-admin');
echo "Initial administrator role assigned.\n";
PHP
"$SMV_PHP" artisan permission:cache-reset
```

Verify account ID/email privately before granting. Log in through the public account flow,
request and complete verification with the controlled SMTP acceptance gate; do not mark
an address verified merely to bypass delivery testing. Verify `/dashboard` access and
employer/candidate denial. Retain recovery access with named custody; no shared passwords.

### D. Selected data, import profiles and legacy drafts

Launch data requires an approved manifest with source/target IDs, owners, slugs, foreign
keys, taxonomy/tag/media pivots, hashes/licences and expected counts. Choose reviewed
recreation via existing Filament UI and supervised import pipeline for genuine VNOM and
Orange Career data. Rehearse identity/slug parity first; any selective DB transfer needs
a separately reviewed extraction/remap method. No ready general selective-export utility
exists, and this runbook does not pretend otherwise.

Exclude test Users, Applications/CVs, Orders/Items, Payments, manual payments, operations,
PlacementCredits/events, webhook events, sessions, resets, cache, jobs/batches/failed jobs,
outbox and raw analytics. Genuine pre-existing commercial agreements need finance's
explicit record ledger and reconciliation, not inferred rights from staging. Default
commercial counts at clean bootstrap are zero. Do not fabricate historical transactions,
run broad paid-Order reconciliation or copy staging and delete apparent fixtures later.

Recreate approved Companies and source/mapping/alias relationships with production actor
IDs. Enter approved source secrets privately under the **new production APP_KEY**;
`ImportSource.credentials` is `encrypted:array`. Do not copy ciphertext or staging key.
The current `app/Imports/SourceFetcher.php` does **not** apply stored authentication to
HTTP requests. An authenticated feed is blocked until separately supported; no credentials
in URLs or logs. VNOM/Orange Career need actual endpoint/profile approval and correct
period/decimal mapping. Follow [SMV-126](SMV_126_COMPENSATION_REVIEW.md), not a blanket
divide-by-100 correction. No source fetch, preview or import is executed by this ticket.

Initially sources inactive/automatic imports off, `review_required` publication and
missing policies, no unapproved snapshot reconciliation. Approve manual execution first,
then cadence/automatic approval separately after safe rerun and visibility checks.
Joobs remains separately gated. Preserve mapped-field versus manual-copy ownership.

SMV-073A's **11 selected legacy Vacancies are optional draft intake after installation**.
The operator follows its separate authorized workflow; no import command is executed here.
Incomplete drafts do not alone block cutover. They must stay private until individual
admin publication/content/Company/application/date review. No fictitious credits/Orders;
no automatic import or redirect activation. Preserve the reviewed
[11 redirect candidates](data/smv_073a_redirect_candidates.csv) and manifest unchanged;
a draft is not a public redirect target.

### E. Storage, assets, caches and candidate inspection

```bash
test -s public/build/manifest.json
test ! -e public/hot
"$SMV_PHP" artisan storage:link
test "$(readlink -f public/storage)" = "$(realpath storage/app/public)"
test "$(readlink -f public/resources)" = "$(realpath resources/images)"
"$SMV_PHP" artisan config:cache
"$SMV_PHP" artisan route:cache
"$SMV_PHP" artisan view:cache
"$SMV_PHP" artisan route:list --except-vendor
"$SMV_PHP" artisan schedule:list
"$SMV_PHP" artisan commercial-mail:status
"$SMV_PHP" artisan queue:failed
"$SMV_PHP" artisan migrate:status
```

Stop on an existing wrong link/file; do not force replacement. Public storage must never
target private CVs/feed inputs. Verify real media contents and database references, not
just symlink existence. Run section 6's integrity checks and record commercial/queue/outbox
counts. Rebuild config cache after every privately approved environment change; recycle
only the reviewed PHP/OPcache scope. No `schedule:run`, dispatch or queue drain as inventory.

## 4. Production environment checklist — no secret values

Check effective cached configuration privately, then record only pass/fail booleans and
references to secret custody, never `config:show`, `.env` contents or signed links.
Preparation starts with no public candidate access, no scheduler and blocked external
side effects. The final column is required before general production intake.

| Configuration | Required production value / verification |
| --- | --- |
| Application | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://www.salesenmarketingvacatures.nl`; `APP_LOCALE=nl`, `APP_FALLBACK_LOCALE=nl`; no preview origin or `/public` prefix |
| Key / DB | Fresh backed-up APP_KEY, separate MySQL DB/user; DB name and grants checked; no staging fallback keys. Check `DB_URL`/connection overrides cannot select another DB |
| Sessions / cache | `SESSION_DRIVER=database`, unique `SESSION_COOKIE=smv_production_session`, `SESSION_DOMAIN=null`, path `/`, `SESSION_SECURE_COOKIE=true`, HttpOnly true, SameSite lax; independent cache/lock backend/prefix. Verify browser cookies/CSRF/login/Stripe return |
| HTTPS | Valid www and apex certificates, renewal, trusted proxy/scheme behavior, path/query-preserving host redirects; no mixed assets or untrusted forwarded-header behavior |
| Mail | `MAIL_MAILER=smtp`, approved host/port/`MAIL_SCHEME`, credentials, From address/name and EHLO; inspect `MAIL_URL` overrides; SPF/DKIM/DMARC and actual controlled inbox delivery. Array/log is isolation only, never SMTP PASS |
| General recipients | Approved `CONTACT_MAIL_TO`, Company application addresses and customer/admin mailboxes; auth verification/reset is synchronous and not stopped by pausing workers |
| Staff notifications | `SMV_MANUAL_ORDER_OPERATIONS_EMAIL` must match a verified authorized admin/super-admin; released-credit mail to original verified authorized staff creator. Empty `SMV_MANUAL_ORDER_SAFE_RECIPIENT` (ignored in production, not a global override); BCC off unless explicitly approved with `SMV_OPERATIONS_BCC_ENABLED` and `SMV_OPERATIONS_EMAIL` |
| Queue/outbox | `QUEUE_CONNECTION=database`, `COMMERCIAL_MAIL_QUEUE=commercial-mail`; attempts 3, retry delay 300s, stale processing 15min unless separately reviewed. No copied intent/recipient snapshots; review pending/processing/failed and queue jobs before sending |
| Scheduler/imports | Exactly one minute cron after approval; `DB_QUEUE_RETRY_AFTER=960`; production source IDs, schedules, mapping hashes, Company/approver IDs, publication/missing/snapshot policies approved separately |
| Stripe | Final `PAYMENT_GATEWAY=stripe`, matching live secret/publishable keys, `STRIPE_LIVE_MODE=true`, production endpoint's signing secret, reviewed API version/event set. Separate explicit activation approval; staging stays test mode |
| Payment isolation before activation | No supported `PAYMENT_GATEWAY=disabled` switch; fake is rejected in production. Keep candidate host-restricted and payment egress blocked, or owner-approved host-level checkout block with tested Dutch feedback. Missing keys alone is not a tested checkout-disable design. Do not expose general sales until live acceptance |
| Catalogue | Persisted package cents/currency/VAT/quantity/duration/benefits and validity approved; `COMMERCIAL_ALLOW_EXPIRED_PRICES` only affects non-production, cannot extend expired production prices |
| Files/media | Local private disk for CVs/imports, public disk URL on production HTTPS; AWS/disk/URL overrides inspected; hashes and licensed media manifest; no staging absolute URLs |
| Logging/errors | Private log destination, retention/rotation/quota and alert recipients; production log level reviewed (normally warning/info), debug/developer tools disabled/unavailable with no-dev install. No CVs, credentials, tokens or full webhook payloads in shared logs. Error reporting availability needs a named owner; no new dependency assumed |
| Domain integrations | Approved contact/social URLs, analytics/consent configuration and preserved Search Console verification; no staging URL in signed/reset/notification/OG/sitemap URLs |
| Indexing | Host access/noindex protects preparation, removed **only on production at approved switch**. Staging keeps application noindex/disallow and host noindex including XML/error/redirect responses |

Stripe destination: `POST https://www.salesenmarketingvacatures.nl/stripe/webhook`.
Subscribe to `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
`checkout.session.async_payment_failed`, `checkout.session.expired`, `refund.created`,
`refund.updated`, `refund.failed` per [PAYMENTS.md](PAYMENTS.md). Public HTTPS callback,
raw-body signature validation, no CSRF/login/Basic Auth barrier on that endpoint. Before
live mode, repeat negative/duplicate/out-of-order/cancel/refund cases in isolated test mode.
After explicit activation approval, a finance-approved legitimate live transaction must
reconcile event/Order/Payment/cents/currency/mode/one credit grant and notification intent.
Never use a test card in live mode or treat the success redirect as payment confirmation.

Final production cron, **proposed literal line only after the above paths are approved**:

```text
* * * * * cd /home/u478168778/domains/salesenmarketingvacatures.nl/laravel-production && /usr/bin/php artisan schedule:run >> /home/u478168778/domains/salesenmarketingvacatures.nl/cutover-private/scheduler.log 2>&1
```

Use hPanel Custom cron / a private reviewed shell script if needed for redirection;
[Hostinger cron troubleshooting](https://www.hostinger.com/support/1583514-troubleshooting-cron-jobs-at-hostinger/)
covers paths, special characters and resource limits. Do not save this line until tested
in isolation and bound to the approved root. Existing schedule runs bounded imports
workers (600s timeout/max, two tries, 15min overlap lock), then commercial-mail (50s max,
30s timeout, three tries), plus UTC analytics pruning. Long imports can delay mail because
scheduled work runs in order; prove capacity and delivery latency under load. Retry-after
must exceed worker timeout; inspect locks, never clear them just to force execution.
Do not add a competing daemon/cron. Observe execution history, queue lag, outbox delivery
and external alert delivery, not merely a saved cron line or dispatch timestamp.

## 5. Preflight GO / NO-GO matrix

Status vocabulary: PASS = executed at the stated boundary; FAIL = observed failure;
BLOCKED = missing prerequisite; NOT TESTED = no execution evidence. Historical local or
owner-reported staging results are **not** R-host or production PASS. Every execution
record must include full deployed SHA, artifact/data-manifest hashes, environment/host,
UTC time, operator, browser/device where relevant, expected/actual, sanitized evidence
location/IDs, severity, acceptor and retest owner. Reset affected results if code,
configuration, source mapping, runtime or approved data changes.

All R candidate-host and production results below are currently **NOT TESTED**, except
explicit BLOCKED prerequisites. Section 10 records this ticket's local verification.

| Gate | Historical evidence | Exact R host acceptance required | Current result / owner / consequence |
| --- | --- | --- | --- |
| G01 release/runtime/data boundary | Prerequisite commits present locally; supplied staging bd2c153 | Approved full SHA/hashes, web/CLI platform, migration ledger, no test-data graph; permissions/tenant denial | BLOCKED; release/host, P0 data or P1 runtime |
| G02 employer registration | Owner reports staging auth/verification success in SMV-073 | Controlled employer register, pending owned Company, no staff role, validation/throttling | NOT TESTED; functional acceptor, P1 |
| G03 verification | Owner-reported staging success | Actual controlled inbox, Dutch HTTPS signed expiry/resend, no account loss on mail failure; negative links on isolated staging | NOT TESTED; mail/functional, P1 |
| G04 login/reset | Historical local browser/Pest coverage | Login/logout/session/CSRF; actual reset mailbox/link/expiry/rate limits; cross-account denial | NOT TESTED; functional, P0 privacy/P1 usability |
| G05 Company creation | Existing local coverage | Owned Company create/edit/logo/public approval, foreign IDs denied; no fixture profiles | NOT TESTED; content/functional, P0 ownership/P1 flow |
| G06 Vacancy publication | Owner reports core staging placement | Valid Company/content/destination/dates; draft/private/expired boundaries; manual/employer/import actor and credit guards; individual legacy approval separately | NOT TESTED; functional/finance, P0 rights/P1 flow |
| G07 public search/filter | Historical local coverage | Home search, taxonomy/place/compensation filters/sort/pagination/reset/history, hidden record exclusion | NOT TESTED; functional, P1 |
| G08 VNOM import | Owner reports import and duplicate-free reruns | Approved production profile/source refs, sanitized preview and supervised execution/repeat on same source, stable IDs/slugs, lifecycle/missing guard | NOT TESTED; import owner, P1 |
| G09 Orange Career import | Owner reports import/reruns | Actual approved XML/profile revision, Company/ref/selection correctness, same-source repeat and visibility safety | NOT TESTED; import owner, P1 |
| G10 compensation | SMV-126 local fix; owner says staging correction good | Saved mapping + representative EUR annual/monthly/decimal values, public text/filter/JobPosting agreement; no FTE/period invention | NOT TESTED; import/SEO, P1 |
| G11 featured/banner ranking | SMV-125 local tests/browser evidence | Active entitlement/one priority, banner-first recommended order, cosmetic flags no grant, explicit sort/pagination preserved | NOT TESTED; commercial acceptor, P0 rights/P1 order |
| G12 manual Orders/credits | Owner-reported core staging success | Invoice/release/allocation/publication/payment independence, roles/foreign-Company negatives, quantity/totals, one grant/activation/payment, audit | NOT TESTED; finance, P0 |
| G13 Stripe test contract | Owner-reported staging success | R isolated test-mode signed event, amount/currency/mode/identity, duplicates/delays/failure/cancel/refund and one fulfilment; retain evidence | NOT TESTED; finance, P0 |
| G14 Stripe live | None | Separately approved live endpoint/config and legitimate transaction reconciliation before general checkout | BLOCKED on live approval; finance, P0 |
| G15 external apply/internal application | Historical local coverage | External destination correct role/HTTPS/query, no accidental submission/billable click; controlled internal CV submission/download authorization and receipt | NOT TESTED; functional/privacy, P0 data/P1 journey |
| G16 notification emails | Verification reported; historical local outbox coverage | Actual controlled auth/reset/contact/application/manual/commercial inboxes, From alignment, correct recipients/BCC boundaries, failed/ambiguous recovery without duplicate finance | NOT TESTED; mail operator, P0 privacy/P1 delivery |
| G17 media | Historical local coverage | Approved logos/photos render on production URLs, file hashes/permissions, synthetic private CV/file denied publicly | NOT TESTED; host/content, P0 private data/P1 assets |
| G18 SEO/redirects | Existing SMV-045 map/rules; local SEO tests | Section 7 crawl, eligible real destinations, canonical/OG/JobPosting/sitemap/robots, both hosts/slash/query statuses, SMV-046 retained evidence | BLOCKED on final inventory/crawl; SEO, P1 |
| G19 HTTPS/security | Supplied host details only | TLS www/apex, redirects, Secure/HttpOnly/SameSite, debug off, private paths denied, host-reviewed security headers verified | BLOCKED on host access/routing; host, P0 |
| G20 scheduler/queue | Existing bounded-worker code | One actual cron, controlled drains, timeouts/locks/lag, imports + mail under load, failed job visibility and monitoring/deputy | BLOCKED on host/config approval; operations, P1 |
| G21 backup restore | SMV-073 synthetic MariaDB only | Current WP and candidate DB/files/media restored in isolated DB/path with hash/count/sample/link checks and measured time | BLOCKED; backup owner, P0 |
| G22 rollback rehearsal | Prepared procedures only | Timed exact route reversal, TLS/cache effects and post-switch Laravel write/event preservation/reconciliation drill | BLOCKED; incident owner, P0 |
| G23 browser/mobile | Historical local Chromium, not current host acceptance | Desktop Chrome/Firefox/Safari, real mobile Chrome/Safari, 320/375/768/1024/1440, keyboard/zoom/menu/filter/upload/auth/checkout journeys | NOT TESTED; browser acceptor, P1 for unusable core flow |

General launch requires every applicable P0/P1 gate closed on the approved candidate and
production-specific gates rechecked at their boundary. No safety waiver for financial
integrity, privacy or un-restorable data. Any capability intentionally deferred needs an
owner-approved, enforced scope restriction and acceptance of that restricted experience;
there is no automatic feature-off assumption. Cosmetic P2 or incomplete private legacy
drafts alone need not block launch. A local green suite is not a GO authorization.

## 6. Backup and restore proof

Use SMV-073 sections 4.1–4.4 for the full guarded snapshot/restore commands; their required
variables must be bound to the **correct host**. For WordPress the now-known bindings are:

```bash
SMV_SOURCE_ROOT=/home/u478168778/domains/salesenmarketingvacatures.nl/public_html
SMV_BACKUP_PARENT=/home/u478168778/domains/salesenmarketingvacatures.nl/backups
```

For Laravel use the approved candidate root, production DB and its own snapshot ID; do
not use staging credentials or SQL against WordPress. Snapshot and restore remain pending:

1. Assign backup/restore owner, RPO/RTO, quota, private access, off-host encrypted storage,
   retention and key custody. Confirm no alias serves backup/artifact/restore directories.
2. Obtain fresh WP DB + files/uploads/plugins/themes + configuration/rewrite rules +
   external upload targets; capture PHP, cron, hPanel routing/TLS/CDN and DNS zone/TTLs
   privately. Preserve mail/verification records. Existing 2025 files are not current proof.
3. Coordinate a consistent snapshot: inventory engines/DDL/writes; transactional dump
   alone is insufficient for MyISAM or concurrently changing files. Agree a brief WP
   intake/editorial/cron freeze and provider-supported snapshot if needed. WP stays
   available until the separately approved cutover window. Capture and reconcile later
   WP applications/customer agreements/content instead of silently abandoning them.
4. For candidate Laravel, quiesce requests and scheduler, drain/wait for in-flight work
   under supervision, capture queued/outbox/provider event state. `artisan down` alone
   does not stop jobs or webhook retries. Snapshot DB, private `.env`/APP_KEY, full code/
   vendor/build, public/private media/runtime links and external targets separately.
5. Use mode-600 DB-specific MySQL option files, passwords off command lines. Retain dump
   errors, table engines, exact counts, SHA-256 inventories; verify hashes after off-host
   transfer. Symlink archives do not include external target contents automatically.
6. Restore **both systems** to new empty DBs with DB-only grants and private new roots,
   never over live WP/staging/candidate. Review dump `USE`/DEFINER/routines/events before
   execution; no source grants/event scheduling. First compare SQL counts without booting.
7. Archived environment/config caches, links, plugins and URLs can still address live
   services. Before booting clones, privately rebind all DB/storage/cache/session/mail/
   payment/feed destinations, disable cron/WP-Cron and block external egress; unlinking
   live targets requires a reviewed clone-only operation. No public clone URL/indexing.
8. Restore WP admin/content/upload samples and critical plugin flows under isolation;
   compare tables/config/media hashes and representative pages. For Laravel run migration
   status, [integrity SQL](sql/smv_073_integrity.sql), then separately review/execute its
   generated count/FK/unique SELECTs; the generator's successful exit is not integrity
   proof. Compare approved manifests, financial sums/credit ownership, polymorphic media/
   JSON references, private CV protection and public asset samples. No orphan/duplicate
   count may remain unexplained. Fresh production DB must also be rehearsed on host MySQL.
9. Rehearse exact old/new routing privately with TLS, cache purge and old WP health,
   including a simulated Laravel registration/Application/Order/provider-event change
   ledger. Record snapshot timestamps, hashes, expected/actual counts, restore start/end,
   route reversal duration, operator, verifier and evidence. Approve measured RTO/RPO.

An archive listing/checksum alone passes only integrity-of-file, not restorability. No
actual host backup/restore or routing rehearsal has passed in this ticket. After launch,
schedule independent Laravel DB/media/key backups and perform another restore check;
retain intact WP for the owner-approved rollback horizon, with no automatic deletion.

## 7. SEO and domain migration checks

Preserve [SMV-045 mappings](data/redirects.csv), `public/.htaccess`, stable public route
patterns and existing regression tests. Nine 301 mappings and the homepage KEEP decision
are recorded; seven exact legacy rules plus generic slash normalization implement them.
The CSV says staging destinations returned 200 historically; this does not certify
redirect delivery or that a fresh DB contains those Blog destinations. Content manifest
must include approved published equivalents before activating those redirect journeys.

SMV-044's broader [legacy inventory](data/legacy-urls.csv) currently contains only its
header; organic/backlink inputs and final high-value URL decisions remain open in backlog.
SMV-046 still lacks retained final crawl acceptance. This is a completeness/evidence gap,
not grounds to rebuild completed redirect/metadata implementation. Keep the two unresolved
editorial article decisions and unverified entity URLs separate. Preserve SMV-073A candidates;
do not redirect legacy jobs to drafts or blanket-redirect retired content to the homepage.

Before cutover, SEO owner retains a current WP crawl/Search Console/backlink baseline,
approves priority URL actions and crawls the exact candidate using production Host/SNI
through an operator-only hosts/preview route. No public DNS change for preview. Check:

- `/`, `/vacatures`, representative current Vacancy details, `/bedrijven` and Company
  details, `/blog` and approved published posts/category/tag routes, category archives,
  pricing/contact/placement routes; meaningful title/description/H1/internal links/OG URLs.
- Self-canonical production HTTPS URLs; pagination self-canonical; search/filter noindex
  and correct clean canonical; drafts/private/expired/future records excluded as designed.
- `/sitemap.xml` dynamically includes only eligible URLs on the canonical origin (no
  regeneration CLI is required); truthful JobPosting compensation/dates and Organization/
  BlogPosting; image URLs and no staging or `/public` leakage.
- Production `/robots.txt` allows public pages and advertises correct sitemap, excludes
  dashboard; no leftover server X-Robots-Tag noindex, auth wall or static robots override
  on indexable pages after switch. Search/auth pages retain their intended noindex.
- Staging remains non-production: HTML noindex/nofollow and robots Disallow `/`, plus
  host protection/noindex covering XML/errors/redirects. Its sitemap has no application
  environment gate; robots alone does not prove XML noindex protection.
- Canonical HTTPS redirects, HTTP/www/apex and slash variants with paths/query strings,
  no loops/chains, correct 200/301/404/410 destinations. Configure host normalization with
  existing legacy rules so high-value combined variants do not acquire avoidable chains.
- Search Console canonical/domain property access and verification retained (DNS/file/meta
  as actually used); restore any file/meta verification absent from a clean installation.
  Same canonical domain means no Search Console Change of Address request. Preserve
  approved analytics and mail DNS records. Submit production sitemap only after verification.

Future staging read-only redirect check, then production **only after switch**:

```bash
python3 tests/Smoke/legacy_redirects.py https://vacatures.marketing
```

```bash
python3 tests/Smoke/legacy_redirects.py https://www.salesenmarketingvacatures.nl
```

Also inspect each noncanonical scheme/host/slash/query variant and header/body metadata;
the smoke script alone does not cover the whole migration crawl. Protect cookie/token
values in evidence. Status-only private-file tests must include actual synthetic private
file URLs, `.env`, `.git/HEAD`, source/lock files, logs, backup archives and private import
inputs; require unavailable/denied, never contents. A directory 403 is insufficient.
Review effective security headers (for example nosniff, framing/referrer policy and approved
HSTS) at hosting and application responses; do not introduce an untested CSP/HSTS policy
that breaks payment/media or the rollback path during cutover.

## 8. Cutover runbook — separate execution approval required

| Step | Operator action and exit condition |
| --- | --- |
| 1 — sign release sheet | Owner names launch commander/deputy, host/DB, finance/mail, import, SEO/content and rollback operators; pins SHA/artifacts/data manifest; signs host topology, RTO/RPO/window and scope. No general intake before applicable G01–G23 gates close |
| 2 — prepare/rehearse | After separate preparation approval, complete sections 2–6 privately; fresh DB, minimal bootstrap, approved data/media, all sources/cron initially off, no outgoing side effects. Run exact-candidate isolated test-mode commercial negative paths and host preview smoke; record matrix results |
| 3 — content and SEO | Freeze approved launch content/catalogue/mappings, retain WP crawl/redirect inventory and SMV-046 candidate crawl. Optional legacy drafts may wait. Resolve missing public redirect destinations before launch |
| 4 — final snapshot/delta | At authorized window, coordinate final WP intake/editorial/cron freeze without destroying WP. Reconcile all post-snapshot WP records with named owners; snapshot WP and candidate with restore-proven procedure; record freeze time, counts, hashes, provider state and route/DNS/TLS originals |
| 5 — GO call | Commander reviews current exact-release evidence, controlled recipients, rollback rehearsal and post-switch data plan. Owner explicitly authorizes domain routing and separately SMTP/jobs/feed/live Stripe changes. Otherwise remain NO-GO with WP serving |
| 6 — switch traffic | Hosting operator applies only the rehearsed document-root/origin change to candidate `public/`, www/apex/TLS and host normalization; DNS unchanged by default on same server. If DNS is actually required, use signed old/new A/AAAA/CNAME/TTL sheet, lower TTL in advance only with approval, preserve mail records, track both origins during caches |
| 7 — public read-only smoke | Remove only production preparation auth/noindex, rebuild reviewed config/cache and scoped OPcache; `artisan up` only if maintenance was used. Keep public writes/checkout behind the rehearsed host gate while checking homepage/list/detail/Company/Blog/assets/private denials, robots/canonical/sitemap/redirects/TLS. P0 or core P1 invokes rollback decision |
| 8 — controlled integrations | Approve real SMTP for controlled accounts; verification/reset/application/contact and commercial outbox test delivered safely. Separately approve live Stripe and public signed callback; legitimate live transaction reconciled before broad checkout. Host gates must allow only this controlled acceptance. No test provider records copied into production |
| 9 — jobs and imports | Review fresh queue/outbox contents and recipients, enable one scheduler, observe bounded worker execution/latency/failures. Approve production source run/cadence independently after supervised preview/import/rerun; do not activate all sources by enabling cron |
| 10 — open intake | Commander accepts immediate production results; lift rehearsed write/checkout gates, note exact UTC opening time and ID/event boundaries. WP stops accepting competing intake/jobs while retained privately for fallback; no two independent live sales/application stores |
| 11 — observe | Execute section 9 immediately/+1h/+24h/+7d. Preserve WP tree/DB/backups and all Laravel post-switch records. No cleanup or retirement until separate approval after rollback horizon |

The exact hPanel apply/revert control and any host write/checkout gates must be attached
and rehearsed before execution. There is deliberately no guessed shell command for changing
document root/DNS, no move of WordPress, and no claim a write-free Laravel mode already
exists. If the provider cannot implement the required isolation, stop for a topology/scope
decision rather than serving an unaccepted writable candidate.

## 9. Rollback and post-launch operations

P0 triggers: data exposure/loss, wrong/duplicate payment or rights, broken HTTPS/auth or
broad outage. Core P1 failures stop opening intake/sales. The named incident commander
records detection time, impact, decision, owner and recovery deadline, then chooses
forward repair versus fallback based on data safety and measured recovery time.

1. **Before switch:** keep WP serving. Stop candidate processes/requests, preserve failed
   state and logs. Correct/rebuild only the isolated candidate after diagnosis. Failed
   MySQL DDL is not assumed transactional; inspect migration/schema state before retry.
2. **After switch, before accepted Laravel writes:** apply the recorded/rehearsed reverse
   document-root/origin action for both hosts, restore only routing settings actually
   changed, purge relevant caches and check WP/TLS/redirects. If DNS changed, restore
   recorded A/AAAA/CNAME/TTL values and test cached routes to both origins. No WP DB
   restore is needed when its preserved installation is intact.
3. **After any accepted Laravel write, live payment or sent message:** first block new
   Laravel writes/checkout through the rehearsed host/maintenance gate, stop new scheduled
   dispatch and wait for/reconcile in-flight jobs. Snapshot **current** Laravel DB,
   public/private media, key/config, queue/outbox, webhook/provider state and logs before
   any restore. Record accepted registrations, Applications/CV hashes, Company/Vacancy
   edits/import runs, Orders/Items/credits/events, Payments/refunds and sent/pending intents
   since freeze. Use event/record IDs/timestamps and amount totals, not only max table ID.
4. Finance reconciles Stripe authoritative events and pending Checkout/refunds against
   preserved Laravel records. Route fallback does not cancel/refund a payment. Preserve
   webhook retries; use a separately tested restricted callback on the preserved Laravel
   origin or explicitly accept provider retry downtime and review/replay individual
   signed events after recovery. Never send provider callbacks to WP, acknowledge/discard
   unknown events or delete event/outbox ledgers to quiet errors.
5. If fallback is selected, reverse traffic to intact WP with Laravel quarantined privately.
   WP cannot represent Laravel registrations/Applications/Orders/credits automatically.
   Assign an owner to every post-switch intake item, customer communication and financial
   obligation; pause conflicting WP sales/intake until that reconciliation is accepted.
   Do not copy candidate PII into WP or silently abandon accepted work. Preserve mail
   sent/ambiguous state; investigate accepted-but-timeout SMTP before resending.
6. For code-only recovery, use a saved compatible Laravel code/vendor/build set while
   preserving live DB/media/key; first launch has no prior production Laravel release.
   For DB recovery, restore to **another empty restricted DB and private root**, inspect
   integrity and reconcile every post-snapshot accepted change/provider event before
   routing. No `migrate:rollback`, fresh/reset, table truncation or in-place blind restore.
7. Verify WP or repaired Laravel routes/TLS/assets/core flows, data obligations and no
   duplicate intake. Record recovery time/loss assessment against approved RTO/RPO;
   reopen only with commander approval and retain incident evidence for review.

### Post-launch checklist and ownership

| Time | Checks / required evidence | Owner |
| --- | --- | --- |
| Immediately before broad intake | Production TLS/security/private denials, public routes/media/mobile, metadata/robots/sitemap/redirects, controlled auth/reset and notifications, authoritative Stripe transaction/credits, cron/outbox/source state | Commander coordinates host, finance, mail, SEO and functional acceptors |
| +1 hour | 4xx/5xx/error rate, response time/quota, payment/event mismatches, queue age/failed jobs/outbox ambiguity, import counts/health, real recipient checks and no competing WP intake | Operations + finance/import deputies |
| +24 hours | Production crawl vs WP/candidate baseline, high-value URL statuses/chains, Search Console verification/sitemap/coverage, analytics/consent, media and compensation samples, daily backups and isolated restore proof | SEO/content + backup + operations |
| +7 days | Indexing/404 trends/landing traffic, recurring imports and mail latency, payment/manual obligations, restoration/reconciliation review, retention/rollback horizon decision | Owner + SEO + finance + operations |

Use `commercial-mail:status`, `commercial-mail:status --failed`, `queue:failed`,
`schedule:list` and import history first. Dispatch/retry/work commands send mail or run
imports: only after destination/cause review, follow the linked operations guides. No
retry-all, queue flush or source-lock deletion. Monitor cron execution and actual mailbox/
provider reconciliation; assign an external alert channel rather than assuming app health
badges email the on-call person. Final names/contact routes remain required on the sheet.

## 10. Review verification and remaining approvals

This section records local execution only. Commands in sections 2–9 were prepared, not
executed on a host. No `.env` was created, read into shared output or modified.

| Local check, application R / documentation branch | Result |
| --- | --- |
| Clean start / prerequisites / normal branch | PASS; both prerequisites integrated as recorded in section 1 |
| Regression suite | PASS: PHP 8.3.6, `php8.3 -d memory_limit=1G vendor/bin/pest --compact`; **947 passed / 6,050 assertions**, 96.56s; isolated in-memory SQLite, array mail, fake payments, synchronous test queue. No host MySQL/SMTP/provider acceptance implied |
| Asset build | PASS: `npm run build`, Vite 8.0.8, local Node 24.18.0; seven manifest entries and referenced files exist; no `public/hot`. Existing installed dependencies used; no dependency added |
| Composer manifest/platform | PASS: PHP 8.3 `validate --no-check-publish` (existing version-constraint warnings) and `check-platform-reqs --lock --no-dev`; local only |
| Browser selector | PASS: staging `--list` selects exactly one read-only test in one file; no browser/network execution |
| Documentation commands/links/diff | PASS: 12 Bash blocks parsed with `bash -n`; four embedded PHP snippets linted with PHP 8.3 (not executed); relative links, manifest references and whitespace checks pass; Pint dirty check passes (no changed PHP) |
| Actual production DB/runtime/mail/live Stripe/restore/routing | NOT TESTED / BLOCKED; SSH authentication unavailable, execution not authorized |

Local temporary logs: `/tmp/smv-074-pest.log`, `/tmp/smv-074-build.log`. Retain sanitized
release evidence in the operator's private store before execution; temporary local logs
are not permanent host acceptance. Final diff is confined to this runbook, BACKLOG and
DEVELOPMENT_WORKFLOW; no runtime configuration, PHP, migrations, markup, redirect CSVs
or Tailwind classes changed.

Remaining human approvals, **not an execution request in this ticket**:

1. Owner + hosting operator approve verified paths, supported routing/apply/revert steps,
   candidate isolation/gates, PHP scope, cron and any Git automation; conditional layout
   approval alone does not pass this gate.
2. Owner/content/import/finance approve exact selected data/media/source/mapping catalogue
   and genuine agreement manifests. No staged test commercial graph or legacy import by
   implication. Separate SMV-073A execution/publication approval later as needed.
3. Backup/incident owner approves fresh restore proof, tested reversal, measured RTO/RPO,
   WP final intake reconciliation, post-switch write/event ledger procedure and retention.
4. Mail/finance/import owners approve production credentials/recipients, SMTP activation,
   legitimate live Stripe acceptance and individual feed automation; no automatic switch.
5. SEO/content and functional/browser acceptors sign exact-candidate matrix evidence,
   priority legacy decisions/crawl, public destinations, mobile flows and indexability.
6. Owner signs final GO, launch window and explicit production preparation, routing/DNS
   (if needed), integration activation and rollback authority as separate execution scope.
   Commit/merge/push also require separate approval.

**NO-GO now:** host-specific routing/runtime/privacy verification, fresh clean production
data/bootstrap rehearsal, exact-release host acceptance, live-integration authorization,
current restore proof, tested reversal and named operational sign-off remain open. No
new observed production defect is asserted. The prepared package is ready for **REVIEW**;
incomplete private legacy drafts alone are not a launch blocker. Stop here.
