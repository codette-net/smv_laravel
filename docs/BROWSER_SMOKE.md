# Browser smoke tests

SMV uses Playwright with Chromium for a compact local critical-path suite. The suite covers
public navigation/search/pagination, candidate and employer account journeys, representative
Filament authorization/operations, raw analytics, responsive breakpoints and core keyboard
behavior. It supplements Pest; it does not replace policy tests, a screen-reader audit or
manual Stripe acceptance.

## Safety and isolation

`npm run test:browser` refuses to reset data unless its runner has set the explicit safety
flag and the database is a `.sqlite` file below `storage/framework/testing`. It then runs
`migrate:fresh` with `AcceptanceDemoSeeder` and adds pagination-only records to that isolated
file. The browser environment uses the Fake payment gateway, array mail, synchronous queues
and blocks requests to every non-local origin. It never targets the configured application
database, Stripe, mail delivery or partner feeds.

Failure screenshots, videos and traces are written below `test-results/`; the optional HTML
report is written to `playwright-report/`. Both paths and the SQLite database are ignored by
Git.

## Setup and commands

Build assets and install the pinned Playwright Chromium browser once:

```powershell
$env:SMV_PHP_BINARY = 'C:\Users\User\.config\herd\bin\php83\php.exe'
npm run test:browser:install
npm run build
```

Run the local suite or one file on Windows:

```powershell
npm run test:browser
npm run test:browser -- tests/Browser/accounts.spec.mjs
```

On Linux, make PHP available on `PATH` or set `SMV_PHP_BINARY`, then use the same npm
commands. No second browser framework or Playwright web server is required; the runner starts
an isolated Laravel server itself.

## Optional read-only staging smoke

The staging project is never reset or seeded by browser automation. After supplying an
approved URL, run only the separate read-only public check:

```powershell
$env:SMV_STAGING_BASE_URL = 'https://vacatures.marketing'
npm run test:browser:staging -- tests/Browser/staging-readonly.spec.mjs
```

This check does not register, authenticate, apply, order, pay, import, cancel or refund. It
may still require the operator to handle Hostinger directory protection. Do not point the
local state-changing command at staging.

SMV-091 audit, 9 December 2026: at release `1ffc30a`, the bare staging command also
selected newer mutating specs (D03). SMV-124 fixes selection with a positive match for
`staging-readonly.spec.mjs`; new local specs cannot silently enter the staging project.
Keep the explicit filename above for clarity. On 12 December, bare staging `--list`
verified exactly one read-only test in one file, without browser launch or a network
request. This does not authorize staging execution. The original dated finding remains
in [the acceptance report](SMV_091_STAGING_ACCEPTANCE.md); commercial, mail, SEO,
hosting and domain-cutover acceptance remain separate.

## Covered browser contract

- Public: homepage, shared navigation, Vacancy search/filter disclosure/clear/pagination,
  Vacancy and Company details, Blog, contact and commercial pages, Vite assets and browser
  runtime failures.
- Candidate: login, registration with non-blocking verification guidance, signed verification,
  forgot/reset-password recovery through an isolated test-only link helper, dashboard,
  Vacancy/Company saves, saved lists, internal Application form/history and guest redirects.
- Employer: employer-first dashboard, package selection, draft creation, all three application
  modes, Order/payment history, available/assigned/active credit states, credit selection and
  approval guidance. Automated payments remain Fake.
- Staff: editor/admin access boundaries, controlled staff-role selection, read-only legacy
  classification, protected super-admin assignment, approval/ranking/package/Order/credit/
  ImportSource surfaces, cancel/refund visibility, raw reporting and CSV download. Destructive
  staff actions are not executed.
- Analytics: an eligible detail GET increments the isolated raw-view count, HEAD does not,
  and an external-apply navigation increments the isolated click count.
- Responsive/keyboard: 320, 375, 768, 1024 and 1440 pixel widths; public menu, search/cards,
  detail/Application pages, employer account/Order/credit pages, overflow, Escape focus return,
  reduced motion and keyboard operation of the custom Company listbox.

