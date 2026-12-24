# SMV Frontend

## Principle

Do not redesign the MVP from scratch.

The public frontend is based primarily on the existing Mosaic Tailwind template,
existing Blade conversions of that template, and selected job-board HTML templates.

The goal is to reuse and adapt the existing visual system to implement the MVP quickly
and consistently.

## Priority

reuse existing component
    ↓
adapt existing component
    ↓
compose existing components
    ↓
extract reusable component from an existing template/page
    ↓
create new component only when necessary

Do not introduce a second design system.

## Frontend stack

Public frontend:

- Laravel Blade
- Tailwind CSS
- Alpine.js for lightweight interaction
- Vite
- Mosaic-derived Blade components/templates

The canonical public frontend is implemented on `layouts.public`. Some older
layouts/pages remain prototypes or template conversions and are not part of the routed
application.

Blade `x-*` components are a preferred production pattern. Existing demo routes, route
names, layout wiring and prototype page architecture are not authoritative. Preserve
useful Blade components, Mosaic markup and assets, but do not preserve broken demo
architecture merely because it currently exists. `x-app-layout` may be adapted or
reused where it helps establish the canonical public layout.

The public website is Dutch. Navigation, forms, validation-facing labels,
vacancy/company UI, blog UI and SEO-facing copy should be Dutch. Internal code and
developer documentation may remain English.

Codex must inspect existing implementation before extending it.

## Important repository conventions

### `resources/views/components`

Contains reusable Blade components.

General UI components include forms, buttons, dropdowns, pagination, modals,
navigation and other Mosaic-derived UI primitives.

Notable application components currently include:

```text
components/app/header.blade.php
components/app/sidebar.blade.php

components/job/job-list.blade.php
components/job/job-sidebar.blade.php
```

Prefer extending these components where appropriate rather than duplicating them.

### `resources/views/pages/component`

Files ending in `-page.blade.php` are Mosaic component showcase/demo pages.

Examples include:

```text
accordion-page.blade.php
alert-page.blade.php
badge-page.blade.php
button-page.blade.php
dropdown-page.blade.php
form-page.blade.php
modal-page.blade.php
pagination-page.blade.php
tabs-page.blade.php
tooltip-page.blade.php
```

These are not necessarily production pages.

They should be treated as a component catalogue.

Codex may inspect these files to:

* locate useful markup
* identify existing Tailwind patterns
* extract reusable components
* keep styling consistent

Do not wire these demo pages directly into public MVP routes unless explicitly useful.

### Existing job pages

The repository currently contains job-related Blade files in:

```text
resources/views/pages/job/
    company-profile.blade.php
    job-listing.blade.php
    job-post.blade.php
```

and:

```text
resources/views/vacatures/
    company-profile.blade.php
    job-listing.blade.php
    job-post.blade.php
```

These are early/prototype implementations.

Before implementing public vacancy or company pages:

1. inspect both sets
2. determine which implementation is the newest/useful basis
3. identify duplicate markup
4. extract reusable components where useful
5. avoid maintaining two competing versions

Do not delete either set during initial discovery unless their relationship is understood.

### HTML job-board templates

Additional source templates exist under:

```text
resources/job_board_templates/
    index.html
    job-post.html
    post-a-job.html
    signin.html
```

These may be used as source material for:

* vacancy listing
* vacancy detail
* employer vacancy submission
* authentication-related flows

Reuse useful Tailwind markup and interaction patterns.

Do not copy entire template pages blindly.
Integrate relevant sections into the application's Blade layouts and components.

## Layouts

Current Blade layouts include:

```text
layouts/app.blade.php
layouts/authentication.blade.php
layouts/empty.blade.php
layouts/guest.blade.php
layouts/public.blade.php
```

The layout/controller/view flow is not yet considered final.

Some missing wiring or adaptation may be required to make the Mosaic-derived layout
work properly with Laravel routes/controllers.

Codex may improve this integration.

Establish one coherent public layout from the useful existing patterns. Do not create a
parallel architecture merely to avoid adapting existing components, and do not treat
the current layout wiring as a contract when it is incomplete or broken.

## Current public routes and components

The production public surface currently includes:

- `/`: controller-backed homepage with server-side Vacancy search/filter/sort,
  six-result pagination, public Company presentation and three latest public Blog posts;
- `/vacatures` and `/vacatures/{slug}`: canonical discovery and detail flow with
  public lifecycle filtering, taxonomy filters, deterministic sorting, related
  Vacancies and one application destination;
- `/bedrijven` and `/bedrijven/{slug}`: public Company discovery/detail pages with
  GET-based text search, one typed category filter, Media Library-first imagery and
  public Vacancy counts/relations;
- `/blog`, Blog detail, typed category archives and typed tag archives;
- `/adverteren`, `/over-ons`, `/tarieven` and `/contact`, including the operational
  general Contact form;
- shared responsive header/account menu and footer.

Reusable production components include `components/ui` form controls, buttons and
badges; Vacancy and Company cards; the homepage and listing filters; Blog cards; and
Laravel pagination. Search and filter state stays in GET URLs and Alpine adds debounced
or immediate submission plus loading feedback without replacing the server-side flow.

`home.blade.php` is the canonical homepage. `welcome.blade.php`, `pages/component`,
`pages/job`, `vacatures` and onboarding views are not routed production pages.

## CSS

Current CSS includes:

