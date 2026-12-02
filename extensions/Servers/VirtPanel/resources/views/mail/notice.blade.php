@php
    $accent = match ($tone) {
        'critical' => '#dc2626',
        'info' => '#2563eb',
        'success' => '#16a34a',
        default => '#d97706',
    };
    $badge = match ($tone) {
        'critical' => 'ACTION NEEDED',
        'info' => 'INFORMATION',
        'success' => 'RESOLVED',
        default => 'WARNING',
    };
    $tint = match ($tone) {
        'critical' => '#fef2f2',
        'info' => '#eff6ff',
        'success' => '#f0fdf4',
        default => '#fffbeb',
    };
    $row = fn ($label, $value) => $value === null || $value === '' ? '' :
        '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-size:13px;width:38%;">' . e($label) . '</td>'
        . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;font-size:14px;font-weight:600;word-break:break-word;">' . e($value) . '</td></tr>';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;">
            <tr><td align="center" style="background:#0a0a0a;padding:26px 24px;">
                @if ($brand['logo'])
                    <img src="{{ $brand['logo'] }}" alt="{{ $brand['company'] }}" style="max-height:48px;max-width:240px;height:auto;display:inline-block;border:0;">
                @else
                    <span style="color:#ffffff;font-size:22px;font-weight:700;letter-spacing:.3px;">{{ $brand['company'] }}</span>
                @endif
            </td></tr>
            <tr><td style="height:4px;background:{{ $accent }};font-size:0;line-height:0;">&nbsp;</td></tr>

            <tr><td style="padding:28px 28px 8px 28px;">
                <span style="display:inline-block;background:{{ $tint }};color:{{ $accent }};border:1px solid {{ $accent }};border-radius:999px;padding:3px 12px;font-size:11px;font-weight:700;letter-spacing:.8px;">{{ $badge }}</span>
                <h1 style="margin:14px 0 14px 0;font-size:22px;line-height:1.3;color:#111827;">{{ $title }}</h1>
                @if ($name)
                    <p style="margin:0 0 8px 0;font-size:15px;color:#374151;">Hello {{ $name }},</p>
                @endif
                <p style="margin:0;font-size:15px;line-height:1.65;color:#374151;">{{ $intro }}</p>
            </td></tr>

            @if (count($rows) > 0)
                <tr><td style="padding:18px 28px 6px 28px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;border-collapse:separate;overflow:hidden;background:#f9fafb;">
                        @foreach ($rows as $label => $value)
                            {!! $row($label, $value) !!}
                        @endforeach
                    </table>
                </td></tr>
            @endif

            @if (!empty($advice))
                <tr><td style="padding:16px 28px 0 28px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $tint }};border-left:4px solid {{ $accent }};border-radius:6px;">
                        <tr><td style="padding:14px 16px;">
                            <div style="font-size:12px;font-weight:700;letter-spacing:.6px;color:{{ $accent }};margin-bottom:6px;">WHAT YOU CAN DO</div>
                            <div style="font-size:14px;line-height:1.65;color:#374151;">{{ $advice }}</div>
                        </td></tr>
                    </table>
                </td></tr>
            @endif

            @if ($panelUrl)
                <tr><td align="center" style="padding:24px 28px 8px 28px;">
                    <a href="{{ $panelUrl }}" style="display:inline-block;background:{{ $accent }};color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 26px;border-radius:8px;">{{ $ctaLabel ?? 'Open your server' }}</a>
                </td></tr>
            @endif

            <tr><td style="padding:18px 28px 26px 28px;font-size:12px;line-height:1.6;color:#6b7280;">
                {{ $footerNote ?? 'You can change which alerts you receive, and their levels, on the Alerts page of your server. Important notices about your server are always sent.' }}
                @if ($brand['footer']) <br>{{ $brand['footer'] }} @endif
            </td></tr>

            <tr><td align="center" style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:14px 20px;font-size:12px;color:#9ca3af;">
                &copy; {{ date('Y') }} {{ $brand['company'] }}
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
