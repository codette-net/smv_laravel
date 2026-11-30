Uw sollicitatie is ontvangen

Beste {{ $commercialNotification->payload['candidate_name'] ?? 'sollicitant' }},

Bedankt voor uw sollicitatie op de functie {{ $commercialNotification->payload['vacancy_title'] }} bij {{ $commercialNotification->payload['company_name'] }}.

Uw sollicitatie is succesvol via SMV ontvangen en veilig opgeslagen. We hebben een melding voor de werkgever klaargezet op het bij SMV bekende contactadres. De werkgever beoordeelt uw sollicitatie en neemt eventueel contact met u op.

Ingediend op {{ \Illuminate\Support\Carbon::parse($commercialNotification->payload['submitted_at'])->locale('nl')->translatedFormat('j F Y \o\m H:i') }}.

@if ($commercialNotification->payload['account_applications_url'] ?? null)
Bekijk mijn sollicitaties:
{{ $commercialNotification->payload['account_applications_url'] }}
@endif

Bewaar deze e-mail als bevestiging van uw inzending.

Sales en Marketing Vacatures
