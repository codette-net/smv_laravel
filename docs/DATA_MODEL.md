# SMV Data Model

## Purpose

Document the confirmed SMV-001 foundation, intended domain rules and known legacy
WordPress fields. Import mapping structures are now documented in `IMPORTS.md`; future
changes still require real source evidence and an explicit ticket.

## Primary domains

The repository currently has a broad model/schema foundation for:

- users
- companies
- vacancies
- applications
- categories / taxonomies
- packages
- orders / payments
- imports
- blog posts / blog categories

## Known legacy vacancy fields

Legacy WordPress metadata previously identified includes:

```text
_job_title
_job_description
_job_location
_job_reference
_job_deadline
_job_expires
_job_listing_featured
_job_cover_image
_application
_apply_link
_company_select
_salary_min
_salary_max
_rate_min
_rate_max
_filled
_featured
```

Potential normalized Laravel concepts include:

```text
_job_location       -> vacancies.location
_salary_min         -> vacancies.salary_min
_salary_max         -> vacancies.salary_max
_job_expires        -> vacancies.expires_at
_job_reference      -> vacancies.source_reference/reference, depending on provenance
_apply_link         -> application destination / URL
_company_select     -> company relationship
```

These mappings are guidance, not authorization to rename existing working columns without repository inspection.

The legacy `_job_cover_image` value is not yet a Vacancy-specific media contract. Company
logo/cover media and Blog featured media use the existing Media Library conventions; SMV-115
may add an optional Vacancy cover collection with Vacancy-first/Company-fallback presentation
without making an image required.

## Known legacy company fields

```text
_company_name
_company_description
_company_email
_company_phone
_company_website
_company_logo
_company_location
_company_tagline
_company_facebook
_company_linkedin
_company_instagram
_company_twitter
_company_video
_company_since
```

## Known legacy application fields

```text
_candidate_name
_candidate_email
_candidate_location
_candidate_title
_candidate_photo
_candidate_linkedin
_candidate_experience
_candidate_education
_candidate_languages
_applying_for_job_id
```

Because candidate/application data is personal data, migration/import/logging decisions must minimize unnecessary exposure.

## Company relationship

Company is a first-class entity. A Vacancy belongs to a Company rather than using a
duplicated employer string as its authoritative owner.

Conceptually:

```text
Company
├── Vacancies
├── Blog/content links (optional MVP relation)
├── Employer branding (later expansion)
└── Commercial/package relations as needed
```

Public Company discovery does not add persistence. It reuses `Category` through
`categoryables`, restricted to `CategoryType::company_category`, and applies one category
slug at a time. Public Company counts use `Company::publiclyVisible()` and card Vacancy
counts use `Vacancy::publiclyVisible()`. The categoryable unique constraint prevents one
Company/category relation from inflating aggregate counts. Company descriptions remain
sanitized rich text in storage and are converted to plain text before card truncation.

## Structured taxonomies and tags

`Category` remains the controlled polymorphic taxonomy model. Vacancy-facing category
types are `employment_type` (Dienstverband), `workplace` (Werklocatie), `sector`,
`function_area` (Functiegebied), `experience` (Ervaring) and `qualification`
(Opleidingsniveau). Categories have stable,
type-scoped slugs and may have a same-type parent; Sector uses this for its practical
one-level hierarchy. Legacy `vacancy_category`, `job_type` and `career_level` values,
plus existing Company and Blog category types, remain readable compatibility taxonomies.
Qualification uses the existing polymorphic Category storage: no assignment means unknown,
while “Geen specifieke opleiding vereist” is an explicit value.
Employment type adds the canonical Loondienst/Freelance/Stage choices without rewriting or
detaching existing Fulltime/Parttime assignments; those remain available as compatibility
values until a deliberate hours/employment taxonomy migration is approved.

SMV-084 makes taxonomy ownership explicit:

| Entity | Sector | Function area | Company category | Blog category |
| --- | --- | --- | --- | --- |
| Vacancy | Explicit | Explicit | No | No |
| Company | Explicit | Not in MVP | Existing explicit relation | No |
| BlogPost | Explicit editorial association | Explicit editorial association | No | Existing explicit relation |