### Account authentication completion (SMV-120A)

`tests/Browser/accounts.spec.mjs` prepares a local Chromium scenario for an unverified fixture:
login remains available, resend feedback is visible, a signed verification link confirms the
address and a password-reset round trip ends at login. `tests/Browser/support/auth-link.php`
creates otherwise e-mail-only URLs solely when `APP_ENV=testing` and the database is an isolated
SQLite file below `storage/framework/testing`; it refuses every normal or staging database.
Playwright remains a manual local rerun for this ticket.

### Homepage live-search regression (SMV-072C)

The 27 November 2026 Chrome/Windows acceptance session exposed a gap in the original smoke
contract: the homepage input debounce called `requestSubmit()`, causing a full GET navigation
back to the hero after the tester had scrolled to the Vacancy results. The shared homepage and
`/vacatures` filter now progressively requests the same server-rendered results region after
350 ms. Direct GET URLs and normal no-JavaScript form submission remain the fallback.

`tests/Browser/public.spec.mjs` now exercises the homepage at desktop and 375 px mobile widths.
It records scroll position, types with realistic key delays, verifies matching results without a
main-frame navigation, checks focus/value retention and a small scroll tolerance, clears the
query, and submits with Enter. A delayed first response followed by a newer query verifies that
abort/sequence protection prevents stale results from winning. Keep a manual Chrome/Windows
check on shared staging because the original observation came from that environment.

SMV-121 extends the prepared public regression: a combined place/sector/sort/page URL is
cleared without a document reload, enhanced values and query parameters are emptied, and
browser back/forward restores both states. Existing homepage focus/scroll checks remain the
regression boundary. Category archive and configured contact/hero-link checks use the guarded
acceptance dataset and environment configuration during the manual local run; Playwright is
prepared but is not executed automatically.
The final SMV-121 correction also prepares employer checks for all three compensation choices,
their live wording and a stored edit roundtrip. The public suite checks the unchanged directory
heading/alignment, full-grid-width in-place promotional banner, provider-configured hero/contact/
footer destinations and the existing typed archive/reset/history behavior.

SMV-085 adds a prepared public browser check for `/vacatures/categorieen`, typed archive
breadcrumbs, explicit sector Companies and 375 px overflow safety. Run it locally with:

```text
npm run test:browser -- tests/Browser/public.spec.mjs --grep "category overview"
```

SMV-086 extends the same guarded public spec with Company detail/card Sector links, typed
Vacancy labels, keyboard-safe targets and mobile overflow coverage. Playwright remains prepared
but is not executed automatically.

### Vacancy listing polish regression (SMV-118A)

`tests/Browser/public.spec.mjs` also checks the shared homepage/directory listing contract at
320, 375, 768, 1024 and 1440 px. It verifies vertical keyword/place controls, the responsive
advanced-filter columns, visible native sorting, bounded compact-card widths, truthful compact
salary text, separation between the featured badge and save control, and absence of horizontal
overflow. It then combines a live keyword query with `sort=az`, confirms both parameters remain
in the URL, the sort control keeps focus/value after partial replacement and the document marker
proves that no full-page navigation occurred. Before/after desktop and mobile screenshots are
kept as local review evidence outside the repository; shared staging and the wider production
browser matrix remain manual gates.

### Vacancy detail, publishing and Blog regression (SMV-118B)

`tests/Browser/smv-118b.spec.mjs` verifies the editorial Vacancy description, separate taxonomy
and free-tag groups, accessible LinkedIn/copy controls, shared related-card media and bookmark
layout, Blog latest-article treatment, typed filters, sorting and pagination. It also checks the
Vacancy detail, Company detail and Blog index for horizontal overflow at 320, 375, 768, 1024 and
1440 px and captures desktop Vacancy/mobile Blog review screenshots outside the repository. The
prepared Company pass covers Company-index featured/save presentation, Company-detail social rows,
guest save-login continuation and the authenticated save toggle with the saved-Companies overview.
The employer publishing flow in `tests/Browser/accounts.spec.mjs` additionally verifies that
bold, italic, ordered/unordered-list and heading states update `aria-pressed`/the selected control
and use the visible active styling. It also exercises the shared custom dropdown's expanded border,
keyboard opening and Escape focus restoration; `tests/Browser/public.spec.mjs` verifies that the
public Vacancy filters reuse this control while retaining the native no-JavaScript GET fallback.
The setup adds only deterministic rows to the guarded disposable SQLite browser database; it
never prepares or changes shared staging data.

