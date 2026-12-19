@extends('layouts.public')

@section('title', 'Vacatures per categorie | Sales en Marketing Vacatures')
@section('meta_description', 'Ontdek sales- en marketingvacatures per sector of functiegebied en vind de categorie die bij je past.')
@section('canonical', route('vacancies.categories.index'))
@section('robots', $hasCategories ? 'index, follow' : 'noindex, follow')

@section('content')
    <section class="smv-hero-light pb-16 pt-28 md:pb-24 md:pt-36">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <x-seo.breadcrumbs :items="[['label' => 'Vacatures', 'url' => route('vacancies.index')], ['label' => 'Categorieën']]" />
            <h1 class="font-inter text-3xl font-bold text-gray-800 md:text-4xl">Vacatures per categorie</h1>
            <p class="mt-4 max-w-3xl text-lg text-slate-600">Ontdek sales- en marketingvacatures per sector of functiegebied. Kies een categorie om vacatures te bekijken die aansluiten bij jouw interesses en ervaring.</p>
        </div>
    </section>

    <main class="mx-auto max-w-6xl px-4 py-12 sm:px-6">
        @if ($hasCategories)
            <div class="grid gap-12 md:grid-cols-2">
                @foreach ([['title' => 'Sectoren', 'items' => $sectors], ['title' => 'Functiegebieden', 'items' => $functionAreas]] as $section)
                    <section aria-labelledby="{{ Str::slug($section['title']) }}">
                        <h2 id="{{ Str::slug($section['title']) }}" class="mb-5 text-2xl font-bold text-slate-900">{{ $section['title'] }}</h2>
                        <ul class="space-y-3">
                            @foreach ($section['items'] as $category)
                                <li class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                                    <a class="flex items-center justify-between gap-4 font-semibold text-blue-700 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" href="{{ $category->publicVacancyUrl() }}">
                                        <span>{{ $category->name }}</span>
                                        <span class="text-sm font-normal text-slate-500">{{ $category->public_vacancies_count }} {{ Str::plural('vacature', $category->public_vacancies_count) }}</span>
                                    </a>
                                    @if ($category->description)
                                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $category->description }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @else
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-6 py-10 text-center">
                <h2 class="text-xl font-bold text-slate-900">Categorieën worden binnenkort gevuld</h2>
                <p class="mt-2 text-slate-600">Bekijk intussen alle actuele vacatures.</p>
                <a class="btn mt-5 bg-blue-600 text-white hover:bg-blue-700" href="{{ route('vacancies.index') }}">Bekijk vacatures</a>
            </div>
        @endif
    </main>
@endsection