All associations continue to use `categoryables`; its unique key prevents duplicate pivots.
Filament saves synchronize only the targeted Category type and validate every submitted ID
against that type. Company sectors never propagate to Vacancies, Vacancy taxonomies never
propagate to Companies, and Blog associations remain independent. Parent IDs must reference
the same type. Identical slugs across different types are valid and resolve by type plus ID.

Flexible descriptive Vacancy tags use Spatie Laravel Tags, not `Category`. Tags such
as AI, CRM, SaaS and B2B are free-form; filterable employment, workplace, sector,
function-area and experience values must remain structured Categories. Future imports
may map source values to Category IDs/slugs by type and may separately attach Tags.

## Vacancy import provenance

Imported vacancy provenance uses `ImportSource`. `import_source_id` is the authoritative
provider relationship and `source_reference` is the provider's stable vacancy identifier
where available. Imported vacancy uniqueness is provider-scoped through:

```text
import_source_id + source_reference
```

Manual vacancies may have both fields null. The physical `imports.source` column remains
only for legacy compatibility and must not become provider identity in new import code.

An imported Vacancy is never converted or detached in place. The staff manual-copy action
creates a new row with a new primary key and generated slug, `source=manual`, `status=draft`
and null source identity/snapshot fields. It reuses the existing Company and copies approved
editorial fields plus Category and Tag relations. Provider requisition/product/language/raw
salary metadata, seen/missing/source-offline state, publication timing, featured/filled
state and placement-package intent are not inherited. No source-to-copy foreign key was
added: the current system has no general Vacancy audit/provenance convention, and import
ownership must not be implied by a lightweight audit field.

Vacancy slugs are stable after creation and do not regenerate merely because a title is
changed.

## Vacancy compensation contract

Salary and freelance rate remain independent and may coexist on a Vacancy. The canonical
fields are `salary_min`, `salary_max`, `salary_currency`, `salary_period`, `salary_basis`,
`rate_min`, `rate_max`, `rate_currency` and `rate_period`. Amounts use the established whole-
currency-unit integer precision; a missing endpoint is null and is never treated as zero.

`salary_basis` is nullable for backward compatibility and accepts `gross_fte`,
`gross_offered_hours` or `unknown`. The basis controls wording, not filter eligibility.
Null and `unknown` imply neither gross pay nor FTE. No data backfill is required.

Comparable monthly salary means explicit EUR + `month` or `year` and a valid positive
one- or two-sided range. For yearly values both monthly search bounds are multiplied
by 12 without rounding. Stored amounts, display periods and structured data stay unchanged. Comparable hourly rate means explicit EUR + `hour` and the same range
rules. Zero, negative, reversed, missing or unsupported metadata is non-comparable. These
rules are available through Vacancy helpers/scopes and remain separate from
`publiclyVisible()`. SMV-083 composes those scopes with inclusive interval overlap in the
shared homepage/listing query. There is no currency,
assumed-hours or FTE conversion in this contract.

## Packages

`packages.slug` is the stable product identifier (`standard`, `superior`, `custom`).
Customer-facing `name`, `description` and JSON `features` are editable independently from
structured `price_cents`, `currency`, `vat_rate_basis_points`, `vacancy_duration_days`,
`placement_quantity`, `package_type`, quote/checkout flags and validity dates. Staff-only
`operational_notes` record manual Superior fulfilment without claiming automated ranking or
advertising. `is_active` controls publication; checkout additionally requires an approved
current price, tax configuration, positive duration/quantity and non-quote semantics.

Standaard is initialized at EUR 189/60 days/one placement, Superior at EUR 398/initially
60 configurable days/one placement, and Maatwerk at a EUR 950 starting price with no direct
checkout. All are net prices approved through 2026-12-31. Package administration deliberately
does not expose create/delete actions, preserving stable product codes and historical
OrderItem relations. Future bundles may use OrderItem quantity and later issue separately
tracked placement credits. `packages.commercial_priority` stores the configurable signed
integer package score by stable product code; Standaard 0 and Superior +20 are initial defaults,
not immutable domain rules. The configured value is usable only through a valid paid
entitlement.

## Orders and payments

