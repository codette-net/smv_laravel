# SMV Agent Backlog

## How to use this backlog

This status was reconciled with the repository on 1 October 2026. Status means:

- **DONE** — accepted behavior exists in code and tests.
- **PARTIALLY DONE** — useful behavior exists, but the named acceptance boundary is not complete.
- **NOT STARTED** — no coherent implementation exists yet.
- **OBSOLETE** — superseded and should not be implemented as written.
- **NEEDS REVIEW** — a foundation exists, but business scope must be confirmed before implementation.

Every implementation ticket should retain a focused goal, existing context, requirements,
out-of-scope boundary, acceptance criteria and tests. Do not infer completion from this
document when current code proves otherwise.

## Phase A — Agent readiness / audit

| Ticket | Status | Repository result |
| --- | --- | --- |
| SMV-001 Repository audit and foundation stabilization | **DONE** | Schema/model inconsistencies, authorization, slugs, soft deletes, import identity and baseline tests were stabilized. |
| SMV-002 Documentation sync | **DONE** | Foundation documentation was synchronized; this audit updates later delivery status. |

## Phase B — Recruitment core

| Ticket | Status | Repository result |
| --- | --- | --- |
| SMV-010 Company domain audit/completion | **DONE** | Stable slugs, status/public scope, profile fields, taxonomy, Media Library and factories/tests exist. |
| SMV-011 Company Filament admin | **DONE** | Policy-backed Company CRUD, media and taxonomy administration exist. |
| SMV-012 Public Company page | **DONE** | Slug-bound public profile with media, Organization JSON-LD and public Vacancies exists. |
| SMV-013 Public Company index | **DONE** | Public-only paginated listing, Vacancy counts and featured presentation exist. |
| SMV-020 Vacancy lifecycle audit/completion | **DONE** | `Vacancy::publiclyVisible()` is the canonical lifecycle boundary. |
| SMV-021 Vacancy Filament admin | **DONE** | Vacancy CRUD, taxonomy, typed tags, publication and application destination fields exist. |
| SMV-022 Vacancy listing/search/filter | **DONE** | GET-based search, Company/location/taxonomy filters, deterministic sorting and pagination exist. |
| SMV-022A Vacancy listing visual alignment | **DONE** | Production listing/cards use the Tidy/Mosaic-derived component system. |
| SMV-022B Vacancy taxonomy + Spatie Tags | **DONE** | Five controlled Vacancy taxonomies and flexible Spatie tags are separated. |
| SMV-023 Vacancy detail | **DONE** | Public-only detail, related Vacancies, Company links and JobPosting JSON-LD exist. |
| SMV-024 Application destination/internal flow | **DONE** | External, e-mail and internal modes, validated private CV storage, notification and read-only admin review exist. |

## Phase C — Imports

| Ticket | Status | Repository result |
| --- | --- | --- |
| SMV-030 Import subsystem audit/design | **DONE** | Generic architecture and provider/security decisions are documented. |
| SMV-031 Import sources | **DONE** | Upload/HTTP/API configuration, private uploads, approvals and guarded source access exist. |
| SMV-032 Parser/field discovery | **DONE** | JSON/XML/CSV/XLSX readers, selection, bounded discovery and safe remote fetch exist. |
| SMV-033 Mapping model/backend | **DONE** | Reusable mappings, destination registry, transforms and normalized DTO exist. |
| SMV-034 Filament mapping interface | **DONE** | Discovery, mapping completeness, clear/reset and bounded normalized sample feedback exist. |
| SMV-035 Normalized preview | **DONE** | Multi-record, filtered, remote-capable, side-effect-free preview exists. |
| SMV-036 Validation/failure reporting | **DONE** | Structured validation/resolution outcomes and source-scoped taxonomy aliases exist. |
| SMV-037 Import persistence/update/duplicate handling | **DONE** | SMV-037A/B/C provide provider-scoped atomic upsert, run accounting/history and format parity. |
| SMV-038 Import rerun lifecycle | **DONE** | Safe reruns plus reversible missing/still-missing/restored reporting exist without auto-deletion. |
| SMV-039 First production partner/feed configuration | **DONE** | VNOM is validated through generic configuration and tests; automatic production activation still requires provider identity/mapping approval and operations limits. |
| SMV-126 Import compensation normalization and data quality | **P1 — REVIEW** | [Root cause, source-to-display evidence and remediation runbook](SMV_126_COMPENSATION_REVIEW.md). Owner-supplied Orange Career Indeed XML reproduces the `.00` digit-concatenation defect and reported 100x salaries. Strict major-unit parsing, explicit numeric formats, preview/history diagnostics and mapping-error persistence guards are implemented with VNOM/import regressions. Staging source/mapping and historical rows still require backed-up comparison and separately reviewed correction; no staging data changed. **NO-GO for Orange Career public-salary acceptance pending that evidence.** |

Import execution is synchronous. Queues, scheduling, automatic retries and stale-run
recovery are deliberately not represented as completed functionality.

## Phase D — SEO migration foundation

| Ticket | Status | Repository result |
| --- | --- | --- |
| SMV-040 Current route/SEO audit | **DONE** | Canonical public route and indexability policy established. |
| SMV-041 Metadata/canonical foundation | **DONE** | Shared metadata, Open Graph, robots directives and pagination canonicals exist. |
| SMV-042 Structured data | **DONE** | JobPosting, Organization and BlogPosting JSON-LD exist. |
| SMV-043 Sitemap/robots | **DONE** | Dynamic public-only sitemap and environment-aware robots response exist. |
| SMV-044 Legacy URL inventory import | **NOT STARTED** | Blocked on live crawl/Ahrefs/Search Console/WordPress export input. |
| SMV-045 Redirect implementation/testing | **IN REVIEW** | First verified mappings are implemented. Staging smoke, production host normalization and outstanding URL decisions remain open. |
| SMV-046 Staging SEO crawl/checklist | **NOT STARTED** | Depends on deployable staging plus the redirect/content set. |

## Phase E — Commercial flow

| Ticket | Status | Repository result |
| --- | --- | --- |
| SMV-050 Packages audit/completion | **P0 — DONE** | One editable Package catalogue now supplies public presentation and Order snapshots: Standaard EUR 189/60 days, Superior EUR 398/configurable duration and Maatwerk from EUR 950/quote-only, all net prices approved through 2026-12-31. Configured MVP VAT is 21%; broader tax treatment and fulfilment automation remain outside this ticket. |
| SMV-050B Commercial Vacancy ranking MVP | **P0 — DONE** | Signed Package, Company and Vacancy score inputs, an entitlement-safe SQL score boundary, authorized Filament inline/bulk management and deterministic default public ordering are implemented. SMV-116 now supplies the authoritative active-entitlement package component. Explicit user sorts, visibility, filters, featured state and publication dates remain authoritative. |
| SMV-051 Orders/payments audit/completion | **REQUIRED MVP — REFINED** | Existing Order/OrderItem/Payment schema and models are only a historical foundation. The missing purchase workflow is now split into SMV-110 (Order foundation), SMV-111 (provider-neutral/fake gateway) and SMV-112 (confirmed Stripe integration). |
| SMV-110 Order foundation | **P0 — DONE** | `CreateOrder` provides provider-independent, atomic Order/OrderItem creation with immutable product/price/currency/VAT snapshots, ownership and placement linkage; no gateway integration. |
| SMV-111 Payment gateway abstraction and fake gateway | **P0 — DONE** | Provider-neutral Payment attempts, deterministic Fake pending/success/failure/cancellation outcomes, amount integrity and idempotent confirmation are implemented without network access. |
| SMV-112 Stripe checkout/payment integration | **P1 — DONE** | Hosted Stripe Checkout, signed/idempotent webhook reconciliation, owner-scoped customer Order history and staff payment references use immutable Order snapshots through the SMV-111 gateway boundary. The Fake remains the automated-test provider; authoritative confirmation now enters SMV-116 fulfilment without publishing. |
| SMV-116 Company placement credits and entitlements | **P0 — DONE** | Eligible paid OrderItems grant individually tracked Company credits exactly once from immutable quantity/duration/priority/benefit snapshots. Company-scoped allocation, publication-time activation, expiry, SQL ranking, audit history, recovery command, employer overview, staff inspection and deterministic acceptance fixtures are implemented without bypassing review. |
| SMV-117 Order cancellation, refunds and internal audit | **DONE** | Authorized unpaid cancellation and provider-authoritative complete refunds now use durable audited operations, idempotent reconciliation and fail-closed placement-credit review safeguards. |
| SMV-119 Commerce acceptance UX and role-aware account | **DONE** | Actual Company ownership makes `/account` employer-first while candidate activity remains accessible in the same account. Placement lifecycle counts/blockers, consistent Order/payment badges, Dutch EUR formatting, customer refund/review wording and discoverable staff actions are covered without changing payment, publication or ranking behavior. |
| SMV-123 Sales-assisted Vacancy placements and manual credits | **IN REVIEW** | An authorized admin registers the external invoice and explicitly releases traceable credits; that is the commercial approval. Sales can allocate a released credit to the matching Company’s manual Vacancy and an editor can publish it directly when eligible, without a second admin approval or payment-recording prerequisite. Filament save handlers enforce eligibility; imported publication policies and employer moderation retain their own paths. Role-specific Playwright coverage is prepared but not run. Invoice, payment and credit states remain separate; public invoice checkout, accounting integration and automated collections remain deferred. |
| SMV-123F Filament commercial UX and display polish | **IN REVIEW** | Full-width manual Order detail, visible authorized financial action stack, centralized cents display, SQL credit filters/newest-first sorting, concise dates and ordered sidebar groups. Read-only money audit confirms correct snapshots; no financial mutation. 81 focused Pest tests / 669 assertions pass; PHP syntax, Pint and diff checks pass. Browser review is prepared, not executed. |
| SMV-123H Manual Order operational email notifications | **IN REVIEW** | New manual Orders and first credit releases record separate transactional SMV-120 outbox intents on commercial-mail. Explicit verified admin recipient for new Orders; original verified authorized staff creator for released credits. Recipient snapshots, delivery authorization checks, staging-safe override, logical deduplication and existing retry/status commands. No payment confirmation/BCC/Stripe event. Automated mail is faked; controlled staging SMTP acceptance remains separate. |
| SMV-123G Sales/admin handoff and credit workflow UX | **IN REVIEW** | Existing manual Order/OrderItem/Credit/Vacancy relations are retained. The staff label is **Handmatige bestellingen** while routes and permission IDs remain unchanged. Editors see only Orders created by their staff user, a durable badge/filter for their Orders with available released credits, and Company-scoped Vacancy drafts; admins get a separate invoice/release queue. Status, invoice and release filters distinguish action states. Release remains a separate admin action, allocation remains explicit, and no notification subsystem or Order-to-draft-Vacancy relation is added. Playwright review is prepared but not run. Navigation regrouping, generic money formatting, column clamping and date consistency remain deferred to SMV-123F. |
| SMV-124 Bulk Vacancy publication and Filament backoffice UX | **REVIEW** | [Publication audit and review boundaries](SMV_124_BACKOFFICE_REVIEW.md). Admin-only preflight/confirmation, at most 100 records, locked per-record lifecycle/credit checks and transactions, safe partial results and audit. Explicit imported editorial review is distinct from commercial credits and automatic feed policy. Scoped Filament theme, bounded import preview/history, native SQL dashboard stats and paginated current-save/import tables; restricted totals stay hidden from editors. SMV-123F navigation preserved. No new bulk draft/archive/delete transition, schema or dependencies. Local tests/browser verification recorded in BROWSER_SMOKE.md; no staging execution or deployment. |
| SMV-125 Commercial ranking, featured benefits and banner layout | **P1 — REVIEW** | [Audit/review contract](SMV_125_COMMERCIAL_RANKING_REVIEW.md). Canonical Aanbevolen, SQL active-banner-first then commercial score/date/ID; active credit snapshots supply Superior featured presentation and its existing +20 exactly once. Historical cosmetic flags add no score. Explicit sorts stay authoritative. Shared contiguous card grids/full-width banner siblings preserve DOM order and pagination. No schema, snapshot rewrite, staging mutation or deployment. Local verification and remaining acceptance: BROWSER_SMOKE.md. |
| SMV-121 Pre-release public UX and discovery fixes | **IN REVIEW** | Inclusive employer deadline dates, three type-safe employer compensation choices, allowlisted configurable contact/social links, complete async filter reset and tested sector/function-area detail archives are implemented. The directory header matches `main`; the ranked full-width banner remains in place without result reordering. Playwright and shared staging visual/configuration acceptance remain manual. |
| SMV-118 Promotional Vacancy banner and UI/UX polish | **P2 — IN PROGRESS (manual acceptance)** | SMV-118A through SMV-118E are implemented. Keep the parent open until the prepared browser checks and final manual release acceptance are reconciled; the completed banner remains independent from featured state and automatic Superior fulfilment; SMV-125 adds default banner-first ranking. |
| SMV-052 Employer vacancy-posting flow | **OBSOLETE** | Superseded by the more explicit SMV-078 staged advertising and quick-registration flow; do not implement both. |
| SMV-078 Employer vacancy advertising flow & quick registration | **DONE (stabilized account foundation)** | Guests choose a placement before auth; public login/registration, owned Company onboarding/profile editing, protected Vacancy drafts, preview, pending moderation hand-off and owned Vacancy history exist without payment/publication entitlement. |
| SMV-079 Saved Vacancies | **DONE** | User-owned Vacancy and Company-profile saves, guest auth continuation, public card state and private paginated account lists exist. |
| SMV-080 Candidate application account history | **DONE** | Authenticated Users see only session-linked internal Applications and a deliberate candidate status; current save rankings are aggregate and staff-only. |
| SMV-080B Registration intent journeys | **DONE** | One User/login now presents explicit Werkzoekende and Werkgever registration journeys, resumes saved-content or placement intent safely and keeps authorization ownership-based. |
| SMV-081 Safe rich-text Vacancy and Company descriptions | **DONE** | Employer and Filament editors share a reusable limited editor UI; domain-aware Vacancy and Company boundaries sanitize persistence and public rendering. |