```text
resources/css/app.css

resources/css/template/style.css

resources/css/template/additional-styles/
    range-slider.css
    theme.css
    toggle-switch.css
    utility-patterns.css

resources/css/template/vendors/
    aos.css
```

Before creating new utility CSS:

* inspect existing styles
* prefer Tailwind utilities
* reuse existing template styles where appropriate

Avoid broad CSS rewrites during MVP development.

## Images and visual assets

Template, brand and selected legacy images are stored under:

```text
resources/images/
```

This is the preferred location for frontend source assets that are processed through
the project's Vite build.

Use semantic existing filenames where possible.

Template assets include, among others:

```text
company-bg.jpg
profile-bg.jpg
hero-illustration.svg
auth-image.jpg
onboarding-image.jpg
meetup-image.jpg
testimonial-*.jpg
company-icon-*.svg
```

The complete directory should be inspected before selecting or duplicating artwork.

### Asset rules

Prefer assets in this order:

1. real SMV brand assets
2. appropriate legacy SMV imagery
3. appropriate existing template imagery
4. new placeholder only when no suitable asset exists

Do not invent arbitrary remote placeholder image services.

Do not rename large numbers of existing template assets without a functional reason.

Where an asset has a known license/source requirement, preserve that information.

## Static public files

Assets intended to be processed and versioned by Vite should remain under
`resources/`.

Files that must exist at a stable public URL without Vite processing may live in
`public/`, for example where applicable:

* favicon/static browser files
* robots.txt
* manifest files
* specifically required public SEO assets

Do not move assets between `resources/` and `public/` without checking how they are
referenced.

## Key public MVP pages

Prioritize a coherent production-quality experience for:

1. homepage
2. vacancy listing/search
3. vacancy detail
4. company detail
5. application flow
6. employer vacancy submission where included
7. company listing if useful
8. blog index/detail late in MVP

## Vacancy frontend rule

Homepage and Vacancy listing share one server-side GET search. Keyword and place are always
visible. Secondary filters use an accessible native disclosure and cover employment type,
workplace, sector/function-area hierarchy, experience, qualification, Company and
compensation. The disclosure opens for active secondary state, retains that state during
automatic submissions and remains usable without JavaScript. Compensation uses
`vergoeding=maand|uurloon|uurtarief`, `bedrag_van` and `bedrag_tot` (legacy `uur` remains a
ZZP-rate alias); invalid input is shown in Dutch and is
not partially applied. Province remains deferred until an explicit structured value exists.

Manually created and imported vacancies must use exactly the same application models
and public rendering components.

The frontend must not care whether a vacancy originated from:

* Filament/manual entry
* JSON import
* XML import
* legacy migration
* later external API integration

Source-specific presentation is only allowed when genuinely required by source data.

## Component extraction strategy

When implementing a page:

1. inspect Mosaic demo pages
2. inspect existing application components
3. inspect corresponding existing SMV prototype views
4. inspect the job-board HTML template if relevant
5. compose the page from the best existing patterns
6. extract repeating markup into Blade components

Avoid premature component abstraction for one-off markup.

## Accessibility

When adapting template code:

* retain semantic HTML
* use proper form labels
* preserve keyboard accessibility
* maintain visible focus states
* use buttons for actions and links for navigation
* retain meaningful alt text
* ensure interactive Alpine elements expose appropriate state where necessary

Template markup may be improved where required for accessibility.

## Responsive behavior

The MVP must work well on:

* desktop
* tablet
* mobile

Do not sacrifice responsive behavior merely to reproduce a template screenshot.

## Next frontend implementation inventory

Before changing the frontend, Codex should create a short inventory containing:

* current layout relationships
* duplicated vacancy views
* reusable job components
* useful Mosaic component demo patterns
* useful sections from `job_board_templates`
* currently working routes/pages
* broken/missing layout wiring
* recommended canonical vacancy/company views

The repository-level inventory is complete; each public-flow task should still confirm
its canonical view and reusable components before replacing prototype wiring.

## Audit status (1 October 2026)

The recent public-site pass has completed much of the intended SMV-070 consistency
work: the production pages share the light SMV/Tidy-derived surface, cards, controls,
responsive filters, header and footer. SMV-071 remains partial until browser-level
keyboard/screen-reader behavior and responsive pages have received a deliberate
accessibility pass.

### SMV-071 source audit (20 November 2026)

The shared public shell now labels the mobile navigation, declares the mobile menu trigger as
`type="button"`, and restores focus to the trigger when either the mobile menu or account menu
is dismissed with Escape. The shared custom listbox preserves its server-rendered hidden value
for the no-JavaScript form path and focuses the selected option (or first option) when opened
with click, Enter, Space or either arrow key. The existing reduced-motion media query now also
limits global transitions and animations. These behaviors are covered by
`tests/Feature/AccessibilityRegressionTest.php` and the relevant public/account feature tests.
SMV-072B now adds Chromium evidence at 320/375/768/1024/1440px for the public menu,
search/cards, Vacancy detail/Application form and employer account/Order/credit pages. It also
drives Escape focus restoration, reduced motion and the custom listbox with the keyboard. A
manual screen-reader/zoom/real-device pass and the wider production browser matrix remain
release prerequisites; see `docs/BROWSER_SMOKE.md`.
SMV-072C resolves the homepage search issue observed by an external Chrome/Windows tester on
27 November 2026. The shared Vacancy filter previously called `requestSubmit()` after its input
debounce, replacing the full homepage and returning the viewport to the hero. JavaScript now
enhances the unchanged GET form by requesting the existing Home/Vacancy controller query and
replacing only the existing result partial after 350 ms. Successful state is reflected in the
URL/history; back/forward is reapplied to the form; active input focus, current caret and scroll
context stay undisturbed; stale responses cannot overwrite a newer query; and a polite status
message announces the new result count. Without JavaScript, the same form, routes and complete
server-rendered responses remain available. SMV-118 may render a future banner inside this
result region without adding a second search path or changing this interaction contract.