The employer placement hand-off creates or reuses a pending Order linked to the owned Vacancy.
It does not publish the Vacancy or grant an entitlement. `Vacancy::placement_package` remains
the selected intent; the immutable Order/OrderItem rows are the commercial snapshot.

SMV-110 establishes the provider-independent Order boundary. `CreateOrder` validates that the
purchaser owns the Company and that any linked Vacancy belongs to that Company, then creates
an Order and one or more OrderItems atomically. OrderItems retain the purchased product code,
label, quantity, unit price, subtotal, currency, VAT rate/amount and total snapshots, plus the
purchased package type, placement quantity, duration, package priority and relevant benefits; the
Order retains aggregate money snapshots and a stable `SMV-*` reference. The current approved
catalog is the persisted `Package` model, resolved through stable `AdvertisingPackage` slug
values with safe bootstrap configuration for fresh/test installs. `placement_package` remains intent only and is
linked through an OrderItem; creating an Order does not grant entitlement or publication.
The supported MVP default VAT is 2100 basis points (21%) and remains configurable per Package;
tax-incomplete products fail closed for checkout while Order/OrderItem tax snapshots remain
immutable. SMV-111 defines provider-neutral payment state and fake pending/success/failure/cancelled/
duplicate-callback/retry scenarios without network access. Payment is a separate attempt
record: an Order can have multiple failed/cancelled attempts, while only one successful
attempt transitions the Order to `paid`. `idempotency_key` and `provider_reference` are
unique attempt/provider boundaries; amount and currency always come from the Order snapshot.
The historical `provider`/`provider_payment_id` and `raw_payload` fields remain readable for
legacy records, but the old `mollie` schema default is not provider selection. Explicit
`PAYMENT_GATEWAY` configuration selects Fake or Stripe. Stripe Checkout Session IDs are stored
as provider references; PaymentIntent IDs are populated from verified provider events.
`payment_webhook_events` is the provider/event idempotency ledger and optionally links each
processed event to its Payment. Browser return pages do not mutate financial state.

SMV-120B adds `commercial_notification_outbox`. SMV-120C makes the Order link nullable and adds
nullable Vacancy and OrderOperation links; SMV-120D adds a nullable, restricted `application_id`
so the same outbox can represent commercial and accepted-Application lifecycle events without a
parallel delivery system. Order/payment confirmations retain their Order and
optional authoritative Payment; submission/publication events link a Vacancy; refund confirmation
links the Order, Payment and authoritative refund operation. Every row snapshots the recipient and
minimum immutable presentation data and has a unique logical key; Order events also retain the
unique `(order_id, type)` boundary. Delivery state is
`pending`, `processing`, `sent`, `retry_pending` or `permanently_failed`, with bounded attempt,
timestamp and safe failure-category fields. No SMTP credentials or full rendered message is
stored. The Order-created intent exists only for accepted pending/payment-pending Orders; draft
and abandoned intermediate records remain silent. The payment intent is recorded only by
`ConfirmPayment`, after credit grant succeeds in the same transaction.

Each accepted internal Application can own at most one applicant receipt intent and one employer
notification intent through stable logical keys. The applicant payload excludes email, phone,
motivation and CV path; the validated recipient is snapshotted separately. Employer delivery uses
the restricted Application relationship for its intended private details and optional CV. Contact
acknowledgments add no schema because the Contact flow intentionally persists no submission.

### Promotional Vacancy banner

`vacancies.promotional_banner_enabled`, nullable UTC start/end timestamps and short optional
text define only a listing presentation variant. A Vacancy owns at most one optional
`promotional-banner` Media Library image. Banner eligibility remains a runtime presentation check
after the normal public Vacancy and Company constraints; it never changes commercial score,
`is_featured`, placement credits, publication or application data. Without its own image, the
listing uses the existing Company cover/logo fallback.

## Commercial ranking and paid placement entitlements

SMV-050B keeps commercial ordering separate from lifecycle, search eligibility and the existing
`is_featured` presentation flag. `companies.commercial_priority` and
`vacancies.commercial_priority_adjustment` are signed small integers defaulting to zero; staff
inputs are bounded to -1000 through 1000. `packages.commercial_priority` stores the third
configurable component. Effective priority is derived in the Vacancy SQL query and is not
persisted redundantly:

