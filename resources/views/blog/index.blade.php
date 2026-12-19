@extends('layouts.public')

@section('title', 'Blog | Sales en Marketing Vacatures')
@section('meta_description', 'Praktische artikelen over salescarrière, marketingcarrière, solliciteren, recruitment en ontwikkelingen in het vak.')
@section('canonical', $canonical)
@section('robots', $robots)
@section('header_theme', 'dark')

@section('content')
    <section class="relative overflow-hidden">
        <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
            <div class="absolute inset-0 bottom-8 bg-slate-900 sm:bottom-12"></div>
            <x-ui.section-wave class="absolute inset-x-0 bottom-0" />
        </div>
        <div class="mx-auto max-w-6xl px-4 pb-24 pt-32 text-center sm:px-6 md:pt-40"><p class="text-sm font-semibold uppercase tracking-widest text-blue-300">Inzichten voor je vak</p><h1 class="mt-3 font-playfair-display text-4xl text-slate-100">Blog</h1><p class="mx-auto mt-4 max-w-2xl text-lg text-slate-400">Verdiep je in salescarrière, marketingcarrière, solliciteren, recruitment en ontwikkelingen in het vak.</p></div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
        <form class="grid gap-4 rounded-xl border border-blue-700/15 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end" action="{{ route('blog.index') }}" method="GET" aria-label="Blogartikelen filteren">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-800" for="blog-categorie">Categorie</label>
                <select class="form-select w-full rounded-lg border-slate-300 bg-white text-slate-800 focus:border-blue-500 focus:ring-blue-500" id="blog-categorie" name="categorie">
                    <option value="">Alle categorieën</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->slug }}" @selected($categorySlug === $category->slug)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-800" for="blog-tag">Tag</label>
                <select class="form-select w-full rounded-lg border-slate-300 bg-white text-slate-800 focus:border-blue-500 focus:ring-blue-500" id="blog-tag" name="tag">
                    <option value="">Alle tags</option>
                    @foreach ($tags as $tag)
                        <option value="{{ $tag->slug }}" @selected($tagSlug === (string) $tag->slug)>#{{ $tag->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-800" for="blog-sortering">Sorteren</label>
                <select class="form-select w-full rounded-lg border-slate-300 bg-white text-slate-800 focus:border-blue-500 focus:ring-blue-500" id="blog-sortering" name="sort">
                    <option value="nieuwste" @selected($sort === 'nieuwste')>Nieuwste eerst</option>
                    <option value="oudste" @selected($sort === 'oudste')>Oudste eerst</option>
                </select>
            </div>
            <div class="flex items-center gap-3">
                <x-ui.button class="justify-center" type="submit" variant="brand">Toepassen</x-ui.button>
                @if ($categorySlug !== '' || $tagSlug !== '' || $sort !== 'nieuwste')
                    <a class="text-sm font-semibold text-blue-700 hover:text-blue-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ route('blog.index') }}">Wis filters</a>
                @endif
            </div>
        </form>

        @if ($featuredPost)
            <section class="mt-10" aria-labelledby="laatste-artikel" data-blog-featured-section>
                <div class="mb-5 flex items-end justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Uitgelicht</p>
                        <h2 class="mt-1 text-2xl font-bold text-slate-900" id="laatste-artikel">Laatste artikel</h2>
                    </div>
                </div>
                <x-blog.card :post="$featuredPost" featured />
            </section>
        @endif

        @if ($posts->isNotEmpty() || ! $featuredPost)
        <section class="mt-10" aria-labelledby="blog-overzicht">
            <div class="mb-6">
                <h2 class="text-2xl font-bold text-slate-900" id="blog-overzicht">{{ $featuredPost ? 'Meer artikelen' : 'Artikelen' }}</h2>
                @if ($categorySlug !== '' || $tagSlug !== '' || $sort !== 'nieuwste')
                    <p class="mt-1 text-sm text-slate-600">{{ $posts->total() }} {{ Str::plural('artikel', $posts->total()) }} gevonden.</p>
                @endif
            </div>

        @if ($posts->isNotEmpty())
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <x-blog.card :post="$post" />
                @endforeach
            </div>
            @if ($posts->hasPages())
                <div class="mt-10">{{ $posts->links() }}</div>
            @endif
        @else
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-600">Nog geen artikelen gepubliceerd.</div>
        @endif
        </section>
        @endif
    </section>
@endsection