SMV-118A polishes the shared homepage and `/vacatures` listing without changing that query or
publication contract. Both pages now use the same wider `max-w-8xl` listing shell, vertically
stacked keyword/place controls, a responsive two-column advanced-filter grid at `xl`, and a
results-header sort control associated with the existing GET form. Native public selects remain
the deliberate convention: they have consistent styling, labels, focus treatment and a reliable
no-JavaScript fallback without introducing a second listbox implementation. The live-search
enhancement includes the external sort control in `FormData`, keeps its focus after the result
partial is replaced, and retains all SMV-072C scroll, history and stale-response guarantees.

The canonical `x-vacancy.card` now uses a compact 16–18 rem auto-fill grid, restrained borders
and shadows, a 16:9 Company image/logo area, title-first hierarchy, concise location and
compensation text, and taxonomy-specific badge colours. Monthly gross-FTE ranges are presented
as, for example, `Salaris: € 3.500 tot € 4.500 bruto per maand`; basis-neutral and hourly values remain
truthful and are not converted. Featured labels and top-right save controls have separate layout
space. The dormant premium presentation remains presentational only; no ranking, entitlement,
publication or application behavior changed.

SMV-121 makes the same contract explicit on cards and detail: salary uses `Salaris`/
`Salarisindicatie`, an hourly rate uses `Uurtarief`, and another known rate period uses
`Tarief`/`Tariefindicatie`. Unknown salary basis or currency is displayed as stored and is never
described as FTE or converted. Employer date-only deadlines are inclusive through 23:59:59 UTC;
Filament and imported exact timestamps keep their time and are rendered with that time.
The employer create/edit form now starts with three explicit choices: bruto maandsalaris,
bruto uurloon and freelance/ZZP-uurtarief. Its live preview follows the selected semantics;
minimum and maximum stay optional. Monthly data additionally records whether the amount is FTE
or for offered hours. Recognized records roundtrip through the same choice, while ambiguous,
non-EUR or otherwise legacy compensation is called out and preserved on unrelated edits.

Comparison with `main` confirms that SMV-121 did not change the ordinary `/vacatures` hero
surface, gradient/background, responsive spacing or directory alignment: only typed archive
title/subtitle content was added. The full-width promotional banner remains in its ranked DOM
position. An odd number of preceding cards can therefore leave unused grid space; filling it
would require moving a later result ahead of the banner or moving the banner itself, both of
which violate the ranking/order contract, so no result reordering is applied.

Vacancy detail groups sector and function-area links under **Ontdek vergelijkbare vacatures**.
The typed archives reuse the
existing filter form, search query, cards, pagination and public lifecycle scope; a parent sector
includes its descendants. Additional query state is `noindex`, while an empty valid archive is a
useful `noindex` page. `Wis filters` returns an archive to its category baseline and a general
listing/homepage to its unfiltered route, including place, advanced filters, sort and pagination.
The homepage results reuse the directory's filter chips. Removing a chip keeps the remaining
filters and sort, and both removal and reset update the homepage results and browser history.

The homepage employer cards and Company directory order active Companies by commercial
priority descending, then name and ID ascending. The directory supports text and category
filters. The Company featured flag styles cards, and purchased package priority applies to
eligible Vacancies. The homepage logo banner retains its own logo-first order.

Optional WhatsApp, Calendly and LinkedIn destinations come from `SMV_WHATSAPP_URL`,
`SMV_CALENDLY_URL` and `SMV_LINKEDIN_URL`. Only HTTPS URLs on the corresponding provider host
are rendered. Contact/footer reuse the same configuration; the homepage hero uses restrained,
accessible WhatsApp and LinkedIn icon links.

SMV-118B extends that presentation system into Vacancy detail, publishing and Blog surfaces.
Vacancy descriptions now sit in an off-white editorial panel with a restrained brand border,
shadow and four-pixel radius. Structured taxonomy and free-form tags remain visibly distinct;
public category/tag badges are limited to blue, emerald and slate families. `Uitgelicht` and
`Nieuw` use two green shades, and red is reserved for error/danger feedback. LinkedIn/copy-link
controls have explicit accessible names and live copy feedback. The existing shared compact
related-Vacancy card provides larger centered Company imagery, safe title wrapping and a
dedicated non-overlapping bookmark column on both Vacancy and Company detail pages.

The existing in-house rich-text field remains the publishing boundary and progressively exposes
active heading, bold, italic and list state without replacing its textarea fallback. Active toolbar
controls use mutually exclusive active/inactive colour classes, a high-contrast brand fill, border
and pressed state; the text-style control receives the same selected-state signal. The shared
custom select now also serves public Vacancy filters, with a native `<select>` fallback for
no-JavaScript GET submission, visible four-edge trigger/menu borders, selected/keyboard-focus
option treatment and Escape focus restoration. The Blog
index features the latest public article once, then offers typed category/tag filters and
oldest/newest sorting. Filter/sort discovery URLs are `noindex, follow` with the clean Blog index
as canonical; clean pagination retains the established page-1-clean/page-2-self-canonical rule.

