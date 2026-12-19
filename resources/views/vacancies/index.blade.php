@extends('layouts.public')

@section('title', $archiveCategory ? $archiveCategory->name.' vacatures | Sales en Marketing Vacatures' : 'Vacatures | Sales en Marketing Vacatures')
@section('meta_description', $metaDescription)
@section('canonical', $seoCanonical)
@section('robots', $seoRobots)

@section('content')
    @if ($archiveCategory)
        <x-seo.breadcrumbs :items="array_merge([
            ['label' => 'Vacatures', 'url' => route('vacancies.index')],
            ['label' => 'Categorieën', 'url' => route('vacancies.categories.index')],
            ['label' => $archiveCategory->type === \App\Enums\CategoryType::sector ? 'Sectoren' : 'Functiegebieden'],
        ], $archiveAncestors->map(fn ($ancestor) => ['label' => $ancestor->name, 'url' => $ancestor->publicVacancyUrl()])->all(), [
            ['label' => $archiveCategory->name],
        ])" />
    @endif
    <section class="smv-hero-light relative overflow-hidden">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto max-w-3xl pt-28 pb-10 md:pt-36 md:pb-14">
                <div class="mb-10 max-w-2xl">
                    <p class="mb-3 text-sm font-semibold uppercase tracking-widest text-blue-600">Sales &amp; Marketing Vacatures</p>
                    <h1 class="font-inter text-3xl font-bold text-gray-800 md:text-4xl">{{ $archiveCategory ? $archiveCategory->name.' vacatures' : 'Vind jouw volgende vacature' }}</h1>
                    <p class="mt-3 text-lg ">{{ $archiveCategory?->description ?: ($archiveCategory ? 'Ontdek actuele vacatures binnen '.$archiveCategory->name.'. Combineer deze categorie met de overige filters om gericht te zoeken.' : 'Ontdek actuele vacatures bij werkgevers die commercieel talent zoeken.') }}</p>
                </div>
            </div>
        </div>
    </section>
    @if ($archiveCategory?->type === \App\Enums\CategoryType::sector && $categoryCompanies->isNotEmpty())
        <section class="mx-auto max-w-8xl px-4 pt-8 sm:px-6 lg:px-8" aria-labelledby="sector-bedrijven">
            <h2 id="sector-bedrijven" class="mb-4 text-xl font-bold text-slate-900">Bedrijven in deze sector</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($categoryCompanies as $company)
                    <x-company.card :company="$company" :logo-url="$company->publicLogoUrl()" />
                @endforeach
            </div>
        </section>
    @endif
    <section class="mx-auto max-w-8xl px-4 sm:px-6 lg:px-8">
        <div class="py-10 md:py-16">

            <div class="lg:flex lg:items-start lg:gap-8 xl:gap-10">
                <aside class="mb-8 lg:sticky lg:top-24 lg:has-[details[open]]:static lg:mb-0 lg:w-80 lg:shrink-0 xl:w-96">
                    <div class="rounded-xl border border-blue-400/50 shadow-lg shadow-blue-600/20 bg-gray-50 p-5">
                        <div class="mb-5 flex items-center justify-between">
                            <h2 class="text-lg font-bold text-gray-800">Verfijn je zoekopdracht</h2>
                        </div>
                        <x-vacancy.filter-form :filters="$filters" :sort="$sort" :sort-options="$sortOptions" :locations="$locations" :taxonomy-options="$taxonomyOptions" :companies="$companies" :action="$filterAction" :baseline-filters="$filterBaseline" :has-filters="$hasFilters" :has-additional-filters="$hasAdditionalFilters" :secondary-filter-count="$secondaryFilterCount" :filter-errors="$filterErrors" />
                    </div>
                </aside>

                @include('vacancies.partials.search-results')
            </div>
        </div>
    </section>
@endsection
