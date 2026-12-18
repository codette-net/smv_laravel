# SMV Blog MVP

## Goal

Provide a simple content module that can be managed comfortably through Filament and used for September presentation content plus ongoing SEO/content work.

Blog is part of the MVP and is implemented as a compact native Laravel/Filament module.
The original eight supplied articles remain seed content. A separately invoked,
draft-first CLI import now supports the ten explicitly selected WordPress additions;
it never updates existing articles. See [the operator guide](SELECTED_LEGACY_BLOG_IMPORT.md).

## Delivery priority

Build after the recruitment core, import mapping and SEO foundations are stable so this
low-risk presentation/content module does not displace core delivery.

## Minimal domain

### BlogPost

Required fields/concepts:

- title
- slug
- excerpt
- content
- featured image (optional)
- publication status
- published_at
- optional featured image through the existing Spatie Media Library
- soft deletes
- optional multiple `blog_category` Categories through the existing polymorphic taxonomy
- optional typed Spatie Tags with type `blog`
- optional manual editorial relations to Vacancies and Companies
- optional exact `function_area` and `sector` Category associations for Vacancy fallback

Posts are publicly visible only when status is `published`, `published_at` is present
and not in the future, and the record is not soft-deleted. Slugs are generated when
empty, unique, and stable after creation.

## Admin

Filament provides a straightforward interface for:

- list/search/filter posts
- create/edit posts
- set publication state/date
- upload/select a featured image through Media Library

## Public frontend

- blog index
- blog detail with visible categories, tags and related public content
- category archive: `/blog/categorie/{category-slug}`
- tag archive: `/blog/tag/{tag-slug}`
- reuse existing Tailwind components
- responsive layout
- shared metadata/canonical/Open Graph output, BlogPosting JSON-LD and sitemap inclusion

Routes are `/blog` and `/blog/{blogPost-slug}`. `/` is the only homepage; `/home` is
intentionally not routed.

## Taxonomy and editorial relations

SMV-061 uses the generic polymorphic `Category` model with type `blog_category`, so
Blog categories remain separate from Vacancy taxonomies. Blog tags use the existing
Spatie Tags integration with type `blog`, separated from Vacancy tags.

Editorial users can manually select multiple related Vacancies and Companies. These
relations are retained when a related record later becomes non-public, but the public
Blog page renders only `Vacancy::publiclyVisible()` Vacancies and publicly visible
Companies. Category and tag archives likewise show only publicly visible posts.

The Blog detail Vacancy block uses manual eligible relations first, followed by exact
function-area and sector matches. Automatic groups are featured-first and deterministically
ordered; all groups are deduplicated and capped at six. Hidden/expired/filled/future records
and Vacancies of non-public Companies are excluded, and unrelated Vacancies are never filler.
Taxonomy selectors synchronize only their own Category type.

The feature deliberately does not infer from Blog category/tag names, free text or AI. WordPress Blog
import uses the explicit reviewed mapping in `docs/data/selected_legacy_blogs.json`.
It does not infer taxonomy from the imported prose.

## Explicitly out of scope

- comments
- complex multi-author workflow
- review/approval workflow
- page builder
- custom block-editor platform
- newsletter automation
- author pages
