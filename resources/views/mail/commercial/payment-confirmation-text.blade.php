Betaling ontvangen — Sales en Marketing Vacatures

Beste {{ $commercialNotification->payload['purchaser_name'] ?? 'klant' }},

Uw betaling voor bestelling {{ $commercialNotification->payload['order_reference'] }} is bevestigd.
Betaald: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['payment_amount_cents'], $commercialNotification->payload['payment_currency']) }}

@foreach ($commercialNotification->payload['items'] as $item)
- {{ $item['title'] }} ({{ $item['quantity'] }}x) @if ($item['vacancy_title']) — vacature: {{ $item['vacancy_title'] }} @endif
@endforeach

Netto: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['subtotal_cents'], $commercialNotification->payload['currency']) }}
Btw: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['vat_cents'], $commercialNotification->payload['currency']) }}
Totaal: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['total_cents'], $commercialNotification->payload['currency']) }}

Plaatsingsrechten:
- Beschikbaar: {{ $commercialNotification->payload['placement_rights']['available'] }} (gekocht, nog niet toegewezen)
- Toegewezen: {{ $commercialNotification->payload['placement_rights']['assigned'] }} (gekoppeld, nog niet actief)
- Actief: {{ $commercialNotification->payload['placement_rights']['active'] }}

Een geslaagde betaling garandeert niet dat een vacature direct wordt gepubliceerd of dat Superior-ranking al actief is.
Dit bericht is een betalingsbevestiging en geen btw-factuur.

Bestelling: {{ route('account.orders.show', $commercialNotification->order_id) }}
Plaatsingsrechten: {{ route('account.placements') }}

Sales en Marketing Vacatures
