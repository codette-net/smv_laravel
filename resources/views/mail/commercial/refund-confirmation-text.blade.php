Terugbetaling bevestigd — Sales en Marketing Vacatures

Beste {{ $commercialNotification->payload['purchaser_name'] ?? 'klant' }},

De volledige terugbetaling voor bestelling {{ $commercialNotification->payload['order_reference'] }} is door de betaalprovider bevestigd.
Terugbetaald: {{ \App\Support\Commerce\Money::format($commercialNotification->payload['refund_amount_cents'], $commercialNotification->payload['currency']) }}
@if ($commercialNotification->payload['payment_reference'])
Betalingsreferentie: {{ $commercialNotification->payload['payment_reference'] }}
@endif

@if ($commercialNotification->payload['placement_rights']['requires_review'] > 0)
Een of meer gekoppelde plaatsingsrechten vereisen handmatige controle. De terugbetaling wijzigt de publicatiestatus van een vacature niet automatisch.
@else
Niet-gebruikte plaatsingsrechten uit deze bestelling zijn ingetrokken. Er zijn geen plaatsingsrechten hersteld.
@endif

Bestelling: {{ $commercialNotification->payload['order_url'] }}

Sales en Marketing Vacatures
