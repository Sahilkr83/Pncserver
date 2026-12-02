<x-filament-panels::page>
    @php $d = $this->data(); @endphp

    @if(!$d['configured'])
        <x-filament::section>
            Set the panel URL and API keys in Extensions &rarr; Others &rarr; PncPtero first.
        </x-filament::section>
    @else
        @if($d['error'])
            <x-filament::section><span style="color:#ef4444">{{ $d['error'] }}</span></x-filament::section>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
            @foreach(['total' => 'All servers', 'linked' => 'Linked to Paymenter', 'unlinked' => 'Not linked', 'suspended' => 'Suspended'] as $k => $label)
                <x-filament::section>
                    <div style="font-size:12px;opacity:.7">{{ $label }}</div>
                    <div style="font-size:26px;font-weight:700">{{ $d['summary'][$k] ?? 0 }}</div>
                </x-filament::section>
            @endforeach
        </div>

        <x-filament::section>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px">
                <div style="flex:1;min-width:220px">
                    <x-filament::input.wrapper>
                        <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Search name, customer, email, address, service ID" />
                    </x-filament::input.wrapper>
                </div>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="filter">
                        <option value="all">All</option>
                        <option value="linked">Linked</option>
                        <option value="unlinked">Not linked to Paymenter</option>
                        <option value="suspended">Suspended</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::button wire:click="reload" color="gray">Reload from panel</x-filament::button>
            </div>

            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="text-align:left;opacity:.7">
                            <th style="padding:8px">Server</th>
                            <th style="padding:8px">Customer</th>
                            <th style="padding:8px">Service</th>
                            <th style="padding:8px">Limits</th>
                            <th style="padding:8px">State</th>
                            <th style="padding:8px">Links</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($d['rows'] as $r)
                        <tr style="border-top:1px solid rgba(128,128,128,.25);vertical-align:top">
                            <td style="padding:8px">
                                <div style="font-weight:600">{{ $r['name'] }}</div>
                                <div style="opacity:.7">{{ $r['game'] ?? '-' }}@if($r['software']) &middot; {{ $r['software'] }}@endif</div>
                                @if($r['address'])<div style="font-family:monospace;font-size:12px">{{ $r['address'] }}</div>@endif
                            </td>
                            <td style="padding:8px">
                                <div>{{ $r['customer'] ?? '-' }}</div>
                                <div style="opacity:.7">{{ $r['email'] ?? '' }}</div>
                            </td>
                            <td style="padding:8px">
                                @if($r['linked'])
                                    <div>#{{ $r['service_id'] }}
                                        <x-filament::badge size="sm" :color="$r['service_status'] === 'active' ? 'success' : ($r['service_status'] === 'suspended' ? 'danger' : 'warning')">{{ ucfirst($r['service_status']) }}</x-filament::badge>
                                    </div>
                                    <div style="opacity:.7">Expires {{ $r['expires_at'] ?? '-' }}</div>
                                @else
                                    <x-filament::badge size="sm" color="warning">Not linked</x-filament::badge>
                                @endif
                            </td>
                            <td style="padding:8px">
                                <div>RAM {{ $r['memory_mb'] > 0 ? number_format($r['memory_mb']).' MiB' : 'unlimited' }}</div>
                                <div>Disk {{ $r['disk_mb'] > 0 ? number_format($r['disk_mb']).' MiB' : 'unlimited' }}</div>
                            </td>
                            <td style="padding:8px">
                                @if($r['panel_suspended'])
                                    <x-filament::badge size="sm" color="danger">Panel suspended</x-filament::badge>
                                @elseif(isset($this->states[$r['identifier']]))
                                    @php $st = $this->states[$r['identifier']]; @endphp
                                    <x-filament::badge size="sm" :color="$st === 'running' ? 'success' : ($st === 'offline' ? 'gray' : 'warning')">{{ ucfirst($st) }}</x-filament::badge>
                                @else
                                    <x-filament::button size="xs" color="gray" wire:click="checkState('{{ $r['identifier'] }}')">Check</x-filament::button>
                                @endif
                            </td>
                            <td style="padding:8px">
                                @if($r['paymenter_url'])<div><a href="{{ $r['paymenter_url'] }}" style="text-decoration:underline">Paymenter service</a></div>@endif
                                <div><a href="{{ $r['panel_url'] }}" target="_blank" rel="noopener" style="text-decoration:underline">Panel (admin)</a></div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:24px;text-align:center;opacity:.7">No servers found.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($d['more'] > 0)
                <div style="margin-top:10px;opacity:.7">{{ $d['more'] }} more not shown. Use search or a filter.</div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
