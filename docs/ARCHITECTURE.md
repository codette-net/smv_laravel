# SMV Architecture

## Status

The repository audit and foundation stabilization are complete. The application now has
working public recruitment flows, Filament administration, a format-independent import
pipeline, a native Blog and the technical SEO foundation. The remaining work is commercial
Order/payment completion, content/brand approval, legacy URL migration and release
hardening; generic feed operations are substantially mature but still need partner activation
and production acceptance.

## Guiding principles

- Laravel conventions first.
- Existing working code first.
- Company is a first-class domain entity.
- Imports are a reusable subsystem.
- Public frontend reuses the existing Tailwind design/component system.
- Filament is the primary admin interface.
- SEO requirements influence route/content decisions from the start.
- Avoid infrastructure or abstraction that the MVP does not need.

## Current foundation and required modules

```text
Users

Companies
├── public company page
├── public search and one-category discovery
├── vacancies
├── content relations where useful
└── package/commercial relations where current model requires them

Vacancies
├── public discovery
├── detail
├── taxonomies
├── company
├── application destination
├── owner-scoped public draft/preview/pending hand-off
└── import provenance

Applications

Contact
├── public GET form plus rate-limited POST endpoint
├── ContactRequest validation and honeypot normalization
├── configurable internal Laravel Mail delivery
└── no ContactMessage database persistence

Packages / Orders / Payments
├── editable Package catalogue, price validity and structured placement rules (SMV-050)
├── provider-independent Order/OrderItem boundary (SMV-110)
├── provider-neutral payment gateway plus fake gateway (SMV-111)
├── confirmed Stripe checkout integration (SMV-112)
├── Company placement-credit and entitlement boundary (SMV-116)
└── cancellation/refund audit workflow (SMV-117)

Imports
├── upload, HTTP and API source configuration
├── JSON/XML/CSV/XLSX readers and bounded discovery
├── reusable mappings, transforms and normalized preview
├── validation plus source-scoped taxonomy resolution
├── provider-scoped Vacancy upsert
├── safe run history/logging and missing-record reporting
├── disabled-by-default scheduled database-queue execution
└── derived health, safe run history and locked fresh-run recovery

Blog
├── posts and Media Library cover images
├── typed categories and tags
├── manual Vacancy/Company relations plus explicit function-area/sector associations
├── public index/detail/archive routes
├── bounded manual-first Vacancy relevance through the shared relevance service
└── metadata, BlogPosting JSON-LD and sitemap integration

SEO / migration
├── metadata, Open Graph and environment-aware robots
├── JobPosting, Organization and BlogPosting structured data
├── dynamic sitemap
├── clean and paginated canonicals
└── legacy inventory/redirects (deferred pending exports)
```

Manual import execution runs synchronously through `VacancyImportRunner`; explicitly
enabled remote sources can also dispatch bounded queued runs through the scheduler.
Completed verified runs can record missing source references in `missing_since`. The
ImportSource policy then either leaves publication for staff review or archives a
published missing Vacancy without deleting it. Unsafe runs never apply that policy. The Phase 2 feed
audit and proposed Joobs path are documented in `IMPORT_ARCHITECTURE_AUDIT.md`,
`JOOBS_FEED_MAPPING.md` and `IMPORT_MVP_PLAN.md`.

## Request/application layering

Use normal Laravel request flow and keep business logic out of views and bloated controllers.

Example only:

```text
Route
  -> Controller
     -> FormRequest (where needed)
     -> Action/Service (where useful)
     -> Eloquent
```

Do not create Actions/Services purely to satisfy this diagram.

The general Contact flow follows `Route → ContactController → ContactRequest →
ContactRequestMail`. `CONTACT_MAIL_TO` selects the environment-specific internal
recipient; Laravel's normal mail configuration controls sender and transport. Local
development defaults to the `log` mailer. Production must configure its actual mailer,
sender and recipient. The named `contact` limiter and a honeypot provide lightweight
abuse protection without external services. Mail errors are reported through Laravel's
exception handler but never shown verbatim to visitors, and no submitted Contact record
is written to the database.

Optional direct-contact destinations use `config/smv.php → PublicContactLinks →
home/contact/footer`. The support boundary accepts only HTTPS URLs for the expected WhatsApp,
Calendly or LinkedIn host. Blade never reads environment values directly and invalid
configuration fails closed by hiding the link.
Values belong in `.env` as ordinary unescaped HTTPS URLs and are read only through Laravel
configuration. After changing them in a cached environment, rebuild the configuration cache
(`php artisan config:clear` during inspection, then `php artisan config:cache` for deployment);
editing `.env` alone does not replace an already cached value.

The employer compensation input is a presentation boundary over the canonical Vacancy fields:
monthly and hourly employment amounts use `salary_*` with `month`/`hour`, while a freelance
hourly rate uses `rate_*` with `hour`. No period or hours conversion occurs. A monthly amount
also retains the explicit FTE-versus-offered-hours basis. Unsupported legacy combinations are
not projected into these three choices and remain untouched by unrelated employer edits.