## Phase F — Blog / content

| Ticket | Status | Repository result |
| --- | --- | --- |
| SMV-060 Native Laravel/Filament Blog | **DONE** | BlogPost domain, Filament CRUD, Media Library, public index/detail, SEO and sitemap exist. |
| SMV-061 Blog taxonomy and editorial relations | **DONE** | Typed categories/tags, manual Vacancy/Company relations, archives, JSON-LD and sitemap behavior exist. |
| SMV-062 Operational public Contact flow | **DONE** | The public form validates, rate-limits and honeypot-checks submissions, sends a configurable internal Laravel mail and persists no contact record. |
| SMV-063 Public content and brand integration | **DONE** | The first stakeholder-led content pass, `/adverteren`, real Blog seed content, package presentation and content-status record exist; final approvals remain tracked in `CONTENT_STATUS.md`. |

## Phase G — Polish/release

| Ticket | Status | Exact remainder |
| --- | --- | --- |
| SMV-070 Frontend consistency pass | **PARTIALLY DONE** | Shared public layout, Tidy-derived cards/controls, responsive navigation, homepage filters, Company pages and static pages are aligned. Final client content/visual sign-off remains; premium-card markup has no persisted listing-tier domain yet. |
| SMV-071 Responsive/accessibility pass | **PARTIALLY DONE** | Responsive layouts, labels, focus styles and keyboard hooks exist. SMV-072B adds Chromium evidence at 320/375/768/1024/1440px plus keyboard menu/listbox and reduced-motion checks; manual screen-reader, zoom, real-device and wider browser-matrix evidence remains required. |
| SMV-072 End-to-end smoke tests | **PARTIALLY DONE** | SMV-072B adds a guarded isolated Playwright/Chromium suite for critical public, candidate, employer, staff, analytics, responsive and keyboard paths plus a separate read-only staging command. Keep partial until manual staging, screen-reader/real-device and production browser-matrix checks are retained as release evidence. |
| SMV-072A User roles, account types and authorization consistency | **DONE** | Company ownership/activity now defines public account context, while bounded Spatie staff roles exclusively define panel authorization. The legacy `users.role` value remains read-only compatibility data, User administration prevents arbitrary roles and admin-to-super-admin escalation, and acceptance fixtures include a dual-context account. |
| SMV-072C Homepage live-search scroll/focus regression | **PARTIALLY DONE** | The shared homepage/directory filter now progressively fetches the existing server-rendered result region after 350 ms, preserves scroll/focus, synchronizes history and rejects stale responses. Focused desktop/mobile Playwright coverage was added after the 27 November Chrome/Windows tester report; shared-staging confirmation remains. |
| SMV-073 Migration dry run | **REVIEW — host rehearsal BLOCKED** | [Production migration audit, strategy and SMV-074 handoff](SMV_073_PRODUCTION_MIGRATION_REVIEW.md), 15 December: current fetched main `bd2c153`; 907 local tests pass. Owner confirms staging imports/reruns, salary correction, verification and Stripe success. Separate production server identified; both SSH authentications rejected. Recommends a separate production installation with reviewed data; actual deployment ledger, approved data manifest, verified production paths, timed backup/restore and routing rollback remain blockers. NO-GO for cutover; no remote mutation. |
| SMV-073A Selected legacy Vacancy migration | **REVIEW — draft-first prepared; real import not executed** | Exactly 11 private drafts, ownerless private Companies/placeholders, editable in Filament; incomplete publication data is warnings. Reruns preserve manual edits. Admin approves publication individually without fictitious credits. [Workflow and handoff](SMV_073A_SELECTED_LEGACY_MIGRATION_REVIEW.md). |
| SMV-074 Production cutover and go-live preparation | **REVIEW — production NO-GO** | [Cutover runbook and acceptance matrix](SMV_074_PRODUCTION_CUTOVER.md), 16 December: local main `5789647` includes SMV-073/073A. Clean production DB/minimal bootstrap, conditional separate Laravel root/public routing, environment/integration checks, backup/restore, cutover/rollback and post-launch procedures prepared. Both SSH authentications rejected; host topology, exact-release acceptance, fresh restore/reversal and human sign-offs remain open. No live changes or import. Incomplete private legacy drafts alone do not block launch. |
| SMV-109 Production-like acceptance dataset | **DONE** | `AcceptanceDemoSeeder` provides guarded, synthetic, repeatable role/company/Vacancy/import/history/application/save/click/detail-view fixtures for SMV-072 and SMV-073 without production credentials or partner endpoints. |
| SMV-113 Filament Vacancy application destination reactivity | **DONE** | Filament Vacancy create/edit forms now normalize enum-backed mode state, react immediately across all three modes, validate only the active destination, and restrict active external links to HTTP(S). |
| SMV-075 Prototype/showcase and release-cache cleanup | **DONE** | The intended showcase layout is available as `<x-app-layout>`, useful Tidy/component references remain, obsolete duplicate/onboarding prototypes and tracked conflict artefacts are removed, and `artisan view:cache` succeeds. |
| SMV-076 Public SEO regression hardening | **DONE** | Blog and archive pagination use clean self-canonicals, public metadata is escaped once at the output boundary, indexable static pages are present in the sitemap, and the environment-aware robots path matches the Filament dashboard. |
| SMV-077 Company discovery and filtering | **DONE** | Public-only Company search, one-category filtering, richer reusable cards and the homepage employer banner exist. |
| SMV-077A Dedicated Company category archives | **NOT STARTED** | A future category directory/archive may extend the current in-page single-category discovery without introducing dead routes now. |

## Phase I — Vacancy discovery extension

The evidence and proposed policy for this phase are documented in
`MVP_DISCOVERY_EXTENSION_AUDIT.md`. These tickets are planned, not implemented.

| Ticket | Status | Exact remainder |
| --- | --- | --- |
| SMV-082 Compensation data and normalization contract | **DONE** | Nullable explicit salary basis, normalized admin/import writes and reusable EUR-month-FTE / EUR-hour comparability scopes are implemented without reclassifying legacy rows. |
| SMV-083 Search/filter completion and salary/rate ranges | **DONE** | Homepage and Vacancy listing share primary/secondary GET filters, structured taxonomies and inclusive comparable compensation overlap. |
| SMV-083A Structured province data/filter | **DEFERRED** | Add only after Vacancy has an explicit validated province value; free-text place names must not be guessed into provinces. SMV-114 may provide the normalization/reference layer without replacing `vacancies.location`. |
| SMV-114 Benelux place reference library | **P1/P2 — PROPOSED** | Establish normalized Netherlands/Belgium/Luxembourg place names, aliases and country/region metadata as a reference layer; do not add geocoding, radius search or an immediate foreign-key replacement. |
| SMV-115 Vacancy cover image | **P1/P2 — PROPOSED** | Add an optional Vacancy-specific media asset using existing conventions, with Vacancy image precedence and Company-image fallback where supported. |
| SMV-084 Sector/function-area ownership and administration | **DONE** | Company Sector administration, hardened Vacancy selectors, hierarchy validation and typed import/sync boundaries use the existing Category architecture. |
| SMV-085 Public sector/function-area archives | **DONE** | Combined category overview, editorial copy, accessible breadcrumbs, descendant-aware public counts, sector-linked Companies, archive SEO and sitemap eligibility are implemented and covered by focused tests. |
| SMV-086 Linked public taxonomy labels | **DONE** | Public Company Sector labels now link to typed archives; existing Vacancy labels were verified, and Filament legacy type labels are unambiguous. |
| SMV-087 Relevant Vacancies for Company and Vacancy detail | **DONE** | Visibility-safe, deduplicated relevance and featured ordering are implemented in the shared bounded query service. |
| SMV-088 Blog editorial taxonomy fallback | **DONE** | Manual Blog relations rank first; explicitly selected typed function areas and sectors provide bounded public fallback without filler. |
| SMV-089 Discovery SEO and regression gate | **IN REVIEW** | Archive SEO/sitemap policy and cross-feature regression coverage are implemented; local runtime verification remains required. |
| SMV-122 Final public UX and release polish | **IN REVIEW** | Reactive employer compensation preview, shared password visibility controls, Dutch payment-state copy and scroll-aware Company profile presentation. |