Vacancy cards use a top-right bookmark icon with the shared white tooltip pattern; the
public detail page retains the explicit text control. Company cards use the equivalent
icon for separately persisted Company-profile saves. The Company information sidebar reuses that
same control in its dedicated top-right column, while configured social profiles render as
labelled icon rows rather than wrapping compact links. Vacancy detail reuses the canonical
public-Vacancy scope for an eager-loaded Company count and only shows `2+ openstaande vacatures`.
State is loaded outside Blade with the public query and never queried from Blade. The
premium variant remains dormant presentation code because no persisted listing tier
exists; do not treat that variant as completed commercial functionality.

SMV-118C keeps the Filament dashboard and staff resources within native Filament conventions.
The dashboard separates current saved-content KPIs from existing operational attention counts:
pending Vacancy/Company records, active commercial operations and placement credits that already
require review. Navigation badges use only cheap authorized pending-record aggregates. Vacancy
and Company tables put the established pending state first and then use deterministic recency;
they do not alter public ranking, publication or commercial lifecycle. Existing responsive section
grids and full-width rich-text inputs in Vacancy, Company, Blog and ImportSource forms remain the
standard; secondary table content stays toggleable while long primary titles wrap and retain a
tooltip.

SMV-118E completes the remaining shared public-shell polish. The single public header uses a
near-white surface with a restrained blue border/shadow on every page, bounded intrinsic logo
dimensions, consistent active/focus states, a 40px mobile trigger and the existing Escape/focus
return behavior. Account-menu hover/focus treatment uses the light blue brand surface. A shared
Alpine scroll-to-top control appears only after meaningful scrolling, is keyboard accessible and
uses instant rather than smooth movement when reduced motion is requested. It never reacts to
live-search result replacement, so SMV-072C scroll preservation remains unchanged.

SMV-118D implements that banner scope as an optional existing-Vacancy presentation. The shared
homepage and directory result partial renders an active, schedule-valid banner exactly once in
place of its normal card, spanning two compatible desktop columns and one mobile column. It uses
an optional Vacancy banner image before the existing Company cover/logo fallback, and retains the
same detail URL and save control. Because the banner stays inside the replaceable results region,
the SMV-072C GET fallback, scroll/focus/caret, URL/history and stale-response guarantees are
unchanged. Banner state neither reorders results nor confers commercial, featured or publication
status.

The retained component catalogue and job references are not reachable from
`routes/web.php`, but remain independently compileable through `<x-app-layout>` after
SMV-075. Obsolete prototype duplicates were removed; do not wire catalogue pages into
public routes merely to preserve them.

SMV-063 provides the first coherent Dutch content and brand layer:

- `resources/images/smv-logo.svg` and `smv_profile.png`, plus the blue/slate palette and
  current typography, remain the concrete SMV brand inputs used by production pages;
- the primary navigation is Home, Vacatures, Bedrijven, Blog and Adverteren on desktop
  and mobile;
- `/adverteren` explains the employer proposition and the confirmed seven-step process;
- `/vacature-plaatsen` is the noindex four-step employer conversion flow: package,
  Vacancy details, private preview and pending hand-off. Guests see the commercial
  choice before public login/registration; mobile keeps a compact current-step label;
- Filament Vacancy create/edit application destinations (SMV-113) now normalize enum-backed
  mode state, react across internal, external and e-mail transitions on new and existing forms,
  validate only the active destination, and constrain active external links to HTTP(S). The
  public placement flow remains unchanged;
- the Vacancy description step and owned Company profile description progressively
  enhance a normal textarea into the same compact Alpine editor for paragraphs,
  `h2`/`h3`, emphasis, lists and links. The accessible toolbar uses inline Lucide SVG
  shapes following the existing public inline-SVG convention. The textarea stays the
  no-JavaScript fallback; domain-aware server-side sanitization is the security
  boundary. Public Company/Vacancy content and private Vacancy preview share the scoped
  `rich-content` Typography presentation;
- `/inloggen` remains the single shared public login on the existing `web` guard.
  `/registreren` is an explicit choice between `Werkzoekende` and `Werkgever`; the
  corresponding forms receive a validated registration context. Work-seeker registration
  asks no Company fields and creates no Company. Employer registration clearly includes
  the existing pending-Company onboarding. Saved Vacancy/Company intents point new users
  to the work-seeker form, while placement points to the employer form; all resume through
  Laravel's intended URL. Invalid context input falls back safely to the choice page;
- `/account` is the normal public destination for authenticated users and is distinct
  from the staff-only Filament `/dashboard`. The overview derives context from actual Company
  ownership and account activity, not from one role string. Company owners receive an
  employer-first dashboard with active/pending Vacancy counts, open attention points, credit
  states and recent Orders. Candidate-only accounts lead with Applications and saved Vacancies/
  Companies; a Company owner with candidate activity retains both contexts without switching
  roles. Employers can complete owned Company
  profiles and browse owned Vacancies through `/account/vacatures`. Every authenticated
  User can review securely linked internal Applications through
  `/account/sollicitaties`, manage saved Vacancies through `/account/bewaarde-vacatures`, saved
  Company profiles through `/account/bewaarde-bedrijven`, and owned Orders through
  `/account/bestellingen`. Employers inspect available, allocated and active Company placement
  credits at `/account/plaatsingsrechten`, including originating Orders, related Vacancies and
  expiry. A compatible available credit can be assigned to an owned manual draft from that
  overview or selected on the existing private Vacancy preview, avoiding a duplicate Order;
  assignment never publishes the Vacancy. Unavailable items render
  without protected content. Account routes are private and
  `noindex, nofollow`;