Vacancy sector and function-area archives route through `VacancyController` into the existing
`VacancySearch` query. Typed lookup is authoritative, parent expansion remains in the shared
query, and no second search or Category model exists. Only categories with eligible public
Vacancies enter the sitemap; valid empty archives remain reachable but noindex.

Detail-page Vacancy discovery uses `RelevantVacancies` as a separate bounded presentation
query. Company detail selects at most six own public Vacancies. Vacancy detail selects at most
six candidates in deterministic relevance order: same Company, an exact shared typed function
area, then an exact shared typed sector. Relevance precedes featured state; each group then uses
featured, publication date and ID ordering. SQL `EXISTS` predicates keep taxonomy matches typed
and deduplicated, while the existing Vacancy and Company public scopes remain authoritative.
The result query eager-loads the Company media and Vacancy categories used by the shared compact
card and never loads the Vacancy catalogue into memory.

## Admin architecture

Filament should manage the operational data needed by the business, including at minimum the domains that exist in the final MVP.

Import mapping is explicitly an admin UX problem as well as a backend problem.

Current Filament panel access is limited to `super-admin`, `admin` and `editor`.
Employer and candidate roles do not have unrestricted panel access. Editor permissions
are conservative pending later editorial refinement. The public `/account` area is
separate from the Filament `/dashboard` panel.

Spatie roles and permissions are the authoritative staff authorization boundary. The
legacy `users.role` column is retained as read-only registration compatibility data and
is never consulted for panel access or policy decisions. Filament User administration
exposes only the bounded `super-admin`, `admin` and `editor` staff set, preserves any
non-staff roles, rejects arbitrary role names and prevents an ordinary administrator from
assigning or modifying `super-admin`. Account context is presented separately from staff
authorization and is derived from Company ownership plus candidate activity.

Company administration exposes `company_category` and `sector` as separate multi-select
relationships. Vacancy administration likewise keeps Sector and Function Area independent.
Both boundaries validate submitted Category IDs by type and synchronize only that type, so
clearing one selector cannot detach another taxonomy. Category parent/child edits are limited
to the same type at both form and model boundaries. No Company/Vacancy taxonomy inheritance
or public mutation route exists; Company Function Area ownership is deferred beyond MVP.

## Public employer placement

The first SMV-078 slice uses the existing Laravel `web` guard rather than a second auth
system. Public `/inloggen` and `/registreren` routes serve the shared public layout;
Filament keeps its own panel login and remains restricted by `User::canAccessPanel()`.
Employer-intent registration assigns the Spatie `employer` role and creates one pending
Company.

Company ownership is the nullable `companies.user_id` foreign key. `User::companies()`
is a one-to-many relation, so a User can manage zero, one or multiple Companies. There
is no Company membership/team pivot. Vacancy draft authorization therefore follows the
owning Company and never trusts a submitted Company outside that User's relation.

The placement flow stores only bounded session state before persistence: an
`AdvertisingPackage` selection and Laravel's normal intended URL. Once submitted, the
Vacancy records `placement_package` as commercial intent, not as a paid entitlement. SMV-110
provides auditable Orders with immutable product/price/currency/VAT snapshots, and SMV-111
makes payment outcomes testable without a real provider. Historical Orders must not
recalculate from mutable Package rows. SMV-112 implements hosted Stripe Checkout and verified
webhooks; the Fake gateway from SMV-111 remains the automated-test boundary and must not be
replaced by live Stripe calls in tests.
New public employer Vacancies remain `draft` through data entry/preview and become
`pending` on hand-off. They are never published or featured by this flow. SMV-050 now
provides the definitive configurable catalogue; SMV-110/111 own the provider-neutral
implementation boundary and SMV-112 connects it to Stripe. Environment credentials and webhook
registration remain deployment responsibilities.

`PackageCatalogue` resolves persisted Package rows by the stable `AdvertisingPackage` slug.
Persisted rows are the editable source of truth for public names/descriptions/benefits and
structured net price, currency, duration, placement quantity, quote/checkout flags, VAT and
validity dates. Configuration provides only the approved bootstrap values for fresh and test
installations. In production an inactive, expired, quote-only or VAT-incomplete Package fails
closed for checkout. Local/testing may explicitly retain expired fixtures without presenting
them as newly approved production prices.

`VacancySearch` owns the general directory/homepage/typed archive order, after
`Vacancy::publiclyVisible()`, Company visibility and all search/filter constraints. SMV-125's
canonical default key is `aanbevolen`: active eligible promotional banners first, then effective
commercial priority, publication date, creation date and ID (all descending). Older commercial
placements can outrank newer ordinary Vacancies. Explicit `nieuwste`, `deadline` and `az` bypass
banner/commercial ordering; missing or invalid values normalize to `aanbevolen`.