## Next work queue

### Immediate post-SMV-071 queue

The approved commercial implementation order is now:

1. **SMV-050** — completed the configurable package catalogue and approved MVP pricing.
2. **SMV-050B** — completed the focused commercial ranking MVP with an entitlement-safe boundary.
3. **SMV-112** — completed the confirmed Stripe provider integration against the SMV-110/111 boundaries.
4. **SMV-116** — completed paid Company placement credits/entitlements.
5. **SMV-117** — completed the minimal cancellation/refund and internal-audit workflow.
6. **SMV-097A** — completed privacy-minimal Vacancy-detail views, reporting, CSV and retention; retain browser/staging verification as release evidence.
7. **SMV-119** — completed the role-aware commerce acceptance dashboard and operational status presentation.

In parallel, continue the Phase G release gates: finish evidence for SMV-071, implement
SMV-072 browser smoke, complete SMV-044/045 legacy URL inventory and redirects, run the
SMV-046 staging SEO crawl, approve/freeze content, then execute SMV-073 and SMV-074.
SMV-109 is a shared prerequisite for browser and dry-run work. SMV-112/116 now supply the Stripe
payment and paid-placement path; SMV-117 remains the explicit reversal/refund boundary. SMV-118A/B
complete the public listing/detail/publishing/Blog UX round while SMV-118C and the original banner work remain planned;
SMV-114 and SMV-115 remain valuable but less launch-critical.

### A. Functional / MVP

#### SMV-062 — Operational public Contact flow

- **Status:** DONE
- **Result:** `GET /contact` retains the public page and `POST /contact` accepts the short
  general-purpose form through a Form Request. Laravel Mail sends one internal message
  to `CONTACT_MAIL_TO`, using the visitor only as Reply-To. A named limiter and inaccessible
  honeypot provide lightweight protection; success uses POST/redirect/GET and transport
  failures return a neutral message. Contact messages are not stored in the database.
- **Operations:** `.env.example` keeps `MAIL_MAILER=log` for safe local development.
  Production must configure its mail transport, application sender and
  `CONTACT_MAIL_TO`; `CONTACT_RATE_LIMIT_PER_MINUTE` defaults to five.
- **Deferred:** a visitor autoresponder and stronger anti-spam tooling are not required
  unless delivery or abuse data demonstrates a need.

#### SMV-050 — Packages and commercial scope audit

- **Status:** DONE
- **Result:** persisted Package rows are the editable catalogue for public copy, benefits,
  net minor-unit prices, currency, placement count/duration, checkout/quote semantics,
  price validity, VAT configuration and staff-only fulfilment notes. The enum remains only
  the stable placement identifier and safe bootstrap configuration supports fresh/test setups.
- **Approved launch catalogue:** Standaard EUR 189/60 days, Superior EUR 398 with a
  configurable initial 60-day duration, and Maatwerk from EUR 950 through Contact only.
  Prices exclude VAT and are approved through 2026-12-31.
- **Safety:** checkout eligibility fails closed for inactive/expired/tax-incomplete rows in
  production; local/test may explicitly allow expired fixtures. Package selection and Order
  creation grant no right; only authoritative eligible payment creates credits, and payment
  never publishes a Vacancy.
- **Separate boundaries:** SMV-050B owns ranking, SMV-116 owns placement credits/entitlement,
  and SMV-117 owns minimal cancellation/refund handling. Unsupported VAT jurisdictions,
  bundle/subscription products, advertising integrations and quotation management remain
  deferred.

#### SMV-050B — Commercial Vacancy ranking MVP

- **Status:** P0 — DONE
- **Result:** one deterministic database-query commercial score is active for the default
  general Vacancy result ordering without weakening lifecycle or search/filter eligibility.
- **Score:** effective score is the sum of a configurable package score (initial defaults:
  Standaard 0, Superior +20), configurable Company priority and configurable Vacancy override.
  Vacancy overrides may be negative. A package score applies only while the Vacancy has a
  valid active paid placement entitlement; package selection and Order/Payment state alone are
  insufficient. `VacancyPackagePriorityProvider` reads the snapshotted package score through
  the active entitlement validity window while Company priority and Vacancy adjustment remain
  independent.
- **Ordering:** `VacancySearch` applies effective priority after `Vacancy::publiclyVisible()`
  and requested filters for the default homepage/listing result order, followed by publication,
  creation and ID tie-breakers. Any valid explicit user sort keeps its previous ordering.
  Current free-text matching is boolean rather than weighted; ranking cannot bypass it.
- **Administration:** the dedicated policy-protected Filament **Vacatureranking** page provides
  title/reference search, Company/status/package filters, effective sorting, 25/50/100/250
  pagination, immediate bounded inline Vacancy editing and transactional bulk set/add/reset.
  Company administration exposes the single Company priority, and Package administration
  exposes package priority. The application has no active model Activitylog convention to
  extend; ordinary employers/candidates remain excluded. Temporary boost expiry was not needed.
- **Out of scope:** HubSpot, advertisement-channel integration, private advertising-budget
  accounting, entitlement issuance and banners. Public Superior copy may describe increased
  visibility, promotion, advertising and guidance, but must not publish operational budgets.
- **Verification:** configured defaults, paid-Order non-entitlement, positive/negative totals,
  actual public ordering, explicit sorts, filtering, stable pagination, non-public exclusion,
  homepage behavior, Filament operations/authorization, import reruns and manual copies are
  covered. Ranking never writes lifecycle dates, `is_featured` or provider metadata.

#### SMV-110 — Order foundation

- **Status:** DONE
- **Result:** `CreateOrder` supplies the provider-independent Order boundary required by the
  employer placement flow.
- **Scope:** User/employer, Company, Order, one or more OrderItems where appropriate, selected
  advertising product/package, immutable product/price/currency/VAT snapshots, totals, order
  status and a safe relation to Vacancy/placement intent. Historical Orders must remain
  readable from their snapshots even when current Package pricing changes.
- **Dependencies:** SMV-050 decisions and SMV-078 placement intent; review the existing
  Package/Order/OrderItem models before changing schema.
- **Out of scope:** real provider calls, checkout UI and payment webhooks (SMV-111/112).
- **Acceptance:** a purchase creates an auditable Order boundary without reading mutable current
  package price for historical totals; draft/pending/paid/failed/cancelled transitions are
  explicit and entitlement is not granted by unverified client input.

#### SMV-111 — Payment gateway abstraction and fake gateway

- **Status:** DONE
- **Result:** Order/payment workflows are testable without contacting Stripe.
- **Scope:** document a provider-neutral gateway contract and deterministic fake gateway for
  pending, successful, failed, cancelled, duplicate callback/webhook and retry/idempotency
  scenarios.
- **Dependencies:** SMV-110 and approved Order/payment statuses.
- **Out of scope:** selecting or integrating a real payment provider.
- **Acceptance:** payment state changes are idempotent, auditable and cannot double-grant an
  entitlement; feature tests cover every fake outcome and duplicate callback. The fake gateway
  remains available for all automated tests after Stripe is introduced.

#### SMV-112 — Stripe checkout / payment provider

- **Status:** P1 — DONE
- **Result:** owned pending Orders enter hosted Stripe Checkout using immutable OrderItem money
  snapshots. A signed `/stripe/webhook` boundary validates provider mode, internal references,
  amount and currency, then records each Stripe event once and applies provider-authoritative
  success/failure/expiry without trusting browser return routes. Customer Order history and
  retry are available under `/account/bestellingen`; staff can inspect Stripe references on the
  existing Order resource. The Fake gateway remains the deterministic automated-test default.
- **Operations:** credentials, explicit test/live mode and the webhook signing secret are
  deployment inputs documented in `PAYMENTS.md`; no secret or full payload is logged.
- **Out of scope:** changing the provider-neutral fake gateway into a live dependency; SMV-111
  remains the deterministic test boundary. SMV-116 owns fulfilment behind the authoritative
  confirmation boundary rather than duplicating grant logic in Stripe-specific code.

#### SMV-116 — Company placement credits and entitlements

- **Status:** P0 — DONE.
- **Result:** `ConfirmPayment` idempotently grants one Company-owned `PlacementCredit` per
  purchased unit from immutable OrderItem entitlement snapshots. Unique grant/vacancy keys,
  row locks and deduplicated events protect grant and consumption. A linked eligible Vacancy is
  allocated but remains pending; employers may use a compatible unused credit for an owned
  draft instead of creating another Order.
- **Lifecycle:** duration starts at first public Company/Vacancy eligibility, expiry clamps the
  Vacancy boundary, and ordinary edits/reactivation never renew the term. Manual/imported
  publications continue without credits. Active Superior credits supply the snapshotted package
  score in the existing SQL ranking; missing/expired rights supply zero.
- **Operations/UI:** `placements:reconcile-paid-orders` repairs missing grants without webhook
  replay. `/account/plaatsingsrechten` is Company-scoped; Filament inspection is read-only and
  retains grant/allocation/activation history. Acceptance fixtures cover available, pending,
  active Standard/Superior and expired states without fake Stripe events.
- **Deferred:** refund/cancellation reversal is SMV-117. Bundle pricing/subscriptions remain
  unimplemented, while one OrderItem can already issue several separately consumed credits.

#### SMV-117 — Order cancellation, refunds and internal audit

- **Status:** DONE.
- **Goal:** let authorized editors/sales staff and administrators perform permitted commercial
  reversals without treating cancellation and refund as the same operation.
- **Scope:** authorized staff cancel unpaid Orders after any open Checkout Session is safely
  expired, and request complete refunds for the immutable paid amount through the Fake/Stripe
  gateway boundary. `order_operations` audits operator, mandatory reason, amount, timestamps,
  idempotency key, provider reference/outcome and safe reconciliation failures.
- **Safety:** confirmed refunds revoke unused credits once. Allocated or active credits stay
  attached, become unavailable and lose package ranking while an explicit review remains open;
  publication and manual Company/Vacancy priority are not changed. Late valid payment still
  wins over a cancellation and flags the audit operation for review. Partial refunds remain
  deferred.
- **Acceptance:** authorization, state transitions, provider success/failure/idempotency and
  audit evidence are tested; no refund is represented as a local-only successful provider
  outcome.

#### SMV-119 — Commerce acceptance UX and role-aware account dashboard

- **Status:** DONE.
- **Account context:** Company ownership, rather than one assigned role, makes the account
  employer-first. Employers see Company/Vacancy actions, lifecycle statistics, credits and
  Orders first. Users with Applications or saves retain a secondary candidate overview; users
  without a Company remain candidate-first and can start the existing employer onboarding flow.
- **Commerce presentation:** account surfaces use one Dutch money formatter and shared Order,
  Payment and placement status labels/badges. Credit totals distinguish available, assigned or
  scheduled, active and review-required rights. Actual Company approval, Vacancy approval and
  future-publication blockers are explained without changing activation rules.