SMV-088 adds a focused public Blog-detail assertion to `tests/Browser/public.spec.mjs` for
the manual-first acceptance fixture, exact taxonomy fallback and absence of unrelated filler.
It uses the same guarded dataset and requires no browser-only mutation.

### Filament backoffice polish (SMV-118C)

`tests/Browser/staff.spec.mjs` prepares independently executable administrator-only dashboard and
operational-workflow checks for the native operational-attention widgets and captures deterministic review screenshots for the dashboard,
Vacancy table, Orders, placement rights and commercial ranking at a desktop/tablet administration
width. Review, ranking/credit, import, Order, dashboard and tablet scenarios are deliberately
separate, while staff login waits for dashboard DOM readiness rather than the full asset lifecycle.
It remains subject to the same isolated SQLite/Fake gateway guard. SMV-084 prepares a focused
Company edit scenario that adds/removes a Sector, reloads the record and proves the Company
Category remains intact, plus a read-only Vacancy Sector/Function Area control check. These
state changes occur only in the disposable browser database. Run it locally with
`npm run test:browser -- tests/Browser/staff.spec.mjs`.

### Promotional Vacancy banner (SMV-118D)

The deterministic acceptance dataset includes one active banner fixture, one ordinary card and a
future-scheduled banner. Local browser review should verify the active banner at desktop and 375
px widths, its detail/save controls, Company-image fallback, and that a live filtered request
replaces the same results region without duplicates or a full-page navigation. Run the existing
public contract with `npm run test:browser -- tests/Browser/public.spec.mjs`; this ticket does not
run Playwright automatically.

### Shared navigation and scroll-to-top (SMV-118E)

`tests/Browser/public.spec.mjs` prepares coverage at 320, 375, 768, 1024 and 1440 px for
bounded logo dimensions/aspect ratio, responsive navigation, Escape focus return, guest account
dropdown, overflow, and the reduced-motion-aware `Terug naar boven` control. It complements the
existing homepage live-search checks and does not execute automatically. Review desktop and
mobile screenshots after running `npm run test:browser -- tests/Browser/public.spec.mjs` locally.

### Commercial transactional mail (SMV-120B)

The guarded acceptance dataset creates simulated `sent` outbox rows only for `.test` accounts;
it never queues or sends fixture mail. `tests/Browser/staff.spec.mjs` prepares a staff assertion
that a paid Order exposes its **Betalingsbevestiging · Verzonden** audit state. Customer Order,
paid state and placement-right visibility remain covered by the existing account scenarios.
Browser tests do not prove SMTP receipt. Run locally, without real SMTP, using:

```text
npm run test:browser -- tests/Browser/staff.spec.mjs
npm run test:browser -- tests/Browser/accounts.spec.mjs
```

Actual receipt, HTML/plain-text rendering, absolute HTTPS links, sender alignment and optional
operations BCC require a separate controlled staging procedure.

### Commercial lifecycle notifications (SMV-120C)

`tests/Browser/accounts.spec.mjs` prepares an employer-facing check that creates a manual draft,
submits it for review, verifies **In afwachting** in the private Vacancy overview and confirms the
separate public destination of an accepted published fixture. It does not inspect mailboxes or
prove SMTP delivery; Pest owns outbox, refund, BCC, retry and idempotency behavior. Run locally
against the guarded disposable dataset with:

```text
npm run test:browser -- tests/Browser/accounts.spec.mjs --grep "employer submission remains"
```