Effective commercial score remains package snapshot + Company priority + bounded Vacancy
adjustment, including negative values. `VacancyPackagePriorityProvider` remains bound to
`EntitledVacancyPackagePriority`. Its SQL and direct resolver share active/public eligibility
with `VacancyFeaturedBenefit`: activated, not future, unexpired, unreversed, no review, same
Company, visible Vacancy and Company (including soft deletes). Paid Order/package intent alone
provides no benefit. Released manual-invoice credits follow the same eligibility as paid credits.

`Package.is_featured` is catalogue recommendation only. `Package.includes_featured` is copied into
OrderItem.entitlement_snapshot and then PlacementCredit.benefits_snapshot. Public card/detail
presentation uses `Vacancy::isEffectivelyFeatured()`: independent historical/manual cosmetic
`Vacancy.is_featured` OR the active credit's includes_featured. Invalidating a credit removes
its benefit immediately; an independently set cosmetic flag can remain. No flag, snapshot or
purchase is backfilled. Superior's snapshotted +20 already supplies the featured ranking benefit;
there are no extra featured points or a second featured tie-break. Equal scores use dates/ID,
and higher legitimate ordinary scores outrank featured placements. Neither scoring nor benefit
resolution writes lifecycle dates or `is_featured`.

Featured eligibility is selected through a correlated SQL subquery on result queries; ordinary
cards do not issue per-card credit queries. Ranking and the banner schedule expression are
applied before SQL pagination, with unique credit Vacancy linkage avoiding joins/duplicates.
Production MySQL plan/latency acceptance remains required; no new indexes/schema are introduced.

SMV-050B administration uses the dedicated policy-protected Filament **Vacatureranking** page
rather than the public Vacancy form. A paginated server-side table exposes component/effective
scores, inline Vacancy adjustments, Company/status/package filters, reference search and
transactional bulk set/add/reset. Company and Package resources expose their respective single
source fields. Values are signed small integers constrained to -1000 through 1000 in staff UI.
The application has no active model Activitylog convention, so this ticket does not introduce a
parallel audit mechanism; normal timestamps remain. Temporary boost expiry, HubSpot,
advertisement-channel integration and budget accounting remain outside the boundary.

`App\Actions\Orders\CreateOrder` is the single order-creation boundary. It validates
purchaser, Company and optional Vacancy ownership, resolves the approved package catalog,
snapshots all commercial values using integer minor units, and creates Order plus OrderItems in
one transaction. Order status is provider-neutral (`draft`, `pending_payment`, `paid`, with
legacy statuses retained for historical rows); Payment attempts remain a separate model and
are not created by this boundary. A placement package is intent, not entitlement: publication
still follows moderation and verified payment fulfilment. The configured
21% supported-MVP VAT is read from Package configuration rather than browser input; explicit
tax overrides remain possible only at the application boundary for supported situations.

`StartPayment` is the provider-neutral payment-attempt boundary. It resolves the configured
gateway, creates a pending Payment from the immutable Order total/currency, and applies the
gateway result. The Stripe implementation creates hosted Checkout Sessions from OrderItem net
and VAT snapshots, uses the Payment idempotency key for safe session retries, and never reads
mutable Package prices during checkout. Browser success/cancel routes are display-only.

`POST /stripe/webhook` verifies Stripe's signature against the raw request body before the
event reaches `ProcessStripeWebhook`. The processor maps the stored Checkout Session reference
back to the Payment, validates live/test mode, amount, currency and signed internal references,
and records each provider event once in `payment_webhook_events`. Paid provider events call
`ConfirmPayment` authoritatively; delayed failures or expiry cannot regress an already-paid
Order. `ConfirmPayment` and webhook handling are idempotent. The deterministic Fake gateway
remains the automated-test default and never performs network calls. Payment confirmation calls
the separate SMV-116 fulfilment action in the same transaction; it still never publishes a
Vacancy.

SMV-116 stores one Company-owned `PlacementCredit` per purchased unit, uniquely keyed by
OrderItem and grant sequence. OrderItems snapshot placement quantity, duration, package priority
and relevant benefits in addition to money. Grants, Company-scoped allocation and activation use
row locks, unique constraints and deduplicated `PlacementCreditEvent` history. A safely linked
manual Vacancy may receive one credit at payment, but remains pending; an unused compatible
credit can instead be selected for an owned draft without creating another Order. Duration
starts at first public eligibility, is never restarted by ordinary edits/reactivation, and
clamps rather than extends Vacancy expiry. The manual reconciliation command reuses the same
grant action for recovery. This supports several separately consumed grants from one OrderItem
without becoming a general wallet or financial ledger.

SMV-117 reuses the gateway boundary for authorized commercial reversals. `CancelUnpaidOrder`
locks the local state, records a mandatory reason and asks the historical provider to expire an
open unpaid Checkout Session outside the database transaction. Paid, processing or ambiguous
sessions remain unchanged and require review. A delayed verified payment may recover an expired
attempt and moves the cancellation audit to review rather than discarding real money.

`RequestFullRefund` creates or reuses one durable `order_operations` row before contacting the
provider. It sends the immutable full Payment amount and actual successful PaymentIntent with
the stored idempotency key. `ReconcileRefund` applies API and signed webhook outcomes under row
locks; duplicate and out-of-order events use the existing provider-event ledger and cannot
regress `succeeded`. Provider calls never run inside a database transaction.

