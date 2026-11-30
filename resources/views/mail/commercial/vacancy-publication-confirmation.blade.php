@php($payload = $commercialNotification->payload)
<x-mail.transactional-layout title="Vacature gepubliceerd" preheader="Uw vacature {{ $payload['vacancy_title'] }} is nu zichtbaar.">
    <h1 style="margin:0 0 16px;font-size:26px">Uw vacature is gepubliceerd</h1>
    <p>Beste {{ $payload['purchaser_name'] ?? 'werkgever' }},</p>
    <p>De vacature <strong>{{ $payload['vacancy_title'] }}</strong> voor {{ $payload['company_name'] }} is nu publiek zichtbaar op Sales en Marketing Vacatures.</p>
    <p style="margin:28px 0"><a href="{{ $payload['public_vacancy_url'] }}" style="background:#1d4ed8;border-radius:8px;color:#ffffff;display:inline-block;font-weight:700;padding:12px 18px;text-decoration:none">Bekijk de vacature</a></p>
    <p style="color:#475569;font-size:14px">U beheert uw vacatures via <a href="{{ $payload['account_vacancies_url'] }}">uw account</a>.</p>
</x-mail.transactional-layout>
