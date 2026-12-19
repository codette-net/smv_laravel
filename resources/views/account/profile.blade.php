@extends('layouts.public')

@section('title', 'Profielinstellingen | Sales en Marketing Vacatures')
@section('canonical', route('account.profile.edit'))
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="mx-auto max-w-4xl px-4 pb-16 pt-28 sm:px-6 md:pt-36">
        <a class="font-semibold text-blue-700 hover:underline" href="{{ route('account.index') }}">← Mijn account</a>
        <h1 class="mt-4 font-playfair-display text-3xl font-bold text-slate-900">Profielinstellingen</h1>
        <p class="mt-3 text-slate-600">Beheer uw persoonlijke accountgegevens. De contactgegevens van uw bedrijven beheert u afzonderlijk.</p>
        @if (session('profile_status'))
            <p class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-emerald-900" role="status">{{ session('profile_status') }}</p>
        @endif
        @if (! $user->hasVerifiedEmail())
            <div class="mt-6 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm">
                <p>Uw huidige e-mailadres is nog niet bevestigd.</p>
                @if (session('verification_error'))<p class="mt-2 text-red-700" role="alert">{{ session('verification_error') }}</p>@endif
                <a class="mt-2 inline-flex font-semibold text-blue-700 underline" href="{{ route('verification.notice') }}">Verificatiemail beheren</a>
            </div>
        @endif
        <form class="mt-8 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8" method="POST" action="{{ route('account.profile.update') }}" aria-labelledby="profile-details">
            @csrf
            @method('PATCH')
            <h2 class="text-xl font-bold text-slate-900" id="profile-details">Mijn gegevens</h2>
            @if ($errors->profile->any())
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">Controleer de gemarkeerde gegevens.</div>
            @endif
            <div class="mt-5 grid gap-5">
                <x-ui.input name="name" label="Naam" :value="$user->name" :error="$errors->profile->first('name')" autocomplete="name" required />
                <x-ui.input name="email" label="E-mailadres" type="email" :value="$user->email" :error="$errors->profile->first('email')" autocomplete="email" required />
                <x-ui.input name="current_password" id="profile-current-password" label="Huidig wachtwoord voor e-mailwijziging" type="password" :error="$errors->profile->first('current_password')" autocomplete="current-password" />
                <p class="text-sm text-slate-500">Bij een nieuw e-mailadres vragen we uw huidige wachtwoord en sturen we een nieuwe verificatiemail.</p>
            </div>
            <x-ui.button class="mt-6" type="submit" variant="brand">Gegevens opslaan</x-ui.button>
        </form>
        <form class="mt-8 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8" method="POST" action="{{ route('account.profile.password') }}" aria-labelledby="profile-password">
            @csrf
            @method('PUT')
            <h2 class="text-xl font-bold text-slate-900" id="profile-password">Wachtwoord wijzigen</h2>
            @if ($errors->passwordUpdate->any())
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">Controleer de gemarkeerde wachtwoordvelden.</div>
            @endif
            <div class="mt-5 grid gap-5">
                <x-ui.input name="current_password" id="password-current-password" label="Huidig wachtwoord" type="password" :error="$errors->passwordUpdate->first('current_password')" autocomplete="current-password" required />
                <x-ui.input name="password" label="Nieuw wachtwoord" type="password" :error="$errors->passwordUpdate->first('password')" autocomplete="new-password" required />
                <x-ui.input name="password_confirmation" label="Nieuw wachtwoord bevestigen" type="password" autocomplete="new-password" required />
                <p class="text-sm text-slate-500">Gebruik minimaal 8 tekens met letters en cijfers.</p>
            </div>
            <x-ui.button class="mt-6" type="submit" variant="brand">Wachtwoord opslaan</x-ui.button>
            <a class="ml-3 inline-flex text-sm font-semibold text-blue-700 underline" href="{{ route('password.request') }}">Wachtwoord vergeten?</a>
        </form>
    </section>
@endsection
