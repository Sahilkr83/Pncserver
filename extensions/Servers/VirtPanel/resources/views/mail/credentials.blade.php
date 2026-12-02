@php
    $row = fn ($label, $value, $mono = true) => $value === null || $value === '' ? '' :
        '<tr><td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#6b7280;font-size:13px;width:34%;">' . e($label) . '</td>'
        . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;color:#111827;font-size:14px;font-weight:600;'
        . ($mono ? 'font-family:Consolas,Menlo,monospace;' : '') . 'word-break:break-all;">' . e($value) . '</td></tr>';
    $accent = $event === 'password_changed' ? '#d97706' : '#2563eb';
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
            {{-- Header: company logo --}}
            <tr><td align="center" style="background:#0a0a0a;padding:26px 24px;">
                @if ($brand['logo'])
                    <img src="{{ $brand['logo'] }}" alt="{{ $brand['company'] }}" style="max-height:48px;max-width:240px;height:auto;display:inline-block;border:0;">
                @else
                    <span style="color:#ffffff;font-size:22px;font-weight:700;letter-spacing:.3px;">{{ $brand['company'] }}</span>
                @endif
            </td></tr>
            <tr><td style="height:4px;background:{{ $accent }};font-size:0;line-height:0;">&nbsp;</td></tr>

            {{-- Body --}}
            <tr><td style="padding:28px 28px 8px 28px;">
                <h1 style="margin:0 0 10px 0;font-size:22px;color:#111827;">{{ $title }}</h1>
                @if ($name)
                    <p style="margin:0 0 6px 0;font-size:14px;color:#374151;">Hello {{ $name }},</p>
                @endif
                <p style="margin:0;font-size:14px;line-height:1.6;color:#374151;">{{ $intro }}</p>
            </td></tr>

            {{-- Connection details --}}
            <tr><td style="padding:18px 28px 6px 28px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;border-collapse:separate;overflow:hidden;background:#f9fafb;">
                    {!! $row('Hostname', $hostname) !!}
                    {!! $row('IP address', $ip) !!}
                    {!! $row('Gateway', $gateway ?? null) !!}
                    {!! $row('Subnet mask', $netmask ?? null) !!}
                    {!! $row('IPv6', $ipv6) !!}
                    @if (is_array($ips) && count($ips) > 1)
                        {!! $row('All IPs', implode(', ', $ips)) !!}
                    @endif
                    {!! $row('Username', $username) !!}
                    {!! $row('Password', $password) !!}
                    {!! $row('Node / VMID', $node ? $node . ($vmid ? ' / ' . $vmid : '') : null, false) !!}
                </table>
            </td></tr>

            @if (!$password)
                <tr><td style="padding:10px 28px 0 28px;font-size:13px;color:#6b7280;">
                    For your security the password is not included in this email. Set one from your client area.
                </td></tr>
            @endif

            @if ($ssh)
                <tr><td style="padding:14px 28px 0 28px;">
                    <div style="font-size:12px;color:#6b7280;margin-bottom:6px;">SSH command</div>
                    <div style="background:#0a0a0a;color:#e5e7eb;border-radius:8px;padding:12px 14px;font-family:Consolas,Menlo,monospace;font-size:13px;word-break:break-all;">{{ $ssh }}</div>
                </td></tr>
            @endif

            @if ($panelUrl)
                <tr><td align="center" style="padding:24px 28px 8px 28px;">
                    <a href="{{ $panelUrl }}" style="display:inline-block;background:{{ $accent }};color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 26px;border-radius:8px;">Manage your server</a>
                </td></tr>
            @endif

            <tr><td style="padding:18px 28px 26px 28px;font-size:12px;line-height:1.6;color:#6b7280;">
                Please change the password after your first login and keep these details private.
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
