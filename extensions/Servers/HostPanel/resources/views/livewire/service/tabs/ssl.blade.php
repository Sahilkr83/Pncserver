<div class="card p-5" style="{{ $cardStyle }}">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-semibold">SSL status</h2>
        <span class="text-xs text-muted">Free certificates renew automatically: {{ !empty($sslInfo['auto_renew']) ? 'renewal service is running ✓' : 'renewal service not detected — ask your provider' }}</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-left text-muted border-b border-neutral"><th class="py-2 pr-3 font-medium">Domain</th><th class="py-2 pr-3 font-medium">Status</th><th class="py-2 pr-3 font-medium">Issuer</th><th class="py-2 pr-3 font-medium">Expires</th><th class="py-2 font-medium text-right">Actions</th></tr></thead>
            <tbody>
                @forelse ($sslInfo['domains'] ?? [] as $r)
                    @php
                        $st = $r['status'] ?? 'none';
                        $badge = ['ok' => 'bg-success/20 text-success', 'warning' => 'bg-warning/20 text-warning', 'critical' => 'bg-error/20 text-error', 'expired' => 'bg-error/20 text-error', 'unreadable' => 'bg-error/20 text-error'][$st] ?? 'bg-background text-muted';
                        $label = ['ok' => 'Valid', 'warning' => 'Expires soon', 'critical' => 'Expires very soon', 'expired' => 'Expired', 'unreadable' => 'Unreadable', 'none' => 'No SSL'][$st] ?? $st;
                    @endphp
                    <tr class="border-b border-neutral" wire:key="s-{{ $r['domain'] }}">
                        <td class="py-2 pr-3 font-mono">{{ $r['domain'] }}</td>
                        <td class="py-2 pr-3"><span class="px-2.5 py-1 text-xs font-semibold rounded-full {{ $badge }}">{{ $label }}</span>@if (!empty($r['custom'])) <span class="text-xs text-muted">custom</span> @endif</td>
                        <td class="py-2 pr-3 text-muted">{{ $r['issuer'] ?? '—' }}</td>
                        <td class="py-2 pr-3 text-muted whitespace-nowrap">{{ isset($r['expires']) ? date('Y-m-d', $r['expires']) . ' (' . $r['days_left'] . ' d)' : '—' }}</td>
                        <td class="py-2 text-right whitespace-nowrap">
                            <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="diagnoseSsl({{ \Illuminate\Support\Js::from($r['domain']) }})" wire:loading.attr="disabled" wire:target="diagnoseSsl">Diagnose</button>
                            @if (empty($r['ssl']))
                                <button type="button" class="text-primary-600 cursor-pointer" wire:click="issueSsl({{ \Illuminate\Support\Js::from($r['domain']) }})" wire:loading.attr="disabled" wire:target="issueSsl">Issue free SSL</button>
                            @elseif (!empty($r['custom']))
                                <button type="button" class="text-error cursor-pointer" wire:click="removeCustomSsl({{ \Illuminate\Support\Js::from($r['domain']) }})" wire:confirm="Remove the custom certificate? The site goes back to plain HTTP until you issue a new one.">Remove custom</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-4 text-center text-muted">Add a domain first.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="text-xs text-muted mt-3">Wildcard certificates are not available; every domain and subdomain gets its own certificate.</p>
</div>

@if ($sslDiag !== [])
    <div class="card p-5 text-sm" style="{{ $cardStyle }}">
        <h3 class="font-semibold mb-2">Diagnosis for <span class="font-mono">{{ $sslDiag['domain'] ?? '' }}</span></h3>
        <ul class="flex flex-col gap-1">
            @foreach ($sslDiag['checks'] ?? [] as $c)
                <li>{{ !empty($c['ok']) ? '✅' : '❌' }} {{ $c['name'] }}@if (!empty($c['detail'])) <span class="text-muted break-all"> — {{ $c['detail'] }}</span>@endif</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Install your own certificate</h2>
    <div class="md:w-1/3">
        <label class="text-xs text-muted">Domain</label>
        <select wire:model="sslDomain" class="{{ $input }}">@foreach ($sslInfo['domains'] ?? [] as $r)<option value="{{ $r['domain'] }}">{{ $r['domain'] }}</option>@endforeach</select>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><label class="text-xs text-muted">Certificate (PEM)</label><textarea wire:model="sslCert" rows="7" spellcheck="false" class="{{ $input }} font-mono" placeholder="-----BEGIN CERTIFICATE-----"></textarea></div>
        <div><label class="text-xs text-muted">Private key (PEM, without password)</label><textarea wire:model="sslKey" rows="7" spellcheck="false" autocomplete="off" class="{{ $input }} font-mono" placeholder="-----BEGIN PRIVATE KEY-----"></textarea></div>
        <div><label class="text-xs text-muted">Chain / intermediate certificates (optional)</label><textarea wire:model="sslChain" rows="7" spellcheck="false" class="{{ $input }} font-mono"></textarea></div>
    </div>
    <div><x-button.primary class="!w-fit" type="button" wire:click="installCustomSsl" wire:loading.attr="disabled" wire:target="installCustomSsl">Install certificate</x-button.primary></div>
    <p class="text-xs text-muted">The certificate must match the key, be valid for the domain and not be expired. Custom certificates are not renewed automatically — you get no warning from the server, so check the expiry date above.</p>
</div>
