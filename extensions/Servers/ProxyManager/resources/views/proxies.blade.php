@php
    $lines = $data['proxy_list'] ?? [];
    $urls = $data['urls'] ?? [];
    $limit = (float) ($data['bandwidth_limit_gb'] ?? 0);
    $used = (float) ($data['used_gb'] ?? 0);
    $percent = $limit > 0 ? min(100, (int) round($used / $limit * 100)) : 0;
    $status = $data['status'] ?? 'unknown';
    $listId = 'pm-list-' . $service->id;
    $urlId = 'pm-urls-' . $service->id;
    $copy = "(function(t){t.select();navigator.clipboard?navigator.clipboard.writeText(t.value):document.execCommand('copy')})(document.getElementById('%s'))";
    $download = "(function(t){var a=document.createElement('a');a.href=URL.createObjectURL(new Blob([t.value],{type:'text/plain'}));a.download='proxies-" . $service->id . ".txt';a.click()})(document.getElementById('%s'))";
@endphp

<div class="space-y-6">
    @if ($error)
        <div class="rounded-lg border border-neutral p-4 text-sm">{{ $error }}</div>
    @else
        {{-- status + credentials --}}
        <div class="rounded-lg border border-neutral bg-background-secondary p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold">Your proxies</h3>
                <span class="rounded-full border border-neutral px-3 py-0.5 text-xs uppercase tracking-wide">
                    @if ($status === 'active')
                        Active
                    @elseif (($data['reason'] ?? null) === 'bandwidth')
                        Suspended: bandwidth used up
                    @else
                        {{ ucfirst($status) }}
                    @endif
                </span>
            </div>

            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div>
                    <dt class="opacity-70">Username</dt>
                    <dd class="font-mono break-all">{{ $data['username'] }}</dd>
                </div>
                <div>
                    <dt class="opacity-70">Password</dt>
                    <dd class="font-mono break-all">{{ $data['password'] }}</dd>
                </div>
                <div>
                    <dt class="opacity-70">Protocol</dt>
                    <dd>{{ ($data['protocol'] ?? 'http') === 'socks5' ? 'SOCKS5' : 'HTTP / HTTPS' }}</dd>
                </div>
            </dl>
        </div>

        {{-- bandwidth --}}
        <div class="rounded-lg border border-neutral bg-background-secondary p-4 space-y-2">
            <div class="flex justify-between text-sm">
                <span class="opacity-70">Bandwidth used</span>
                <span>
                    {{ number_format($used, 2) }} GB
                    @if ($limit > 0) / {{ rtrim(rtrim(number_format($limit, 2), '0'), '.') }} GB @else (unlimited) @endif
                </span>
            </div>
            @if ($limit > 0)
                <div class="h-2 w-full overflow-hidden rounded-full border border-neutral">
                    <div class="h-full bg-primary" style="width: {{ $percent }}%"></div>
                </div>
            @endif
        </div>

        {{-- list --}}
        <div class="rounded-lg border border-neutral bg-background-secondary p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold">Proxy list <span class="opacity-70 text-sm">({{ count($lines) }})</span></h3>
                <div class="flex gap-2">
                    <button type="button" class="rounded-lg border border-neutral px-3 py-1 text-sm"
                            onclick="{{ sprintf($copy, $listId) }}">Copy</button>
                    <button type="button" class="rounded-lg border border-neutral px-3 py-1 text-sm"
                            onclick="{{ sprintf($download, $listId) }}">Download .txt</button>
                </div>
            </div>
            <p class="text-xs opacity-70">Format: IP:PORT:USERNAME:PASSWORD</p>
            <textarea id="{{ $listId }}" readonly rows="{{ min(12, max(3, count($lines))) }}"
                      class="w-full rounded-lg border border-neutral bg-transparent p-2 font-mono text-xs">{{ implode("\n", $lines) }}</textarea>

            <details class="text-sm">
                <summary class="cursor-pointer opacity-70">Show as URLs (user:pass@ip:port)</summary>
                <div class="mt-2 space-y-2">
                    <button type="button" class="rounded-lg border border-neutral px-3 py-1 text-sm"
                            onclick="{{ sprintf($copy, $urlId) }}">Copy URLs</button>
                    <textarea id="{{ $urlId }}" readonly rows="{{ min(12, max(3, count($urls))) }}"
                              class="w-full rounded-lg border border-neutral bg-transparent p-2 font-mono text-xs">{{ implode("\n", $urls) }}</textarea>
                </div>
            </details>
        </div>
    @endif
</div>