- **Refund review:** customers see financial refund completion separately from an operational
  placement review. Staff reach existing cancel/refund actions from the Bestellingen list and
  see the next manual review step on Order and placement-right details. Because no universal
  commercial resolution is approved, review-required credits remain pending; the UI never
  reinstates, extends, republishes or changes payment state automatically.
- **Compatibility:** no ranking query, entitlement transition, publication lifecycle, schema or
  payment-provider behavior changed.
#### SMV-118 — Promotional Vacancy banner and UI/UX polish

- **Status:** P2 — IN PROGRESS (manual acceptance); SMV-118A through SMV-118E are implemented,
  while the parent remains open for browser and manual release review.
- **Purpose:** coordinate the consolidated UI/UX round without replacing or weakening the
  originally approved SMV-118 promotional Vacancy banner contract.
- **Workstreams:**
  - **SMV-118A — Vacancy listings, cards and search/filter UX:** DONE. Polishes the shared
    homepage and `/vacatures` container, compact Vacancy card, salary summary, filter layout,
    shared progressively enhanced selects with native GET fallback, sorting placement and badge foundations while preserving commercial order,
    the server-rendered GET fallback and every SMV-072C live-search guarantee.
  - **SMV-118B — Vacancy detail, publishing and Blog UX:** DONE. Vacancy detail uses an editorial
    description panel, brand dividers, separate structured taxonomy/free-tag groups, accessible
    sharing and the shared compact related-card variant on Vacancy and Company detail. Public
    category/tag badges use three restrained colour families; Featured and New use two green
    shades, while red is reserved for errors/danger. The existing rich-text editor exposes active
    heading, emphasis and list state with mutually exclusive active/inactive styling. Blog discovery adds one latest article, typed category/tag
    filters, oldest/newest sorting and deterministic pagination while preserving the existing
    archives, canonical policy and authorization boundary. The final Company pass reuses the
    existing save control in the public Company sidebar, renders configured social links as
    accessible labelled rows, and shows an efficient public-Vacancy count in the Vacancy-detail
    Company sidebar only when it exceeds one; index-card badges retain the shared restrained
    badge treatment.
  - **SMV-118C — Filament backoffice UX:** DONE. Native dashboard widgets now distinguish
    current saves from operational attention: pending Vacancy/Company review, existing commercial
    operation states and placement credits that already require review. Authorized navigation uses
    lightweight pending-record badges; Vacancy and Company tables put established pending review
    records first, then retain deterministic recency ordering. Existing responsive sections,
    full-width rich-text fields, ranking inputs, infolists and policy boundaries are preserved;
    broader staff-browser and manual responsive review remain required.
  - **SMV-118D — Promotional Vacancy banner:** DONE. Existing Vacancies can opt into an optional
    scheduled banner presentation with short text and a single Media Library image. Public results
    render it once in place of the normal card only after the canonical visibility/filter/order
    query; SMV-125 adds default banner-first ordering, preserving explicit sorts, featured state, entitlement, publication and application flow.
  - **SMV-118E — Shared UI follow-ups:** DONE. The shared public header now uses one white,
    brand-bordered responsive surface with bounded logo dimensions, accessible desktop account and
    mobile-menu controls, and an unobtrusive reduced-motion-aware scroll-to-top control. This is
    deliberately separate from SMV-118C and SMV-118D; final manual release acceptance remains.

##### Preserved promotional Vacancy banner contract

- Optional presentation variant of an existing Vacancy, never a new Vacancy type or automatic
  package benefit.
- Admin-managed placement and optional schedule, with an optional banner-specific image and short
  promotional text.
- Full container/grid width where suitable, including `col-span-2` on compatible desktop grids,
  with a responsive mobile presentation and reusable Blade/Tailwind/image conventions.
- Preserve the normal Vacancy detail URL, public visibility, application destination and outbound
  click tracking.
- Keep banner state independent from `is_featured` and Superior entitlement; SMV-125 places active eligible banners first only under Aanbevolen;
  no Package automatically grants banner placement.
- Inactive, scheduled-out or non-public Vacancies never render as banners; ordinary Vacancy cards
  remain ordinary cards.
- Future banner rendering belongs inside the shared replaceable result partial and must preserve
  SMV-072C scroll, focus/caret, URL/history, stale-response and no-JavaScript GET behavior.
- Accessible responsive output and existing detail/application behavior require focused Pest and
  browser regression coverage when the banner work is implemented.

#### SMV-078 — Employer vacancy advertising flow, account foundation and stabilization

- **Status:** DONE (stabilized vertical slice)
- **Result:** `/adverteren` and `/tarieven` lead Standaard/Superior visitors into the
  public `/vacature-plaatsen` flow. Guests choose first, then use the normal Laravel
  `web` guard through `/inloggen` or `/registreren`; the selected enum-backed intent and
  intended destination are retained in the session. Registration creates an employer
  User plus one owned pending Company. A User can own multiple Companies through
  `companies.user_id`; there is no membership/team pivot.
- **Vacancy boundary:** an authenticated owner creates a `draft` manual Vacancy for an
  owned Company, previews it privately, and submits it as `pending`. The flow cannot set
  publication, import identity or featured entitlement. Public visibility continues to
  depend exclusively on `Vacancy::publiclyVisible()`.
- **Packages:** `AdvertisingPackage` is the stable selection identifier; persisted Package
  rows supply editable labels, benefits, prices and structured rules. The
  `vacancies.placement_package` value remains intent only, never an Order, payment or
  entitlement. Maatwerk uses the allowlisted SMV-062 Contact context.
- **Security/SEO:** owner policies and Company-scoped validation protect every private
  Vacancy mutation; auth and wizard pages are `noindex, nofollow`, use clean canonicals
  and are absent from the sitemap. Ordinary employers retain no Filament access.
- **Account/publication:** `/account` is the ordinary authenticated destination, with
  owner-scoped Company profile/media editing and owned Vacancy history. Filament
  publish-now fills a missing `published_at` on transition to `published`; explicit
  future scheduling and historical publication dates are preserved. Deadline is the
  application cutoff and expiry the listing cutoff; both currently end public visibility.
- **Deferred:** SMV-112 owns Stripe checkout/webhooks and a later boundary owns paid
  entitlement fulfilment. Candidate notifications and external/e-mail
  application tracking remain deliberately unavailable.

#### SMV-079 — Saved Vacancies

- **Status:** DONE
- **Result:** authenticated Users of every role can save each public Vacancy once and
  remove it again. Guests continue through the existing login/registration routes and
  the bounded save intent is revalidated before it is completed. General registration
  creates a candidate account without a Company; the Vacancy-placement context retains
  the employer plus pending-Company behavior.
- **Account/lifecycle:** `/account/bewaarde-vacatures` is private, paginated and
  `noindex, nofollow`. Public saves render with the shared cards. A saved record that is
  no longer publicly eligible remains related but exposes only `Niet meer beschikbaar`;
  it can still be removed and does not leak private Vacancy or Company content.
- **Company profiles:** the same role-independent behavior is available on Company
  cards through a separate unique `saved_companies` relationship and the private
  `/account/bewaarde-bedrijven` list. Company and Vacancy saves remain separate domains.

#### SMV-080 — Candidate application account history

- **Status:** DONE
- **Result:** authenticated internal submissions store the session User in the existing
  nullable `applications.candidate_id`. `/account/sollicitaties` lists only that User's
  internal Applications, newest first and paginated. Existing e-mail-only/guest rows
  are not claimed automatically. Workflow states map to deliberately limited candidate
  labels; motivation, contact data, CV paths and internal terminology remain private.
- **Lifecycle:** unavailable, filled, expired, hidden or soft-deleted Vacancy context is
  replaced by a generic unavailable label while the known Application status remains.
  Admins can update only the existing status through Filament; no ATS pipeline was added.

#### SMV-080B — Separate work-seeker and employer registration journeys

- **Status:** DONE
- **Result:** generic `/registreren` first offers `Werkzoekende` and `Werkgever`; both
  use the same `users` table, `web` guard and shared `/inloggen` page. Explicit validated
  context determines form fields, initial classification and continuation. Work-seeker
  registration never creates a Company; employer registration retains pending owned
  Company onboarding and Vacancy-placement continuation.
- **Intent/security:** the bounded registration resolver maps saved Vacancy/Company
  sessions to work-seeker registration and placement sessions to employer registration.
  Context cannot grant Filament access, ownership of an existing Company or arbitrary
  Vacancy management. Roles are not exclusive product identities: employers may save
  and apply, while an existing work seeker may later complete employer onboarding with
  the same User.
- **Engagement:** a staff-only Filament widget aggregates current saves directly from
  the unique Vacancy and Company pivots, including deterministic top-five rankings of
  existing records. No saver identities or counts are exposed publicly. Historical
  save/unsave events and Activitylog integration are deferred until trend reporting is
  an actual requirement.
- **Boundary:** external URLs and e-mail destinations never create fake Applications;
  messaging, timelines, notifications, application claiming and behavioural profiling
  remain outside this ticket.

#### SMV-081 — Safe rich-text Vacancy and Company descriptions

- **Status:** DONE
- **Result:** Vacancy placement and Company profile editing share a progressively
  enhanced limited rich-text editor with a normal textarea fallback and accessible
  Lucide toolbar controls. Filament exposes the same semantic choices. Explicit
  Vacancy and Company domain services use one low-level Symfony HTML Sanitizer policy
  permitting only paragraphs, line breaks, `h2`/`h3`, strong/emphasis,
  ordered/unordered lists and safe links. Model writes and public rendering use their
  corresponding domain boundary; Vacancy imports and preview use the Vacancy policy.
  Legacy rows are defensively sanitized at render time without a destructive rewrite.
- **Boundary:** arbitrary HTML, media, tables, embeds, inline styles/classes and custom
  editor blocks remain prohibited. Metadata and JobPosting descriptions remain plain
  text.

### SMV-120 — MVP Transactional Email & Account Recovery

- **Status:** PLANNED
- **Priority:** P0 — Pre-launch
- **Goal:** Complete essential account recovery, email verification and transactional email communication for the existing SMV MVP.
- **Context:** SMTP transport and the existing mail functionality do not yet cover all account, payment, application and publication workflows.
- **Architecture:** Reuse Laravel's native authentication, Notifications/Mail, existing domain actions, queues and established SMV branding.
- **Safety:** Email delivery failures must never invalidate successful payments, lose placement credits or corrupt application/publication state.
- **Acceptance:** Critical account and commercial emails are sent reliably, without duplicate business-event notifications, and are covered by automated and manual SMTP acceptance.

#### SMV-120A — Account Authentication Completion

- **Status:** P0 — DONE (2026-11-29)
- **Scope:**
    - Laravel-native email verification.
    - Signed, expiring verification links.
    - Resend verification email with rate limiting.
    - Public forgot-password and password-reset flows.
    - Dutch authentication messages and templates.
    - Appropriate login, registration and account navigation.
    - Safe handling of existing and legacy users with unverified email addresses.
    - Preservation of existing candidate, employer and staff authorization.
    - Automated tests for verification, reset, access control and abuse prevention.
