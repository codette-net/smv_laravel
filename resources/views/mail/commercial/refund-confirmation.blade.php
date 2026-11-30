@php($payload = $commercialNotification->payload)
<x-mail.transactional-layout title="Terugbetaling bevestigd" preheader="De terugbetaling voor {{ $payload['order_reference'] }} is bevestigd.">
    <h1 style="margin:0 0 16px;font-size:26px">Uw terugbetaling is bevestigd</h1>
    <p>Beste {{ $payload['purchaser_name'] ?? 'klant' }},</p>
    <p>De volledige terugbetaling voor bestelling <strong>{{ $payload['order_reference'] }}</strong> is door de betaalprovider bevestigd.</p>
    <p><strong>Terugbetaald:</strong> {{ \App\Support\Commerce\Money::format($payload['refund_amount_cents'], $payload['currency']) }}</p>
    @if ($payload['payment_reference'])
        <p><strong>Betalingsreferentie:</strong> {{ $payload['payment_reference'] }}</p>
    @endif
    @if ($payload['placement_rights']['requires_review'] > 0)
        <p>Een of meer gekoppelde plaatsingsrechten vereisen handmatige controle. De terugbetaling wijzigt de publicatiestatus van een vacature niet automatisch.</p>
    @else
        <p>Niet-gebruikte plaatsingsrechten uit deze bestelling zijn ingetrokken. Er zijn geen plaatsingsrechten hersteld.</p>
    @endif
    <p style="margin:28px 0"><a href="{{ $payload['order_url'] }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk uw bestelling</a></p>
</x-mail.transactional-layout>
