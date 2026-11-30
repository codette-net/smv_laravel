@php
    $payload = $commercialNotification->payload;
    $orderUrl = route('account.orders.show', $commercialNotification->order_id);
    $placementsUrl = route('account.placements');
@endphp
<x-mail.transactional-layout title="Betaling ontvangen" preheader="Uw betaling voor {{ $payload['order_reference'] }} is bevestigd.">
    <h1 style="margin:0 0 16px;font-size:26px">Uw betaling is ontvangen</h1>
    <p>Beste {{ $payload['purchaser_name'] ?? 'klant' }},</p>
    <p>We hebben de betaling voor bestelling <strong>{{ $payload['order_reference'] }}</strong> bevestigd.</p>
    <p><strong>Betaald:</strong> {{ \App\Support\Commerce\Money::format($payload['payment_amount_cents'], $payload['payment_currency']) }}</p>

    @foreach ($payload['items'] as $item)
        <p>
            <strong>{{ $item['title'] }}</strong> &times; {{ $item['quantity'] }}
            @if ($item['vacancy_title'])<br>Vacature: {{ $item['vacancy_title'] }}@endif
        </p>
    @endforeach

    <table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="margin:20px 0;border-collapse:collapse">
        <tr><td>Netto</td><td align="right">{{ \App\Support\Commerce\Money::format($payload['subtotal_cents'], $payload['currency']) }}</td></tr>
        <tr>
            <td>Btw @if ($payload['vat_rate_basis_points'] !== null) ({{ number_format($payload['vat_rate_basis_points'] / 100, 2, ',', '.') }}%) @endif</td>
            <td align="right">{{ \App\Support\Commerce\Money::format($payload['vat_cents'], $payload['currency']) }}</td>
        </tr>
        <tr style="font-weight:700"><td>Totaal</td><td align="right">{{ \App\Support\Commerce\Money::format($payload['total_cents'], $payload['currency']) }}</td></tr>
    </table>

    <h2 style="margin-top:26px;font-size:20px">Uw plaatsingsrechten</h2>
    <ul>
        <li><strong>Beschikbaar ({{ $payload['placement_rights']['available'] }}):</strong> gekocht en nog niet aan een vacature gekoppeld.</li>
        <li><strong>Toegewezen ({{ $payload['placement_rights']['assigned'] }}):</strong> gekoppeld aan een vacature; de looptijd is nog niet gestart.</li>
        <li><strong>Actief ({{ $payload['placement_rights']['active'] }}):</strong> de publieke plaatsingstermijn is gestart.</li>
    </ul>
    <p>Een geslaagde betaling garandeert niet dat een vacature direct wordt gepubliceerd of dat Superior-ranking al actief is. Publicatie en activering volgen de geldende vacaturestatus.</p>

    <p style="margin:28px 0">
        <a href="{{ $orderUrl }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk bestelling</a>
        <a href="{{ $placementsUrl }}" style="color:#1d4ed8;display:inline-block;font-weight:700;padding:12px 18px">Bekijk plaatsingsrechten</a>
    </p>
    <p style="color:#475569;font-size:14px">Dit is een betalingsbevestiging en geen btw-factuur.</p>
</x-mail.transactional-layout>
