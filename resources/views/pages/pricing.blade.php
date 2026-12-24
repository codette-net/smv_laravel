@extends('layouts.public')

@section('title', 'Tarieven voor vacatureplaatsing | Sales en Marketing Vacatures')
@section('meta_description', 'Bekijk Standaard, Superior en maatwerk voor het plaatsen en zichtbaar maken van een sales- of marketingvacature.')
@section('canonical', route('pricing'))
@section('header_theme', 'dark')

@section('content')
    <section class="relative">
        <div class="blog-hero-wave absolute inset-0">
{{--            <img--}}
{{--                src="{{ asset('images/guy-in-field.png') }}"--}}
{{--                alt=""--}}
{{--                aria-hidden="true"--}}
{{--                class="absolute inset-0 h-full w-full object-cover object-center"--}}
{{--            >--}}

            <div
                class="absolute inset-0 bg-gradient-to-b from-primary-450/85 via-primary-300/70 to-primary-200/85"
                aria-hidden="true"
            ></div>
        </div>
        <div class="relative mx-auto max-w-6xl px-4 sm:px-6">
            <div class="pt-32 md:pt-40">
                <div class="mx-auto max-w-3xl pb-12 text-center">
                    <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Vacature adverteren</p>
                    <h1 class="mt-3 font-playfair-display text-4xl font-bold text-slate-800 sm:text-5xl">Kies de zichtbaarheid die bij uw vacature past</h1>
                    <p class="mx-auto mt-5 max-w-2xl text-lg text-slate-600">Een eerste pakket voor een gerichte plaatsing, extra aandacht in overleg of een aanpak op maat.</p>
                </div>
                <div class="mx-auto grid max-w-sm gap-8 pb-16 lg:max-w-none lg:grid-cols-3 lg:gap-6">
                    @foreach ($plans as $plan)
                        <article @class([
                            'relative flex h-full flex-col bg-white px-6 py-6 shadow-lg',
                            'ring-2 ring-blue-500' => $plan['featured'],
                        ])>
                            @if ($plan['featured'])
                                <span class="absolute right-6 -top-4 rounded-full border-2 border-blue-500 bg-blue-100 px-3 py-1 text-sm font-semibold text-blue-800">Extra zichtbaarheid</span>
                            @endif
                            <div class="mb-5 border-b border-slate-200 pb-5">
                                <h2 class="text-lg font-semibold text-slate-800">{{ $plan['name'] }}</h2>
                                <p class="mt-2 font-playfair-display text-3xl font-bold text-slate-900">{{ $plan['price'] }}</p>
                                @if ($plan['suffix'])
                                    <p class="mt-1 text-sm text-slate-500">{{ $plan['suffix'] }}</p>
                                @endif
                                @if ($plan['validity_label'])
                                    <p class="mt-1 text-xs text-slate-500">{{ $plan['validity_label'] }}</p>
                                @endif
                                <p class="mt-4 leading-6 text-slate-600">{{ $plan['intro'] }}</p>
                            </div>
                            <ul class="grow space-y-3 text-slate-600">
                                @foreach ($plan['features'] as $feature)
                                    <li class="flex items-start gap-3">
                                        <svg class="mt-1 h-3 w-3 shrink-0 fill-current text-emerald-500" viewBox="0 0 12 12" aria-hidden="true"><path d="M10.28 2.28 3.989 8.575 1.695 6.28A1 1 0 0 0 .28 7.695l3 3a1 1 0 0 0 1.414 0l7-7A1 1 0 0 0 10.28 2.28Z" /></svg>
                                        <span>{{ $feature }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="mt-7 rounded-sm  p-3">
                                @if ($plan['enters_flow'])
                                    <form action="{{ route('vacancy-placement.package') }}" method="POST">
                                        @csrf
                                        <input name="package" type="hidden" value="{{ $plan['value'] }}">
                                        <x-ui.button class="w-full justify-center" type="submit" variant="brand">
                                            {{ $plan['cta_label'] }} <span class="ml-1 text-blue-300">→</span>
                                        </x-ui.button>
                                    </form>
                                @else
                                    <a class="btn w-full justify-center bg-blue-600 text-white hover:bg-blue-700" href="{{ route('contact', ['reason' => 'advertising', 'package' => $plan['value']]) }}">
                                        {{ $plan['cta_label'] }} <span class="ml-1 text-blue-300">→</span>
                                    </a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="px-4 py-14 sm:px-6 lg:px-8 lg:py-20">
        <div
            class="relative isolate mx-auto max-w-6xl overflow-hidden
               rounded-3xl bg-primary-800 px-7 py-10 text-white
               shadow-xl shadow-primary-900/15
               sm:px-10 lg:px-12 lg:py-14"
        >
            {{-- Subtiele achtergrondglow --}}
            <div
                class="pointer-events-none absolute -right-20 -top-32 -z-10
                   size-96 rounded-full bg-blue-400/15 blur-3xl"
                aria-hidden="true"
            ></div>

            {{-- Decoratieve Lucide-stamp --}}
            <div
                class="pointer-events-none absolute -bottom-16 right-12 -z-10
                   rotate-[-18deg] text-blue-200/10"
                aria-hidden="true"
            >
                <x-lucide-messages-square
                    class="size-64 sm:size-80"
                    stroke-width="1.1"
                />
            </div>

            {{-- Kleine decoratieve cirkel --}}
            <div
                class="pointer-events-none absolute -left-20 -bottom-28 -z-10
                   size-64 rounded-full border border-white/10"
                aria-hidden="true"
            ></div>

            <div class="relative flex flex-col items-start justify-between gap-8 md:flex-row md:items-center">

                {{-- Tekst --}}
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold uppercase tracking-[0.25em] text-blue-300">
                        Meerdere vacatures of vragen?
                    </p>

                    <h2 class="mt-3 font-playfair-display text-3xl font-bold leading-tight sm:text-4xl">
                        Bespreek de mogelijkheden
                    </h2>

                    <p class="mt-5 max-w-xl text-lg leading-8 text-slate-200">
                        We stemmen maatwerk, terugkerende plaatsingen en aanvullende
                        ondersteuning graag rechtstreeks met u af.
                    </p>
                </div>

                {{-- Actie --}}
                <a
                    href="{{ route('contact', ['reason' => 'advertising', 'package' => 'custom']) }}"
                    class="group inline-flex w-full shrink-0 items-center justify-center
                       gap-3 rounded-xl bg-blue-600 px-6 py-4
                       font-semibold text-white shadow-lg shadow-black/15
                       transition-all duration-200
                       hover:-translate-y-0.5 hover:bg-blue-500 hover:shadow-xl
                       focus-visible:outline-2 focus-visible:outline-offset-4
                       focus-visible:outline-white sm:w-auto"
                >
                    <x-lucide-message-circle
                        class="size-5"
                        stroke-width="1.8"
                        aria-hidden="true"
                    />

                    Neem contact op

                    <x-lucide-arrow-up-right
                        class="size-4 transition-transform duration-200
                           group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                        aria-hidden="true"
                    />
                </a>
            </div>
        </div>
    </section>
@endsection