Confirmed refunds revoke only unallocated credits automatically. Allocated or active credits
retain their Vacancy link and history but receive `review_required_at`; availability,
redemption, activation and package ranking exclude them immediately. Publication, expiry,
manual Company priority and manual Vacancy priority remain untouched. Partial refunds and a
general commercial-case resolver are deferred.

SMV-078B adds a deliberately small public account foundation. Authenticated users enter
through `/account`; employers can update only presentation/contact fields on Companies
whose `user_id` they own and can list Vacancies belonging to those Companies. Status,
owner, slug, featured state, import provenance and publication remain protected. Logo
and cover replacement reuse the existing single-file Media Library collections.

SMV-079 extends that same `web`-guard account with User-owned saved Vacancies and Company
profiles through separate unique `saved_vacancies` and `saved_companies` pivots. New
saves require the applicable canonical public-visibility rules. A guest continuation
stores only the content identifier in the session, revalidates it after authentication
and attaches idempotently. SMV-080B makes registration intent explicit: `/registreren`
offers `Werkzoekende` and `Werkgever`, while one shared `/inloggen` route and one `users`
table remain authoritative. A validated work-seeker intent creates a candidate-classified
User without Company records; an employer intent creates the pending owned Company used
by onboarding. The intent controls fields and continuation, not permanent product access.
Saved-content intents lead to work-seeker registration and Vacancy placement leads to
employer registration through one bounded resolver over the existing session intents.
Authorization remains permission- and ownership-based: an employer can save/apply, and
an existing work seeker can later create an owned Company in the placement flow without
a second User or auth guard.
Unavailable saved records retain their editorial relationship but render only a private
minimal unavailable state under `/account/bewaarde-vacatures` or
`/account/bewaarde-bedrijven`.

SMV-080 uses the existing nullable `applications.candidate_id` as the sole candidate
ownership boundary. An authenticated internal submission sets it from Laravel's session;
clients cannot submit another User id. Guest Applications remain supported with a null
candidate, and historical rows are never claimed by matching e-mail addresses. The
private `/account/sollicitaties` query always starts from `User::applications()` and has
no candidate detail route. It shows a mapped candidate status and only public Vacancy
context. If the Vacancy or Company is no longer public, the relationship remains but
protected content is replaced by a generic unavailable state.

Application status remains one internal enum. Filament presents the existing workflow
values to administrators, while the enum maps those values to intentionally coarser
candidate labels. External and e-mail application modes do not enter the Application
domain and are not represented as completed submissions.

Internal engagement reporting uses database-side counts over the existing unique save
pivots. A staff-only Filament widget shows current totals and deterministic rankings for
existing, non-soft-deleted Vacancies and Companies. It never loads saver lists or exposes
counts publicly. Spatie Activitylog is not used for save/unsave history in this phase;
historical trend reporting is explicitly deferred.

Vacancy publication is normalized server-side when a record transitions from a
non-published status to `published`: a missing `published_at` becomes `now()`. An
explicit future timestamp remains scheduled and an existing published record retains
its original timestamp on unrelated edits. Public eligibility remains query-driven, so
scheduled records become visible without a scheduler after the timestamp passes.
`deadline_at` is the candidate application cutoff and `expires_at` is the listing's
active-until boundary. Under the current MVP lifecycle both elapsed boundaries remove a
Vacancy from public surfaces; their business meanings and administration labels remain
separate.

An existing Vacancy may independently opt into an optional promotional-banner presentation.
The scheduling fields are stored in UTC and evaluated only while the canonical public query has
already established visibility and matching filters. The shared homepage/directory result partial
replaces that one card in place, preserving order, detail links, saves and tracking; it is not a
featured, entitlement or publication mechanism. SMV-125 adds banner-first ordering only in
Aanbevolen; explicit sorts keep their semantic order. Banners are staff-managed editorial
promotion, with no paid banner entitlement or automatic Superior grant.

Vacancy and Company descriptions use explicit domain semantic-HTML boundaries.
`VacancyDescription` and `CompanyDescription` share the narrowly scoped
`LimitedRichText` sanitizer policy, while keeping persistence and rendering decisions
in their own domains. The policy permits only paragraphs, line breaks, `h2`/`h3`,
strong/emphasis, ordered/unordered lists and links with approved schemes. Both models
normalize changed descriptions before persistence; Vacancy imports use the Vacancy
boundary. Public detail pages sanitize again defensively for pre-existing database
rows without rewriting them. Metadata and structured-data descriptions derive plain
text from the corresponding domain service.

## Import employer identity and Vacancy source metadata

ImportSource remains the provider/feed namespace. Existing single-employer sources use
their configured `company_id`. A source explicitly configured for source-scoped employer
resolution instead maps each record through `ImportSourceEmployer`: either an exact stable
provider ID or an administrator-reviewed exact source-name/source-URL composite. The
mapping is unique within source and identity type, may point multiple external identities
or sources to one Company, and never creates or edits Company profiles. An unresolved
identity skips the record without falling back to the source Company and makes missing
detection unsafe for that run.

