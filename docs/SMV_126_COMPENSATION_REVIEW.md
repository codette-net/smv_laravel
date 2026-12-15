# SMV-126 — Import compensation normalization

Status: **REVIEW**. P1 pre-launch blocker. Branch: `fix/smv-126-compensation-normalization`.
Base: clean synchronized `main` / `origin/main`, `b9133a3` (SMV-125 merged).
SMV-126 had no existing backlog entry or local branch; no competing loaded task was found.
No dependencies, schema, public URLs or public Blade/Tailwind markup changed.
No staging/production database access or mutation, commit, push, merge or deployment.

## Confirmed cause and evidence boundary

Read-only GET of the owner-supplied [Orange Career Indeed XML feed](https://app.8vance.com/api/feed/indeed/?company_id=34198)
on 15 December 2026, 16:40 UTC (17:40 Europe/Paris): root `source`, nine
`job` records. Raw download SHA-256:
`e0caa2b3e094ff64cfadeae91df5a3f47d3e60cdab3dc3802c55b0269bb72d37`.
Only reference numbers and salary text are retained in the sanitized XML regression
fixture; titles are synthetic. The full response is temporary, outside the repository;
contact, application and other irrelevant payload fields are not copied into evidence.
The endpoint is dynamic; this is an observed representation, not a provider guarantee
about every future numeric format or salary basis.

**Confirmed code defect:** `CompensationTextParser::amount()` removed all nondigits.
`4000.00` became `400000`; the `.00` fractional part was appended to the whole amount.
Running the pre-fix class from `b9133a3` against the actual downloaded XML reproduces all
three reported staging ranges exactly, including their original month/year periods.
This is one punctuation-removal defect, not two successive multiplications.

The repository's provisional JSON example is not this feed's contract. The larger JSON
fixture also contains decimal strings, but the old end-to-end test explicitly used
`annual_salary_to_monthly`, bypassing the broken text parser. That test cannot certify
the actual Indeed XML mapping or justify monthly conversion for it.

The exact staging ImportSource ID, saved ImportMappingField rows, historical payloads
and affected persisted rows have **not** been read. The live source plus deterministic
local reproduction confirms the mechanism and matches the reported symptoms; an
operator must still verify that the affected staging mapping uses these transforms.
Do not describe the local persistence results below as a staging database audit.

## Trace through the existing pipeline

| Stage | Observed behavior / evidence |
| --- | --- |
| Original source | XML `source/job`, stable-looking `referencenumber`, one text `salary` containing currency, decimal bounds and explicit period. Nine references are enumerated below; long-term identity stability still needs provider/operational confirmation. |
| Reader/discovery | `XmlReader` -> `SourceRecord`; discovery exposes `salary` as a string and retains `€4000.00 - €4750.00 per month` unchanged. The regression exercises `SourceFieldOptions::refresh()`. |
| Mapping | Local reproduction uses `referencenumber -> source_reference`, `title -> vacancy.title`, and `salary -> vacancy.salary_min/max/currency/period` using the respective `compensation_text_*` transforms. Reviewed `configuration.number_format=decimal_dot` matches the observed feed. No production profile is installed or silently changed. |
| Transform/normalization | Before: nondigit deletion. After: validate grouping and decimal grammar, accept whole major-unit value, reject nonzero fractions/ambiguity/overflow. Currency and period remain separate; basis is never inferred. |
| Validation | Existing positive integer, zero-as-unknown, reversed-range, metadata, taxonomy and employer rules remain. Normalization errors now also prevent normal-run persistence and verified-snapshot reconciliation. |
| Persistence | Existing `VacancyImportRunner` upserts by `import_source_id + source_reference`, filling only mapped/allowlisted fields. No arithmetic conversion, currency scaling or second multiplication occurs here. |
| Public presentation | Existing `compensationSummary()` / `compensationLabel()` format integer amounts with Dutch separators and the stored period. They faithfully displayed already-inflated values. No presentation fix or template replacement is needed. |

### Concrete source -> mapped -> persisted -> displayed results

These are **local reproduced** mapping/persistence/presentation results, using the
sanitized source salaries. Currency is EUR throughout; salary basis remains null.
The old mapped integers are exactly the values the existing persistence path stores
and its public formatting would display. The corrected mapped integers and period
are asserted equal to the actual persisted values for all nine records.

| Source reference | Actual source `salary` | Old mapped -> persisted -> displayed | Corrected mapped -> persisted -> displayed |
| --- | --- | --- | --- |
| 478095680 | `€4000.00 - €4750.00 per month` | `400000–475000`, month -> same integers -> €400.000–€475.000 per maand | `4000–4750`, month -> same integers -> €4.000–€4.750 per maand |
| 2063541994 / 1623292649 | `€40000.00 - €85000.00 per year` | `4000000–8500000`, year -> same integers -> €4.000.000–€8.500.000 per jaar | `40000–85000`, year -> same integers -> €40.000–€85.000 per jaar |
| 1590790477 | `€100000.00 - €300000.00 per year` | `10000000–30000000`, year -> same integers -> €10.000.000–€30.000.000 per jaar | `100000–300000`, year -> same integers -> €100.000–€300.000 per jaar |
| 1358174517 | `€60000.00 - €80000.00 per year` | `6000000–8000000`, year -> same integers -> €6.000.000–€8.000.000 per jaar | `60000–80000`, year -> same integers -> €60.000–€80.000 per jaar |
| 1904090749 / 2063336492 / 2031696326 / 1032262805 | `€50000.00 - €100000.00 per year` | `5000000–10000000`, year -> same integers -> €5.000.000–€10.000.000 per jaar | `50000–100000`, year -> same integers -> €50.000–€100.000 per jaar |

The final column abbreviates the existing labels (e.g. actual card text is
`Salaris: € 4.000 tot € 4.750 per maand`). It does not imply annual-to-monthly conversion.

### Alternative causes assessed

- **Decimals:** confirmed defect for the observed `.00` major-unit representations.
- **Thousands:** the old method happened to work for grouped whole numbers, but could
  not distinguish decimal fractions. Single separators with three following digits
  now require an explicit numeric-format agreement.
- **Minor units:** the observed text expresses euros with `.00` decimals. There is no
  evidence of cent-denominated integer fields. No blanket division by 100 is added.
- **Mapping/transform choice:** local repro matches the reported errors exactly; saved
  staging mapping remains unverified. A period default or wrong source path could
  introduce additional errors and must be inspected separately.
- **Repeated multiplication:** none found in reader, discovery, persistence or display.
- **Period mapping:** the live XML explicitly mixes `per month` and `per year`. It
  cannot safely use one global period default. Both are retained per record.
- **Public-only defect:** ruled out for the reproduced path; formatting adds no scale.

## Implemented normalization contract

Per-field `configuration.number_format` is exposed in the existing mapping form:

| Setting | Meaning |
| --- | --- |
| absent / `auto` | Accept only unambiguous supported formats. `4000`, `4000.00`, `4000,00`, `4.000,00`, `4,000.00` -> 4000. A single `4.000` or `4,000` fails instead of guessing. |
| `decimal_dot` | Dot decimal, comma grouping: `4,000` / `4,000.00` -> 4000. `4.000` -> 4 because the contract explicitly defines it as a decimal. |
| `decimal_comma` | Comma decimal, dot grouping: `4.000` / `4.000,00` -> 4000. `4,000` -> 4 under this explicit decimal contract. |

`€ 4.000 - € 8.500 per maand` therefore needs `decimal_comma`. EUR and a Dutch
period label alone do not prove a numeric locale. Existing VNOM coverage for this
single-grouping representation now states the format explicitly; the real VNOM
fixture's ungrouped `€2900 - €3500 Month` continues unchanged with default settings.
Operators should review any grouped feed mapping before reprocessing, rather than
silently inheriting a guessed locale.

Nonzero decimal fractions, malformed grouping, negative amounts, multiple unrelated
numbers, unsupported abbreviations and signed-INT database overflow are errors.
No fractional rounding, endpoint shifting, currency conversion or inferred FTE basis.
A zero endpoint still becomes null with the existing validation warning. Reversed
ranges still fail existing validation. Missing/conflicting text currency or period
returns null with a preview warning, never the first matching guess.

Strict whole-unit parsing also protects direct/default numeric salary/rate destinations
and their `integer` transforms, preventing truncation before validation. An explicit
`annual_salary_to_monthly` transform remains available with its existing rounding of
whole annual amounts divided by 12; it is not installed for Orange Career and must
only be used under an authorized source agreement. Salary and rate remain independent.

Preview counts/status and serialized `can_import` now include normalization errors
and warnings. Normal runs skip mapping-error rows using existing
`validation_or_resolution` logging with `reason=mapping_invalid`. Mapping warnings
produce a safe `mapping_warning` history entry referring the operator to preview;
raw source text is not copied into logs. Verified snapshots already reject mapping
errors before applying any rows or missing reconciliation; that boundary is retained.

## Existing staging records: reviewed remediation procedure (NOT EXECUTED)

The normal runner can repair correctly identified feed-owned rows in place. It is not
a salary-only repair command: it saves mapped fields and normal last-seen/history
metadata, fires normal model events, and may apply configured restore policies. No
new correction executable or apply action is installed by SMV-126.

1. **Back up and freeze the comparison.** Under a separately scheduled staging
   maintenance window, pause this provider's imports/scheduler and conflicting editor
   writes. Take an access-controlled database backup and verify a restorable copy;
   include applications, commercial relations and mapping/source configuration. Retain
   a timestamped authoritative source snapshot/hash privately. No candidate data in
   review artifacts. Confirm the tested code revision has been reviewed/deployed by
   the authorized operator; this branch is not deployed by this task.
2. **Identify by provider identity, never amount threshold.** Inspect the actual
   ImportSource's ID/name/format/record path/endpoint, selection rules, mapping ID,
   ordered fields/operations/configuration and publication/missing/restore policies.
   Do not rely on Company name or legacy `imports.source`. Enumerate **all** its
   Vacancies, including archived/soft-deleted and historically missing records;
   compare by `(import_source_id, source_reference)` with authoritative records. The
   nine current reference numbers above are candidates, not a complete historical
   affected-record list. Do not relink records from another source with the same ref.
3. **Dry-run only.** Use the generic read/selection/mapper/validator plus preview
   without the runner. Produce a restricted manifest: source ID, mapping/version,
   snapshot hash, reference, Vacancy ID, current amount/currency/period/basis,
   authoritative salary text, proposed normalized values, validation diagnostics,
   ownership/manual-edit disposition, status/slug/publication timestamps and
   `updated_at` concurrency marker. Compare every mapped field, not just salaries.
   Preview defaults to 25 records; iterate all selected records for a full comparison.
   No row may be approved from a numerical ratio/threshold alone. Historical rows
   absent from the current feed need an archived source record/provider confirmation;
   leave those unresolved, including soft-deleted records, until reviewed.
4. **Review ownership and side effects.** Mapped imported fields are feed-owned;
   deliberate edits to them are overwritten by a normal import under the existing
   contract. Unmapped fields and independently created manual copies are editorially
   owned. Company profiles are not feed-updated. Do not invent a per-field editorial
   override flag. If a changed mapped field has a disputed manual edit, stop that row
   for an ownership decision. Preserve IDs, slugs, publication status/timestamps,
   applications, Orders/credits/snapshots, featured/banner settings and commercial
   adjustments. Do not rerun publication actions to repair salaries.
5. **Choose the smallest safe application path after dry-run review.** A normal
   reimport is suitable only when the reviewed mapping, full mapped-field diff and
   lifecycle effects are intended. Use the existing source ID, reviewed exact-reference
   selection and manual execution; use `publication_policy=review_required`,
   `missing_vacancy_policy=review_required` and
   `configuration.snapshot_reconciliation.enabled=false` for this controlled correction.
   These publication/missing policies prevent automatic restoration of publication;
   there is no separate restore toggle. Record original configuration and its later
   restoration. A selection is not a complete snapshot.
   If reducing to a temporary compensation mapping, it must still include required
   `source_reference` and `vacancy.title`; the title is feed-owned and must be unchanged
   or explicitly approved. Omit publication/deadline/expiry, taxonomy, tags and other
   unrelated destinations. Never create a new ImportSource to update existing rows.
   Normal saves/last-seen events are expected here; do not loop through publish/save
   actions or fire extra model events.
6. **If those constraints cannot be met, do not use a normal reimport.** Prepare a
   separately reviewed, provider-scoped one-off correction from the approved manifest.
   Its required contract is dry-run by default; exact source ID + reference + Vacancy
   ID allowlist; source/mapping hash; transaction + row lock; compare all original
   compensation values and `updated_at` before writing; abort on any mismatch,
   unresolved ownership or absent source proof. Update only the approved salary
   amount/currency/period columns with the query builder (avoiding model events and
   republishing); preserve salary basis unless separately evidenced. Do not touch
   status, slugs, applications, commercial metadata or missing/last-seen state. Retain
   a restricted before/after journal and manifest hash; a second application should
   report no changes. Implement/review this only if the actual dry-run requires it;
   it is a design constraint, not an available artisan command in this branch.
7. **Verify and retain evidence.** Compare complete before/after manifests, affected
   counts, source-scoped IDs and all protected fields/relations. Check displayed
   labels and JobPosting salary metadata against the authoritative record, including
   annual vs monthly. Repreview and repeat on the same input to prove idempotency.
   Review logs and any cache impact without editing timestamps to republish. An
   unexpected diff aborts the correction. Prefer transactional rollback; after commit,
   use the protected before-image only if concurrency checks still match, otherwise
   resolve with the operator rather than restoring an entire database over new writes.
   Re-enable only the previously approved provider policies after the verification.

A future routine import using the fixed parser and verified source mapping will update
its feed-owned salaries without duplicate rows. Regression tests cover this correction
for published, pending, archived and draft records; editorial manual copies, unmapped
fields, other providers with the same reference and applications remain unchanged.
Previously inflated salaries do not fix themselves merely by deploying parser code.

## Validation and release recommendation

Baseline before implementation: 28 focused tests, 256 assertions passed.
Final verification on **PHP 8.3.6: 301 passed, 1,914 assertions**. The earlier focused
regression pass on PHP 8.5 also passed (250 tests / 1,556 assertions before the final
preview-state and draft-lifecycle coverage). Final commands:

```bash
php8.3 -d memory_limit=512M vendor/bin/pest tests/Feature/Import*Test.php tests/Feature/VacancyImportRunnerTest.php tests/Feature/VnomProductionConfigurationTest.php tests/Feature/Joobs*Test.php tests/Feature/CompensationContractTest.php tests/Feature/VacancyManualCopyTest.php tests/Feature/PublicVacancyShowTest.php tests/Feature/PublicVacancyIndexTest.php tests/Feature/SeoFoundationTest.php tests/Unit/CompensationTextParserTest.php --compact
php8.3 vendor/bin/pint --dirty --test
git diff --check
```

All passed. Regression coverage includes all specified numeric forms with explicit
formats where needed; ambiguous/fractional/malformed/overflow/negative input; VNOM
ranges; current Orange Career XML discovery/preview/persistence/display; original
month/year period; currency and explicit/null basis; separate rate metadata; direct
and integer transforms; warning/error status/history and serialized preview eligibility;
verified-snapshot safety; correction/repeat on four publication states; editorial
manual-copy, unmapped field, Company, application and other-provider isolation.
Existing import/public/SEO regressions verify the shared boundaries.

Changed implementation files: the existing compensation parser, mapper, preview record,
runner, mapping resource and preview page. Added unit/feature regressions and sanitized
XML fixture/notes; updated BACKLOG.md, IMPORTS.md and the SMV-091 acceptance addendum.
The VNOM grouped-format parser example now explicitly declares its number format.
Final diff review found no schema/dependency/env/public-markup changes or live-data
correction calls.

Tests use disposable in-memory SQLite, not staging/production. No MySQL environment
or staging browser/publication/import action was exercised by this task. No asset build
was needed for these PHP/admin-form changes; no frontend asset or route changed.

**GO for code review. NO-GO for Orange Career public-salary acceptance** until the
operator verifies the saved staging mapping, completes the backed-up comparison and
reviewed correction, resolves unmatched historical/manual rows and records a public
label/structured-data retest. Numerically valid large annual OTE amounts are not rejected
by a fabricated salary ceiling; the feed's base/bonus/OTE/FTE semantics still need business
confirmation. Do not label unknown basis as gross FTE or convert annual values to monthly.
