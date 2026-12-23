@extends('layouts.public')

@section('title', 'Solliciteren via e-mail | Sales en Marketing Vacatures')
@section('robots', 'noindex, nofollow')
@section('canonical', route('vacancies.show', $vacancy))

@section('content')
    <section class="mx-auto max-w-2xl px-4 py-16 text-center sm:px-6">
        <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
            <h1 class="text-3xl font-bold text-slate-900">Solliciteren via e-mail</h1>
            <p class="mt-4 text-slate-600">Open je e-mailprogramma om te solliciteren op <strong>{{ $vacancy->title }}</strong>.</p>
            <a class="btn mt-7 bg-slate-900 text-white hover:bg-slate-800" href="{{ $mailto }}">Open e-mailprogramma</a>
            <p class="mt-4 break-all text-slate-600">Je kunt ook zelf een bericht sturen naar {{ $vacancy->application_email }}.</p>
            <a class="mt-4 inline-block underline" href="{{ route('vacancies.show', $vacancy) }}">Terug naar de vacature</a>
        </div>
    </section>
@endsection
