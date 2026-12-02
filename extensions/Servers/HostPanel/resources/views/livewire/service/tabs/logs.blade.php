@php
    $st = $stats;
    $maxReq = max(1, (int) collect($st['days'] ?? [])->max('requests'));
@endphp

<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Website statistics</h2>
    @if ($domains === [])
        <p class="text-sm text-muted">Add a domain first.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">Domain</label>
                <select wire:model="statsDomain" class="{{ $input }}">@foreach ($domains as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
            </div>
            <div>
                <label class="text-xs text-muted">Period</label>
                <select wire:model="statsDays" class="{{ $input }}"><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option></select>
            </div>
            <x-button.primary class="!w-fit" type="button" wire:click="loadStats" wire:loading.attr="disabled" wire:target="loadStats">Show statistics</x-button.primary>
        </div>
        @if ($st !== [])
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                <div class="{{ $box }}">Requests<div class="text-lg font-semibold">{{ number_format($st['requests'] ?? 0) }}</div></div>
                <div class="{{ $box }}">Bandwidth<div class="text-lg font-semibold">{{ $bytes($st['bytes'] ?? 0) }}</div></div>
                <div class="{{ $box }}">Errors (4xx / 5xx)<div class="text-lg font-semibold">{{ number_format(($st['status']['4xx'] ?? 0)) }} / {{ number_format(($st['status']['5xx'] ?? 0)) }}</div></div>
                <div class="{{ $box }}">Success (2xx / 3xx)<div class="text-lg font-semibold">{{ number_format(($st['status']['2xx'] ?? 0)) }} / {{ number_format(($st['status']['3xx'] ?? 0)) }}</div></div>
            </div>
            @if (!empty($st['days']))
                <div>
                    <p class="text-xs text-muted mb-1">Requests per day (hover for details)</p>
                    <div class="flex items-end gap-1" style="height:90px">
                        @foreach ($st['days'] as $row)
                            <div title="{{ $row['day'] }}: {{ number_format($row['requests']) }} requests, {{ number_format($row['visitors']) }} visitors, {{ $bytes($row['bytes']) }}" style="flex:1;min-width:3px;height:{{ max(3, round($row['requests'] / $maxReq * 100)) }}%;background:#6366f1;border-radius:2px 2px 0 0"></div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div><h3 class="font-medium mb-1">Most visited pages</h3>@forelse ($st['top_pages'] ?? [] as $p)<div class="font-mono break-all">{{ $p['hits'] }} × {{ $p['path'] }}</div>@empty<div class="text-muted">No data.</div>@endforelse</div>
                <div><h3 class="font-medium mb-1">Pages not found (404)</h3>@forelse ($st['top_404'] ?? [] as $p)<div class="font-mono break-all">{{ $p['hits'] }} × {{ $p['path'] }}</div>@empty<div class="text-muted">None 🎉</div>@endforelse</div>
            </div>
            <p class="text-xs text-muted">Counted from the web server's access log (visitors = distinct IP addresses per day). Bots and crawlers are included.</p>
        @endif
    @endif
</div>

<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <div class="flex items-center justify-between">
        <h2 class="font-semibold">Uptime (last 7 days)</h2>
        <x-button.secondary class="!w-fit" type="button" wire:click="loadUptime" wire:loading.attr="disabled" wire:target="loadUptime">Show uptime</x-button.secondary>
    </div>
    @if ($uptimeRows !== [])
        <table class="w-full text-sm">
            <thead><tr class="text-left text-muted border-b border-neutral"><th class="py-2 pr-3 font-medium">Domain</th><th class="py-2 pr-3 font-medium">Now</th><th class="py-2 pr-3 font-medium">Uptime</th><th class="py-2 font-medium">Last response</th></tr></thead>
            <tbody>
                @foreach ($uptimeRows as $u)
                    <tr class="border-b border-neutral" wire:key="up-{{ $u['domain'] }}">
                        <td class="py-1.5 pr-3 font-mono">{{ $u['domain'] }}</td>
                        <td class="py-1.5 pr-3">{!! $u['state'] === 'up' ? '<span class="text-success">● up</span>' : '<span class="text-error">● down</span>' !!} <span class="text-muted text-xs">since {{ $when($u['since']) }}</span></td>
                        <td class="py-1.5 pr-3">{{ $u['uptime'] === null ? '—' : $u['uptime'] . ' %' }}</td>
                        <td class="py-1.5 text-muted">{{ $u['ms'] }} ms</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="text-xs text-muted">The server checks each website every 5 minutes from the inside (web server and PHP). It does not detect DNS problems or outages outside this server — use an external monitor for that.</p>
    @endif
</div>

<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <div class="flex items-center justify-between">
        <h2 class="font-semibold">Traffic per domain (last 30 days)</h2>
        <x-button.secondary class="!w-fit" type="button" wire:click="loadDomainUsage" wire:loading.attr="disabled" wire:target="loadDomainUsage">Show report</x-button.secondary>
    </div>
    @if ($domainUsage !== [])
        <table class="w-full text-sm">
            <thead><tr class="text-left text-muted border-b border-neutral"><th class="py-2 pr-3 font-medium">Domain</th><th class="py-2 pr-3 font-medium">Requests</th><th class="py-2 font-medium">Bandwidth</th></tr></thead>
            <tbody>
                @foreach ($domainUsage as $u)
                    <tr class="border-b border-neutral" wire:key="du-{{ $u['domain'] }}"><td class="py-1.5 pr-3 font-mono">{{ $u['domain'] }}</td><td class="py-1.5 pr-3">{{ number_format($u['requests']) }}</td><td class="py-1.5">{{ $bytes($u['bytes']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Log files</h2>
    @if ($logOpen !== null)
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-sm">{{ $logOpen['name'] }}</span>
            <input type="text" wire:model="logFilter" placeholder="filter lines…" class="{{ $input }}" style="width: 12rem" />
            <x-button.secondary class="!w-fit" type="button" wire:click="reloadLog" wire:loading.attr="disabled" wire:target="reloadLog">Reload</x-button.secondary>
            <a class="text-primary-600 text-sm" href="{{ route('hostpanel.logs.download', ['service' => $serviceId, 'source' => $logOpen['source'], 'name' => $logOpen['name']]) }}">Download</a>
            <button type="button" class="text-error text-sm cursor-pointer" wire:click="clearLog" wire:confirm="Empty this log file?">Clear</button>
            <x-button.secondary class="!w-fit" type="button" wire:click="closeLog">Close</x-button.secondary>
        </div>
        <pre class="text-xs font-mono overflow-x-auto p-3 rounded-md border border-neutral" style="max-height: 28rem; white-space: pre-wrap; word-break: break-all">{{ implode("\n", $logLines) ?: 'This log is empty.' }}</pre>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <tbody>
                    @forelse ($logList as $l)
                        <tr class="border-b border-neutral" wire:key="lg-{{ $l['source'] }}-{{ $l['name'] }}">
                            <td class="py-2 pr-3 font-mono break-all">{{ $l['name'] }}</td>
                            <td class="py-2 pr-3 text-muted whitespace-nowrap">{{ $bytes($l['size']) }} · {{ $when($l['mtime']) }}</td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="openLog({{ \Illuminate\Support\Js::from($l['source']) }}, {{ \Illuminate\Support\Js::from($l['name']) }})">View</button>
                                <a class="text-primary-600" href="{{ route('hostpanel.logs.download', ['service' => $serviceId, 'source' => $l['source'], 'name' => $l['name']]) }}">Download</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-3 text-muted">No log files yet. Access and error logs appear after your first visitors; PHP errors and cron output are written to your <span class="font-mono">logs</span> folder.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="text-xs text-muted">Web logs rotate weekly (4 weeks kept, older copies are compressed and not shown here).</p>
    @endif
</div>