`effective_priority = entitled package priority + Company priority + Vacancy adjustment`

`EntitledVacancyPackagePriority` supplies the first component only from a non-reversed,
non-review-blocked
`placement_credits` row whose allocation is activated and whose validity window contains the
current time. It also verifies Vacancy and Company public eligibility in the correlated SQL
expression. `placement_package`, Order state and Payment state are not ranking evidence by
themselves. Company/Vacancy values may be negative. Correlated Company selection and
deterministic date/ID tie-breakers keep pagination server-side; `published_at` is never a score
workaround. There is no temporary-expiry field or redundant effective-score column.

`placement_credits` contains one immutable purchased unit per grant sequence, owned by a
Company and linked to its originating Order and OrderItem. It snapshots package/type, duration,
commercial priority and benefits and stores allocation, activation, expiry and future reversal
timestamps. The unique `(order_item_id, grant_sequence)` key prevents double grant, while a
unique nullable `vacancy_id` plus row locks prevents double consumption. One OrderItem quantity
may therefore grant several independently redeemable credits without a mutable Company balance.

`placement_credit_events` retains the append-only grant, allocation and activation history with
stable deduplication keys and optional actor/Vacancy context. Payment confirmation grants and,
when one linked manual Vacancy is unambiguous and eligible, allocates one credit; neither action
changes review/publication state. Employer redemption is Company-scoped and accepts only a
compatible manual draft. Activation occurs when both the allocated Vacancy and Company become
publicly eligible. The activation timestamp is the effective `published_at`, expiry is that
instant plus the snapshotted duration, and an existing earlier Vacancy expiry is never extended.
Later edits, archiving or reactivation do not restart the term. Manual/imported publications do
not require credits; they simply receive no package ranking component.

`placements:reconcile-paid-orders` is the retryable operational repair path. It processes only
paid Orders and uses the same idempotent grant action as `ConfirmPayment`. Historical OrderItems
without the new entitlement snapshots are deliberately not inferred from mutable Package rows.

SMV-117 adds `order_operations` rather than rewriting historical Payment attempts. The unique
Order/type boundary permits one cancellation and one full refund workflow per Order; the unique
idempotency key and provider/reference pair make retries durable. Each row records Order,
nullable Payment, operator, mandatory internal reason, requested amount/currency, timestamps,
action/status, provider outcome/reference and bounded safe failure metadata. The existing
`payment_webhook_events` ledger may link a refund event to this operation.

`placement_credits.review_required_at` and `review_reason` represent a confirmed financial
refund whose allocated commercial fulfilment needs a human decision. Such a credit is neither
available nor rank-bearing, but remains attached to its Vacancy and is not described as fully
reversed. An unused credit instead receives `reversed_at` and an append-only reversal event.
Allocated/active cases receive a deduplicated review-required event. No path creates a
replacement credit, renews a term or changes Vacancy publication.

## Benelux place reference

Vacancy `location` remains free text. SMV-114 may introduce a normalized Netherlands,
Belgium and Luxembourg place reference with aliases and country/region metadata for import
normalization and future autocomplete. It must initially remain a reference/normalization
layer rather than an immediate foreign-key replacement. SMV-083A's structured province value
remains deferred until an explicit validated value is approved; no geocoding, radius search
or province guessing is part of this contract.

SMV-001 established soft deletion on important operational models where the schema
already supported it. Financial and historical records are protected from accidental
parent-deletion cascades. Historical read screens may later need to include soft-deleted
parents explicitly.

Mapping profiles, source transformations and company matching policy belong to SMV-030
and must be based on real feed examples rather than invented here.

## Blog

`BlogPost` is a native Laravel content model. Its MVP fields are title, stable unique
slug, nullable excerpt, content, legacy `featured_image` compatibility reference,
Media Library `featured` media, status, `published_at`, timestamps and `deleted_at`.
The existing required `author_id` remains for schema compatibility but is not shown on
public pages. `publiclyVisible()` requires a published, non-future post; soft-deleted
posts are excluded.

SMV-061 adds optional controlled content relations without a second taxonomy system:

- multiple `Category` records through the existing `categoryables` morph relation,
  restricted to `CategoryType::blog_category` in Blog administration and public queries;