Do not run the mutating account scenario against shared staging. Complete the controlled SMTP and
publication/refund acceptance procedure in `docs/PAYMENTS.md` with dedicated test recipients.

### Application and shared mail completion (SMV-120D)

`tests/Browser/public.spec.mjs` prepares one guarded mobile scenario for a successful internal
Application, validation failure, Contact submission, accessible success feedback and horizontal
overflow. It uses the disposable database and fake/array mail configuration; it does not inspect
mailboxes or contact SMTP. Run only in the guarded local browser environment:

```text
npm run test:browser -- tests/Browser/public.spec.mjs --grep "internal application and contact forms"
```

Pest owns recipient, outbox, retry, attachment, privacy, BCC, Dutch rendering and replay checks.

### Discovery and SEO regression gate (SMV-089)

`tests/Browser/public.spec.mjs` already prepares the public discovery paths used by this gate:
homepage live search, typed Vacancy archives, category overview, Vacancy/Company detail and
Blog fallback links. The browser pass is intentionally review-only here; run it locally with:

```text
npm run test:browser -- tests/Browser/public.spec.mjs --grep "category overview|typed archive|live search|Blog detail"
```

The focused Pest matrix remains authoritative for canonical/robots metadata, sitemap eligibility,
visibility, typed slug collisions, deterministic related ranking, compensation boundaries and
structured data. No Playwright process or shared database is started by SMV-089.

### Final public UX polish (SMV-122)

Prepared local browser review should cover reactive compensation preview states on the employer
form, password reveal controls on login/registration/reset, customer-friendly payment result copy
and the Company cover/profile transition at desktop and mobile widths. Run focused scenarios only
in the guarded disposable environment:

```text
npm run test:browser -- tests/Browser/public.spec.mjs --grep "company|payment|password"
npm run test:browser -- tests/Browser/accounts.spec.mjs --grep "compensation|password|payment"
```

The Playwright checks are prepared for review and are not executed automatically by SMV-122.

## Remaining manual acceptance

- Screen-reader passes with NVDA/VoiceOver, including announcements, errors and Filament
  dialogs; automated role/label assertions are not a screen-reader audit.
- Visual checks for text overlap, focus visibility, stacking and modal behavior across actual
  phones/tablets and at browser zoom.
- Firefox/WebKit or the production browser matrix; the committed automated engine is Chromium.
- Shared-staging confirmation of the SMV-072C homepage scroll/focus fix in Chrome on Windows.
- Shared staging access/runtime, production-like mail, real Stripe test-mode Checkout/webhooks,
  refunds and live operational imports.
- Staff execution of approval, ranking bulk updates and destructive Order actions remains
  manual; Pest remains the deeper behavioral and authorization authority.

Reproduce a failure with the reported file/grep command. Inspect `test-results` or run
`npx playwright show-trace <trace.zip>` locally; do not commit generated evidence.

### Sales/admin handoff and credit workflow (SMV-123 / SMV-123G)

The guarded browser review may prepare this staff/employer scenario; it is deliberately not run
by ticket automation because it mutates commercial fixture data:

1. Sign in as `editor@smv-acceptance.test` and open `/dashboard/manual-placements`. Confirm the
   label **Handmatige bestellingen**, the editor's own Orders and the Company/package/credit counts.
   An editor must not see an Order created by another sales user.
2. Create a manual Order for the acceptance Company, choose **Standaard** or **Superior**,
   and confirm the immutable unit price, quantity, subtotal, VAT rate/amount, total and **Concept**
   status. Confirm ordered credits equal package quantity times the immutable credits-per-package
   snapshot. On the detail verify the exact pre-release guidance, **Conceptvacatures bekijken** and
   **Nieuwe vacature maken**. The first link filters the Vacancy table to this Company and drafts;
   the second preselects this Company. Neither link associates a Vacancy with the Order.