- Filament User administration presents public account context, actual Spatie staff roles
  and associated Companies as separate concepts. Staff assignment is a controlled multi-role
  field; the legacy registration classification is clearly labelled read-only compatibility
  data and cannot grant access;
- Mijn sollicitaties uses existing badge components and intentionally shows only a
  candidate-facing status, submission date and still-public Vacancy context. External
  links, e-mail actions, private applicant fields and unavailable Vacancy/Company copy
  are not shown;
- the Filament dashboard includes a compact staff-only current-save widget. It shows
  aggregate Vacancy/Company totals and rankings, never saver identities, and is not a
  public analytics surface;
- pricing and the placement entry render the editable Package catalogue consistently:
  Standaard EUR 189, Superior EUR 398 and Maatwerk from EUR 950, all excluding VAT and
  carrying the approved 2026 validity label. Standaard/Superior continue into the
  moderated paid-placement flow and an owned Order summary with hosted Stripe Checkout;
  Maatwerk opens Contact with allowlisted package context. Checkout success/cancel pages show
  the persisted state and never claim payment before a verified webhook.
  Superior promotional wording may describe additional promotion, advertising, guidance and
  increased visibility, but must not disclose operational media budgets or promise a specific
  channel or banner placement;
- Contact retains the confirmed direct e-mail/telephone routes and now adds the SMV-062
  general-purpose form. It reuses the shared input, textarea, select and button
  primitives plus a Tidy-derived accessible status modal. Validation/failure feedback
  remains inline and the form does not require an account;
- homepage Company and Blog sections use live public data rather than hardcoded cards;
- a compact Tidy-derived employer logo strip sits directly below the homepage hero and
  uses only deterministic public Company data, contained logos or neutral letter
  fallbacks, links to Company detail and no unsupported partnership claim;
- reusable Company cards use a richer horizontal identity layout, a contained
  left-aligned logo or accessible letter fallback, safe plain-text profile introduction,
  public Vacancy count, limited typed categories and the unchanged circular async save
  control. The `/bedrijven` category browser scrolls horizontally on narrow screens and
  links to the current GET filter; dedicated category archives are deferred to SMV-077A;
- Vacancy cards support a vacancy-specific cover and a shared image source setting.
  Company and vacancy detail branding support round and wide logos.
  See [SMV-129](SMV_129_MEDIA.md) for image priorities and deployment.
- About/contact stock photography is limited to existing Tidy assets and remains subject
  to final stakeholder approval.

### Commercial UI boundaries

The Filament **Bestellingen** list labels its row action **Bekijken / acties**, making the two
state-dependent controls discoverable without duplicating their business logic. The detail exposes
two authorized Dutch actions: cancel an unpaid
Order and request a full paid refund. Both use a confirmation modal with mandatory internal
reason. The detail shows operation status, operator, amount, provider references and related
credit state, including a clear review state for allocated/active placements. There is still no
raw paid/refunded status control. Employer/candidate accounts cannot initiate these actions.
Private customer Order pages show the useful cancelled/refund state without the staff reason or
safe operational diagnostics. Public-account status badges consistently separate Order, Payment
and placement-review state. Dutch EUR amounts use the same formatter on the overview, Order list
and detail. A provider-confirmed refund can therefore read **Terugbetaald** while the attached
placement separately reads **controle nodig**.

SMV-120B adds no public delivery-status UI. Customer emails link back to the existing private
Order and placement-right pages. Staff can inspect each Order's transaction-mail type, pending/
processing/sent/retry/permanent-failure state, attempt count and timestamps in the existing
Filament Order detail; recipient addresses and transport diagnostics are not exposed publicly.

SMV-120C keeps the existing employer submission and account UI unchanged. Submission mail links
to **Mijn vacatures**, calls the state **In afwachting** and never claims public visibility.
Publication mail links to the canonical public Vacancy detail only after existing visibility rules
pass. Full-refund mail links to the private Order and distinguishes withdrawn unused rights from
rights requiring manual review. Delivery state and recipient details remain out of public pages.

SMV-120D leaves the internal application form, success route and authorization unchanged. A
successfully stored internal Application now creates durable Dutch applicant and employer mail
intents; validation failures and external/e-mail apply destinations do not. The applicant receipt
contains no motivation, phone or CV. Employer mail uses the Company notification address (owner
fallback), includes only the submitted Application details and attaches a CV only when the private
file still exists. The public Contact form keeps its existing success/error behavior and adds a
queued acknowledgment without echoing the submitted message. Transaction mail shares SMV
email-safe branding and does not depend on the frontend Tailwind/Vite bundle.

SMV-050B provides a dedicated staff-only Filament **Vacatureranking** overview rather than
overloading public or employer Vacancy forms. Its server-paginated table supports 25, 50, 100
or 250 rows, Vacancy title/reference search, Company/status/package filters, effective sorting,
bounded inline Vacancy adjustment and transactional bulk set/add/reset. Company administration
offers the one Company priority in its form and list; Package administration offers package
priority. Administrators and editors are authorized through policies, while employer/candidate
accounts cannot use these controls.

