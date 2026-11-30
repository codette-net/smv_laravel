Uw bestelling bij Sales en Marketing Vacatures

Beste {{ $commercialNotification->payload['purchaser_name'] ?? 'klant' }},

We hebben bestelling {{ $commercialNotification->payload['order_reference'] }} ontvangen.
Deze bestelling wacht nog op betaling en is dus nog niet betaald.

@foreach ($commercialNotification->payload['items'] as $item)
- {{ $item['title'] }} ({{ $item['quantity'] }}x) @if ($item['vacancy_title']) — vacature: {{ $item['vacancy_title'] }} @endif
@endforeach

Netto: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['subtotal_cents'], $commercialNotification->payload['currency']) }}
Btw: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['vat_cents'], $commercialNotification->payload['currency']) }}
Totaal: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['total_cents'], $commercialNotification->payload['currency']) }}

Bekijk uw bestelling:
{{ route('account.orders.show', $commercialNotification->order_id) }}

Sales en Marketing Vacatures
