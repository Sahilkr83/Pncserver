@php($nsList = $dnsInfo['nameservers'] ?? [])
@if (!($dnsInfo['enabled'] ?? false))
    <div class="{{ $box }} text-sm text-muted">The DNS zone editor is not enabled on this server. Manage your DNS records at your domain registrar or DNS provider.</div>
@elseif ($dnsZone === null)
    <div class="card p-5 text-sm" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-2">Your DNS zones</h2>
        <p class="text-muted mb-3">Set these nameservers at your domain registrar so this panel answers DNS for the domain: <span class="font-mono">{{ implode(', ', $nsList) }}</span>. Records you edit here only take effect once the nameservers are switched.</p>
        <table class="w-full">
            <tbody>
                @forelse ($dnsInfo['zones'] ?? [] as $z)
                    <tr class="border-b border-neutral" wire:key="z-{{ $z['zone'] }}">
                        <td class="py-2 font-mono">{{ $z['zone'] }} <span class="font-sans text-muted">· {{ $z['records'] }} record(s)</span></td>
                        <td class="py-2 text-right whitespace-nowrap">
                            <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="openZone({{ \Illuminate\Support\Js::from($z['zone']) }})">Edit records</button>
                            <button type="button" class="text-error cursor-pointer" wire:click="deleteZone({{ \Illuminate\Support\Js::from($z['zone']) }})" wire:confirm="Delete the whole DNS zone for {{ $z['zone'] }}?">Delete zone</button>
                        </td>
                    </tr>
                @empty
                    <tr><td class="py-3 text-muted">No zones yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if (($dnsInfo['available'] ?? []) !== [])
            <h3 class="font-medium mt-5 mb-2">Create a zone</h3>
            <div class="flex flex-wrap gap-2">
                @foreach ($dnsInfo['available'] as $dom)
                    <x-button.secondary class="!w-fit" type="button" wire:click="createZone({{ \Illuminate\Support\Js::from($dom) }})" wire:loading.attr="disabled" wire:target="createZone">+ {{ $dom }}</x-button.secondary>
                @endforeach
            </div>
            <p class="text-xs text-muted mt-2">A new zone starts with an A record for the domain and a www CNAME that point to this server.</p>
        @endif
    </div>
