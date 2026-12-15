# SMV-125 commercial ranking review

## Audit before implementation — 15 December 2026

Clean main and origin/main both resolve to c6ce770 after fetch. SMV-125 is absent from
repository documentation and branch names; reserved locally for this work. No external
issue tracker reservation is claimed. Work branch: feat/smv-125-commercial-ranking.

- VacancySearch applies package + Company + Vacancy adjustment before publication,
  creation and ID, only when no valid explicit sort was supplied. The UI nevertheless
  selects Nieuwste. Explicit Nieuwste is chronological; invalid input uses commercial order.
- EntitledVacancyPackagePriority already requires an activated, unexpired, unreversed,
  non-review credit and a publicly eligible Vacancy/Company. Package intent and a paid
  Order alone contribute zero. Company and bounded Vacancy adjustments are independent.
- CreateOrder copies Package commercial_priority and includes_featured into immutable
  OrderItem snapshots. GrantOrderPlacementCredits copies those into PlacementCredit.
  Allocation is Company-scoped; publication activates the term once and clamps expiry.
  None of these actions copies includes_featured into Vacancy.is_featured.
- Vacancy.is_featured is staff-editable, defaults false for employer drafts/manual copies,
  and may survive import updates. Cards/detail use it directly. It does not contribute to
  general commercial ranking. Superior +20 can therefore exist without featured styling,
  and cosmetic styling can exist without any credit and survive credit invalidation.
- Package.is_featured recommends the product in the catalogue. It is unrelated to Vacancy
  exposure. Package.includes_featured is stored but its presentation benefit is unfulfilled.
- No unauthorized *package ranking* from is_featured was found in the code. Staff can
  select cosmetic featured without entitlement; existing detail relevance also uses this
  flag. No staging/production records were inspected or changed, so no claim is made
  about actual historical unauthorized records or the particular staging credit state.
- Banner scheduling checks only flag/start/end in the model; public queries supply lifecycle,
  Company and filter eligibility. Both result partials interleave full-span banners with
  cards in one grid, leaving incomplete preceding rows. Banners currently receive no ranking.
- Banners are staff-managed editorial promotion, not a modeled paid product or credit benefit.
  Editors already have Vacancy editing and manageRanking authority. Employers/candidates
  cannot use these panel controls; import mappings do not expose commercial fields. Existing
  explicit, bounded staff Company/Vacancy adjustments remain the manual promotion mechanism.

## Implementation contract

Aanbevolen is the canonical default key. Rank active eligible banners first, then effective
commercial score descending, publication, creation and ID descending. Superior's existing
snapshotted +20 is the featured ranking advantage; no additional points or featured tie-break
are added because that would compensate the same benefit twice. Equal effective scores fall
through to dates/ID, including featured versus ordinary ties. A higher ordinary score wins.

Resolve entitled featured presentation from the same active/public credit eligibility as
package priority. Retain the independent historical/manual cosmetic flag without a score or
commercial tie-break. An invalid credit cannot itself provide styling; an independently set
cosmetic flag can still do so. No snapshots, purchases, flags or credits are backfilled.

Consecutive ordinary cards share a grid; banners are full-width siblings between these grids.
This preserves SQL/DOM order in all modes without dense placement, duplicate results or page
collection reordering. Shared search applies visibility and filters before SQL ordering/pagination.

No schema, dependencies, payment/publication guard or ranking authorization changes are needed.

## Review evidence and limits

Implemented the contract above with shared active/public/Company-matched credit queries and a
public effective-featured resolver. No staging financial/commercial data was changed. The code
explains the observed cosmetic-featured-below-ordinary behavior: presentation never contributed
to the general score, and the UI disguised the commercial default as Nieuwste. The precise
staging credit/adjustment state remains an operator acceptance check, not an inferred diagnosis.

Superior includes_featured now drives card/detail styling while its purchased priority supplies
the ranking advantage once. Standard has neither package featured exposure nor priority advantage.
Missing historical benefit keys fail closed. Historical independent cosmetic flags remain intact
without scoring or a featured tie-break. No unauthorized package-ranking path from those flags
was found; no production/staging record audit is claimed.

SQL sorts before deterministic pagination; filtered/hidden records cannot be injected. A correlated
benefit select avoids per-card queries (covered by a query-log test), and existing unique credit
Vacancy linkage avoids multiplicative joins. The previous score expressions remain additive; no
catalogue-wide PHP load, page reordering, schema or indexes are introduced. Query-plan/latency
acceptance on the actual MySQL dataset remains outstanding.

Verification: 841 Pest tests / 5,581 assertions pass; new ranking/admin tests cover all credit
states, snapshot immutability, explicit/bounded manual adjustments, equal-score date fallback,
visibility, default/explicit sorts, banners, DOM grouping, pagination and homepage/archive/AJAX
parity. Three local Playwright scenarios pass on installed Chromium 1248 with a temporary local
configuration, at 375/768/1440 px; desktop/mobile screenshots inspected. PHP/JS syntax, Pint,
Vite build, routes and git diff --check pass. Six existing public browser scenarios also pass
across focused runs after correcting component selectors, absolute-route expectations and history
completion waits. The final cosmetic admin-label changes were followed by 27 passing admin/ranking
tests (207 assertions). See BROWSER_SMOKE.md for commands/tooling and the
remaining staging/pinned-browser/MySQL/screen-reader acceptance. Status: REVIEW. No commit,
push, PR, merge, deployment, dependency, schema, .env or snapshot changes.