3. Sign in as `admin@smv-acceptance.test`. Confirm **Te behandelen door beheerder** distinguishes
   **Factuur registreren** and **Credits vrijgeven**, and that Company, Status, invoice and release
   filters work. Register the external invoice and release the credits. Verify Status **Betaling
   openstaand**, invoice **Factuur geregistreerd**, release **Credits vrijgegeven**, and the expected
   number of available credits. Repeat release and confirm no duplicate credits or extra editor
   badge count.
4. Sign in as the Order's creating editor. Confirm the durable navigation badge/filter surfaces
   the available credits and the Company draft list remains scoped to the Company. Verify internal
   invoice reference, payment details and commercial notes are hidden from the editor.
5. On the matching Vacancy detail choose **Credit koppelen**. Confirm the credit summary updates;
   the success message directs Sales to edit and publish. In Vacancy edit, verify the commercial
   credit/status section is near the top and the summary reflects the canonical allocated state.
   Publish directly as editor; confirm public visibility and one activation, without recording
   external payment. Repeated publication must not create another credit or activation event.
6. Verify a draft without an allocated credit shows the Dutch blocking explanation and cannot be
   published by editing its status. Try an unreleased manual agreement and another Company's credit.
   Confirm editor cannot issue invoices, release credits, record payments or open another editor's
   Order. Admin action buttons should explain disabled prerequisites and cancellation must be last.
7. Record an exact external payment reference separately as an authorized admin and verify invoice
   status becomes **Betaling geregistreerd** without Stripe Checkout/retry controls or extra credit.
   Payment registration must not be required for publication.
8. On the Order detail, verify granted/available/assigned/active/other counts and links
   to every credit and assigned Vacancy. On an individual credit detail, verify its source channel,
   source Order and OrderItem, Company, Vacancy, and granted/assigned/activated timestamps. Confirm
   the acceptance `SMV-ACCEPTANCE-CREDIT-STANDARD` is identified by its fixture Payment metadata,
   not by parsing its reference.

Prepared browser coverage also checks Company preselection, handoff states, the editor badge, the
admin queue, draft navigation and fixture-credit provenance. Verify approved import publication,
existing employer moderation, Stripe-paid entitlement and public vacancy visibility/ranking remain
unchanged. Keep this Playwright scenario prepared for review; do not run it as part of SMV-123G.

`tests/Browser/smv-123-publication.spec.mjs` contains role-specific editor/admin scenarios. It is
prepared for review and has not been run.

Run only against the guarded disposable browser database:

```text
npm run test:browser -- tests/Browser/smv-123-publication.spec.mjs
```


### Commercial display polish (SMV-123F — prepared, not executed)

- Admin: open a manual Order with two Standard packages. Check € 189,00 per unit, € 378,00
  subtotal, € 79,38 VAT and € 457,38 total. Compare ordinary Order/Package display and confirm
  historical snapshots remain literal. Verify payment entry still explicitly uses eurocents.
- Check full-width section ordering, short reference heading/status, and distinct Company draft/new
  Vacancy navigation. Financial actions must appear once vertically: invoice, release, payment,
  separated destructive cancel. Use keyboard focus and prerequisite tooltips at each workflow state.
- Editor: internal financial controls/details remain hidden; own Order handoff, Company drafts,
  credit allocation and direct eligible publication still work. Ineligible publication stays blocked.
- Credits: verify deterministic newest-first records and user-selected date sorts, including ties;
  combine status, Company, package, source channel and inclusive date filters. Test available,
  assigned, scheduled, active, expired, reversed and review records. Source fixture detail remains
  distinct from manual invoice provenance. Clearing filters restores all authorized records.
- Review manual Order actionable ordering for both roles, credit counts, toggled release/reference
  columns and compact Dutch dates in the configured timezone. Payment outstanding stays separate.
- At desktop and 375px widths inspect long references, Company/Vacancy names, wrapping, tooltip
  access, table scrolling, full detail values and action keyboard access. No clipped essential actions.
- Check sidebar group/resource order for admin/editor and absence for employer/candidate roles.
  Routes and permission boundaries remain unchanged. No email delivery is introduced (SMV-123H).


