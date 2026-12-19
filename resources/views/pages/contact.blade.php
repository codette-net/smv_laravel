@extends('layouts.public')

@section('title', 'Contact | Sales en Marketing Vacatures')
@section('meta_description', 'Neem contact op over vacatureplaatsing, adverteren en samenwerken met Sales en Marketing Vacatures.')
@section('canonical', route('contact'))

@section('content')
    @php($contactLinks = app(\App\Support\PublicContactLinks::class)->all())
    <section class="mx-auto max-w-6xl px-4 pb-16 pt-28 sm:px-6 md:pt-36" aria-labelledby="contact-heading">
        <div class="max-w-3xl">
            <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Contact</p>
            <h1 class="mt-3 font-playfair-display text-4xl text-slate-900" id="contact-heading">Bespreek uw vacature of samenwerking</h1>
            <p class="mt-5 text-lg leading-8 text-slate-600">Wilt u een sales- of marketingvacature plaatsen, meerdere functies bespreken of weten welke zichtbaarheid past? We denken graag met u mee.</p>
        </div>
        <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]" data-contact-layout>
            <div>
                <h2 class="text-xl font-semibold text-slate-900">Neem rechtstreeks contact op</h2>
                <dl class="mt-8 grid gap-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2 lg:grid-cols-1">
                    <div class="sm:col-span-2 lg:col-span-1">
                        <dt class="text-sm font-semibold text-slate-900">E-mail</dt>
                        <dd class="mt-1"><a class="break-all font-semibold text-blue-700 transition hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" href="mailto:sales@salesenmarketingvacatures.nl">sales@salesenmarketingvacatures.nl</a></dd>
                    </div>
                    <div>
                        <dt class="text-sm font-semibold text-slate-900">Telefoon</dt>
                        <dd class="mt-1"><a class="font-semibold text-blue-700 transition hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" href="tel:+31630852152">06 30852152</a></dd>
                    </div>
                    <div>
                        <dt class="text-sm font-semibold text-slate-900">Reactietijd</dt>
                        <dd class="mt-1 text-slate-600">Op werkdagen proberen we binnen 24 uur te reageren.</dd>
                    </div>
                </dl>

                @if ($contactLinks['whatsapp'] || $contactLinks['calendly'])
                    <div class="mt-6 rounded-xl border border-blue-200 bg-blue-50 p-6">
                        <h2 class="font-semibold text-slate-900">Liever direct contact?</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Stuur een bericht via WhatsApp of plan een moment dat u uitkomt.</p>
                        <x-ui.direct-contact class="mt-4" />
                    </div>
                @endif
                <p class="mt-6 text-sm text-slate-600">Meer weten over vacatureplaatsing? <a class="font-semibold text-blue-700 underline hover:text-blue-800" href="{{ route('advertising') }}">Bekijk de mogelijkheden voor adverteren</a>.</p>
            </div>
            <div>
                @if (session('contact_error'))
                    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert">
                        {{ session('contact_error') }}
                    </div>
                @endif

                @if ($selectedPackageLabel)
                    <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950">
                        Uw aanvraag gaat over <strong>{{ $selectedPackageLabel }}</strong>. Deze context wordt veilig met uw bericht meegestuurd.
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert" aria-labelledby="contact-errors-title">
                        <p class="font-semibold" id="contact-errors-title">Controleer de gemarkeerde velden.</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8" action="{{ route('contact.store') }}" method="POST">
                    @csrf
                    @if ($selectedPackage)
                        <input name="package" type="hidden" value="{{ $selectedPackage }}">
                    @endif
                    <h2 class="text-xl font-semibold text-slate-900">Stuur ons een bericht</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Velden met een sterretje zijn verplicht.</p>

                    <div class="mt-6 grid gap-5 sm:grid-cols-2">
                        <x-ui.input name="name" label="Naam" autocomplete="name" required />
                        <x-ui.input name="email" label="E-mailadres" type="email" autocomplete="email" required />
                        <div class="sm:col-span-2">
                            <x-ui.select-dropdown name="purpose" label="Onderwerp / reden van contact" :options="$contactPurposes" :value="$selectedContactPurpose" required />
                        </div>
                        <x-ui.input name="company" label="Bedrijfsnaam (optioneel)" autocomplete="organization" />
                        <x-ui.input name="phone" label="Telefoonnummer (optioneel)" type="tel" autocomplete="tel" placeholder="Bijvoorbeeld +31 6 12345678" />
                        <div class="sm:col-span-2">
                            <x-ui.textarea name="message" label="Bericht" rows="7" required placeholder="Waar kunnen we u mee helpen?" />
                        </div>
                    </div>

                    <div class="absolute -left-[10000px] top-auto size-px overflow-hidden" aria-hidden="true">
                        <label for="website">Website</label>
                        <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
                        <p class="max-w-md text-xs leading-5 text-slate-500">We gebruiken uw gegevens alleen om uw vraag te beantwoorden.</p>
                        <x-ui.button type="submit" variant="brand">Bericht versturen</x-ui.button>
                    </div>
                </form>

            </div>
        </div>
    </section>
    <x-ui.status-modal
        id="contact-success"
        title="Bericht verzonden"
        :description="session('contact_success', '')"
        :open="session()->has('contact_success')"
    />
@endsection
