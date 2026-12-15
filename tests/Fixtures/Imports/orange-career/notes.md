PROVISIONAL STRUCTURE

This example was supplied by email before the final feed specification was available.
Do not use it as the contract for the production adapter.


SMV-126 CURRENT XML OBSERVATION

`indeed-salary-sanitized.xml` is a minimal regression fixture from the owner-supplied
Indeed endpoint, observed 15 December 2026 at 16:40 UTC:
https://app.8vance.com/api/feed/indeed/?company_id=34198

It retains all nine reference numbers and salary strings, replaces titles with synthetic
text and omits descriptions, contacts, URLs and application data. This endpoint returned
XML (`source/job`), unlike the older JSON examples. All nine salaries use dot decimals
ending in `.00`, EUR and explicit per-month/per-year labels. Numeric locale/basis semantics
for other future formats still need a provider agreement. See
`docs/SMV_126_COMPENSATION_REVIEW.md` for the raw response hash and investigation.
