Nieuwe sollicitatie ontvangen

Er is via SMV een nieuwe sollicitatie ontvangen voor {{ $commercialNotification->payload['vacancy_title'] }}.

Naam: {{ $commercialNotification->application?->candidate_name ?? $commercialNotification->payload['candidate_name'] }}
E-mailadres: {{ $commercialNotification->application?->candidate_email ?? 'Niet beschikbaar' }}
@if ($commercialNotification->application?->candidate_phone)
Telefoonnummer: {{ $commercialNotification->application->candidate_phone }}
@endif
@if ($commercialNotification->application?->candidate_location)
Woonplaats: {{ $commercialNotification->application->candidate_location }}
@endif
@if ($commercialNotification->application?->linkedin_url)
LinkedIn: {{ $commercialNotification->application->linkedin_url }}
@endif

@if ($commercialNotification->application?->motivation)
Motivatie:
{{ $commercialNotification->application->motivation }}
@endif

@if ($commercialNotification->application?->cv_path)
Het door de kandidaat aangeleverde cv is bijgevoegd wanneer het bestand nog veilig beschikbaar is.
@endif

Sales en Marketing Vacatures
