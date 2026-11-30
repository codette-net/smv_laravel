@php($payload = $commercialNotification->payload)
<x-mail.transactional-layout title="Vacature ingediend" preheader="Uw vacature {{ $payload['vacancy_title'] }} is ontvangen.">
    <h1 style="margin:0 0 16px;font-size:26px">Uw vacature is ingediend</h1>
    <p>Beste {{ $payload['purchaser_name'] ?? 'werkgever' }},</p>
    <p>We hebben de vacature <strong>{{ $payload['vacancy_title'] }}</strong> voor {{ $payload['company_name'] }} ontvangen.</p>
    <p>De huidige status is <strong>{{ $payload['vacancy_status_label'] }}</strong>. De vacature is nog niet publiek zichtbaar. Ons team controleert de inzending voordat deze kan worden gepubliceerd.</p>
    <p><strong>Ingediend op:</strong> {{ \Illuminate\Support\Carbon::parse($payload['submitted_at'])->format('d-m-Y H:i') }}</p>
    <p style="margin:28px 0"><a href="{{ $payload['account_vacancies_url'] }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk uw vacatures</a></p>
</x-mail.transactional-layout>