Vacancy keeps its advertised/search city in `location`. Nullable provider-neutral fields
store source requisition, advertised state/country/postcode, actual workplace city/country,
raw salary text, language and external product code. Public search continues to use
`location`; detail pages distinguish a differing workplace, and JobPosting prefers valid
actual workplace data with legacy advertised-location fallback.

An ImportSource may opt into a named whole-payload contract. Preview and execution apply
it before record mapping; `joobs-1.0` delegates to `JoobsFeedContract` and then continues
through the generic XML/mapping/validation/persistence pipeline. Inclusive date-only
expiry uses the generic `date_end_of_day` transform, requires an explicit IANA timezone,
and stores the resulting end-of-day instant in UTC.

## Verified import snapshots and locking

An ImportSource must explicitly opt into snapshot reconciliation. The runner holds a
shared cache/database lock scoped to that source; a concurrent run is recorded as skipped
and different sources are not blocked. It fetches/reads, selects, maps and validates the
entire snapshot before applying any record. Duplicate or missing references, mapping or
resolution failures, partial-source signals, parse/read failures and unexpected empty
selection make the run unsafe and prohibit reconciliation. An empty snapshot is eligible
only when the source explicitly permits it.

After every record applies successfully, a verified snapshot may set `missing_since` on
source-owned Vacancies absent from its references. `missing_vacancy_policy=review_required`
keeps the existing editorial status. `auto_offline` changes a published missing Vacancy to
`archived`, records `source_offlined_at`, and preserves the row, import identity and history.
Manual Vacancies are outside reconciliation. Unsafe, partial or failed snapshots never
invoke either missing policy.

New imported records use the source's `publication_policy`: the conservative default
`review_required` creates `pending` Vacancies; explicitly trusted sources may use
`auto_publish`, which enters the existing `published` lifecycle without bypassing Company,
publication-date, deadline, expiry, filled-state or application validation boundaries.
Existing imported records keep their editorial status on ordinary feed updates. Mapped
import fields are feed-owned and may be overwritten; unrelated SMV operational fields are
not part of the mapper allowlist.

A reappearing reference always clears `missing_since` and retains the same Vacancy identity.
Only a Vacancy demonstrably archived by the source (`source_offlined_at`) may be restored to
`published`, and only when both source policies allow it and the record is not filled or
past its deadline/expiry. A manually archived record has no source-offline marker and stays
archived. The marker is cleared after reappearance. Permanent editorial ownership requires
a separate manual Vacancy. SMV-108 adds the staff-only Filament action **Maak handmatige
kopie** for source-owned Vacancies. It creates a new manual `draft` with a new slug, retains
the existing Company plus useful editorial content/taxonomies/tags and a currently safe
application destination, and clears provider identity/metadata, snapshot markers,
publication dates, featured/filled state and placement-package intent. The original is not
changed. Because the copy has no `import_source_id` or `source_reference`, feed upserts,
missing reconciliation and source-driven restoration cannot select it.

Publication and missing behavior remain independent per-source policies. Commercial
ranking remains a separate future feature, and raw outbound apply clicks retain their
approved 24-month maximum retention.

## Scheduled import execution

Automatic execution is an explicit, disabled-by-default ImportSource capability for
approved active HTTP/API sources. Each source selects an hourly, six-hourly or daily
cadence and records its last dispatch time. The minute-level scheduler calls a lightweight
dispatcher; it never reads or imports a feed inline. Uploaded sources remain manual-only.

Each due source dispatches a unique `RunScheduledImport` database-queue job to the
`imports` queue. The job reloads eligibility, selects the active default mapping and calls
`VacancyImportRunner`. Queue uniqueness prevents duplicate queued/in-flight jobs, while
the runner's cache/database lock protects manual and queued execution together. Different
sources do not block one another.

Execution is bounded to two attempts and 600 seconds. The existing source lock remains
900 seconds and database `retry_after` is 960 seconds. This invariant prevents a valid job from losing its
lock and prevents a timed-out reservation from retrying before a stale lock expires. A
scheduled worker drains only the import queue and exits when empty or after ten minutes;
no persistent daemon is assumed.

Runner failures remain Import records before the job requests a retry. Retries do not
bypass source-scoped upserts, contract validation or snapshot safety. This infrastructure
does not activate Joobs or resolve partner-specific activation gates.

## Import monitoring and operator recovery

ImportSource health is a provider-neutral projection over recent Import records rather
than a second persisted monitoring history. It separates dispatch time, latest execution
attempt, completion, success and verified completion. Automatic sources use their own
configured cadence plus a bounded tolerance for overdue detection; `last_scheduled_at`
never proves that a worker consumed the job. Two consecutive failed/incomplete runs form
the MVP repeated-failure state, while lock contention retains the existing skipped run.

