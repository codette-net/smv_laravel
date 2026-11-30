@php
    $payload = $commercialNotification->payload;
    $application = $commercialNotification->application;
@endphp
<x-mail.transactional-layout title="Nieuwe sollicitatie" preheader="Nieuwe sollicitatie voor {{ $payload['vacancy_title'] }}.">
    <h1 style="margin:0 0 16px;font-size:26px">Nieuwe sollicitatie ontvangen</h1>
    <p>Er is via SMV een nieuwe sollicitatie ontvangen voor <strong>{{ $payload['vacancy_title'] }}</strong>.</p>
    <p><strong>Naam:</strong> {{ $application?->candidate_name ?? $payload['candidate_name'] }}<br>
        <strong>E-mailadres:</strong> {{ $application?->candidate_email ?? 'Niet beschikbaar' }}
        @if ($application?->candidate_phone)<br><strong>Telefoonnummer:</strong> {{ $application->candidate_phone }}@endif
        @if ($application?->candidate_location)<br><strong>Woonplaats:</strong> {{ $application->candidate_location }}@endif
    </p>
    @if ($application?->linkedin_url)
        <p><strong>LinkedIn:</strong> <a href="{{ $application->linkedin_url }}">{{ $application->linkedin_url }}</a></p>
    @endif
    @if ($application?->motivation)
        <p><strong>Motivatie:</strong></p>
        <div style="border-left:4px solid #dbeafe;padding:2px 0 2px 16px">{!! nl2br(e($application->motivation)) !!}</div>
    @endif
    @if ($application?->cv_path)
        <p>Het door de kandidaat aangeleverde cv is bijgevoegd wanneer het bestand nog veilig beschikbaar is.</p>
    @endif
</x-mail.transactional-layout>