The public homepage and `/vacatures` keep the existing cards and filters.
SMV-125 makes **Aanbevolen** (`aanbevolen`) the visible/canonical default on the homepage,
Vacancy directory and typed archives. Missing/invalid sort values resolve to it in PHP and
live-search history/reset. Active eligible banners precede effective commercial score, then
publication/creation/ID descending. Explicit Nieuwste, Deadline eerst and A–Z retain their
chronological/deadline/alphabetical SQL ordering without commercial/banner overrides. Sort state
survives filter removal and pagination; explicit non-default sorts remain noindex/canonicalized.
The default key is equivalent to an absent sort for canonical unfiltered pagination. Current free-text
matching is boolean, so ranking cannot introduce a non-matching result. SMV-087 keeps detail-page
discovery deliberately separate from this commercial directory ranking: Company detail shows a
six-item featured-first preview, while Vacancy detail ranks same Company, exact shared typed
function area and exact shared typed sector before featured/date/ID ordering. Both use the shared
compact card, existing public scopes and saved state; no unrelated Vacancy fills an empty slot.
When more than six Vacancies match on Vacancy detail, the extra count subtracts the six shown
from the same public match set. The link shows that count when a sector archive, function-area
archive or Company filter covers the complete set. Mixed matches can open the Vacancy directory
through a general link.
Temporary boost expiry is not implemented.

SMV-088 reuses that compact card on Blog detail under **Gerelateerde vacatures**. Eligible
manual editorial links remain first in their established publication-date/ID order, followed
by exact explicitly selected function-area and sector matches. Automatic groups are featured
first and then date/ID ordered. The section is hidden when no relevant public result exists.

SMV-122 completes focused public release polish without changing domain behavior. Employer
compensation previews update locally while amounts are typed, including explicit invalid-range
feedback; the shared `x-ui.input` renders keyboard-operable Dutch show/hide controls for public
password fields. Checkout result pages describe pending, confirmed and interrupted payments in
customer language without exposing webhook or reconciliation terminology. Company detail keeps
one semantic identity block and uses an IntersectionObserver enhancement to transition from a
larger initial cover presentation to a restrained translucent profile header; static fallback,
image fallbacks and reduced-motion behavior remain usable without JavaScript.

SMV-084 adds no public redesign. In Filament, Company editing now presents separate
**Categorieën** and **Sectoren** multi-selects with parent-aware labels; Vacancy Sector and
Function Area controls retain the same convention. Typed validation prevents forged cross-type
IDs, while the compact Company table shows at most two sector badges before truncation.

SMV-116 adds only the compact account placement-credit overview and credit selector to the
existing employer flow. Staff inspect the same immutable grants and their event history through
the read-only Filament **Plaatsingsrechten** resource and Order/Company infolists. There are no
raw balance controls. Standard/Superior ranking is active only during a published entitlement's
stored validity window; Maatwerk remains quote-only.

SMV-119 expands that overview without changing the SMV-116 lifecycle. Available, assigned/
scheduled, active and review-required totals are shown separately. Company approval, Vacancy
approval and future publication are named as the actual blockers; allocation still never
publishes, and the purchased duration still starts only on public eligibility. A refunded active
or allocated placement stays visibly pending manual staff review because an automatic commercial
resolution has not been approved.

SMV-097A extends the existing staff reporting screen with raw public detail-view and outbound
click totals, per-Vacancy/Company/ImportSource breakdowns, CSV and a clearly labelled
**Externe sollicitatie-CTR (ruw)**. Zero-view ratios display `N/B`; ratios are not capped.
The report explicitly avoids unique-visitor, completed-application, hire, partner-confirmed or
billable-click claims. There is no public/employer analytics UI and no cookie, fingerprint,
IP, user-agent, referrer or identity tracking.

### Category discovery

`/vacatures/categorieen` provides separate Sectoren and Functiegebieden sections with public
Vacancy counts and canonical archive links. Empty categories are omitted and an empty overview
is noindex with a useful fallback. Typed archives expose accessible Dutch breadcrumbs, optional
escaped introductions and, for sector archives, bounded explicitly linked public Companies.
Function-area archives never infer Companies.

Public Company detail pages show every explicitly assigned Sector as a canonical linked badge;
Company cards show at most two deterministically ordered Sector links when the relation is
eager-loaded. Company categories remain separate and are never linked to Vacancy Sector
archives. Vacancy Sector and Function Area badges retain their existing typed archive links.

SMV-118 is the coordinating UI/UX parent. SMV-118A completes the shared listing/card/filter
polish described above, and SMV-118B completes Vacancy detail, publishing and Blog discovery
polish. SMV-118C (Filament backoffice) and SMV-118D are implemented with manual acceptance outstanding; SMV-124 extends the backoffice work. SMV-118D preserves the original optional banner
contract for an existing Vacancy: full container/grid width where supported, `col-span-2` on
suitable desktop grids, a responsive mobile layout, optional banner-specific image and short
text, and admin-controlled placement/scheduling. It keeps the normal Vacancy detail link,
lifecycle and application tracking. Banner state is independent from `is_featured` and
Superior entitlement, and must reuse existing Blade, Tailwind, accessibility and
image-handling conventions.

Open copy, commercial and asset approvals are maintained in `CONTENT_STATUS.md`. The
repository still contains a large unused Mosaic asset library; audit usage before release
instead of deleting it blindly.

### Public account authentication