@else
    <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">DNS records for <span class="font-mono">{{ $dnsZone }}</span></h2>
            <x-button.secondary class="!w-fit" type="button" wire:click="closeZone">Back</x-button.secondary>
        </div>
        <p class="text-xs text-muted">Nameservers to set at your registrar: <span class="font-mono">{{ implode(', ', $nsList) }}</span>. Every change is checked by the DNS server before it goes live; if it is rejected nothing changes.</p>

        <div class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">Type</label>
                <select wire:model.live="dnsType" class="{{ $input }}">@foreach (['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'NS'] as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
            </div>
            <div><label class="text-xs text-muted">Name (@ = domain)</label><input type="text" wire:model="dnsName" class="{{ $input }} font-mono" /></div>
            <div class="md:col-span-2">
                <label class="text-xs text-muted">
                    @switch($dnsType)
                        @case('MX') Value: priority and host, e.g. 10 mail.{{ $dnsZone }} @break
                        @case('SRV') Value: priority weight port target @break
                        @case('CAA') Value: flags tag value, e.g. 0 issue letsencrypt.org @break
                        @case('TXT') Text @break
                        @case('CNAME') Target host @break
                        @default Value
                    @endswitch
                </label>
                <input type="text" wire:model="dnsValue" class="{{ $input }} font-mono" />
            </div>
            <div><label class="text-xs text-muted">TTL (seconds)</label><input type="text" wire:model="dnsTtl" class="{{ $input }}" /></div>
            <div class="flex gap-2">
                <x-button.primary class="!w-fit" type="button" wire:click="saveRecord" wire:loading.attr="disabled" wire:target="saveRecord">{{ $dnsEditId !== null ? 'Update' : 'Add' }}</x-button.primary>
                @if ($dnsEditId !== null)<x-button.secondary class="!w-fit" type="button" wire:click="cancelRecordEdit">Cancel</x-button.secondary>@endif
            </div>
        </div>
        @if ($dnsType === 'MX')
            <div class="md:w-1/4"><label class="text-xs text-muted">Priority (only if the value has just a host)</label><input type="text" wire:model="dnsPriority" placeholder="10" class="{{ $input }}" /></div>
        @endif

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-muted border-b border-neutral"><th class="py-2 pr-3 font-medium">Name</th><th class="py-2 pr-3 font-medium">Type</th><th class="py-2 pr-3 font-medium">Value</th><th class="py-2 pr-3 font-medium">TTL</th><th class="py-2 font-medium text-right">Actions</th></tr></thead>
                <tbody>
                    @forelse ($dnsRecords as $r)
                        <tr class="border-b border-neutral" wire:key="r-{{ $r['id'] }}">
                            <td class="py-2 pr-3 font-mono break-all">{{ $r['name'] }}</td>
                            <td class="py-2 pr-3">{{ $r['type'] }}</td>
                            <td class="py-2 pr-3 font-mono break-all">{{ $r['value'] }}</td>
                            <td class="py-2 pr-3 text-muted">{{ $r['ttl'] }}</td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="checkPropagation({{ \Illuminate\Support\Js::from($r['name']) }}, {{ \Illuminate\Support\Js::from($r['type']) }})">Check</button>
                                <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="editRecord({{ \Illuminate\Support\Js::from($r['id']) }})">Edit</button>
                                <button type="button" class="text-error cursor-pointer" wire:click="deleteRecord({{ \Illuminate\Support\Js::from($r['id']) }})" wire:confirm="Delete this record?">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-muted">No records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($dnsProp !== [])
            <div class="{{ $box }} text-sm">
                <div class="font-medium mb-1">What the internet sees for <span class="font-mono">{{ $dnsProp['name'] ?? '' }}</span> ({{ $dnsProp['type'] ?? '' }})</div>
                @foreach ($dnsProp['results'] ?? [] as $res)
                    <div><span class="font-mono">{{ $res['resolver'] }}</span>: <span class="font-mono">{{ implode(' | ', $res['answers']) ?: 'no answer' }}</span></div>
                @endforeach
                <p class="text-xs text-muted mt-1">Different answers mean the change is still spreading (or the nameservers at your registrar are not switched yet).</p>
            </div>
        @endif
    </div>

    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <h3 class="font-semibold">E-mail records (SPF, DMARC)</h3>
        <div class="flex flex-wrap gap-2">
            <x-button.secondary class="!w-fit" type="button" wire:click="mailHelper">Check mail records</x-button.secondary>
            @if ($dnsMail !== [])
                <x-button.primary class="!w-fit" type="button" wire:click="mailHelper(true)">Add the missing ones</x-button.primary>
            @endif
        </div>
        @if ($dnsMail !== [] && isset($dnsMail['spf']))
            <ul class="text-sm flex flex-col gap-1">
                <li>{{ $dnsMail['spf']['present'] ? '✅' : '⚠️' }} SPF: <span class="font-mono break-all">{{ $dnsMail['spf']['value'] }}</span></li>
                <li>{{ $dnsMail['dmarc']['present'] ? '✅' : '⚠️' }} DMARC: <span class="font-mono break-all">{{ $dnsMail['dmarc']['value'] }}</span></li>
                <li>{{ $dnsMail['mx']['present'] ? '✅' : '⚠️' }} MX record for the domain</li>
            </ul>
            <p class="text-xs text-muted">{{ $dnsMail['dkim'] ?? '' }} The suggested DMARC policy only monitors (p=none); tighten it once your mail is delivered reliably.</p>
        @endif
    </div>

    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <h3 class="font-semibold">Import / export</h3>
        <div class="flex flex-wrap gap-2">
            <x-button.secondary class="!w-fit" type="button" wire:click="exportZone">Show zone file</x-button.secondary>
        </div>
        @if ($dnsExport !== null)
            <textarea readonly rows="10" class="{{ $input }} font-mono" style="white-space: pre">{{ $dnsExport }}</textarea>
        @endif
        <label class="text-xs text-muted">Paste a BIND zone file (one record per line; SOA and the domain's own NS records are ignored)</label>
        <textarea wire:model="dnsImportText" rows="6" class="{{ $input }} font-mono" style="white-space: pre"></textarea>
        <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="dnsImportReplace" /> Replace all existing records (otherwise the new ones are added)</label>
        <div><x-button.secondary class="!w-fit" type="button" wire:click="importZone" wire:loading.attr="disabled" wire:target="importZone" wire:confirm="Import these records?">Import records</x-button.secondary></div>
    </div>

    <div class="card p-5" style="{{ $cardStyle }}">
        <h3 class="font-semibold mb-2">Change history</h3>
        <ul class="text-sm flex flex-col gap-1">
            @forelse ($dnsHistory as $h)
                <li><span class="text-muted">{{ $when($h['t'] ?? null) }}</span> · {{ $h['a'] ?? '' }}: <span class="font-mono break-all">{{ $h['d'] ?? '' }}</span></li>
            @empty
                <li class="text-muted">No changes yet.</li>
            @endforelse
        </ul>
    </div>
@endif
