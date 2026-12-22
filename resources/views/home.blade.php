@extends('layouts.public')

@section('title', 'Sales- en marketingvacatures zonder de ruis | SMV')
@section('meta_description', 'Ontdek actuele sales- en marketingvacatures, werkgevers en vakinhoud voor jouw volgende stap.')
@section('canonical', route('home'))
@section('robots', $hasFilters || $vacancies->currentPage() > 1 ? 'noindex, follow' : 'index, follow')
@section('header_theme', 'dark')

@section('content')
    @php($contactLinks = app(\App\Support\PublicContactLinks::class)->all())
    <section class="relative">
        <div
            class="smv-hero-dark pointer-events-none absolute inset-0 -z-10"
            aria-hidden="true"></div>
        <div class="relative mx-auto max-w-6xl px-4 sm:px-6">
            <div class="pt-32 pb-28 md:pt-40 md:pb-44">
                <div class="mx-auto max-w-xl text-center md:mx-0 md:text-left"><p
                        class="text-sm font-semibold uppercase tracking-widest text-blue-300">Sales &amp; Marketing
                        Vacatures</p>
                    <h1 class="mt-4 font-playfair-display text-4xl font-bold tracking-tight text-slate-100 sm:text-5xl">
                        Sales- en marketingvacatures zonder de ruis</h1>
                    <p class="mt-6 text-xl text-primary-200">Ontdek relevante vacatures, werkgevers en vakinhoud voor elke volgende stap in je commerciële loopbaan.</p>
                    <div class="mt-8 flex flex-wrap justify-center gap-3 md:justify-start">
                        <a class="btn bg-accent-600 text-white hover:bg-accent-700" href="{{ route('vacancies.index') }}">Bekijk vacatures <span class="ml-1 text-accent-200">→</span></a>
                        <a class="btn border border-white/25 bg-primary-900/45 text-white hover:bg-primary-900/70" href="{{ route('advertising') }}">Voor werkgevers</a>
                    </div>
                    @if ($contactLinks['whatsapp'] || $contactLinks['linkedin'])
                        <div class="mt-5 flex flex-wrap justify-center gap-3 md:justify-start" aria-label="Contact en sociale media">
                            @if ($contactLinks['whatsapp'])
                                <a class="inline-flex size-9 items-center justify-center rounded-full border border-white/25 text-blue-200 transition hover:border-white/50 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white" href="{{ $contactLinks['whatsapp'] }}" target="_blank" rel="noopener noreferrer" aria-label="Contact via WhatsApp (opent in een nieuw venster)">
                                    <svg class="size-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a9.84 9.84 0 0 0-8.48 14.82L2 22l5.32-1.4A10 10 0 1 0 12 2Zm0 18.17a8.15 8.15 0 0 1-4.15-1.14l-.3-.18-3.15.83.84-3.07-.2-.32A8.16 8.16 0 1 1 12 20.17Zm4.48-6.12c-.25-.12-1.46-.72-1.69-.8-.22-.08-.38-.12-.54.12-.16.25-.63.8-.77.96-.14.17-.28.19-.52.07a6.7 6.7 0 0 1-1.99-1.23 7.45 7.45 0 0 1-1.37-1.7c-.14-.25-.02-.38.1-.5.11-.11.25-.29.37-.43.12-.14.16-.25.25-.41.08-.17.04-.31-.02-.43-.06-.13-.54-1.31-.74-1.79-.2-.47-.4-.4-.54-.41h-.47c-.16 0-.43.06-.65.3-.23.25-.86.85-.86 2.06s.88 2.39 1 2.55c.13.16 1.73 2.64 4.2 3.7.58.26 1.04.41 1.4.52.59.19 1.12.16 1.54.1.47-.07 1.46-.6 1.67-1.18.2-.58.2-1.08.14-1.18-.06-.1-.22-.16-.47-.28Z"/></svg>
                                </a>
                            @endif
                            @if ($contactLinks['linkedin'])
                                <a class="inline-flex size-9 items-center justify-center rounded-full border border-white/25 text-blue-200 transition hover:border-white/50 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white" href="{{ $contactLinks['linkedin'] }}" target="_blank" rel="noopener noreferrer" aria-label="Volg SMV op LinkedIn (opent in een nieuw venster)">
                                    <svg class="size-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 8.25H3V21h3.5V8.25ZM4.75 3A2.04 2.04 0 1 0 4.75 7.08 2.04 2.04 0 0 0 4.75 3ZM21 13.7c0-3.84-2.05-5.63-4.78-5.63-2.2 0-3.19 1.21-3.74 2.06V8.25H9V21h3.48v-6.32c0-1.67.32-3.3 2.4-3.3 2.05 0 2.08 1.92 2.08 3.41V21H21v-7.3Z"/></svg>
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
    <div class="max-w-3xl mx-auto -mt-16 flex justify-center px-4 py-2 bg-blue-50/95 border border-blue-500 rounded-lg ">
        <!-- Logo -->
        <a class="inline-flex" href="{{ route('home') }}" aria-label="Sales en Marketing Vacatures, home">
            <img class="object-cover z-40" src="{{ asset('images/smv-logo.svg') }}"
                 alt="Sales en Marketing Vacatures">
        </a>
    </div>
    <section class="mx-auto max-w-[1900px] px-4 py-8 sm:px-6 lg:px-8 lg:py-14" aria-labelledby="vacature-zoeker">
        <div class="lg:flex lg:items-start lg:gap-8 xl:gap-10">
            <aside
                class="mb-8 rounded-xl shadow-lg shadow-blue-700/20 lg:sticky lg:top-24 lg:has-[details[open]]:static lg:mb-0 lg:w-80 lg:shrink-0 xl:w-96">
                <div class="rounded-xl border border-blue-600/20 bg-gray-50 p-5">
                    <div class="max-w-2xl">
                        <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Zoek vacatures</p>
                        <h2 class="mt-2 text-lg font-bold tracking-tight text-gray-800" id="vacature-zoeker">Verfijn je
                            zoekopdracht</h2>
                    </div>
                    <div class="mt-5">
                        <x-home.vacancy-search :filters="$filters" :sort="$sort" :sort-options="$sortOptions"
                                               :locations="$locations" :taxonomy-options="$taxonomyOptions"
                                               :companies="$companies" :has-filters="$hasFilters"
                                               :has-additional-filters="$hasAdditionalFilters"
                                               :secondary-filter-count="$secondaryFilterCount"
                                               :filter-errors="$filterErrors"/>
                    </div>
                </div>
            </aside>
            @include('home.partials.vacancy-results')
        </div>
    </section>
    <x-company.logo-banner :companies="$bannerCompanies" />

    <section class="border-y border-slate-200 bg-white" aria-labelledby="kandidaat-voordelen">
        <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Gericht op jouw vak</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900" id="kandidaat-voordelen">Meer relevante kansen, minder afleiding</h2>
                <p class="mt-4 text-lg text-slate-600">Of je nu een stage, vaste baan, hybride functie of freelance-opdracht zoekt: je begint bij functies binnen sales en marketing.</p>
            </div>
            <div class="mt-10 grid gap-6 md:grid-cols-3">
                @foreach ([
                    ['Relevanter zoeken', 'Vacatures en werkgevers binnen sales en marketing staan bij elkaar, zodat je niet eerst door andere vakgebieden hoeft.'],
                    ['Snel vergelijken', 'Bekijk in één overzicht wat een functie inhoudt, waar je werkt en welke arbeidsvoorwaarden bekend zijn.'],
                    ['Blijf geïnspireerd', 'Verdiep je met artikelen over salescarrière, marketingcarrière, solliciteren en ontwikkelingen in het vak.'],
                ] as [$title, $description])
                    <article class="rounded-2xl border border-slate-200 bg-slate-50 p-6">
                        <h3 class="text-lg font-bold text-slate-900">{{ $title }}</h3>
                        <p class="mt-3 leading-7 text-slate-600">{{ $description }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    @if ($featuredCompanies->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16" aria-labelledby="werkgevers-ontdekken">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Werkgevers ontdekken</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900" id="werkgevers-ontdekken">Maak kennis met bedrijven</h2>
                    <p class="mt-3 max-w-2xl text-slate-600">Bekijk werkgevers, hun verhaal en de vacatures die zij nu hebben.</p>
                </div>
                <a class="text-sm font-semibold text-blue-700 transition hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" href="{{ route('companies.index') }}">Bekijk alle bedrijven <span aria-hidden="true">→</span></a>
            </div>
            <div class="mt-8 grid gap-4 sm:grid-cols-2 md:gap-6 lg:grid-cols-3">
                @foreach ($featuredCompanies as $company)
                    <x-company.card :company="$company" :logo-url="$company->publicLogoUrl()" />
                @endforeach
            </div>
        </section>
    @endif

    <section class="relative overflow-hidden bg-primary-800 text-white" aria-labelledby="voor-werkgevers">
        <div class="pointer-events-none absolute inset-0 bg-[repeating-linear-gradient(135deg,transparent_0,transparent_13px,rgba(134,197,244,.08)_14px,rgba(134,197,244,.08)_15px)]" aria-hidden="true"></div>
        <div class="relative mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] lg:items-center lg:px-8 lg:py-20">
            <div>
                <p class="text-sm font-semibold uppercase tracking-widest text-blue-300">Voor werkgevers</p>
                <h2 class="mt-3 font-playfair-display text-3xl font-bold sm:text-4xl" id="voor-werkgevers">Bereik professionals die bewust voor sales of marketing kiezen</h2>
                <p class="mt-5 text-lg leading-8 text-slate-300">SMV combineert vacatureplaatsing met redactionele ondersteuning, zichtbaarheid en jobmarketing die passen bij uw vacature.</p>
                <a class="btn mt-7 bg-blue-600 text-white hover:bg-blue-700" href="{{ route('advertising') }}">Bekijk de mogelijkheden <span class="ml-1 text-blue-300">→</span></a>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ([
                    ['Gespecialiseerd bereik', 'Zichtbaar binnen een omgeving voor sales- en marketingprofessionals.'],
                    ['Scherpere vacaturetekst', 'We kunnen meedenken over duidelijkheid en clichéarme presentatie.'],
                    ['Evalueren en bijsturen', 'Tijdens de looptijd bespreken we waar aanvullende aandacht zinvol kan zijn.'],
                ] as [$title, $description])
                    <article class="rounded-xl border border-white/10 bg-white/5 p-5 backdrop-blur-sm">
                        <h3 class="font-semibold text-white">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-300">{{ $description }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    @if ($latestBlogPosts->isNotEmpty())
        <section class="border-y border-slate-200 bg-white">
            <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Uit de blog</p>
                        <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Nieuwste inzichten</h2>
                    </div>
                    <a class="text-sm font-semibold text-blue-700 transition hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600"
                       href="{{ route('blog.index') }}">Bekijk alle artikelen <span aria-hidden="true">→</span></a>
                </div>
                <p class="mt-4 max-w-2xl text-slate-600">Lees over salescarrière, marketingcarrière, sollicitatieadvies, recruitment en ontwikkelingen in het vak.</p>
                <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($latestBlogPosts as $post)
                        <x-blog.card :post="$post" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
        <div class="rounded-2xl bg-blue-600 px-6 py-10 text-center text-white shadow-xl shadow-blue-900/10 sm:px-10">
            <h2 class="font-playfair-display text-3xl font-bold">Klaar voor een volgende stap?</h2>
            <p class="mx-auto mt-4 max-w-2xl text-blue-100">Ontdek een vacature die bij je past, of bespreek hoe uw organisatie gericht zichtbaar kan worden.</p>
            <div class="mt-7 flex flex-wrap justify-center gap-3">
                <a class="btn bg-white text-blue-700 hover:bg-blue-50" href="{{ route('vacancies.index') }}">Bekijk vacatures</a>
                <a class="btn border border-blue-300 bg-blue-700 text-white hover:bg-blue-800" href="{{ route('advertising') }}">Adverteren op SMV</a>
            </div>
        </div>
    </section>
@endsection