Verified snapshot counts support a visibility-only substantial-drop warning. A warning
does not invalidate a snapshot or change reconciliation. Run provenance is a nullable
manual/scheduled enum so old rows remain compatible. Administrators can recover only by
starting a fresh run through the default mapping and normal runner; locks, identity,
validation and snapshot safety remain authoritative. There is no resume or delete path.

Filament exposes safe endpoint labels, statuses, timestamps, counts, snapshot outcomes
and allowlisted log context. Import notification delivery is deferred until a dedicated
operations recipient and owner are approved; the public contact recipient is not reused.
Deployment diagnostics and recovery commands are maintained in `IMPORT_OPERATIONS.md`.

## Public frontend

Blade + Tailwind remains the preferred frontend stack.
Alpine.js is suitable for lightweight behavior.

Blade `x-*` components are a preferred implementation pattern. Existing Mosaic/Tailwind
components, markup and assets are the reusable design base. Current demo routes, route
names, layout wiring and prototype page architecture are not authoritative.
`x-app-layout` may be adapted where useful, but broken demo architecture need not be
preserved. Useful components and template markup should be composed into the production
public flow.

The public interface and SEO-facing copy are Dutch; internal identifiers and developer
documentation may remain English.

The production public surface uses `layouts.public`, `HomeController`, the dedicated
public controllers and Blade components under `components/ui`, `components/vacancy`,
`components/company`, `components/blog` and `components/home`. The older
`pages/component`, `pages/job`, `vacatures` prototype views and dashboard-style layout
are not routed. The retained catalogue is compileable through `<x-app-layout>` and
obsolete duplicates were removed in SMV-075, so `artisan view:cache` remains a release
validation command rather than a known blocker.

Company discovery always starts from `Company::publiclyVisible()`. The index applies a
bounded text query and at most one `company_category` slug, eager-loads card media and
typed categories, and aggregates `Vacancy::publiclyVisible()` counts. Category-browser
counts use one constrained aggregate query rather than per-category queries. Saved state
continues to use the authenticated bulk `withExists` query. The homepage employer banner
uses a separate deterministic, bounded public Company query with eager-loaded media.

Public category discovery is owned by `PublicCategoryOverview`. It keeps sector and
function-area categories type-scoped, counts eligible Vacancies through one constrained
pivot query, deduplicates descendant matches, and bounds sector Company presentation to six
explicitly linked public Companies. Editorial Category copy is nullable and escaped at the
public rendering boundary; it never changes taxonomy identity or visibility.

Homepage and `/vacatures` compose the same `VacancySearch` and `VacancyFilterOptions`
services. Public visibility is applied before keyword/place, typed Category, Company and
compensation constraints. Comparable compensation delegates to the Vacancy scopes from the
SMV-082 contract; the search layer only applies validated inclusive interval overlap. Blade
receives prepared options/errors and does not query. GET state keeps both surfaces shareable,
while Alpine only enhances native form/disclosure behavior.

Do not add Vue/React/another design system without explicit approval.

## Background processing

Imports may become long-running. If current import size/hosting supports queues, isolate the execution so moving work to queued jobs is straightforward.

Do not require queue infrastructure for simple preview/parsing work when synchronous execution is safe and faster to ship.

## Partner reporting and result ordering boundaries

Partner reporting has separate event meanings. A listing impression, public Vacancy
detail view, outbound apply click, partner-confirmed click, completed Application and
contract-defined billable click are not interchangeable. The first SMV reporting slice
aggregates minimized detail-view and outbound-click events by Vacancy, Company, import
source and date. Partner-confirmed/billable events require an explicit reconciliation
contract and must not be inferred from raw internal clicks. Retention, bot/duplicate
rules and staff-only access are part of the domain boundary, not presentation details.

SMV-097B implements outbound clicks as append-only `outbound_apply_clicks` rows containing
only the Vacancy foreign key and `clicked_at`. ImportSource and Company attribution are
derived through Vacancy rather than copied into the event. The public endpoint accepts no
destination parameter, requires the Vacancy and Company to be publicly eligible, permits
only a credential-free stored HTTP(S) URL, records the event, and redirects to that stored
string unchanged. Every successful request is a raw click; there is no cookie, fingerprint,
IP/user-agent storage, bot classification or unique-human claim. Internal/e-mail application
modes and completed `Application` records remain separate.

SMV-097C exposes these events only inside the Filament panel to `super-admin` and `admin`
roles. A shared reporting query applies inclusive UTC date, Vacancy, Company and
ImportSource filters to raw events, then derives per-Vacancy counts and Company/source
aggregates. The default period is the latest 30 UTC calendar days. CSV export uses the
same filters and emits one aggregate row per Vacancy; it never exports raw event rows or
personal/request metadata. Raw events remain the source of truth, and the standalone
`clicked_at` index supports date-first reporting alongside the existing
`vacancy_id, clicked_at` index.

