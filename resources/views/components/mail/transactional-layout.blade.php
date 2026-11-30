<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;background:#f1f5f9;color:#0f172a;font-family:Arial,sans-serif;line-height:1.55">
<div style="display:none;max-height:0;overflow:hidden">{{ $preheader }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9">
    <tr>
        <td align="center" style="padding:24px 12px">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border-radius:12px;overflow:hidden">
                <tr>
                    <td style="background:#1d4ed8;padding:22px 28px;color:#ffffff;font-size:20px;font-weight:700">
                        <a href="{{ config('app.url') }}" style="color:#ffffff;text-decoration:none">Sales en Marketing Vacatures</a>
                    </td>
                </tr>
                <tr>
                    <td style="padding:30px 28px">
                        {{ $slot }}
                    </td>
                </tr>
                <tr>
                    <td style="border-top:1px solid #e2e8f0;padding:20px 28px;color:#64748b;font-size:13px">
                        Dit is een transactioneel bericht van Sales en Marketing Vacatures. Deze e-mail bevat geen marketingtracking.<br>
                        <a href="{{ config('app.url') }}" style="color:#1d4ed8">{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'salesenmarketingvacatures.nl' }}</a>
                        &middot; &copy; {{ now()->year }} Sales en Marketing Vacatures
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
