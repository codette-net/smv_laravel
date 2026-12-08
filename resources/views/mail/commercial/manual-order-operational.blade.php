@php
    $payload = $commercialNotification->payload;
    $created = $commercialNotification->type === \App\Enums\CommercialNotificationType::ManualOrderCreated;
@endphp
<x-mail.transactional-layout :title="$created ? 'Nieuwe handmatige bestelling' : 'Credits beschikbaar'" :preheader="$payload['order_reference']">
    <h1 style="margin:0 0 16px;font-size:26px">{{ $created ? 'Nieuwe handmatige bestelling' : 'Credits beschikbaar' }}</h1>
    <p>Bestelling <strong>{{ $payload['order_reference'] }}</strong> voor <strong>{{ $payload['company_name'] }}</strong>.</p>
    @if ($created)
        <p>Aangemaakt door: {{ $payload['creator_name'] }}.</p>
        <p>De factuur moet nog worden geregistreerd en de credits moeten nog worden vrijgegeven.</p>
        @foreach ($payload['items'] as $item)
            <p>{{ $item['quantity'] }} × {{ $item['title'] }} ({{ $item['credits_per_package'] }} credit(s) per pakket)</p>
        @endforeach
    @else
        <p>Er zijn {{ $payload['granted_quantity'] }} credits vrijgegeven. Je kunt deze credits nu koppelen aan vacatures van dit bedrijf.</p>
    @endif
    <p>Deze melding bevestigt geen betaling van de externe factuur. Betaling wordt afzonderlijk geregistreerd.</p>
    <p style="margin:28px 0"><a href="{{ $payload['order_url'] }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk de bestelling</a></p>
</x-mail.transactional-layout>