SMV uses the existing public layout and shared form controls for Dutch login, registration,
email verification and password recovery. Registration still resumes saved-item and employer
placement intent. New accounts receive a signed, expiring verification link and see an account
banner until confirmed; this is deliberately guidance rather than a global access gate so legacy
candidate, employer and staff accounts are not locked out. The forgot-password response is the
same for known and unknown addresses. Red is reserved for actual validation/delivery errors.

### Sales/admin handoff for manual Orders

SMV-123G keeps the existing manual Order, OrderItem, PlacementCredit and Vacancy relationships. The
Filament display label is **Handmatige bestellingen**; `/dashboard/manual-placements`, resource
names, models and `manual_placements.*` permission IDs remain unchanged. After creation Sales lands
on the Order detail. Its first section shows Company, package/quantity, calculated credits,
commercial Status, invoice status, release/available counts and the next step. Before release it
explains that an admin must register the invoice and release credits while Sales may prepare a draft.
**Conceptvacatures bekijken** opens the Vacancy list filtered to that Company and drafts;
**Nieuwe vacature maken** opens the standard create form with authorized `company_id` preselection.
Neither action links a Vacancy to the Order.

The queue separates **Factuur registreren**, **Credits vrijgeven**, **Betaling openstaand**,
**Voltooid** and **Geannuleerd**. Admins default to the invoice/release queue; editors default to
their own non-cancelled sales Orders, identified by `created_by_user_id`. Company, Order Status,
invoice state, release state and actionable views are filterable. A role-specific badge counts only
admin invoice/release work for admins or the editor’s Orders with available released credits for
Sales. This existing state-based badge/filter is the durable handoff; repeat release stays
idempotent and cannot duplicate the badge count. Editors see no internal invoice references,
payment details or commercial notes. Admin controls are grouped, the current next action is primary,
disabled prerequisites have explanations and cancellation is last/destructive. Users without
permissions get the handoff guidance without admin action controls.

Vacancy editing puts the canonical credit/publication section near the top, directly after Vacancy
identity. It reports no linked credit, an allocated draft ready to publish, an active published
credit, or a blocker/review state. Allocating on the existing Vacancy detail shows an immediate
success message that directs Sales to edit and publish when eligible. Direct publication remains
guarded server-side, with no payment-recording prerequisite. The display label change does not
rename URLs or business fields.


### Commercial Filament presentation (SMV-123F)

Manual Order detail uses full-width, single-column sections: Betaling en credits, Handmatige
bestelling, Gerelateerde credits en vacatures. The reference is the heading and current status the
subheading. Existing invoice/release/payment actions appear once in a visible vertical stack near
the status summary; cancellation has its own destructive area last. Unauthorized financial controls
are hidden; authorized controls retain prerequisite tooltips, confirmations and domain authorization.
Company draft/new Vacancy links remain in the header, separate from financial approval actions.

Commercial money displays use the shared cents formatter, including Package, Order and manual
Order lists/details. Dates use `d-m-Y` or `d-m-Y H:i` in the configured application timezone; audit
strings include seconds. Tables wrap Company/Vacancy/package summaries and truncate references
with full-value tooltips; detail values remain complete. Amounts align right. Invoice reference and
release timestamp are toggleable columns. SMV-123G's role-aware manual Order priority is preserved.

Credits default to created_at descending, then ID descending, with sortable created/granted,
allocated, activated, expiry, Company and package columns. Status is computed and deliberately not
sortable. Status filtering follows canonical precedence in SQL (reversed, review, available,
allocated, scheduled, expired/active). Company, package, authoritative Order channel and inclusive
granted-date range filters are available. Stripe-channel acceptance fixtures retain their explicit
fixture metadata on detail. No ambiguous global credit navigation badge is added. Audit events and
source payments are loaded on detail rather than for every listing row.

Sidebar order: Content & Vacatures (Vacatures, Bedrijven, Sollicitaties, Blog, Categorieën),
Commercieel (Handmatige bestellingen, Credits, Bestellingen, Pakketten, Vacatureranking), Imports
(Importbronnen, Importmapping, Werkgeverkoppelingen, Importhistorie), Rapportage, Beheer (Gebruikers, Rollen via the existing Shield plugin).
Only navigation labels/group/sort changed; permissions and URLs retain their identities.
SMV-123H adds operational manual Order mail through the existing commercial outbox; see PAYMENTS.md for verified recipients and staging acceptance.

### Bulk publication and backoffice presentation (SMV-124 — REVIEW)

The Vacancy list offers **Geselecteerde vacatures publiceren** only to admins/super-admins.
Selection is capped at 100. The confirmation shows eligible/blocked totals and reasons;
only the reviewed eligible set is attempted, with fresh checks and one transaction per
Vacancy. Results distinguish published, skipped and failed records and refresh the table.
Imported editorial approval needs no manual commercial credit and never enables automatic
feed publication. Manual drafts still require released, allocated, matching credits;
employer moderation, expiry, filled/missing/source-offline and archive safeguards remain.
There is no new bulk return-to-draft/archive/delete shortcut.

The dashboard registers `resources/css/filament/dashboard/theme.css` through Vite. This
extends the installed Filament theme and scans the existing Filament Blade/PHP classes,
so preview cards, table bounds and JSON containers actually receive their utility styles.
Build assets after checkout. Public layouts/components and SMV-123F navigation stay intact.
Preview filters/buttons and badges use Filament primitives; title/reference values clamp
to two lines with complete detail/tooltip values. Normalized/source/provenance JSON stays
escaped, formatted and bounded in collapsible details. Mobile preview rows stack within the screen width; larger tables keep overflow
inside a keyboard-focusable region. Location remains available in record detail.