- **Acceptance:** New users can verify their email, existing users retain safe access during rollout, forgotten passwords can be reset securely and unverified-account restrictions are explicitly documented.
- **Implemented:** Laravel-native signed verification and password-broker reset flows, Dutch
  notifications/forms, resend/reset rate limits, enumeration-safe reset responses and explicit
  non-blocking rollout guidance. Existing unverified accounts keep public-account access; no
  global `verified` middleware was introduced. Candidate/employer/staff authorization remains
  role-based. Focused Pest coverage and isolated Playwright scenarios cover the critical links.
  Dutch Laravel authentication, password, validation, throttle/error and notification strings
  are provided under `lang/nl`; the focused PHP 8.3 and related authorization suites pass.

#### SMV-120B — Commercial Transactional Emails

- **Status:** P0 — READY FOR REVIEW (2026-11-29)
- **Scope:**
    - Order confirmation after an accepted Order is created.
    - Payment confirmation only after authoritative payment success.
    - Clear package, order reference, paid amount, VAT and placement-right information.
    - Explanation of available, assigned and active placement credits.
    - Durable notification dispatch with idempotency against duplicate Stripe webhooks.
    - Safe retries and failure logging without changing payment or credit state.
    - Production-compatible mail queue processing and scheduling.
    - Dutch customer-facing email templates.
- **Acceptance:** Successful test payments produce exactly one logical payment-confirmation notification per relevant payment event, duplicate webhooks do not duplicate notifications, and mail transport failures do not roll back payments or credits.
- **Implemented:** accepted pending Orders and authoritative paid transitions write one unique
  database-backed notification intent inside their existing transaction. A bounded, dedicated
  `commercial-mail` queue sends Dutch HTML/plain-text confirmations after commit, records
  attempts/sent/failure state and safely recovers retryable or stale processing rows. Order and
  payment messages use immutable snapshots, recipient snapshots and optional validated
  operations BCC. Draft Orders, failed/pending payments and authentication/application mail do
  not enter this BCC path. The remaining SMTP timeout ambiguity is documented; SMV-120C/D stay
  planned.

#### SMV-120C — Commercial Lifecycle Notifications

- **Status:** P1 — IN PROGRESS (2026-11-30)
- **Scope:**
    - Vacancy submission confirmation to the employer.
    - Vacancy publication notification when publication becomes effective.
    - Internal SMV notification for newly paid commercial Orders.
    - Full-refund confirmation after authoritative refund success.
    - Distinction between financial refund completion and placement `requires_review`.
    - Reuse of shared transactional email dispatch and audit conventions.
    - Appropriate event-specific idempotency and retry behavior.
- **Acceptance:** Operational messages follow authoritative lifecycle transitions, do not misrepresent pending states and are not duplicated by retries or repeated webhook events.
- **Implemented for review:** manual employer submission records one pending-moderation
  confirmation; the first effective public-visibility transition records one publication
  confirmation; and provider-authoritative full refunds record one confirmation after placement
  consequences are known. Imported Vacancies, future publication timestamps, ordinary edits,
  pending/failed refunds and unsupported partial refunds remain silent. Existing operations BCC
  is reused instead of creating a duplicate internal paid-Order message. Scheduled publication
  that becomes effective solely through passage of time still needs a later bounded reconciliation
  trigger before it can produce mail at the exact effective moment.

#### SMV-120D — Application Emails & Shared Mail Branding

- **Status:** P1 — DONE (2026-11-30)
- **Scope:**
    - Application receipt confirmation to the candidate when a reliable address is available.
    - Review and improvement of the existing employer `NewApplicationNotification`.
    - Consistent SMV email layout, logo, colors, footer and support details.
    - Appropriate reply-to behavior.
    - Review of the existing contact-form mail and optional sender acknowledgment.
    - Mail previews and focused notification tests.
    - Avoid exposing private applicant data in unnecessary recipients or logs.
- **Acceptance:** Applicant and employer communication is clear and appropriately scoped, existing notifications remain functional, and transactional emails use consistent SMV branding.
- **Implemented:** accepted internal Applications create one durable applicant receipt and one
  employer notification intent in the existing retryable outbox transaction. Applicant payloads
  exclude motivation, phone and CV; employer delivery uses the Company address with owner fallback
  and attaches only an existing private CV. Validation, rollback and external/e-mail apply flows
  remain silent. Application/authentication/contact messages never use operations BCC. The public
  Contact flow keeps its operational mail and adds a queued Dutch sender acknowledgment with a
  short-lived hashed replay guard and no Contact persistence. Custom transaction messages share an
  email-safe SMV layout; Laravel Markdown mail uses Dutch repository-owned header/footer branding.
  Focused Pest coverage passes; guarded Playwright coverage is prepared but not executed. Controlled
  staging SMTP, queue-worker, sender-domain and client rendering acceptance remains a release task.

#### SMV-120 — Infrastructure & Release Acceptance

- Verify SMTP configuration using a controlled test recipient.
- Verify configured sender domain, SPF, DKIM and DMARC.
- Confirm queue connection and actual queue processing on Hostinger shared hosting.
- Ensure pending mail jobs cannot remain indefinitely unprocessed.
- Verify retry, failure and monitoring procedures.
- Use `Mail::fake()` / `Notification::fake()` and isolated test databases for automated tests.
- Never send real emails from acceptance fixtures or ordinary automated test runs.
- Test real delivery separately on staging with authorized test accounts.
- Review Stripe sandbox branding separately from transactional email presentation.
- Record any invoicing or credit-note obligations separately; an email confirmation is not automatically a tax invoice.
- Keep welcome campaigns, vacancy alerts, newsletters and expiry reminders outside this MVP ticket.

### B. Content / public site

#### SMV-063 — Public content and brand approval pass

- **Status:** DONE (first content round)
- **Result:** the public homepage, employer proposition, package presentation, About,
  Contact, Blog introduction, Company introduction, navigation and footer now use a
  coherent Dutch content layer. Eight supplied articles are seeded idempotently with
  native Blog taxonomy and Media Library covers.
- **Remaining approvals:** final commercial, historical, reach, testimonial and image
  decisions are listed in `CONTENT_STATUS.md`; none are presented publicly as facts.

#### SMV-077 — Company discovery and filtering

- **Status:** DONE
- **Result:** `/bedrijven` supports public-only search across useful Company profile
  fields and exactly one typed Company category through shareable GET state. A compact
  category browser uses one grouped public-Company count query, pagination preserves
  filters and featured priority remains deterministic.
- **Presentation:** reusable Company cards now use a left-aligned contained logo or
  deterministic letter fallback, safe plain-text introduction, public Vacancy aggregate,
  typed category context and the existing asynchronous circular save control. A reusable
  Tidy-derived employer logo strip immediately follows the homepage hero and contains
  only real public Company records.
- **Out of scope:** speculative taxonomies, geocoding and a separate frontend stack.

#### SMV-077A — Dedicated Company category archives

- **Status:** NOT STARTED
- **Scope:** decide whether `/bedrijven/categorieen` and
  `/bedrijven/categorie/{slug}` add sufficient visitor and SEO value beyond the existing
  `/bedrijven?category={slug}` discovery flow. No placeholder or dead public route ships
  before that decision.

#### Later content/discovery ideas (not committed MVP scope)

- Vacancy of the day/week/month and employer of the month.
- More prominent stage and traineeship discovery when the data supports it.
- Job alerts/newsletter and function/career landing pages for Accountmanagement, Sales
  and Marketing.
- Additional employer/recruitment content and possible expansion beyond the Netherlands.

#### SMV-044 — Legacy URL inventory import

- **Status:** NOT STARTED
- **Why now:** technical SEO is ready, but launch cannot safely preserve legacy equity without real exports.
- **Scope:** import crawl, Ahrefs, Search Console and WordPress URL data into the documented CSV inventory and assign KEEP/301/410/NOINDEX/MERGE decisions.
- **Dependencies:** external exports and content decisions.
- **Acceptance:** every high-value URL has an approved destination/action; no blanket homepage redirects; sensitive exports stay out of Git.

### C. Release / cleanup

#### SMV-076 — Public SEO regression hardening

- **Status:** DONE
- **Why now:** later Blog pagination and static public pages were added after the completed SEO foundation.
- **Result:** the Blog index now follows the existing page-1-clean/page-2+-self-canonical policy and discards unrelated query parameters. Shared title, description, robots, canonical and Open Graph output is escaped exactly once; structured JSON-LD keeps its dedicated safe encoder. `/over-ons`, `/tarieven` and `/contact` are documented and included as public indexable sitemap entries. Production robots now excludes the actual `/dashboard` panel path; non-production remains fully blocked.
- **Dependencies:** none for this technical correction; final copy and brand approval remain in SMV-063.
- **Acceptance:** page 1/page 2 canonical tests pass, stored titles cannot break head markup, and every indexable static route has a documented sitemap decision.

#### SMV-075 — Prototype/showcase and release-cache cleanup

- **Status:** DONE
- **Why now:** `artisan view:cache` failed on unrouted showcase views using a layout that contained anonymous-component syntax in the wrong directory.
- **Result:** restored that existing layout as the compileable `<x-app-layout>` component; retained `/tidy-html`, `resources/views/pages/component/`, the Tidy job references and supporting components; removed only proven-unreferenced onboarding/duplicate prototypes and two tracked conflict copies. Debug logging and the non-functional Vacancy bookmark were removed, and the account menu now delegates dashboard visibility to `User::canAccessPanel()`.
- **Dependencies:** none.
- **Acceptance:** `view:cache`, the frontend build and full functional test suite pass; no routed production view was removed; every removed view/artefact was proven unreferenced or byte-identical to a retained reference.

#### SMV-071 — Responsive and accessibility completion

- **Status:** PARTIALLY DONE
- **Why now:** custom navigation/listbox/filter interactions now exist on every major public route.
- **Scope:** keyboard, focus, screen-reader names/state, reduced motion, mobile overflow and inactive-action audit; fix only verified issues.
- **Dependencies:** stable SMV-070 markup.
- **Acceptance:** critical public flows are keyboard-usable at mobile/desktop breakpoints and documented accessibility checks pass.
- **SMV-071 audit evidence (20 November 2026):** the shared header now labels mobile navigation,
  restores focus to the mobile trigger and account trigger after Escape, and gives the mobile
  menu button an explicit button type. The shared custom listbox now preserves its server-side
  hidden value and moves focus to the selected option (or first option) when opened with click,
  Enter, Space or either arrow key. The public stylesheet applies a reduced-motion policy to
  transitions and animations. These boundaries are covered by
  `tests/Feature/AccessibilityRegressionTest.php`; the related public, account and interaction
  feature suites remain green apart from one existing homepage assertion that depends on an
  outdated section-order assumption. Browser-level keyboard/screen-reader checks at 320/375/768/
  1024px and desktop were not available in this environment, so the ticket remains PARTIALLY DONE.

#### SMV-109 — Production-like acceptance dataset

