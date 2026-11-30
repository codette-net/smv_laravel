@php($payload = $commercialNotification->payload)
<x-mail.transactional-layout title="Uw sollicitatie is ontvangen" preheader="Uw sollicitatie op {{ $payload['vacancy_title'] }} is ontvangen.">
    <h1 style="margin:0 0 16px;font-size:26px">Uw sollicitatie is ontvangen</h1>
    <p>Beste {{ $payload['candidate_name'] ?? 'sollicitant' }},</p>
    <p>Bedankt voor uw sollicitatie op de functie <strong>{{ $payload['vacancy_title'] }}</strong> bij <strong>{{ $payload['company_name'] }}</strong>.</p>
    <p>Uw sollicitatie is succesvol via SMV ontvangen en veilig opgeslagen. We hebben een melding voor de werkgever klaargezet op het bij SMV bekende contactadres. De werkgever beoordeelt uw sollicitatie en neemt eventueel contact met u op.</p>
    <p>Ingediend op {{ \Illuminate\Support\Carbon::parse($payload['submitted_at'])->locale('nl')->translatedFormat('j F Y \o\m H:i') }}.</p>
    @if ($payload['account_applications_url'] ?? null)
        <p style="margin:28px 0"><a href="{{ $payload['account_applications_url'] }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk mijn sollicitaties</a></p>
    @endif
    <p>Bewaar deze e-mail als bevestiging van uw inzending.</p>
</x-mail.transactional-layout>
