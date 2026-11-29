@extends('layouts.public')

@section('title', 'Nieuw wachtwoord instellen | Sales en Marketing Vacatures')
@section('canonical', route('password.request'))
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="mx-auto max-w-xl px-4 pb-16 pt-28 sm:px-6 md:pt-36">
        <form class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9" action="{{ route('password.update') }}" method="POST">
            @csrf
            <input name="token" type="hidden" value="{{ $token }}">
            <h1 class="font-playfair-display text-3xl font-bold text-slate-900">Nieuw wachtwoord instellen</h1>
            <p class="mt-3 leading-7 text-slate-600">Kies een nieuw wachtwoord van minimaal 8 tekens met letters en cijfers.</p>
            <div class="mt-7 space-y-5">
                <x-ui.input name="email" label="E-mailadres" type="email" :value="$email" autocomplete="email" required />
                <x-ui.input name="password" label="Nieuw wachtwoord" type="password" autocomplete="new-password" required autofocus />
                <x-ui.input name="password_confirmation" label="Nieuw wachtwoord bevestigen" type="password" autocomplete="new-password" required />
            </div>
            <div class="mt-7"><x-ui.button class="w-full justify-center" type="submit" variant="brand">Wachtwoord wijzigen</x-ui.button></div>
        </form>
    </section>
@endsection
