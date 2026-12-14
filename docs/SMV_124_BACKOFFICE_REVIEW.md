# SMV-124 backoffice review

Status: **REVIEW**. Base: clean fetched `origin/main` at `efc970c`, 12 December 2026.
Ticket absent from BACKLOG and local/remote feature branches before starting.
Branch: `feat/smv-124-backoffice-ux`. No schema/dependency/env changes.
No commit, push, merge, deployment, remote feed execution or staging browser run.

## Publication audit and implementation boundary

There was no shared publication command. `CreateVacancy` and `EditVacancy` enforce staff
form guards; employer submission belongs to `EmployerVacancyController`. The canonical
model lifecycle is `Vacancy::saving` (sanitization and initial publication timestamp)
and `Vacancy::saved` (`RecordCommercialNotification::vacancyPublished` and
`ActivatePlacementCredit`). Allocation/release/grant actions and the credit event
ledger own commercial eligibility and idempotent activation. `VacancyImportRunner`
owns feed persistence, publication policy and verified missing/restored behavior.
`VacancyPolicy` governs staff editing; editors' narrower publication checks belong to
`VacancyPublicationEligibility` and the existing save handlers.

| Flow/state | Existing boundary and SMV-124 bulk behavior |
| --- | --- |
| Manual sales-assisted draft | Invoice registration, explicit credit release and Company/package-matched allocation remain mandatory. Bulk checks allocation, grant/order state, review/reversal/expiry and Company approval. Payment recording is not a second prerequisite. |
| Employer draft | Cannot skip submission/moderation through bulk publication without a lawful allocated commercial credit. |
| Employer-submitted pending, no package/credit | Existing staff moderation path remains available after Company/content/destination checks. |
| Admin-created | Existing create behavior is unchanged. An existing manual draft needs a credit, matching the edit guard; an existing pending moderation record retains that path. |
| Imported pending/draft | Explicit admin review is distinct from automatic feed approval and manual commercial entitlement. Active linked source, valid source reference, approved Company, valid content/destination and valid lifecycle required; no commercial credit/package may be attached. `review_required` is a legitimate editorial queue, not a requirement to enable automatic publication. |
| Already published, archived, expired, filled | Skipped; never republished or reset by this action. |
| Missing/source-offlined/deleted/disabled-source | Skipped; administrative bulk review cannot override source absence/offline state. |
| Future publication | Skipped with guidance to manage scheduling separately. Existing single-record scheduling remains unchanged. |

The new admin-only `PublishVacancy` wraps the existing model lifecycle in one transaction,
locks/reloads the Vacancy and associated Company/source/credits/Orders, and adds a minimal
actor-attributed `vacancy-publication` activity entry. Imported publication also acquires
the runner’s existing source cache lock, so it cannot race feed updates or missing/restored
reconciliation; a busy source returns a safe skip/retry message. No mapped content, source markers,
commercial ownership or feed policy is changed. Publication uses ordinary model save,
never a bulk status update or quiet save. Existing credit activation events and mail
intents remain transactional and idempotent. Runtime errors roll back one record and
return a safe failure message; logs contain only Vacancy ID and exception class.

`BulkPublishVacancies` bounds requests to 100 unique selections. Filament also caps
selection at 100. Confirmation includes counts and per-row reasons; its eligible set
is locked server-side and never expands during execution. Every approved row is checked
again under lock; rows deleted after confirmation still count as skipped. Results distinguish successful/skipped/failed and refresh the table.
Larger operations use repeated bounded selections; no queue/progress subsystem was added.

Publication requires the existing 50–20,000 visible-character description rule, title,
location, valid application mode/destination, positive ordered compensation where set,
and unexpired dates. Preview/import validation semantics are unchanged: persistence as
pending does not imply publication eligibility. A malformed imported record is blocked
even if the import pipeline accepted it for editorial review.

Existing delete/restore actions were audited and left under their existing policies;
no new archive/delete/status shortcuts were added. There is no guarded reversible
return-to-draft command, so no additional bulk transition was implemented.

## Presentation and metrics

The stock Filament theme did not scan application Blade utility classes. Registering a
scoped Filament Vite theme fixes the existing preview grids, column bounds and JSON
containers without introducing a package or changing public layouts. Build the new
entry with `npm run build` before serving this branch.

Preview remains capped at 25 normalized records. Summary status counts, mapping,
validation, provenance and source truncation are unchanged. Filament badges/buttons,
two-line titles/references, full detail values, stacked mobile rows, keyboard-focusable local table scrolling,
collapsible details and escaped formatted JSON improve inspection. Empty filters explain
that no records match. Location is available in detail on narrow screens.

Import history sorts start time descending, then ID descending. Source/outcome filters,
created/updated breakdown, sortable read/applied/skipped/failed counters, optional snapshot
badge/raw diagnostic tooltip and detail/source links retain provenance. Dates follow
`d-m-Y H:i` in application timezone. Extra diagnostic columns remain selectable or in detail.
SMV-123F navigation groups, resource names, routes and ordering are preserved.

Dashboard stats/tables use SQL aggregates and server pagination (five rows per widget),
without polling, user identities, charts or historical-event claims. Current saves exclude
soft-deleted content and decrease after unsaves. Import stats sum runs started in the last
seven days, including repeated runs; they do not represent unique Vacancies. Failed-run
attention counts failed/incomplete runs or runs with failed records over the same window.
Manual Order attention reuses `needsManualPlacementAttention` (invoice/release work).
Review credits exclude reversed credits. Editors receive editorial attention and current
save totals/rankings; commercial and import widgets/totals are admin-only. Existing
underlying resource policies were not expanded.

## Evidence and acceptance limits

The owner reports two completed manual real VNOM runs, each reading/applying 47 rows,
with zero failures/skips and 47 VNOM Vacancies remaining after rerun. This supersedes
the initial report's unexecuted VNOM context only as operator-reported evidence: exact
run IDs/times, deployed SHA and screenshots were not supplied or independently inspected.
SMV-091 remains open for its separate commercial, mail, SEO, hosting and domain-cutover gates.

Baseline tests reproduced the already documented navigation expectation and manual-copy
credit failures (SMV-091 D01/D02). The tests now preserve SMV-123F navigation and exercise
lawful invoice/release/allocation before publishing a manual copy. D03's staging selector
is fixed with a positive read-only match; selection-only verification makes no request.

Validation results and the local browser evidence/prepared staging commands are recorded in
`BROWSER_SMOKE.md`. Final hosting, real-feed editorial decisions, pinned-browser visual
review and the broader SMV-091 acceptance remain separate.