- **Status:** DONE
- **Goal:** provide safe, reusable data for manual acceptance, browser smoke, import and
  monitoring scenarios, outbound-click reporting and future Order/payment testing. This is
  not a substitute for unit-test factories.
- **Scope:** representative candidate, employer, editor, admin and super-admin Users;
  multiple Companies; manual and imported Vacancies across draft/pending/published/archived/
  expired/filled states; internal/e-mail/external application modes; saves and internal
  Applications; ImportSources; import history with missing/reappearing cases; outbound-click
  history; reporting rows; and Orders once SMV-110 exists.
- **Safety:** disposable or clearly non-production records only. Never include production
  credentials, real partner secrets or copied personal data.
- **Dependencies:** stable factories/seeders and the Phase G staging acceptance plan.
- **Acceptance:** `AcceptanceDemoSeeder` is explicitly invoked, refuses production, uses stable
  `.test` accounts and `.invalid` fixture endpoints, reruns without multiplying deterministic
  records, and is documented in `docs/ACCEPTANCE_DATASET.md`. It supports named browser
  scenarios, import monitoring/recovery checks and the SMV-073 dry run without modifying
  production data. Future Order/payment fixtures remain SMV-110/111 scope.

#### SMV-113 — Fix Filament Vacancy application destination reactivity

- **Status:** DONE
- **Goal:** make the Filament Vacancy create/edit form react immediately to application-mode
  changes.
- **Verified cause:** edit hydration supplies the enum-cast `ApplicationMode`, while the form's
  visibility and required closures only matched raw string values.
- **Acceptance:** internal mode exposes only internal behavior; external mode exposes and
  validates an external URL; e-mail mode exposes and validates an e-mail destination; new and
  existing forms update immediately; inactive destination fields do not validate stale values.
- **Result:** create/edit transitions are covered by focused Filament tests; the existing public
  placement and application destinations remain unchanged.
- **Out of scope:** changing the public placement flow or application-domain semantics.

#### SMV-072 — Critical-path end-to-end smoke suite

- **Status:** PARTIALLY DONE
- **Why now:** feature tests are broad, but release confidence also needs browser-level route and interaction coverage.
- **Scope:** homepage search, Vacancy filtering/detail/application, Company/Blog navigation, admin login and one import preview/run/history happy path.
- **Dependencies:** SMV-062 and SMV-075 preferably complete; SMV-109 supplies the reusable
  roles, records and lifecycle states for deterministic browser scenarios.
- **Implemented:** SMV-072B provides the repeatable local Playwright/Chromium suite described
  in `BROWSER_SMOKE.md`, with guarded SQLite reset, deterministic fixtures, failure traces and
  an optional non-mutating staging command.
- **Acceptance remaining:** retain a clean full browser/Pest run, then complete manual shared-
  staging, screen-reader/zoom/real-device and production browser-matrix evidence. Real Stripe
  test-mode, destructive staff actions and live imports remain separate manual checks.

#### SMV-072C — Homepage live-search scroll and focus regression

- **Status:** PARTIALLY DONE; implementation and regression coverage are ready for review,
  while shared-staging Chrome/Windows confirmation remains.
- **Observation:** on 27 November 2026 an external tester scrolled to the homepage Vacancy
  search and typed a query in Chrome on Windows. The debounced handler submitted the normal GET
  form through `requestSubmit()`, so every settled query replaced the whole document, returned
  the viewport to the hero and destroyed input focus.
- **Resolution:** the one shared homepage/directory filter keeps its server-rendered GET fallback
  and existing `VacancySearch` query, but JavaScript-enhanced sessions request and replace only
  the existing results partial. The 350 ms input debounce preserves focus/caret and scroll,
  pushes successful query state into browser history, handles back/forward, announces result
  counts and aborts/ignores stale responses.
- **Tests:** focused Playwright checks cover desktop and 375 px mobile search, clear and Enter,
  absence of document navigation, scroll tolerance, focus/value retention and an overlapping
  delayed response. Feature tests cover both fragment endpoints and the no-JavaScript GET form.
- **Out of scope:** result/card redesign, a second search query implementation, changed public
  routes or SMV-118 banner presentation.

#### SMV-073 — Production-like migration dry run

- **Status:** REVIEW — preparation complete; actual-host rehearsal BLOCKED.
- **Review:** [Production migration review and SMV-074 handoff](SMV_073_PRODUCTION_MIGRATION_REVIEW.md).
  Strategy A/B, approval-dependent retention, environment/service isolation, gated
  backup/restore/forward-migration/rollback procedures, read-only integrity SQL and
  acceptance matrix are prepared. Current local suite: 907 passing tests. Owner-reported
  staging success is retained separately from missing release/host evidence. Both server
  authentications rejected. Supplementary synthetic MariaDB dump/restore, two forward
  migrations, FK/unique checks and baseline DB recovery pass; no actual deployment
  baseline restore, production change or GO claimed.
- **Why now:** verifies migrations, private/public storage, seed policy and import runtime before cutover.
- **Scope:** disposable production-like environment, backup/restore rehearsal, migrations, builds, representative feed run and rollback/incident notes.
- **Dependencies:** hosting/staging details, SMV-044/045, approved content and the SMV-109
  production-like acceptance dataset.
- **Acceptance:** timed repeatable runbook with verified data/media/import integrity and named rollback owner.

#### SMV-073A — Selected legacy Vacancy migration

- **Priority/status:** P0; REVIEW, draft-first workflow prepared; real import NOT EXECUTED.
- **Owner decision:** import exactly 11 selected records as drafts; complete Companies,
  location, URLs, media, taxonomy and publication review later in Filament.
- **Result:** default dry-run; explicit admin execution creates drafts only. New Companies
  are private and ownerless; unresolved employer relationships use labeled private stubs.
  No credits/accounts/commercial records, automatic publication or fabricated content.
- **Protection:** strict CSV/identity/sanitization, durable source mappings, per-row
  transactions, no duplicate records or overwriting manual edits on rerun. Individual
  admin publication reuses the edit form without weakening the manual-vacancy credit guard.
- **Handoff:** [SMV-073A workflow](SMV_073A_SELECTED_LEGACY_MIGRATION_REVIEW.md), simplified
  manifest, warning report, recovery and redirect candidates. The supplied CSV now plans
  11 drafts with warnings and zero blockers; zero real domain/audit records were written.

#### SMV-074 — Production cutover and go-live preparation

- **Status:** REVIEW — production cutover NO-GO pending operational evidence and approval.
- **Review:** [Production cutover runbook](SMV_074_PRODUCTION_CUTOVER.md), 16 December 2026;
  normal branch `release/smv-074-production-cutover` from clean local main `5789647`,
  with SMV-073 and the draft-first SMV-073A integrated.
- **Prepared scope:** separate clean Laravel installation/DB, selected data boundary,
  account-safe minimal role/taxonomy/catalogue bootstrap, secure initial admin access,
  hashed code/Vite artifacts, environment/mail/Stripe/import/queue checks, exact-release
  acceptance matrix, backup/isolated restore, reversible cutover, post-write rollback
  reconciliation, SEO and post-launch monitoring. No application/schema/UI changes.
- **Planning decisions:** owner selected canonical `https://www.salesenmarketingvacatures.nl`
  and conditional direct routing to a separate Laravel `public/`, preserving WP's tree/DB.
  Account-specific Hostinger support and exact apply/revert steps remain unverified.
- **Evidence:** supplied staging SHA `bd2c153`/PHP 8.5.13 and production WordPress
  paths/PHP 8.3.37 retained as prior inspection evidence; both read-only SSH authentications
  rejected in this review. Historical owner-reported staging success is distinguished
  from untested exact-candidate/production checks. SMV-044/045 rules preserved; outstanding
  high-value inventory and SMV-046 crawl evidence are tracked without rebuilding them.
- **Acceptance:** host/path/routing sheet, approved data/media/source/catalogue manifest,
  fresh restore proof and timed reversal, named owners/RTO/RPO, all applicable P0/P1
  exact-release checks, production indexability and separate live-integration/cutover
  authorization. General seeders/test commerce are excluded. Incomplete private SMV-073A
  drafts alone do not block launch; actual import/publication remains separately authorized.
- **Dependencies:** SMV-044–046 evidence, SMV-062/063 content approval, SMV-071–073,
  integrated SMV-073A handoff and SMV-109 isolated acceptance support.
- **Boundary:** stop at REVIEW; no commit/merge/push, deployment, DNS/routing change,
  real database modification, live Stripe activation or actual import.

### I. Vacancy discovery extension

#### SMV-082 — Compensation data and normalization contract

- **Classification/status:** MVP — DONE.
- **Result:** the eight existing amount/currency/period fields remain canonical and nullable
  `salary_basis` adds `gross_fte`, `gross_offered_hours` and `unknown`. Filament and the
  employer flow reject new zero/negative/reversed manual ranges; imports normalize known
  currency/period/basis values and turn zero endpoints into null with a warning.
- **Comparability:** `Vacancy::withComparableMonthlySalary()` requires EUR + month +
  `gross_fte` and a valid positive one- or two-sided interval. The hourly-rate equivalent
  requires EUR + hour. These scopes deliberately do not imply public visibility.
- **Out of scope:** currency conversion, assumed hours, bonus/commission percentages,
  package entitlement and bulk guessing/backfill.
- **Existing data:** no basis is inferred or backfilled. Existing null/unknown, zero,
  unsupported-currency and unsupported-period rows remain stored and non-comparable until an
  editor or trusted source contract explicitly reviews them.
- **Acceptance:** ambiguous rows remain unknown; minimum/maximum ordering and enum values are
  validated at every write boundary; salary and rate can still coexist; imports preserve
  warnings instead of guessing.
- **Tests/verification:** fixed, one-sided, equal, reversed, negative and zero bounds;
  currency/period/basis mismatches; import warnings; manual and Filament persistence; public
  labels and JobPosting output.
- **Documentation:** `DATA_MODEL.md`, `IMPORTS.md`, `IMPORT_DESIGN.md`, `MVP.md` and this audit.
- **Next:** SMV-083 may add filtering by composing public visibility with these comparability
  scopes. No filter parameters or range matching were added here.

#### SMV-083 — Search/filter completion and salary and hourly-rate range filtering

- **Classification/status:** MVP — DONE.
- **Goal/evidence:** extend shared `VacancySearch` so homepage and `/vacatures` support two
  amount inputs plus an explicit monthly/hourly mode. Existing shared GET filters, debounce,
  collapsible homepage panel, reset and pagination are reusable.
- **In scope:** `vergoeding`, `bedrag_van`, `bedrag_tot`; inclusive overlap for one/two/fixed
  bounds; Dutch validation; active chips; combined filters; page reset/query preservation.
- **Out of scope:** slider, currency conversion, salary sorting and ambiguous compensation.
- **Dependencies:** SMV-082 comparability contract.
- **Acceptance:** monthly salary never matches hourly rate; unknown values are excluded only
  with an active amount; equal boundaries match; homepage results stay on `/`; search and
  “Wis filters” remain visible.
