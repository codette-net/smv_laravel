@extends('layouts.public')

@section('title', 'Wachtwoord vergeten | Sales en Marketing Vacatures')
@section('canonical', route('password.request'))
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="mx-auto max-w-xl px-4 pb-16 pt-28 sm:px-6 md:pt-36">
        <form class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9" action="{{ route('password.email') }}" method="POST">
            @csrf
            <h1 class="font-playfair-display text-3xl font-bold text-slate-900">Wachtwoord vergeten</h1>
            <p class="mt-3 leading-7 text-slate-600">Vul uw e-mailadres in. Als het bij ons bekend is, ontvangt u een tijdelijk geldige herstel-link.</p>
            @if (session('password_status'))
                <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">{{ session('password_status') }}</div>
            @endif
            <div class="mt-7"><x-ui.input name="email" label="E-mailadres" type="email" autocomplete="email" required autofocus /></div>
            <div class="mt-7"><x-ui.button class="w-full justify-center" type="submit" variant="brand">Herstel-link aanvragen</x-ui.button></div>
            <p class="mt-6 text-sm"><a class="font-semibold text-blue-700 hover:text-blue-800" href="{{ route('login') }}">Terug naar inloggen</a></p>
        </form>
    </section>
@endsection