SMV-097D enforces the approved maximum raw-event retention of 24 months. The daily UTC
`analytics:prune-outbound-clicks` schedule deletes only rows with `clicked_at` strictly
before a cutoff calculated once for that run. Deletion walks a fixed eligible ID range in
bounded batches; a dry-run counts without mutation. Command output and structured Laravel
logs record the run time, cutoff and eligible/deleted counts without event-level data.
Reporting remains query-derived, so periods outside the retained raw window return only
whatever data is still available (normally zero); no historical values are reconstructed.

SMV-097A adds `vacancy_detail_views` with only a Vacancy foreign key and `viewed_at`. The
controller first validates public Vacancy/Company eligibility and renders the response, then
records one event for an actual GET. HEAD, preview, non-public, redirect, error and unrelated
internal routes never enter this boundary. Insert failure is logged without making a valid
public page unavailable. The event stores no visitor fingerprint, cookie, IP address, user
agent, referrer or identity. A raw view must never be labelled a unique visitor; refreshes,
prefetches and bots may count.

The standalone `viewed_at` and composite `(vacancy_id, viewed_at)` indexes mirror click query
paths. `analytics:prune-vacancy-detail-views` runs daily at 02:35 UTC, uses the same strict
24-month no-overflow cutoff, fixed eligible ID range, bounded batches and dry-run semantics as
click retention. The existing click command remains independently scheduled at 02:30 UTC.
Staff queries pre-aggregate each event table per Vacancy before joining, preventing click/view
cross multiplication and retaining rows that have only one event type. Matching inclusive UTC
date/Vacancy/Company/ImportSource filters drive the page and CSV. **Raw outbound-apply CTR =
raw outbound clicks / raw detail views**; a zero denominator produces no value and ratios are
not capped at 100%. Existing outbound destinations and privacy constraints remain unchanged.

Result ordering also separates three concerns: data completeness/search relevance,
organic SEO visibility, and explicit commercial promotion or deprioritization. Current
publication timestamps describe lifecycle and must not be edited to simulate commercial
priority. SMV-050B is the approved focused commercial mechanism: explicit score components,
optional expiry for a bounded manual boost, audit evidence and deterministic ordering. It
does not alter search eligibility or organic SEO claims and stays independent from the
optional SMV-118 banner presentation.

## Deployment

Open decision: the Hostinger/staging deployment workflow still requires confirmation
from repository/server operations information that is not currently available.

The build must support a staging environment before production cutover.

### Authentication mail boundary (SMV-120A)

The `web` guard, `users` provider and Laravel password broker remain authoritative. `User`
implements `MustVerifyEmail` and supplies Dutch verification/password-reset Notifications.
Verification URLs are temporary signed routes; password tokens remain hashed in Laravel's
`password_reset_tokens` table and expire after 60 minutes. Requests and resends have named
per-address/user-and-IP rate limits.

A successful reset replaces the password hash, consumes the reset token and rotates the
remember token. That invalidates persistent remember-me authentication; ordinary active web
sessions keep Laravel's existing session lifetime behavior and are not coupled to verification.

Verification is intentionally non-blocking during the legacy rollout: authenticated unverified
users retain their existing candidate/employer account flows and staff panel authorization stays
Spatie-role based. Future sensitive actions may opt into `verified` middleware ticket by ticket,
but this ticket adds none. Synchronous notification delivery is caught at the HTTP boundary so
SMTP failure never rolls back a created account or mutates authorization. Auth mail therefore
needs no queue worker; production still requires a valid HTTPS `APP_URL`, SMTP transport,
sender address/name and SPF/DKIM/DMARC acceptance. Automated tests fake notifications.
Public authentication uses the `nl` application locale and repository-owned `lang/nl`
authentication, password, validation and framework JSON strings. The configured default and
fallback are both Dutch; deployed environment values must not override these with English.

## Commercial transactional mail

Commercial mail deliberately uses a durable outbox rather than synchronous SMTP. `CreateOrder`
records the accepted pending-Order event and `ConfirmPayment` records authoritative payment
success after idempotent placement-credit grant. Both intents participate in the existing
business transaction; a unique Order/event identity absorbs retries and duplicate Stripe
webhooks. Queue dispatch is requested after commit and the scheduled dispatcher repairs any
intent left pending if that dispatch was unavailable.

`SendCommercialNotification` claims one row under a short database lock, releases the lock,
then calls the mail transport on the dedicated `commercial-mail` queue. Attempts, safe failure
categories and final state remain operationally inspectable without storing SMTP secrets.
Business locks never cover SMTP. A process crash or SMTP timeout after remote acceptance but
before the local `sent` update can still cause a repeated message; the system guarantees durable,
deduplicated intent and safe retry, not impossible database/SMTP exactly-once delivery.

SMV-120C extends the same outbox without introducing another mail pipeline. The employer submit
action records the manual Vacancy hand-off in its transaction. Manual Vacancy publication records
only when the canonical Vacancy and Company queries say the listing is currently public; imported
Vacancies and future `published_at` values are excluded. Company approval can complete that same
visibility boundary. The stable `vacancy:{id}:published` identity deliberately sends at most one
publication message across archive/re-publication cycles and ordinary edits.

