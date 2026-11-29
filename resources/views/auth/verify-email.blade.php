@extends('layouts.public')

@section('title', 'E-mailadres bevestigen | Sales en Marketing Vacatures')
@section('canonical', route('verification.notice'))
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="mx-auto max-w-xl px-4 pb-16 pt-28 sm:px-6 md:pt-36">
        <div class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9">
            <h1 class="font-playfair-display text-3xl font-bold text-slate-900">E-mailadres bevestigen</h1>
            <p class="mt-3 leading-7 text-slate-600">We hebben een verificatielink gestuurd naar <strong>{{ auth()->user()->email }}</strong>. De link is tijdelijk geldig.</p>
            <p class="mt-3 leading-7 text-slate-600">Uw bestaande accounttoegang blijft behouden. Geen bericht ontvangen? Controleer uw spammap of vraag hieronder een nieuwe e-mail aan.</p>

            @if (session('verification_status'))
                <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">{{ session('verification_status') }}</div>
            @endif
            @if (session('verification_error'))
                <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ session('verification_error') }}</div>
            @endif

            <form class="mt-7" action="{{ route('verification.send') }}" method="POST">
                @csrf
                <x-ui.button type="submit" variant="brand">Nieuwe verificatiemail versturen</x-ui.button>
            </form>
            <a class="mt-5 inline-flex font-semibold text-blue-700 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ route('account.index') }}">Terug naar mijn account</a>
        </div>
    </section>
@endsection
