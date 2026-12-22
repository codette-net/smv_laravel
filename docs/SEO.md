# SMV SEO Requirements

## Principle

SEO is part of the MVP architecture and release criteria.
It must not be postponed until after routes, content and migration behavior have become difficult to change.

The public recruitment pages now have the MVP technical SEO foundation: reusable
metadata/Open Graph output, canonical URLs, environment-aware robots directives, a
dynamic public-entity sitemap and JobPosting/Organization structured data. Legacy
redirect implementation and launch verification remain release work.

## Current canonical routes

- homepage: `/`
- vacancy listing: `/vacatures`
- vacancy category overview: `/vacatures/categorieen`
- vacancy detail: `/vacatures/{vacancy-slug}`
- vacancy sector archive: `/vacatures/sector/{sector-slug}`
- vacancy function-area archive: `/vacatures/functiegebied/{functiegebied-slug}`
- company listing: `/bedrijven`
- company detail: `/bedrijven/{company-slug}`
- blog index: `/blog`
- blog detail: `/blog/{blog-post-slug}`
- blog category archive: `/blog/categorie/{category-slug}`
- blog tag archive: `/blog/tag/{tag-slug}`
- about: `/over-ons`
- pricing: `/tarieven`
- contact: `/contact`
- employer advertising: `/adverteren`

Vacancy and Company route binding uses stable slugs. Updating a title/name does not
regenerate an existing slug. Application destinations, import source references and
provider URLs are never canonical public URLs.

## Metadata and indexability policy

The public Blade layout provides title, description, canonical, robots and baseline
Open Graph fields. Metadata values are HTML-escaped once at the final layout output
boundary; structured JSON-LD keeps its separate JSON encoding. Non-production
environments always output `noindex, nofollow`. Public social cards use HTTPS images,
prefer a suitable cover or Blog featured image, and fall back to the SMV brand image.
See [SMV-132](SMV_132_TAXONOMY_AND_SEO_POLISH.md).

Clean listing pages and unfiltered pagination pages are indexable and self-canonical.
For the Vacancy, Company and Blog listings, Vacancy sector/function-area archives and Blog category/tag archives, page 1 uses
the clean route and page 2+ uses only `?page=N`; unrelated query parameters are not
copied into canonicals.
Vacancy search, filter and sort combinations remain usable but output `noindex, follow`.
General filters canonicalize to `/vacatures`; archive filters canonicalize to their typed
sector/function-area route. A valid empty taxonomy archive is `noindex, follow`.
Shared Dutch GET state includes keyword, place, typed taxonomy filters and the explicit
`vergoeding=maand|uur`, `bedrag_van` and `bedrag_tot` compensation parameters. Homepage
search submissions remain on `/`. Filtered or paginated homepage results use
`noindex, follow` with the homepage canonical. Company filters use `noindex, follow`
with the clean company index canonical. Clean listing and archive pages beyond the
last page return 404.
Application form and confirmation pages are `noindex, nofollow` and canonicalize to the
vacancy detail page.

The dynamic `/sitemap.xml` contains only the homepage, clean listing pages, publicly
visible Companies and publicly visible Vacancies belonging to public Companies. It also
contains published Blog posts plus Blog category and typed Blog tag archives only when
they have at least one publicly visible Blog post. `/over-ons`, `/tarieven`, `/contact`
and `/adverteren` are included because they are public, indexable content pages; the
absence of an operational Contact submission flow does not make the Contact information
page itself non-indexable. The entity queries are chunked.
The category overview is included only when at least one sector or function-area has an
eligible public Vacancy. Sector/function-area archives are included only when the category
has an eligible public Vacancy at sitemap generation time. Type-scoped routes prevent
cross-type slug resolution.
`/robots.txt` advertises the sitemap and excludes the Filament `/dashboard` path in
production, while non-production environments block crawling entirely.

The SMV-089 regression gate verifies these policies together with typed archive
boundaries: a sector slug cannot resolve a function-area record (or vice versa), a
non-empty public archive receives a clean self-canonical and may enter the sitemap,
and an empty archive remains a valid `200` response with `noindex, follow` and no
sitemap entry. The same gate covers public visibility on detail, related-vacancy and
Blog fallback links so hidden, expired and future records cannot leak into discovery.

## Structured data