- **Tests/verification:** minimum-only, maximum-only, equal endpoints, fixed/one-bound rows,
  negative/non-numeric/reversed input, period/currency/basis mismatch, combined taxonomy and
  Company filters, pagination state and homepage parity.
- **Documentation:** `MVP.md`, `FRONTEND.md`, `DATA_MODEL.md`, `SEO.md`.
- **Result:** keyword and place remain visible on both surfaces; secondary filters are grouped
  behind an accessible, state-preserving disclosure with a count and same-page reset. The
  shared query supports canonical employment, workplace, sector/function hierarchy,
  experience, qualification, Company and explicit EUR monthly-FTE/hourly-rate overlap.
  Invalid amount input receives Dutch feedback and is never partially interpreted.
- **Open decision resolved:** public copy explicitly says “Bruto maandsalaris (EUR, FTE)” and
  “Uurtarief (EUR)”; no conversion or inference is performed.
- **Effort:** medium — one shared query path, two responsive forms and boundary-heavy tests.

#### SMV-083A — Structured province data and filter

- **Classification/status:** post-MVP follow-up — DEFERRED.
- **Reason:** Vacancy currently stores a free-text place only. Deriving province from that
  string would be unreliable and would make shared URLs/data semantics unstable.
- **Scope when justified:** explicit nullable province value, controlled Dutch options,
  admin/import normalization, combined place/province filtering and migration coverage.
- **Out of scope:** geocoding, radius search and guessing province from arbitrary text.

#### SMV-114 — Benelux place reference library

- **Classification/status:** P1/P2 — PROPOSED normalization/reference work.
- **Goal:** provide canonical place names, aliases and country/region metadata for the
  Netherlands, Belgium and Luxembourg without guessing geography from free text.
- **In scope:** a reviewable reference layer that can later support autocomplete, import
  normalization and reliable province/region filters; define how it relates to SMV-083A.
- **Out of scope:** geocoding, radius search, external-provider selection and an immediate
  foreign-key replacement for `vacancies.location`.
- **Acceptance:** aliases resolve deterministically or remain unknown; country and region
  metadata are explicit; existing free-text Vacancy locations remain backward compatible.

#### SMV-115 — Vacancy cover image

- **Classification/status:** P1/P2 — PROPOSED media enhancement.
- **Goal:** support an optional Vacancy-specific image for campaigns, teams or locations while
  retaining Company imagery as the fallback.
- **In scope:** existing Media Library conventions, safe upload/replace/remove behavior and
  Vacancy-image precedence wherever the relevant public UI supports it. Decide whether employer
  editing or staff/admin upload is the first MVP surface.
- **Out of scope:** making an image mandatory, replacing Company media, or introducing a new
  media subsystem.
- **Acceptance:** a Vacancy without its own image renders normally; a valid Vacancy image takes
  precedence; replacement/removal cannot expose another User's media.

#### SMV-084 — Sector/function-area ownership and administration

- **Classification/status:** MVP — DONE (SMV-084, 3 December 2026).
- **Goal/evidence:** complete explicit ownership through existing `Category`/`categoryables`.
  Vacancy admin/import already supports sector/function area; Company relation supports them
  technically but Company admin currently exposes only `company_category`.
- **In scope:** type-scoped Company sector selection; review Vacancy hierarchy selection;
  preserve source-scoped aliases; safe handling of existing assignments and duplicate slugs.
- **Out of scope:** new taxonomy tables, name-based auto-classification, automatic Company →
  Vacancy inheritance and Blog taxonomy changes.
- **Dependencies:** none; precedes public Company-sector presentation.
- **Acceptance:** Vacancy and Company sectors are explicit; function area remains Vacancy-led;
  same slug across types is safe; Blog/vacancy/company categories stay isolated; imports do
  not create or guess unresolved Categories.
- **Tests/verification:** Filament sync/detach, inverse morph relations, same-slug types,
  parent-type validation, import aliases and no implicit propagation.
- **Documentation:** `DATA_MODEL.md`, `ARCHITECTURE.md`, `IMPORTS.md`.
- **Decision:** Company owns explicit sectors only in this MVP; Vacancy function areas remain
  explicit and independent. No taxonomy inheritance occurs in either direction.
- **Effort:** medium — architecture is reusable, but every query/form must constrain type.

#### SMV-085 — Public sector and function-area overview/archives

- **Classification/status:** MVP — DONE. SMV-121 delivered typed detail archives,
  descendant-aware public results, composable filters, pagination, cards, empty state, canonical/
  robots behavior, sitemap inclusion and badge links. A combined category overview, curated
  stored descriptions, breadcrumbs and Company-sector presentation remain in this ticket.
- **Goal/evidence:** turn existing filter-only taxonomies into crawlable discovery pages.
  Blog archives provided the typed binding/canonical pattern; SMV-121 now supplies the scoped
  Vacancy detail routes; SMV-085 adds the overview and curated context.
- **In scope:** `/vacatures/categorieen`, typed sector/function-area detail routes before the
  Vacancy catch-all, descriptions, public distinct counts/results, hierarchy semantics,
  existing filters, pagination, breadcrumbs and relevant explicitly-sector-linked Companies.
- **Out of scope:** automatic classification, location archives and a second card/filter UI.
- **Dependencies:** SMV-084; archive copy/description decision.
- **Acceptance:** parent includes same-type descendants; Category scope survives all filters;
  each Vacancy occurs once; wrong-type/unknown slug is 404; valid empty archive is a 200
  noindex empty state; counts equal public results.
- **Tests/verification:** typed slug collisions, parent/child counts, public lifecycle,
  duplicate relationships, additional filters, pagination, empty/invalid archives and query
  count/eager loading.
- **Documentation:** `MVP.md`, `FRONTEND.md`, `SEO.md`, `DATA_MODEL.md` and route docs.
- **Open decision:** source for archive descriptions; recommended nullable Category copy only
  if curated copy cannot live in configuration/content.
- **Effort:** large — routes, reusable query constraints, hierarchy/counts, UI and SEO meet.

#### SMV-086 — Clickable Vacancy and Company taxonomy labels

- **Classification/status:** MVP — PARTIALLY DONE. SMV-121 linked sector/function-area labels
  on Vacancy cards and details; Company-sector labels still depend on SMV-084.
- **Goal/evidence:** link current unlinked Vacancy badges and new explicit Company sector
  labels to SMV-085 archives. Blog chips are already correctly linked and type-scoped.
- **In scope:** deliberate sector/function-area labels on Vacancy cards/detail; sector labels
  on Company profiles; canonical archive URLs; accessible non-nested card interactions.
- **Out of scope:** linking free-form tags, employment/workplace archives or card redesign.
- **Dependencies:** SMV-084 and SMV-085.
- **Acceptance:** labels use matching taxonomy type; card primary links and label links do not
  nest or conflict; long labels wrap; non-public/legacy types are not linked.
- **Tests/verification:** URLs/type collisions, escaped labels, keyboard focus, card click
  targets and eager-loaded Category relations.
- **Documentation:** `FRONTEND.md`, `SEO.md`.
- **Open decision:** maximum card labels; recommended one function area plus one sector.
- **Effort:** small — mostly component wiring after canonical archives exist.

#### SMV-087 — Relevant Vacancies on Company and Vacancy detail

- **Classification/status:** MVP — DONE (SMV-087, 2 December 2026).
- **Goal/evidence:** the existing Company and Vacancy blocks now share one bounded relevance
  query service and the established compact Vacancy card. Company detail shows at most six own
  public Vacancies; Vacancy detail ranks at most six candidates by Company, function area and
  sector without unrelated filler.
- **In scope:** Company label “Vacatures bij dit bedrijf”, maximum six and featured-first;
  Vacancy ranking same Company → shared function area → shared sector, featured within group,
  deterministic ordering, deduplication and eager loading.
- **Out of scope:** package entitlement, recommendations from tags/text/AI and unrelated filler.
- **Dependencies:** existing taxonomy is enough; SMV-084 improves data coverage but is not a
  code blocker.
- **Acceptance:** visibility always wins; current Vacancy excluded; relevance outranks
  featured; candidates appear once; insufficient matches produce a smaller/absent block.
- **Tests/verification:** ranking precedence, featured ties, duplicate category matches,
  expired/filled/future/deleted records, hidden Company, deterministic limit and query count.
- **Documentation:** `ARCHITECTURE.md`, `MVP.md`, `FRONTEND.md`.
- **Decision:** the Company limit is six; a Company-filtered `/vacatures` CTA appears only when
  more public Vacancies exist than the preview can show.
- **Effort:** medium — bounded ranking query and existing component consolidation.

#### SMV-088 — Blog editorial taxonomy fallback

- **Classification/status:** MVP — DONE (SMV-088, 3 December 2026).
- **Goal/evidence:** retain implemented manual `BlogPost::vacancies()`/`companies()` and add
  explicit sector/function-area fallback after eligible manual Vacancies.
- **In scope:** separate Filament selectors for explicit function areas/sectors; manual-first,
  then function-area, then sector ranking; public filtering, deduplication and existing cards.
- **Out of scope:** matching Blog category/tag slugs, AI recommendations, related-post logic
  and automatic Company inference.
- **Dependencies:** SMV-084 taxonomy ownership; can follow SMV-087 query/ranking conventions.
- **Acceptance:** manual relations remain intact and first; hidden manual records do not leak;
  explicit taxonomy fills only remaining slots; featured is secondary to relevance; maximum
  six and no unrelated filler.
- **Tests/verification:** manual + fallback mix, typed slug collisions, expired records,
  deduplication, inverse existing relations and Filament sync/detach.
- **Documentation:** `BLOG.md`, `DATA_MODEL.md`, `ARCHITECTURE.md`, `SEO.md`.
- **Decision:** preserve the established manual publication-date/ID order; defer pivot
  `sort_order` until editorial evidence requires it.
- **Effort:** medium — existing relations are strong; explicit taxonomy and ranking are new.

#### SMV-089 — Discovery SEO, sitemap and regression gate

- **Classification/status:** MVP release gate — IN REVIEW (SMV-089, 3 December 2026).
- **Goal/evidence:** extend, not replace, the completed SMV-040–043/076 SEO foundation for
  new taxonomy discovery and verify all discovery slices together.
- **In scope:** unique archive metadata, canonical/robots pagination policy, breadcrumbs,
  public non-empty sitemap eligibility, internal links, performance review and focused/full
  regression matrix.
- **Out of scope:** legacy redirect inventory, schema types without evidence and SEO changes to
  arbitrary filtered listing URLs.
- **Dependencies:** SMV-083 and SMV-085–088.
- **Acceptance:** clean archives index/follow; page 1 canonical is clean; clean page 2+ is
  self-canonical; additional filters noindex/follow to clean archive; sitemap excludes empty,
  wrong-type and non-public archives; no visibility leaks or N+1 regressions.
- **Tests/verification:** salary boundaries/periods, combined filters/homepage, typed slug
  collisions, archive/public visibility, related ranking/deduplication, expired records,
  Blog manual relations, sitemap and query counts.
