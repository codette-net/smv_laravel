@extends('layouts.public')

@section('title', 'Pagina niet gevonden | Sales en Marketing Vacatures')
@section('meta_description', 'Deze pagina bestaat niet of is verplaatst. Ontdek actuele sales- en marketingvacatures.')
@section('robots', 'noindex, follow')
@section('main_spacing', 'pt-16 md:pt-20')

@section('content')
    <section class="relative isolate overflow-hidden px-4 py-20 sm:px-6 sm:py-28" aria-labelledby="not-found-heading">
        <div class="pointer-events-none absolute inset-0 -z-10 opacity-[0.07] [mask-image:linear-gradient(to_bottom,black,transparent)]" aria-hidden="true">
            <div class="absolute inset-0 bg-[repeating-linear-gradient(135deg,var(--color-primary-700)_0px,var(--color-primary-700)_24px,transparent_24px,transparent_72px)]"></div>
        </div>
        <div class="mx-auto max-w-2xl rounded-2xl border border-blue-100 bg-white/95 p-8 text-center shadow-sm sm:p-12">
            <p class="text-sm font-bold uppercase tracking-widest text-blue-700">404 · Even een andere route</p>
            <h1 class="mt-4 font-playfair-display text-3xl font-bold text-slate-900 sm:text-5xl" id="not-found-heading">Pagina niet gevonden</h1>
            <p class="mt-5 leading-7 text-slate-600">Deze pagina bestaat niet of is verplaatst. Ga naar de homepage of ontdek de actuele vacatures.</p>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a class="btn justify-center rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ route('home') }}">Naar de homepage</a>
                <a class="btn justify-center rounded-lg bg-blue-600 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ route('vacancies.index') }}">Bekijk vacatures</a>
            </div>
        </div>
    </section>
@endsection