`ReconcileRefund` records a refund confirmation only after the provider reports authoritative
success, credit reversal/review handling has completed and the operation still represents the
supported full Order amount. Pending, failed and partial outcomes do not create customer mail.
Allocated or active rights are described as requiring review and are never described as restored.
The existing validated operations BCC is the sole internal copy; no parallel paid-Order event is
created. A scheduled Vacancy that becomes visible only because time passes remains query-visible
without a scheduler, but cannot emit mail until a later explicit reconciliation mechanism exists.

SMV-120D reuses that durable intent and retry mechanism for accepted internal Applications. The
successful Application insert and two unique logical intents (`received` for the applicant and
`employer-notified` for the employer) share one database transaction; SMTP never runs in that
transaction. Applicant delivery snapshots only name, Vacancy, Company, submission time and an
optional authenticated account URL. The employer mailable reads the related Application to send
the submitted contact details, motivation and an optional still-present private CV to the Company
notification address, falling back to its owning User. External/e-mail application modes never
create Applications or notification intents. Application mail never uses operations BCC.

Contact submissions deliberately remain non-persistent. The operational `ContactRequestMail`
stays authoritative and synchronous; after it succeeds, a small queued Dutch acknowledgment is
sent to the validated sender address on `commercial-mail`. A short-lived hashed replay guard
prevents accidental duplicate acknowledgments without storing the submitted message or creating
a Contact model. Unlike the Application outbox, this acknowledgment has ordinary queue retry but
no durable domain intent because there is no durable Contact identity.

All custom transaction mail uses the shared email-safe `mail.transactional-layout` component.
Laravel Markdown authentication/contact mail uses repository-owned header/footer overrides. Both
paths use Dutch copy, SMV blue/slate branding, a text-safe brand fallback and no frontend CSS or
marketing tracking.

## Production-like acceptance data

SMV-109 is a disposable, repeatable acceptance dataset rather than another factory layer. It
will exercise representative Users/roles, Companies, manual and imported Vacancy lifecycle
states, application modes, saves, Applications, ImportSources, missing/reappearing import
history, outbound-click reporting and later Orders. It must never contain production
credentials, partner secrets or copied personal data. The same dataset is a dependency for
SMV-072 browser smoke and SMV-073 migration/deployment rehearsal.

## Sales-assisted manual placements

SMV-123 keeps sales-assisted agreements on the existing `Order`/`OrderItem` snapshot boundary
but marks them with `OrderChannel::ManualInvoice`. Their `ManualPlacementStatus` (draft, invoice
issued, payment recorded or cancelled) is deliberately separate from provider-neutral Order and
Stripe Payment state. External payments are stored in the one-to-one `manual_payments` ledger;
no Stripe Payment attempt or webhook is fabricated. Package price, VAT, currency, duration,
quantity and benefits remain immutable snapshots.

Staff create agreements through **Handmatige plaatsingen** and must explicitly register invoice
data before the controlled manual grant action can release credits. Release is row-locked and
idempotent, records the releasing staff user and source `manual_invoice` on the existing credit
grant event, and never changes an Order to Stripe-paid. The existing paid guard in
`GrantPaidOrderPlacementCredits` remains the Stripe fulfilment boundary. Staff can allocate an
available released right to a manual draft Vacancy through the existing `AllocatePlacementCredit`
action; publication and activation continue to use the established Vacancy/Company lifecycle.

Permissions are separate for preparing, allocating, issuing invoice data, releasing credits,
recording payment and cancelling an unreleased agreement. Employers see their own manual Order
and rights through existing account pages, without Stripe checkout/retry controls. Public invoice
checkout, PDF/accounting integration, partial payments, reminders, credit campaigns and automated
clawbacks remain deferred.

## SMV-127E — Personal account settings

Authenticated account routes expose GET/PATCH /account/profiel and PUT
/account/profiel/wachtwoord through the existing web guard. Form Requests authorize the
current user and controllers explicitly whitelist name/email or password. No requested user
identifier, role, permission or Company field is applied. Profile writes share a six-per-minute
user-and-IP limit. Sensitive changes require current_password:web; password strength matches
registration/reset and includes confirmation. The shared input component accepts an explicit
ID so both current-password controls have distinct labels/errors.

Email changes clear email_verified_at and send the existing signed verification notification.
Old-email verification hashes cease to match. Both old/new email broker reset tokens are
removed, remember authentication rotates and the current session ID regenerates. SMTP failure
leaves the changed email unverified, shows existing resend guidance and logs no mail payload.
The established non-blocking verification policy and Spatie-based panel authorization remain
in place; email changes never grant privileges. Company contact addresses stay separate.

Password changes use the existing hashed cast, consume the existing broker token, rotate
remember authentication and regenerate the current session. password_hash_web is refreshed
for Filament AuthenticateSession so the initiating session remains usable. Other ordinary web
sessions retain the existing lifetime behavior described under Authentication mail boundary;
this change does not introduce global session invalidation or a second auth system.