Import history defaults newest first with source/outcome filters, applied = created +
updated, separate skipped/failed counts and optional snapshot/raw diagnostics. Extra
provenance columns remain available in the column selector and full detail. Dashboard
`StatsOverviewWidget`/`TableWidget` sections show operational attention, seven-day run
totals/recent runs and current save totals/sortable rankings. Queries aggregate in SQL and
tables paginate five rows; polling is disabled. Saves are current pivot state, never
historical events. Repeat imports count again in run totals. Financial/import totals are
admin-only; editors keep editorial and aggregate engagement information without saver identities.
See [the publication audit](SMV_124_BACKOFFICE_REVIEW.md) and BROWSER_SMOKE.md for checks.


## SMV-125 — commercial exposure and banner layout (REVIEW)

See [the audit and review contract](SMV_125_COMMERCIAL_RANKING_REVIEW.md). Public featured card
and detail styling now resolves a valid active credit's includes_featured snapshot as well as
the independent historical/manual cosmetic flag. Superior keeps exactly its snapshotted +20;
no extra points or featured tie-break are added. Current Package edits do not change purchased
benefits. Invalid credits supply neither package score nor package styling. Manual cosmetic
styling remains possible without any score advantage; explicit bounded staff adjustments keep
their existing authorization. Detail relevance order remains its existing separate contract.

The shared `x-vacancy.result-list` renders consecutive ordinary cards in their existing responsive
grid and full-width banners as siblings between those grids. Grouping preserves the already
paginated SQL sequence; it never sorts the collection. Default banners appear before normal
grids; mixed explicit orders remain in DOM/keyboard/reading order with no skipped grid cells,
dense placement or duplicate Vacancy. Existing banner image fallback, links and save button
markup are preserved. No new imagery or CSS framework is introduced.

Filament labels distinguish handmatige opmaak, the snapshotted uitgelicht recht, Package catalogue
recommendation, Company/Vacancy score components and scheduled editorial banners. Package admins
can configure includes_featured for future purchases; existing snapshots remain immutable. The
ranking page's read-only benefit/banner columns do not grant rights or change existing policy.
Editors already have explicit manageRanking and Vacancy edit authority; employers, candidates
and import operators gain no commercial configuration surface. No paid banner product exists.

## SMV-127 — Public polish and filter input

Public compensation fields share FilterAmount whole-unit normalization on homepage and
Vacancy index. Dot/comma thousands groups and an optional leading euro sign are accepted;
fractions/currency or period inference are rejected. The existing comparable compensation
scopes remain authoritative. Live validation is included in the replaced results region.
The shared JavaScript owns a cancellable 350 ms debounce so submit/reset/history cannot
leave a pending input timer that rewrites navigation. Focus is captured at response time.

The existing select-dropdown supports optional searchable place options with unchanged GET
values and native no-JavaScript fallback. Opening respects focus already moved into an option.
Vacancy-card media is white; logos contain, Company covers cover, with optional image-fit
override. Featured ribbons/badges reserve logo/bookmark space. Missing locations show a
presentation-only Overal fallback. Header/account navigation uses bundled inline Lucide SVGs
with its license under resources/icons. User-facing placement terminology is Credits.
Optional layout main_spacing clears headers only on pages that lacked their own spacing.
The branded Laravel 404 keeps HTTP 404 and noindex. See SMV_127_PUBLIC_UI_REVIEW.md for
file inventory, verification and the confirmed existing Hostinger app root/deployment steps.

## SMV-127E — Follow-up polish

The existing public compensation fieldset adds two native range inputs alongside the exact
text inputs. FilterAmount supplies the grammar and integer limit to Alpine; no duplicate
currency/decimal inference is introduced. Pointer steps are 100 for monthly salaries and 5
for hourly wages/rates. Keyboard arrows add/subtract that step from the exact current amount.
Crossing moves the opposite populated endpoint, and an exact value above the initial
10,000/month or 250/hour range expands the slider ceiling. Unset bounds remain unset in GET.
Switching compensation kind clears amounts rather than converting units. Reset/history
reuse vacancyLiveSearch and its select-dropdown-sync event.

Related Company vacancy cards use the shared [SMV-129 image source](SMV_129_MEDIA.md).
Public queries eager-load Company and Vacancy media. Logos are contained on white. The independent lower-right share button uses the Vacancy URL,
deduplicated smv/internal_share/vacancy_share UTM values, native share, clipboard and finally
a selectable link when clipboard access fails. Existing main links, canonical and outbound
apply tracking stay independent. The shared tooltip supports keyboard focus; existing
global reduced-motion CSS also applies to its transitions.

Blog images link to their article and Lees artikel is outlined. PublicContactLinks remains
the validated source for optional Calendly/WhatsApp destinations. The compact direct-contact
component appears near advertising hero CTAs and beside the contact form; no embed is used.
Advertising and the Blog index share the small section-wave. Its path paints only the dark
upper section, leaving the lower side transparent so the public page gradient continues.
The rounded featured tab has a small dark fold above the card edge; image links keep their
own rounded clipping while the outer card leaves the fold visible. Contact retains the
header's long logo and removes its duplicate square logo. See SMV_127E_PUBLIC_UI_REVIEW.md.