Eligible public Vacancy detail pages output JobPosting JSON-LD from known domain data
only. This requires a publication date, safe HTML description, usable application
method and either a verified physical worksite or explicit full remote work within the
Netherlands. The SEO configuration supplies a country default for reviewed locality
names with reliable worksite provenance. Exact `employment_type` category slugs map
to Google's values. Salary uses original employee salary amounts and periods.
Imported salary requires a recorded basis, and a single bound or a freelance rate is
excluded. Company pages output bounded Organization data and include configured
profile URLs and media. See the [post-launch review](SMV_131_POST_LAUNCH_SEO_REVIEW.md).

## Public-page requirements

Important indexable pages should have, where appropriate:

- unique useful `<title>`
- meta description
- one clear page topic / heading hierarchy
- canonical URL
- appropriate index/follow behavior
- crawlable internal links
- useful copy/content
- descriptive URLs
- responsive/mobile usability
- strong performance

## Vacancy SEO

Vacancy pages should support:

- canonical URL
- suitable title/description
- company relation
- location and employment information where data exists
- correct expired-vacancy behavior
- valid JobPosting structured data where applicable

Structured data must reflect visible/current vacancy data and should not present expired or unavailable jobs as active.

Public Vacancy slugs are stable after creation and do not change merely because a
Vacancy title is edited. SMV-040 established `/vacatures/{vacancy-slug}` as the
canonical detail pattern.

## Company SEO

Company pages should provide useful unique content and crawlable links to active vacancies.
Avoid thin pages when there is insufficient company information.
Explicit Company Sector relationships are rendered as crawlable links to the typed Sector
archive. Company-category values remain separate and never create Sector archive URLs.

## Blog SEO

The native Blog now uses the shared metadata, canonical, Open Graph, BlogPosting
structured-data and sitemap foundation. Only published, non-future posts are public or
included in the sitemap. The ten selected WordPress additions can be imported as
drafts through the [operator guide](SELECTED_LEGACY_BLOG_IMPORT.md). Their redirects
remain candidates until actual legacy permalinks and published destinations are verified.

BlogPosting JSON-LD includes non-empty `articleSection` values from `blog_category`
Categories and `keywords` from typed `blog` tags. Category and tag archives have their
own title, description and canonical URL, are normally indexable, and intentionally do
not emit BlogPosting structured data for the archive itself.

SMV-088 adds only crawlable internal Vacancy links on Blog detail. Explicit typed editorial
associations drive a visibility-safe, bounded manual/function-area/sector ranking; canonical,
robots, BlogPosting and sitemap behavior remain unchanged.

Future Blog work may support richer editorial content and further Blog SEO once there
is sufficient content to justify it.

## Technical SEO

MVP/release work should account for:

- robots.txt
- XML sitemap
- canonical tags
- redirect handling
- correct 404/410 behavior where applicable
- no redirect chains
- HTTPS
- mobile usability
- Core Web Vitals/performance awareness
- image dimensions/optimization/alt text where applicable

## Internal linking

Important vacancies, companies and content should not become orphaned.
Use crawlable HTML links rather than relying only on JavaScript actions.

## Staging

Staging should be protected from indexing.
Before production launch explicitly verify that production is indexable and does not inherit staging restrictions.

## Production SEO launch checklist

- confirm `APP_ENV=production` and the canonical application URL/HTTPS host
- crawl staging while verifying it remains `noindex`
- validate representative JobPosting and Organization JSON-LD
- verify `/robots.txt` and `/sitemap.xml` on the production host
- import and test the approved legacy redirect map without chains
- compare high-value legacy pages with their Laravel destinations
- submit the production sitemap in Search Console
- crawl production immediately after cutover and monitor 404s, redirects and indexing
- monitor Search Console, analytics and important rankings after launch

Future work includes the legacy redirect inventory/implementation, Search Console and
analytics setup, redirect monitoring, taxonomy landing-page strategy, richer content and
Blog SEO, and an automated sitemap refresh strategy if dynamic generation no longer fits
production scale.

## Ahrefs-oriented checks

Use Ahrefs as an input for practical migration and SEO work, including:

- identify high-value legacy pages
- identify pages with valuable backlinks
- identify important organic landing pages/keywords where data is available
- crawl the new staging implementation before launch
- compare old/new crawl issues

Do not treat a generic SEO score as the goal; preserve real search value and fix concrete technical/content issues.

The WordPress migration is selective. Prioritize URLs with traffic, backlinks,
commercial relevance or useful evergreen content; do not reproduce every historical
page or create irrelevant blanket redirects.