- multiple Spatie Tags through `HasTags`, restricted to type `blog`;
- `blog_post_vacancy` and `blog_post_company` many-to-many pivots for manually selected
  related content.

SMV-088 also lets a BlogPost select exact `function_area` and `sector` Category records
through the same `categoryables` relation. Type-scoped synchronization changes only the
edited taxonomy type, so Blog categories and the other Vacancy taxonomy remain intact.
Parent and child Categories are explicit independent selections; no descendant inference
or cross-type slug matching occurs.

The public Blog only renders related records when their existing public visibility
scope permits it. Manual Vacancies rank before exact function-area and sector matches;
one bounded query deduplicates results and returns at most six without unrelated filler.
The relation itself is retained for editorial continuity. WordPress
blog content is deliberately not migrated or imported.

### Legacy planning reference

### posts

- id
- title
- slug
- excerpt
- content
- featured image/media reference if required
- status or publication state
- published_at
- timestamps
- SEO fields if no generic SEO mechanism exists

### blog categories

- id
- name
- slug

Exact field naming follows current repository conventions.

### Saved Vacancies

`users` and `vacancies` have a many-to-many relationship through `saved_vacancies`.
The composite unique constraint allows one save per User/Vacancy pair; both foreign
keys cascade only the pivot row when a parent is physically deleted. Vacancy soft
deletion therefore retains the save relationship. Saving is role-independent, while
new attachments are allowed only for Vacancies and Companies that are publicly visible.

`users` and `companies` use the equivalent `saved_companies` pivot with a unique
User/Company pair and the same parent-deletion behavior. This remains distinct from
Company ownership (`companies.user_id`) and from editorial Blog relations.

### User identity and registration intent

Public work seekers and employers share the same `users` table and Laravel `web` guard.
`RegistrationContext` is validated, transient onboarding intent (`job_seeker` or
`employer`), not a second stored identity model and not an authorization grant. The
existing `users.role` column is retained unchanged as a legacy registration classification;
it is not an authorization source and is read-only in User administration. Spatie roles
and permissions are authoritative for staff access. The non-staff `candidate` and
`employer` roles remain compatible onboarding markers, while employer capability requires
actual Company ownership and candidate capability follows owned activity. Saved content
and owned Applications work for any authenticated User, so one User may hold both contexts
without creating another identity or replacing roles.

### Candidate Applications

`applications.candidate_id` is the nullable, indexed relationship to `users`. New
internal submissions made during an authenticated session set this value server-side.
Guest submissions retain a null value. Historical rows are not assigned by matching
`candidate_email`, because an e-mail string alone is not treated as ownership proof.

`Application::candidate()` and `User::applications()` provide the ownership boundary.
The Vacancy relationship includes soft-deleted rows for historical continuity, but the
candidate account independently checks current Vacancy and Company public visibility
before rendering their title, Company or public URL. Application status continues to
use `ApplicationStatus`; candidate labels are a presentation mapping on that enum and
do not create a second stored lifecycle.

Save statistics remain derived data. Current totals and rankings aggregate the unique
`saved_vacancies` and `saved_companies` rows in SQL and exclude soft-deleted content.
There is no save/unsave Activitylog stream in SMV-080.

### Outbound apply clicks

`outbound_apply_clicks` is the provider-neutral raw event foundation added by SMV-097B.
Each row contains only `vacancy_id` and `clicked_at` (plus its primary key). Company and
ImportSource attribution remain normalized through `Vacancy`; no personal or request
metadata is copied into the event. A physical Vacancy deletion cascades its click rows,
while Vacancy soft deletion preserves them for later authorized aggregate reporting.
The composite `(vacancy_id, clicked_at)` index supports per-Vacancy ranges and the
standalone `clicked_at` index supports report-wide UTC date ranges. SMV-097C does not add
counter or aggregate tables: Filament totals and aggregate CSV rows are derived from the
raw events and existing Vacancy relationships.

Raw outbound click rows have an approved maximum retention of 24 months for bounded
operational and year-over-year commercial reporting. A daily UTC command removes rows
whose `clicked_at` is strictly older than the run's 24-month cutoff, in bounded ID batches.
Rows exactly at the cutoff remain. No longer-term aggregate is created, so reporting beyond
the retained window returns available/zero raw-event results rather than synthetic history.