### Manual Order operational email (SMV-123H)

Automated mail tests use fakes; no real SMTP or Playwright run is part of this change. Follow the
controlled staging SMTP acceptance in PAYMENTS.md separately. Review both Dutch HTML/plain-text
variants, pending invoice/release wording, released quantity, absence of internal notes/payment
claims, and authenticated detail links as admin, original editor and an unrelated staff account.
Existing SMV-123G in-app badges and SMV-123F layout remain available independently of email delivery.

### Bulk publication and backoffice UX (SMV-124 — REVIEW)

`tests/Browser/smv-124-backoffice.spec.mjs` contains four **local-only** scenarios:

- Admin selects an eligible imported Vacancy, an archived record and an unentitled manual
  draft; confirmation shows one eligible/two blocked, only the eligible record publishes,
  counts and refreshed row states agree.
- Import preview shows five aligned desktop summary cards and two-line titles; status
  filtering waits for the server response, Enter opens details, raw script text stays
  escaped, JSON remains readable and 375 px dark mode has no document overflow. Mobile
  records stack within the screen width; larger tables keep local scrolling.
- Dashboard shows native operational/import/current-save sections; history distinguishes
  zero creates/47 updates, preserves raw snapshot diagnostics and fits mobile detail.
- Editors retain editorial/current-save information without admin bulk publication or
  restricted commercial/import totals.

The fixture preparation runs only after the existing testing-environment/disposable
SQLite guard. It creates a clearly named local upload source, four preview outcomes,
three publication candidates and one synthetic run. It never uses the real VNOM source.
A pre-existing browser setup bug passed invoice date strings to a Carbon-typed action;
that fixture now passes Carbon dates, allowing preparation to finish. No real mail,
payment, feed, account or staging record is touched.

Prepared normal command (requires the pinned Playwright browser to be installed):

```bash
SMV_PHP_BINARY=/usr/bin/php8.3 npm run test:browser -- tests/Browser/smv-124-backoffice.spec.mjs
```

Local evidence, 12 December 2026: **four scenarios passed** using the already installed
Chromium build 1248 through `/tmp/smv124-playwright.config.mjs`, with video disabled.
The pinned build 1243 and its ffmpeg binary are absent on this workstation; initial
attempts stopped on those tooling requirements. No browser/dependency was installed.
Screenshots/traces from the successful check are under `/tmp/smv124-browser-results`;
desktop preview/dashboard and mobile dark preview screenshots were inspected. The
runtime guard blocks cross-origin requests, including stock remote avatar images.
This local evidence does not substitute for pinned-browser/Windows or staging acceptance.

Selection-only checks (no browser/server/network request) confirmed four local scenarios
and exactly one read-only staging scenario:

```bash
npm run test:browser -- tests/Browser/smv-124-backoffice.spec.mjs --list
SMV_STAGING_BASE_URL=https://vacatures.marketing npm run test:browser:staging -- --list
```

Domain/Livewire Pest coverage includes the 100-record ceiling/full batch, mixed/empty/
malformed/expired/missing/deleted selections, editor denial, employer moderation,
manual invoice/release/allocation, stale credits, duplicate activation, late per-record
rollback (including credit events/mail intent), source-lock collision/retry, frozen
confirmation eligibility, accurate preview/history/import totals and bounded save/run
pagination over 120-row datasets. Existing publication, entitlement, missing-source,
admin, import runner and end-to-end subsets also pass: 197 tests / 1,420 assertions in
the focused run, followed by 41 bulk tests / 213 assertions after the final
post-confirmation deletion-count fix. PHP syntax (26 changed/new PHP files), Pint, JS syntax,
Vite build and `git diff --check` pass. See [the review audit](SMV_124_BACKOFFICE_REVIEW.md).

