@php
    $diskUsed = (int) ($usage['disk_bytes'] ?? 0);
    $diskMax = $limits['disk_mb'] * 1048576;
    $pct = $diskMax > 0 ? min(100, round($diskUsed / $diskMax * 100)) : 0;
    $certRows = collect($sslInfo['domains'] ?? [])->filter(fn ($r) => in_array($r['status'] ?? '', ['warning', 'critical', 'expired', 'unreadable'], true));
    $lastBackupLog = collect($backupInfo['log'] ?? [])->first();
    $hist = collect($usageHistory)->take(-30)->values();
    $histMax = max(1, (int) $hist->map(fn ($h) => (int) ($h['disk'] ?? 0) + (int) ($h['db'] ?? 0))->max());
@endphp

@if ($certRows->isNotEmpty())
    <div class="rounded-lg border border-warning bg-warning/10 p-3 text-sm text-warning">
        SSL certificate needs attention:
        @foreach ($certRows as $r)
            <span class="font-mono">{{ $r['domain'] }}</span> ({{ ($r['status'] ?? '') === 'expired' ? 'expired' : (($r['status'] ?? '') === 'unreadable' ? 'cannot be read' : ($r['days_left'] ?? '?') . ' day(s) left') }})@if (!$loop->last), @endif
        @endforeach
        — <button type="button" class="underline cursor-pointer" wire:click="setTab('ssl')">open SSL</button>
    </div>
@endif
@if ($lastBackupLog && empty($lastBackupLog['ok']))
    <div class="rounded-lg border border-error bg-error/10 p-3 text-sm text-error">
        The last backup ({{ $lastBackupLog['trigger'] ?? '' }}, {{ $when($lastBackupLog['t'] ?? null) }}) failed.
        <button type="button" class="underline cursor-pointer" wire:click="setTab('backups')">Open backups</button>
    </div>
@endif

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="card p-5" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-3">Disk space</h2>
        <div style="height:10px;border-radius:9999px;background:rgba(128,128,128,.25);overflow:hidden">
            <div style="height:100%;width:{{ $pct }}%;background:{{ $pct >= 90 ? '#ef4444' : ($pct >= 75 ? '#f59e0b' : '#22c55e') }}"></div>
        </div>
        <p class="text-sm text-muted mt-2">{{ $bytes($diskUsed) }} of {{ $bytes($diskMax) }} used ({{ $pct }}%)</p>
    </div>
    @if (!empty($usage['bandwidth_blocked']))
        <div class="md:col-span-2 rounded-lg border border-error bg-error/10 p-3 text-sm text-error flex flex-wrap items-center justify-between gap-2">
            <span>Your monthly bandwidth is used up, so your websites show a limit page. It resets next month, or upgrade your plan.</span>
            <x-button.secondary class="!w-fit" type="button" wire:click="recheckLimits">Check again</x-button.secondary>
        </div>
    @endif
    <div class="card p-5" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-3">Your plan</h2>
        <div class="grid grid-cols-2 gap-3 text-sm">
            <div>Databases <span class="font-semibold">{{ $usage['databases'] ?? 0 }} / {{ $limits['databases'] }}</span></div>
            <div>Domains <span class="font-semibold">{{ $usage['domains'] ?? 0 }} / {{ $limits['domains'] }}</span></div>
            <div>Aliases <span class="font-semibold">{{ $usage['aliases'] ?? 0 }} / {{ $limits['aliases'] }}</span></div>
            <div>Subdomains <span class="font-semibold">{{ $usage['subdomains'] ?? 0 }} / {{ $limits['subdomains'] }}</span></div>
            <div>E-mail accounts <span class="font-semibold">{{ $usage['mailboxes'] ?? 0 }} / {{ $limits['mailboxes'] }}</span></div>
            <div>Forwarders <span class="font-semibold">{{ $usage['forwarders'] ?? 0 }} / {{ $limits['forwarders'] }}</span></div>
            <div>Extra DB users <span class="font-semibold">{{ $usage['db_users'] ?? 0 }} / {{ $limits['db_users'] }}</span></div>
            <div>Backups <span class="font-semibold">{{ $usage['backups'] ?? 0 }} / {{ $limits['backups'] }}</span></div>
            <div>Cron jobs <span class="font-semibold">{{ $usage['cron_jobs'] ?? 0 }} / {{ $limits['cron_jobs'] }}</span></div>
            <div>PHP processes <span class="font-semibold">{{ $limits['processes'] }}</span></div>
            <div>Upload limit <span class="font-semibold">{{ $limits['upload_mb'] }} MB</span></div>
            <div>Bandwidth this month <span class="font-semibold">{{ $bytes($usage['bandwidth_bytes'] ?? 0) }}{{ $limits['bandwidth_gb'] > 0 ? ' / ' . $limits['bandwidth_gb'] . ' GB' : '' }}</span></div>
            @if ($limits['db_size_mb'] > 0)<div>Database size limit <span class="font-semibold">{{ $limits['db_size_mb'] }} MB each</span></div>@endif
            @if (!empty($usage['php_version']))
                <div>PHP version <span class="font-semibold">{{ $usage['php_version'] }}</span></div>
            @endif
        </div>
    </div>
</div>

<div class="card p-5" style="{{ $cardStyle }}">
    <h2 class="font-semibold mb-3">Quick actions</h2>
    <div class="flex flex-wrap gap-2">
        @foreach (['files' => 'Upload files', 'domains' => 'Add a domain', 'databases' => 'Create a database', 'ssl' => 'SSL status', 'email' => 'Create e-mail', 'backups' => 'Make a backup', 'logs' => 'View statistics'] as $k => $label)
            <x-button.secondary class="!w-fit" type="button" wire:click="setTab('{{ $k }}')">{{ $label }}</x-button.secondary>
        @endforeach
    </div>
</div>

@if ($hist->count() >= 2)
    <div class="card p-5" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-1">Disk usage history</h2>
        <p class="text-xs text-muted mb-3">Files plus databases, one bar per day (last {{ $hist->count() }} days). Latest: {{ $bytes(((int) ($hist->last()['disk'] ?? 0)) + ((int) ($hist->last()['db'] ?? 0))) }}.</p>
        <div class="flex items-end gap-1" style="height:90px">
            @foreach ($hist as $h)
                @php($v = (int) ($h['disk'] ?? 0) + (int) ($h['db'] ?? 0))
                <div title="{{ $h['day'] }}: {{ $bytes($v) }}" style="flex:1;min-width:3px;height:{{ max(3, round($v / $histMax * 100)) }}%;background:#6366f1;border-radius:2px 2px 0 0"></div>
            @endforeach
        </div>
    </div>
@endif

<div class="card p-5" style="{{ $cardStyle }}">
    <h2 class="font-semibold mb-2">Getting started</h2>
    <ol class="text-sm text-muted list-decimal pl-5 flex flex-col gap-1">
        <li>Add your domain under <strong>Domains</strong> and point its A record to {{ $serverIp !== '' ? $serverIp : 'the server IP' }} (the <strong>Check DNS</strong> button tells you if it worked).</li>
        <li>Upload your website into the domain's folder with <strong>Files</strong> (default: <span class="font-mono">public_html/your-domain</span>).</li>
        <li>Create a database under <strong>Databases</strong> if your site needs one, then enable <strong>SSL</strong> on the domain.</li>
        <li>Set up automatic <strong>Backups</strong> and verify one before you rely on it.</li>
    </ol>
</div>