### Vacancy detail views

`vacancy_detail_views` is a separate provider-neutral raw event containing only `id`,
`vacancy_id` and `viewed_at`. A physical Vacancy deletion cascades the rows; soft deletion
preserves them for authorized historical aggregate reporting. The standalone timestamp and
composite `(vacancy_id, viewed_at)` indexes support date-first and per-Vacancy range queries.
Company and ImportSource remain derived through Vacancy, matching outbound-click normalization.

The event records only a successfully rendered public Vacancy-detail GET response. HEAD,
preview, non-public and irrelevant internal responses are excluded. It stores no visitor
fingerprint, cookie, IP address, user agent, referrer or identity, so each row is a raw view and
cannot support a unique-visitor claim. Refreshes, prefetches and automated crawlers may count.

Raw view events use the same 24-month maximum, strict UTC cutoff and bounded pruning approach
as raw outbound clicks. Staff reports derive raw view totals and **raw outbound-apply CTR** for
matching filters as raw click count divided by raw detail-view count. A zero view count yields
an unavailable CTR, not a synthetic zero. No aggregate table or history beyond retained raw
events is promised. Aggregate reporting pre-aggregates each event table before joining, so
views-only and clicks-only Vacancies remain visible without multiplying counts.

### Public Category editorial content

Sector and function-area Categories may contain nullable `description` and `seo_description`
values. They are optional escaped editorial copy and do not affect slug or parent
relationships. Public category counts use the existing Vacancy lifecycle and public Company
scopes; parent counts include same-type descendants and deduplicate each Vacancy.

### Manual sales-assisted placements

SMV-123 adds a nullable `orders.channel` discriminator (`stripe` or `manual_invoice`) and
manual-placement fields for external invoice reference/date/due date, internal commercial note,
creating and release auditors and timestamps, plus `manual_placement_status`. Manual agreements
reuse immutable Order/OrderItem money and entitlement snapshots but never create a Stripe
`payments` row. `manual_payments` stores the exact externally received amount/currency, payment
date, external reference, recording user and optional note with unique Order and reference
boundaries. Manual status is therefore not a substitute for `OrderStatus` or provider Payment
state: an invoice may remain open while placement rights are already released. Manual credit
grants use existing `placement_credits` and append-only events with `grant_source=manual_invoice`;
the unique OrderItem/sequence key and row lock make repeated release safe.


## Selected legacy WordPress migration (SMV-073A)

No new schema. `Company.user_id` is nullable; minimal internally managed Companies can
be created as `draft` without customer accounts. Unresolved employer relationships use
labeled private per-post placeholders; known relationships retain source Company IDs,
and verified Laravel Company IDs/source-scoped employer mappings are reused. Existing
Companies are not modified, including public Companies reused for a private Vacancy.

The inactive upload-only source `legacy-wordpress-selected-smv-073a` uses
`configuration.legacy.workflow=draft_first` and the existing unique
`(import_source_id, source_reference)` pair for exactly 11 WP posts. `source_reference` is
the WP post ID. The source's mandatory Company FK is an independent bootstrap anchor.
Known employer mappings use `wp-company:<id>`; unresolved ones use
`wp-vacancy-company:<post_id>` and must not be interpreted as verified employers.

`configuration.legacy.records[post_id]` stores original Vacancy/Company IDs, WP slug/date,
featured/expiry metadata, input hashes, creator and follow-up warnings. Only this CLI
creates records; every new Vacancy is a draft. Reruns never overwrite manual Company,
content, destination, media, taxonomy, dates, status or featured edits. Source discovery
and generic-import exclusion also use Vacancy markers and Import history, preventing
namespace duplication or synchronization after editable source-setting changes.

Publication is separate through individual admin Filament edits: approve the Company,
complete content/destination, and set Published. The new manual-Vacancy credit guard is
unchanged; no fictitious entitlement or account is created. Legacy featured styling is
editable editorial presentation, with no paid ranking or related-list bonus. See the
[workflow/runbook](SMV_073A_SELECTED_LEGACY_MIGRATION_REVIEW.md).
