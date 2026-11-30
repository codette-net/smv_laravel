@php
    $payload = $commercialNotification->payload;
    $orderUrl = route('account.orders.show', $commercialNotification->order_id);
@endphp
<x-mail.transactional-layout title="Uw bestelling" preheader="Uw bestelling {{ $payload['order_reference'] }} is ontvangen.">
    <h1 style="margin:0 0 16px;font-size:26px">Uw bestelling is ontvangen</h1>
    <p>Beste {{ $payload['purchaser_name'] ?? 'klant' }},</p>
    <p>We hebben bestelling <strong>{{ $payload['order_reference'] }}</strong> ontvangen. De bestelling wacht nog op betaling en is dus nog niet betaald.</p>

    <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="margin:20px 0;border-collapse:collapse">
        @foreach ($payload['items'] as $item)
            <tr style="border-bottom:1px solid #e2e8f0">
                <td>
                    <strong>{{ $item['title'] }}</strong>
                    @if ($item['vacancy_title'])
                        <br><span style="color:#475569">Vacature: {{ $item['vacancy_title'] }}</span>
                    @endif
                </td>
                <td align="right">{{ $item['quantity'] }} &times; {{ \App\Support\Commerce\Money::format($item['price_cents'], $payload['currency']) }}</td>
            </tr>
        @endforeach
        <tr><td>Netto</td><td align="right">{{ \App\Support\Commerce\Money::format($payload['subtotal_cents'], $payload['currency']) }}</td></tr>
        <tr>
            <td>Btw @if ($payload['vat_rate_basis_points'] !== null) ({{ number_format($payload['vat_rate_basis_points'] / 100, 2, ',', '.') }}%) @endif</td>
            <td align="right">{{ \App\Support\Commerce\Money::format($payload['vat_cents'], $payload['currency']) }}</td>
        </tr>
        <tr style="font-weight:700"><td>Totaal</td><td align="right">{{ \App\Support\Commerce\Money::format($payload['total_cents'], $payload['currency']) }}</td></tr>
    </table>

    <p style="margin:28px 0"><a href="{{ $orderUrl }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk uw bestelling</a></p>
    <p style="color:#475569;font-size:14px">Werkt de knop niet? Open dan: <a href="{{ $orderUrl }}">{{ $orderUrl }}</a></p>
</x-mail.transactional-layout>
