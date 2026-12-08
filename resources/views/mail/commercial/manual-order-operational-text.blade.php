@php
    $payload = $commercialNotification->payload;
    $created = $commercialNotification->type === \App\Enums\CommercialNotificationType::ManualOrderCreated;
@endphp
{{ $created ? 'Nieuwe handmatige bestelling' : 'Credits beschikbaar' }}

Bestelling {{ $payload['order_reference'] }} voor {{ $payload['company_name'] }}.
@if ($created)
Aangemaakt door: {{ $payload['creator_name'] }}.
De factuur moet nog worden geregistreerd en de credits moeten nog worden vrijgegeven.
@foreach ($payload['items'] as $item)
{{ $item['quantity'] }} × {{ $item['title'] }} ({{ $item['credits_per_package'] }} credit(s) per pakket)
@endforeach
@else
Er zijn {{ $payload['granted_quantity'] }} credits vrijgegeven. Je kunt deze credits nu koppelen aan vacatures van dit bedrijf.
@endif
Deze melding bevestigt geen betaling van de externe factuur. Betaling wordt afzonderlijk geregistreerd.

Bekijk de bestelling: {{ $payload['order_url'] }}

Sales en Marketing Vacatures