Before accepting on staging, review a real approved selection with the operator, retain
run/deployed-SHA evidence, inspect light/dark/mobile/keyboard behavior on Windows and
check shared-cache locking on the actual database/queue configuration. Do not execute
these mutating browser fixtures against shared staging. SMV-091 remains open for its
separate commercial, mail, SEO, hosting and domain-cutover checks.

### Commercial exposure and banner layout (SMV-125 — REVIEW)

[Audit and implementation contract](SMV_125_COMMERCIAL_RANKING_REVIEW.md). The ticket ID was
unused in the fetched repository backlog/branches; no external issue reservation is claimed.

`tests/Browser/smv-125-ranking.spec.mjs` has three local-only checks using the existing disposable
AcceptanceDemoSeeder database:

- Active Superior has featured styling and outranks a newer ordinary card in Aanbevolen.
  Explicit Nieuwste restores chronological ordering; Deadline/A–Z/Aanbevolen AJAX results agree
  with full reloads and the selected sort remains visible.
- Active banner is the first result and spans the whole result width at 375/768/1440 px. The
  following ordinary grid starts 16 px below it, with no preceding empty cells or overflow.
  Banner DOM order agrees with keyboard focus order. Existing image fallback, links and save
  controls remain intact. Mixed explicit orders have no banner inside a card grid.
- Homepage/directory filters exclude non-matching banners, preserve explicit sort, and reset
  returns to Aanbevolen; invalid sort selects Aanbevolen.

The ordinary pagination fixture copies previously inherited the source's banner/cosmetic flags.
Preparation now clears those fields and the commercial adjustment; fixture 8 is explicitly newer
than the active Superior. Only guarded disposable testing data is changed. Existing delayed-search
abort expectations now use the real default key `aanbevolen`.

Prepared normal command:

```bash
SMV_PHP_BINARY=/usr/bin/php8.3 npm run test:browser -- tests/Browser/smv-125-ranking.spec.mjs
```

Local evidence, 15 December 2026: **3 scenarios passed**, Chromium build 1248 through temporary
`/tmp/smv125-playwright.config.mjs`, video disabled, PHP 8.3. The workstation's installed browser
is newer than the pinned build; no browser/dependency was installed. Sandbox localhost restrictions
required an authorized run outside the sandbox. Screenshots at the three widths are in
`test-results/smv-125-results-{375,768,1440}.png`; desktop/mobile images were inspected. Runtime
guards block cross-origin requests. No staging browser, SMTP, Stripe or feed operation was run.

Six existing public-browser scenarios also pass across focused local runs: directory
search/disclosure/reset/history/pagination, typed archive/detail links/empty state, desktop/mobile
homepage scroll/focus/history, stale-response rejection, and banner links/bookmarks/live filtering.
Their checks now target the enhanced Sector button, the actual detail taxonomy label and URL,
absolute route output, and completed history result replacements before moving forward. These
repairs retain behavioral assertions and do not whitelist additional request failures. Together
with the three new scenarios, **9 local browser scenarios pass**; the whole browser suite was
not run. The build used Node 24.18.0; pinned Windows/Node/browser acceptance remains separate.

Automated verification: **841 Pest tests / 5,581 assertions passed** on PHP 8.3 with a 1 GB
process-only memory limit (the unqualified PHP defaults to 8.5/128 MB and one combined run hit
that limit). The suite includes ranking, all payment/manual-order/credit/publication guards,
filters, pagination, visibility, archives, SEO and admin permissions. New tests also verify missing
benefit snapshots, Company mismatch, no double bonus/equal-score date fallback and zero per-card
benefit/banner queries. PHP syntax, JS syntax, route listing, Pint, Vite build and diff checks pass.

Remaining acceptance: operator-approved staging deployment and read-only review of the original
problem Vacancy's credit/snapshots/adjustments, canonical/noindex output, real MySQL query plans and
latency, Windows/pinned-browser/mobile behavior, actual banner images, bookmarks, keyboard and
screen-reader reading order. Superior snapshots already configured at +20 retain that value;
no historical purchase, credit or cosmetic flag is rewritten. Staff banners have editorial
configuration authority, not a modeled paid banner entitlement. Do not execute mutating fixture
preparation against shared staging. SMV-091 remains the separate release gate.


