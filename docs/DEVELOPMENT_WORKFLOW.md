# Development Workflow — Windows 11 / GitHub / Codex

## Confirmed local environment

The current development machine runs Windows 11 with Laravel Herd, PHP 8.3 and
Node.js 22.15. The application stack is Laravel 13.4, Filament 5.5, Pest 4.5,
Tailwind CSS 4.3, Vite 8 and MySQL.

Codex's sandboxed shell may not inherit the interactive PowerShell PATH. When needed,
use `C:\Users\User\.config\herd\bin\php83\php.exe`; do not infer that PHP is absent
from an unavailable unqualified `php` command.

## Branch model

```text
main
  ↑ feature PRs

feat/*
fix/*
chore/*
```

Feature branches are created from the latest stable `main` and merge back into `main`
after review. The permanent `develop` workflow was retired on 31 October 2026. Do not
delete or synchronize the old branch until its unique commit has been reviewed separately.

## Initial Git setup

From PowerShell in the repository:

```powershell
git status
git remote -v
git branch --show-current
git fetch origin
```

```powershell
git switch main
git pull --ff-only
```

## Start a feature

```powershell
git switch main
git pull --ff-only
git switch -c feat/import-mapping
```

After implementation/review:

```powershell
git status
git diff
git add <intentional files>
git commit -m "feat: add import field mapping"
git push -u origin feat/import-mapping
```

Open PR:

```text
feat/import-mapping -> main
```

## Codex workflow

Start Codex from the repository root so it sees `AGENTS.md` and project files.

The repository audit and SMV-001 foundation stabilization are complete. For later
tasks, use the current backlog item and its relevant architecture documents rather than
rerunning the original audit as an implementation substitute.

For later implementation tasks:

1. create/switch to the feature branch yourself
2. confirm working tree is clean
3. give Codex one scoped task
4. require inspection before implementation
5. review its diff
6. run/test in browser where relevant
7. commit/push only the intended files

## Windows considerations

Prefer repository scripts and PHP/Composer/npm commands already used by the project.

### Hostinger production Composer install

For the first WordPress-to-Laravel launch, follow the
[SMV-074 production cutover runbook](SMV_074_PRODUCTION_CUTOVER.md). It prepares a
separate clean Laravel root/database, preserves WordPress, and gates document-root
routing on account-specific Hostinger verification and a tested reversal. The production
canonical is `https://www.salesenmarketingvacatures.nl`. No staging database promotion,
general seeding, automatic live Stripe activation or production execution is authorized
by that document. Its exact-release acceptance and restore/rollback gates remain open.

Deploy the committed `composer.lock` and run Composer in install mode, not update
mode, so production uses the reviewed dependency versions without rewriting the
lockfile:

```sh
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
```

This still runs Composer's production autoload/package discovery scripts. Do not run
`composer update` on the production host. Laravel Boost is not a production dependency;
developers with Boost installed can run `php artisan boost:update --ansi` explicitly.

Be alert to:

- Windows path separators in ad-hoc scripts
- CRLF/LF noise in Git diffs
- file permission changes that do not apply the same way as Linux production
- symlink behavior (`storage:link`) when moving between Windows dev and Linux hosting
- case-insensitive local filesystem hiding filename-case bugs that break on Linux production

Do not change project naming/casing casually. Production hosting is expected to be Linux/case-sensitive.

## Before every feature branch

```powershell
git switch main
git pull --ff-only
git status
```

Expected: clean working tree.

## Acceptance dataset

For manual acceptance, browser smoke or a disposable dry run, seed the dedicated dataset
explicitly:

```text
php artisan db:seed --class=Database\Seeders\AcceptanceDemoSeeder
```

`AcceptanceDemoSeeder` is guarded to `local`, `testing` and `staging`, uses only synthetic
`.test` accounts and `.invalid` fixture endpoints, and is not called by `DatabaseSeeder`.
Do not run it against production or a shared database. The fixture accounts and scenario
references are documented in `docs/ACCEPTANCE_DATASET.md`.

## Browser smoke suite

The Chromium suite is documented in `docs/BROWSER_SMOKE.md`. It owns a guarded SQLite file
below `storage/framework/testing`, starts its own local Laravel server and must be launched
through `npm run test:browser`; do not reproduce its `migrate:fresh` command manually against
another database. Use `npm run test:browser:install` once per machine and `npm run build`
before release verification. Use `npm run test:browser:staging -- tests/Browser/staging-readonly.spec.mjs`
for the separate read-only public check with `SMV_STAGING_BASE_URL`. At historical release
`1ffc30a`, the bare staging script also selected mutating specs; SMV-124 corrected the
selector, as recorded in SMV-073. Inspect selection with `--list` on the exact candidate
before execution; historical browser results do not pass SMV-074's hosting acceptance.

## Authentication mail acceptance

Local feature tests use `MAIL_MAILER=array` and Playwright creates verification/reset links
only through its disposable-database helper. No automated test should use real SMTP. Production
and staging must set `APP_URL` to the canonical HTTPS origin and configure `MAIL_MAILER`,
`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and
`MAIL_FROM_NAME`; do not commit their values. SMV-120A notifications are synchronous, so they
do not require a queue worker and delivery exceptions do not undo account creation.
Keep `APP_LOCALE=nl` and `APP_FALLBACK_LOCALE=nl` on public environments so Laravel validation,
signed-link errors, throttling pages and notification footer text use the reviewed Dutch files.

Before release, use authorized candidate and employer test addresses to request verification
and password reset, inspect sender/subject/absolute HTTPS link and expiry, verify SPF/DKIM/DMARC,
confirm resend/reset throttling and ensure no token appears in application logs. Exercise an
intentional invalid SMTP configuration on staging to confirm the account remains usable, then
restore and re-cache the reviewed configuration.

## Commercial mail queue on Hostinger

Set `QUEUE_CONNECTION=database`, a reviewed HTTPS `APP_URL`, SMTP variables and the
`COMMERCIAL_MAIL_*` values documented in `.env.example`. Operations BCC is disabled by default;
enable it only with both `SMV_OPERATIONS_BCC_ENABLED=true` and a validated
`SMV_OPERATIONS_EMAIL`. After deployment run migrations and keep the existing once-per-minute
Laravel scheduler cron (`php artisan schedule:run`) active. The scheduler uses overlap locks to
enqueue pending intents and run a bounded, stop-when-empty worker on `commercial-mail`; it does
not rely on a permanent shared-hosting daemon.

Manual inspection and recovery commands:

```text
php artisan commercial-mail:status
php artisan commercial-mail:status --failed
php artisan commercial-mail:dispatch-pending --limit=100
php artisan queue:failed
php artisan queue:retry <failed-job-id>
php artisan queue:work --queue=commercial-mail --stop-when-empty --max-time=50 --timeout=30 --tries=3
```

Do not use `queue:flush` as ordinary recovery. First inspect the outbox and failed job; the
outbox remains the logical delivery ledger even if a queue row is lost. SMTP failure does not
change successful payment or credit state.

The same bounded queue now handles accepted-Application applicant/employer intents and queued
Contact acknowledgments. Application intents remain visible through the outbox status commands;
Contact acknowledgment jobs have ordinary Laravel queue retry only because Contact submissions
intentionally have no durable record. Before release, submit one internal Application and one
Contact request with controlled addresses, verify Dutch HTML/plain-text branding and the optional
CV behavior, and confirm that none of these messages receives the operations BCC. SMTP can accept
a message and time out before SMV records success, so physical exactly-once delivery remains
impossible; retain the durable logical intent and investigate before retrying ambiguous failures.
