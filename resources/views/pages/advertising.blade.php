@extends('layouts.public')

@section('title', 'Adverteren voor werkgevers | Sales en Marketing Vacatures')
@section('meta_description', 'Plaats uw sales- of marketingvacature gericht bij Sales en Marketing Vacatures en bespreek passende zichtbaarheid en ondersteuning.')
@section('canonical', route('advertising'))
@section('header_theme', 'dark')

@section('content')

    <section
        class="relative isolate overflow-hidden bg-transparent"
        aria-labelledby="blog-title"
    >
        {{-- Afbeelding + overlay worden samen uitgesneden --}}
        <div class="blog-hero-wave absolute inset-0">
            <img
                src="{{ asset('images/closing-the-deal.jpg') }}"
                alt=""
                aria-hidden="true"
                class="absolute inset-0 h-full w-full object-cover object-center"
            >

            <div
                class="absolute inset-0 bg-gradient-to-b from-primary-950/85 via-primary-900/70 to-primary-900/85"
                aria-hidden="true"
            ></div>
        </div>

        <div class="relative z-10 mx-auto max-w-6xl px-4 pb-32 pt-32 text-center sm:px-6  md:pt-40">
            <p class="text-sm font-semibold uppercase tracking-widest text-blue-300">Voor werkgevers</p>
            <h1 class="mt-4 font-playfair-display text-4xl font-bold tracking-tight text-white sm:text-5xl">Uw vacature
                onder de aandacht bij sales- en marketingprofessionals</h1>
            <p class="mt-6 max-w-2xl text-xl leading-8 text-slate-300">Van vacatureplaatsing tot aanvullende
                zichtbaarheid:
                we denken mee over een aanpak die past bij uw functie en wervingsvraag.</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a class="btn bg-blue-600 text-white hover:bg-blue-700" href="{{ route('vacancy-placement.index') }}">Vacature
                    plaatsen <span class="ml-1 text-blue-300">→</span></a>
                <a class="btn border border-slate-600 bg-slate-800 text-white hover:bg-slate-700"
                   href="{{ route('pricing') }}">Bekijk tarieven</a>
            </div>
            <x-ui.direct-contact dark class="mt-5"/>
        </div>
    </section>


    <section
        class="relative isolate overflow-hidden py-14 sm:py-20"
        aria-labelledby="werkgevers-voordelen"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">

            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold uppercase tracking-[0.3em] text-blue-700">
                    Gericht adverteren
                </p>

                <h2
                    id="werkgevers-voordelen"
                    class="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl"
                >
                    Meer dan alleen een vacature online zetten
                </h2>

                <p class="mt-5 text-lg leading-8 text-slate-600">
                    SMV richt zich op organisaties met een terugkerende of actuele
                    behoefte aan professionals binnen sales en marketing.
                </p>
            </div>

            <div class="mt-12 grid gap-6 md:grid-cols-3">
                @foreach ([
                    [
                        'title' => 'Zichtbaarheid in het vakgebied',
                        'description' => 'Uw vacature staat tussen functies die relevant zijn voor sales- en marketingprofessionals.',
                        'icon' => 'target',
                        'rotate' => 180,
                    ],
                    [
                        'title' => 'Controle en redactie',
                        'description' => 'We kunnen de aangeleverde tekst controleren en meedenken over een duidelijke, clichéarme presentatie.',
                        'icon' => 'file-pen-line',
                        'rotate' => 0,

                    ],
                    [
                        'title' => 'Ondersteuning en jobmarketing',
                        'description' => 'Aanvullende verspreiding en zichtbaarheid worden afgestemd op de vacature en gekozen aanpak.',
                        'icon' => 'megaphone',
                        'rotate' => 180,

                    ],
                ] as $item)

                    <article
                        class="group relative isolate flex h-full flex-col overflow-hidden rounded-2xl
                           border border-slate-200 bg-white p-7
                           shadow-sm transition-all duration-300
                           hover:-translate-y-1 hover:border-blue-200
                           hover:shadow-xl hover:shadow-blue-900/10"
                    >
                        {{-- Grote decoratieve stamp --}}
                        <div
                            class="pointer-events-none absolute -right-7 -top-7 -z-10
                               rotate-[-18deg] text-blue-700/[0.07]
                               transition-transform duration-300
                               rotate-y-{{ $item['rotate'] }}
                               group-hover:rotate-[-8deg]"
                            aria-hidden="true"
                        >
                            <x-dynamic-component
                                :component="'lucide-'.$item['icon']"
                                class="size-36"
                                stroke-width="1.2"
                            />
                        </div>

                        {{-- Kleine icoon --}}
                        <div
                            class="mb-6 flex size-12 items-center justify-center
                               rounded-xl bg-blue-50 text-blue-700
                               ring-1 ring-blue-100"
                        >
                            <x-dynamic-component
                                :component="'lucide-'.$item['icon']"
                                class="size-6"
                                stroke-width="1.8"
                            />
                        </div>

                        <h3 class="text-lg font-bold text-slate-900">
                            {{ $item['title'] }}
                        </h3>

                        <p class="mt-3 leading-7 text-slate-600">
                            {{ $item['description'] }}
                        </p>
                    </article>

                @endforeach
            </div>
        </div>
    </section>

    <section
        class="relative isolate overflow-hidden border-y border-slate-200
           bg-slate-100 py-14 sm:py-20"
        aria-labelledby="werkwijze"
    >
        {{-- Zachte achtergrondaccenten --}}
        <div
            class="pointer-events-none absolute -right-32 -top-32 size-96
               rounded-full bg-blue-200/30 blur-3xl"
            aria-hidden="true"
        ></div>

        <div
            class="pointer-events-none absolute -bottom-40 -left-32 size-96
               rounded-full bg-cyan-100/40 blur-3xl"
            aria-hidden="true"
        ></div>

        <div class="relative mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">

            <div class="max-w-3xl">
                <p class="text-sm font-semibold uppercase tracking-[0.3em] text-blue-700">
                    Onze werkwijze
                </p>

                <h2
                    id="werkwijze"
                    class="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl"
                >
                    Van materiaal tot evaluatie
                </h2>

                <p class="mt-5 text-lg leading-8 text-slate-600">
                    De precieze invulling hangt af van de gekozen aanpak.
                    Deze stappen geven de gebruikelijke volgorde weer.
                </p>
            </div>

            @php
                $steps = [
                    ['Pakket of aanpak kiezen', 'package-check'],
                    ['Materiaal aanleveren', 'upload-cloud'],
                    ['Controle en redactie', 'file-pen-line'],
                    ['Publicatie', 'send'],
                    ['Verspreiding', 'megaphone'],
                    ['Rapportage', 'chart-column-increasing'],
                    ['Evaluatie', 'chart-no-axes-combined'],
                ];
            @endphp

            <ol class="relative mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

                @foreach ($steps as [$title, $icon])
                    @php
                        $isLast = $loop->last;
                    @endphp

                    <li
                        class="group relative isolate min-h-44 overflow-hidden rounded-2xl
                           border p-6 transition-all duration-300
                           hover:-translate-y-1 hover:shadow-lg
                           {{ $isLast
                                ? 'border-primary-800 bg-primary-800 text-white sm:col-span-2 lg:col-span-2'
                                : 'border-slate-200 bg-white text-slate-900 hover:border-blue-200' }}"
                    >
                        {{-- Decoratieve achtergrondstamp --}}
                        <div
                            class="pointer-events-none absolute -right-5 -bottom-6 -z-10
                               rotate-[-15deg]
                               {{ $isLast ? 'text-white/10' : 'text-blue-700/[0.06]' }}"
                            aria-hidden="true"
                        >
                            <x-dynamic-component
                                :component="'lucide-'.$icon"
                                class="size-32"
                                stroke-width="1.3"
                            />
                        </div>

                        <div class="flex items-start justify-between gap-4">

                            {{-- Nummer --}}
                            <span
                                class="flex size-11 shrink-0 items-center justify-center
                                   rounded-full text-sm font-bold
                                   {{ $isLast
                                        ? 'bg-white text-primary-800'
                                        : 'bg-blue-700 text-white' }}"
                            >
                            {{ $loop->iteration }}
                        </span>

                            {{-- Stap-icoon --}}
                            <x-dynamic-component
                                :component="'lucide-'.$icon"
                                class="size-6 {{ $isLast ? 'text-blue-200' : 'text-blue-600' }}"
                                stroke-width="1.7"
                                aria-hidden="true"
                            />
                        </div>

                        <h3 class="mt-6 text-base font-semibold leading-snug">
                            {{ $title }}
                        </h3>

                        @if ($isLast)
                            <p class="mt-2 text-sm leading-6 text-blue-100">
                                Samen kijken wat de plaatsing heeft opgeleverd
                                en welke vervolgstappen zinvol zijn.
                            </p>
                        @endif

                        {{-- Verbindingslijn --}}
                        @if (!$loop->last && !in_array($loop->iteration, [4, 6]))
                            <span
                                class="pointer-events-none absolute -right-4 top-1/2 z-10
                                   hidden h-px w-4 bg-blue-300 lg:block"
                                aria-hidden="true"
                            ></span>
                        @endif
                    </li>
                @endforeach

            </ol>
        </div>
{{--        aside image on the right with fade--}}
        <div class="absolute right-0 top-0 -z-1 hidden h-full w-full max-w-125 lg:block
            before:pointer-events-none before:absolute before:inset-0 before:z-10
            before:bg-linear-to-r before:from-slate-100/95
            before:via-[45%] before:via-slate-100/60
            before:to-transparent">

            <img
                src="{{ asset('images/making-results.jpg') }}"
                alt=""
                class="h-full w-full object-cover"
            >
        </div>
    </section>
    <section class="px-4 py-14 sm:px-6 lg:px-8 lg:py-20">
        <div
            class="relative isolate mx-auto max-w-6xl overflow-hidden
               rounded-3xl bg-primary-800 px-7 py-10 text-white
               shadow-xl shadow-primary-900/10
               sm:px-10 lg:px-12 lg:py-14"
        >
            {{-- Decoratieve stamp --}}
            <div
                class="pointer-events-none absolute -right-12 -top-16 -z-10
                   rotate-[-18deg] text-blue-200/10"
                aria-hidden="true"
            >
                <x-lucide-megaphone class="size-72 rotate-y-180" stroke-width="1.2"/>
            </div>

            <div class="relative flex flex-col items-start justify-between gap-8 lg:flex-row lg:items-center">

                <div class="max-w-2xl">
                    <p class="text-sm font-semibold uppercase tracking-[0.3em] text-blue-300">
                        Volgende stap
                    </p>

                    <h2 class="mt-3 font-playfair-display text-3xl font-bold sm:text-4xl">
                        Kies een plaatsing of bespreek maatwerk
                    </h2>

                    <p class="mt-5 text-lg leading-8 text-slate-200">
                        Bekijk de eerste pakketmogelijkheden of neem contact op
                        over meerdere vacatures, terugkerende werving of
                        aanvullende zichtbaarheid.
                    </p>
                </div>

                <div class="flex w-full shrink-0 flex-col gap-3 sm:w-auto sm:flex-row lg:flex-col xl:flex-row">

                    <a
                        class="btn inline-flex justify-center gap-2 bg-blue-600 text-white
                           hover:bg-blue-500"
                        href="{{ route('vacancy-placement.index') }}"
                    >
                        <x-lucide-plus-circle class="size-5"/>
                        Vacature plaatsen
                    </a>

                    <a
                        class="btn inline-flex justify-center gap-2 border border-white/30
                           bg-white/10 text-white hover:bg-white/20"
                        href="{{ route('contact', ['reason' => 'advertising', 'package' => 'custom']) }}"
                    >
                        <x-lucide-messages-square class="size-5"/>
                        Maatwerk bespreken
                    </a>

                </div>
            </div>
        </div>
    </section>s
@endsection