## Selected legacy migration acceptance (SMV-073A)

The owner chose draft-first. No real import or browser run was executed. Automated
Filament tests cover saving incomplete legacy drafts, editing description/location/URL/
Company/featured/media/taxonomy, preserved edits on reruns, individual admin publication,
editor refusal and the unchanged manual-draft credit guard. See the
[SMV-073A review](SMV_073A_SELECTED_LEGACY_MIGRATION_REVIEW.md).

After a separately approved import into an isolated acceptance environment, verify all
11 selected drafts and private ownerless Companies/placeholders stay absent from public
lists, details and sitemaps. Complete each record directly in Filament. An admin approves
Company visibility and then publication individually, without enabling the import source
or purchasing credits. Check original slugs/dates, sanitized descriptions, annual/monthly
salary, editable featured presentation without ranking entitlement, application journeys
and expiry handling. Do not submit a real application during smoke. Finally verify each
old permalink and single-hop destination to a now-public Vacancy before deploying any
redirect. Drafts are not redirect targets. This checklist authorizes no real import or deploy.

## SMV-127 — Public polish regression

**39 geslaagd**, 1 overgeslagen; Chromium, lokale testdatabase. Command:

    SMV_PHP_BINARY=/usr/bin/php8.3 npm run test:browser -- tests/Browser/smv-127-polish.spec.mjs tests/Browser/public.spec.mjs tests/Browser/accounts.spec.mjs

Includes six new scenarios for both public salary forms, malformed input/live feedback,
place search/keyboard/empty state/native GET fallback, responsive ribbons and 404/header
clearance, plus a deliberately delayed response during focus transfer. Existing account
registration/verification/reset, editor, employer/credit and public regression checks run
against the runner's isolated SQLite database. Missing local direct-contact configuration
causes the existing optional contact-links scenario to skip.

Tests now use actual theme tokens and precise control scopes, match current Company cover
fallback/headings and commercial pagination, and explicitly exercise native/server form
validation. No general request/console-error exemption was added. Only the deliberately
JavaScript-disabled context recognizes CSP-blocked local Vite script requests as expected.
Current Playwright's
Chromium runtime was installed through the existing test:browser:install script; no
dependency or lockfile changed. Screenshots are in test-results/smv-127-*.png.
Physical mobile devices, Safari, Windows and production/MySQL acceptance remain separate.

## SMV-127E — Compensation, sharing and profile feedback

Run the isolated local suite with the repository's existing browser harness:

    SMV_PHP_BINARY=/usr/bin/php8.3 npm run test:browser -- tests/Browser/smv-127e-feedback.spec.mjs

The test-only prepare-smv127e.php requires a testing SQLite database under
storage/framework/testing. It adds separate EUR/hour wage, EUR/hour rate and missing-currency
fixtures without changing the commercial default ranking. A dedicated employer exercises
name/email/signed verification/password changes through the real public forms. Notifications
use arraymail and the existing signed-link test helper; no external mail/payment is invoked.

Check on homepage and /vacatures: wage 44–55 overlaps 44–100; rate stays separate; keyboard
steps preserve exact amounts; crossed bounds move together; 777 expands the hourly slider;
type changes clear amounts; reset and browser Back restore state. Monthly normalization and
no-JavaScript GET remain covered by smv-127-polish.spec.mjs and feature tests.

Blog-related cards exercise the shared logo resolver, focus-visible tooltip, native share and
clipboard feedback with exactly one value for each UTM key. Cancelled sharing stays cancelled;
denied clipboard access offers a focused selectable link. Monthly sliders also run at 375 px
with exact formatted values and expanding bounds. Contact/advertising screenshots
cover 375 and 1440 px, and the blog image link reaches the intended article. Existing public,
account, SMV-118B and SMV-127 tests remain relevant regression checks. Optional production
contact links should be checked after deployment using the existing configured destinations.