- **Documentation:** `SEO.md`, `MVP.md`, `BACKLOG.md`, launch/checklist documentation.
- **Open decision:** confirm valid-empty archive 200/noindex policy; recommended as audited.
- **Effort:** medium — primarily integration tests and SEO wiring across several completed
  feature tickets.

- **Verified implementation:** typed sector/function-area archives preserve type boundaries and clean
  canonicals, valid non-empty archives are sitemap-eligible while empty archives are excluded,
  and the focused discovery matrix covers taxonomy links, visibility, related-vacancy/blog
  fallback ranking, compensation filters, structured data and robots behavior. The matrix could
  not be executed in this session because the configured Herd PHP binary is unavailable; browser
  checks remain prepared for local review and were not executed.

SMV-045 and SMV-046 remain mandatory after the SMV-044 inventory and a staging host are
available, but are not independently actionable before those dependencies exist.

## Phase H — External feed operations and Joobs onboarding

SMV-083 is already assigned above to Vacancy compensation/search filtering and is not
reused. The initial SMV-090–099 entries below were documentation proposals only; these
updated proposals retain those IDs where possible and add SMV-100+. No application
changes are approved. Phase H is now substantially mature at the generic-platform level:
Joobs contract/mapping, source-scoped employer resolution, verified snapshots, bounded
scheduling, monitoring/recovery, per-source publication/missing policy, manual-copy workflow
and outbound-click reporting/24-month retention are implemented. Jos is the temporary import
operations owner; Dylan is not confirmed. Remaining work is partner
activation input, production operational acceptance, optional detail-view tracking,
cross-provider expansion and future commercial reporting/ranking. Phase G release gates and
the MVP Order/payment work remain primary and must not be obscured by feed expansion.

| Suggested ticket | Priority/status | Goal and acceptance boundary | Demo blocker |
| --- | --- | --- | --- |
| SMV-090 Demo scope and safe acceptance preparation | P0 — DONE (documentation/audit) | Demo flow, isolated upload-fixture boundary, manual acceptance, staging prerequisites and blockers are documented in `IMPORT_MVP_PLAN.md`; no live feeds or removal sync. Owner scope/content review remains. | No; SMV-091 is the staging readiness gate. |
| SMV-091 Staging acceptance and smoke | P0 — PREPARED FOR STAGING / EVIDENCE REQUIRED | [Release rehearsal and acceptance report](SMV_091_STAGING_ACCEPTANCE.md), 9 December 2026: fetched main `1ffc30a` includes SMV-123F/H; operator reports deployed `69c2a86`. Hostinger paths, expected migration delta, gated deployment/restore procedures, commercial/mail/Stripe/VNOM/browser/SEO sequences and defect register prepared. Local PHP 8.3 suite: 759 pass, 2 fail; build passes. VNOM selected by owner; no remote invocation, deployment or staging browser execution. SSH authentication unavailable. | Production readiness gate; no staging acceptance claimed. P2 final UI polish remains separate. |
| SMV-092 Joobs mapping contract | P1 — DONE (design contract) | Field mapping, source-scoped advertisement identity, employer-resolution boundary, advertised/workplace location behavior, raw salary/date policy and fail-closed synchronization rules are finalized in `JOOBS_FEED_MAPPING.md`. Partner employer/category/product/timezone guarantees remain explicit activation inputs. | No. |
| SMV-093 Verified snapshot lifecycle | P1 — DONE | Source opt-in requires a complete preflighted snapshot: unique references, valid mappings/resolution and non-empty input unless explicitly allowed. Per-source database/cache lock rejects overlap. Unsafe/failed/partial runs retain existing missing state; verified absence updates `missing_since` only, without deletion or status overwrite. | No. |
| SMV-094 Joobs mapping and fixture acceptance | P1 — DONE (fixture persistence contract) | SMV-094A proves the XML contract without persistence. SMV-094B runs the two-city fixture through configured contract validation and the generic mapper, employer resolver, Vacancy upsert and snapshot lifecycle; identity, reruns, metadata, sanitation, URLs, raw salary, dates, location/SEO and unsafe paths are tested. Taxonomy/value lists, employer-ID guarantee and timezone approval remain activation inputs. | No; partner/operations gates remain. |
| SMV-095A Generic scheduled and bounded import execution | P1 — DONE (infrastructure) | Disabled-by-default hourly/6-hourly/daily source schedules dispatch unique database-queue jobs. Jobs use the generic runner, two attempts, 10-minute timeout, existing 15-minute source lock and 16-minute queue retry window. Laravel schedules a bounded `--stop-when-empty` worker; approved active remote sources with an active default mapping are eligible. No partner feed is activated. | No; operations verification and partner activation remain. |
| SMV-096 Expiration status maintenance | P2 — NEEDS REVIEW | Public expiry is query-driven; add scheduled status mutation only if admin workflow requires it. | No. |
| SMV-097 Basic vacancy views and outbound click reporting | P1 — DONE | Successful rendered public Vacancy-detail GET responses create minimized anonymous raw views; HEAD, preview, non-public and failed responses do not. Existing outbound tracking now shares staff filters, aggregate reporting and CSV with raw views plus **raw outbound-apply CTR = raw outbound clicks / raw detail views** (undefined when views are zero). Both event types have bounded daily 24-month pruning. No fingerprint, cookie, IP or identity is stored. | Verify production schedules and representative browser inclusion/exclusion behavior during staging acceptance. |
| SMV-098 Listing impression analytics | P2 — DEFERRED | Define meaningful card visibility, bot/dedupe rules and CTR only after SMV-097. Do not call detail views impressions. | No. |
| SMV-099 Partner/commercial reporting | P2 — DEFERRED | Partner-confirmed clicks/conversions and product reconciliation only after terms/data access; never invoice from internal clicks alone. | No. |
| SMV-100 Multi-employer Company mapping | P1 — DONE | Added reviewed source-scoped employer mappings, deterministic provider-ID/composite resolution, legacy single-Company behavior for sources not configured for per-record resolution, nullable provider-neutral Vacancy metadata, distinct advertised/workplace presentation and JobPosting fallback. Unresolved rows cannot drive missing detection. | No; partner identity approval remains a live-feed gate. |
| SMV-101 Import monitoring/recovery | P1 — DONE | Existing Import runs now derive source health, overdue state, two-run repeated failures, safe snapshot outcomes and substantial verified-count drops. Filament shows source/run operations data and offers an administrator-only fresh manual run through the normal locked importer. Manual/scheduled provenance and an operations runbook are included; email alerts remain disabled until a dedicated recipient/owner is configured. | No; production cron/queue ownership remains an operations gate. |
| SMV-102 Targeted search relevance | P2 — DEFERRED | Improve only against measured queries and curated typed taxonomy; no arbitrary boosts. | No. |
| SMV-103 Cross-provider expansion | P2 — DEFERRED | VONQ/Brockmeyer/Appcast/Adver/8vance from verified specs; extend existing VNOM only for confirmed operational/commercial gaps. | No. |
| SMV-104 Launch content decision pass | P0 — PROPOSED | Approve homepage proposition, geography/audience, navigation label, About history and contact details from `CONTENT_STATUS.md`; direct-channel package names/prices are settled by SMV-050. | Yes for accurate launch copy. |
| SMV-105 Employer/package content integration | P0 — DONE (package scope) | SMV-050 renders the approved configurable Standaard/Superior/Maatwerk catalogue and manual fulfilment wording in existing pages/components without implying checkout or automation. Broader page-copy approval remains SMV-104. | No package-code blocker; sales operations must deliver the published manual benefits. |
| SMV-106 Brand assets and claim evidence | P1 — PROPOSED | Receive approved imagery/logo provenance and evidence dates for history/reach/client claims; integrate only licensed, approved assets. | Conditional; current cautious copy/assets can launch if explicitly accepted. |
| SMV-107 Per-source publication and missing-vacancy policy | P1 — DONE | Every ImportSource defaults new advertisements to staff review and missing advertisements to review-only. Trusted sources may explicitly auto-publish new records; verified complete snapshots may explicitly archive missing records without deletion. Source-driven archives are distinguishable for safe reappearance, while manual suppression and unrelated operational fields remain intact. Joobs can be configured `auto_offline` without provider-specific lifecycle code. | No; production source configuration and remaining partner inputs still require approval. |
| SMV-108 Duplicate imported Vacancy as manual SMV Vacancy | P1 — DONE | Authorized Vacancy staff can create a separate manual draft from an imported Vacancy. Editorial content, the existing Company, taxonomies, tags and only a safe current application destination are copied; import identity, provider metadata, snapshot/publication state, featured/filled state and commercial placement intent are cleared. The original remains feed-owned and later updates/reconciliation cannot mutate the manual copy. | No; this does not activate Joobs or change ranking, packages or source policies. |

These proposals and estimates are detailed in `IMPORT_MVP_PLAN.md`. Repository evidence
is in `IMPORT_ARCHITECTURE_AUDIT.md`; the verified field matrix is in
`JOOBS_FEED_MAPPING.md`; commercial status is in `PARTNER_INVENTORY.md`. SMV-092's design
contract is complete; remaining partner confirmations gate live activation, not the
SMV-100 architecture. Dylan's newly supplied working guide is
assessed in `CONTENT_STATUS.md`; it is not approved copy.

## SMV-127 — Public UI/UX polish and salary filter

**LOCAL IMPLEMENTATION / REVIEW** — shared whole-amount compensation normalization,
live validation and cancellable debounce/history/focus fixes; white card media with
featured ribbon/badge and location fallback; inline navigation icons, Credits copy and
targeted header spacing; searchable existing place options and branded HTTP 404.
No new dependency, schema, public URL or commercial-flow change.
See [review and Hostinger deployment instructions](SMV_127_PUBLIC_UI_REVIEW.md).
No commit, push or deployment performed.

## SMV-127E — Public UI/UX feedback round 2

**LOCAL IMPLEMENTATION / REVIEW** — diagnosed missing currency on the reported local
hourly record; Filament metadata guidance/validation; linked exact salary fields and expanding
sliders; blog/related-card logo and sharing polish; authenticated personal profile settings;
configured advertising/contact CTAs, integrated contact form and subtle advertising wave.
Original uncertain compensation data is preserved pending explicit operator confirmation.
No schema/dependency change, commit, push or deployment performed. See
[review and active Hostinger deployment instructions](SMV_127E_PUBLIC_UI_REVIEW.md).

## SMV-128 — Filament admin polish & vacancy lifecycle regression

**REVIEW** — [Audit, wijzigingen, regressies en handmatige deployment](SMV_128_FILAMENT_REVIEW.md).
Behoud van huidige gepubliceerde formulierstatus voor editors; verlopen credits uitgesloten
bij nieuwe publicatiecontroles. Bestaande commerciële en individuele legacyregels blijven
leidend. Compacte Vacancy/Company-tabellen met nummers, bron en aanmaakdatum; afzonderlijke
salaris-/tariefsecties; operationeel geordende handmatige bestellingen en scoped thema.
Geen schema/dependencies, commit, push, merge of deployment.
