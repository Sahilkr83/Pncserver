<x-filament-panels::page>
    @include('proxtree::admin.partials.styles')
    @php $d = $this->data; @endphp
    <div class="pt-wrap">
        @if (count($this->servers) > 1)
            <div class="max-w-xs"><x-filament::input.wrapper><x-filament::input.select wire:model.live="serverId">
                @foreach ($this->servers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </x-filament::input.select></x-filament::input.wrapper></div>
        @endif
        @if ($d['error'])
            <div class="pt-alert pt-alert--danger">{{ $d['error'] }}</div>
        @endif

        <div class="pt-tiles">
            @foreach ([
                'Proxies' => $d['proxies']['total'],
                'Running' => $d['proxies']['total'] === null ? null : $d['proxies']['running'],
                'Stopped' => $d['proxies']['total'] === null ? null : $d['proxies']['stopped'],
                'Nodes' => count($d['nodes']),
                'Registered IPs' => $d['ips'],
                'Free IPs' => $d['free'],
            ] as $label => $value)
                <div class="pt-tile">
                    <div class="pt-tile-label">{{ $label }}</div>
                    <div class="pt-tile-value">{{ $value ?? 'Not Available' }}</div>
                </div>
            @endforeach
        </div>
        <p class="pt-hint">Free = registered IP with no live proxy bound. Reserved / unhealthy counts, CPU, RAM, disk and bandwidth are not exposed by the control-plane API this addon uses, so they are not shown.</p>

        <x-filament::section heading="Nodes">
            <x-filament::input.wrapper class="pt-search" style="margin-bottom:.75rem"><x-filament::input type="text" wire:model.live.debounce.300ms="search" placeholder="Search node / location…" /></x-filament::input.wrapper>
            @if ($this->canManage())<p class="pt-hint" style="margin-bottom:.75rem">Restart proxies = stop and start every running proxy on that node. The node server itself is not rebooted (the control-plane API has no such call).</p>@endif
            <div class="overflow-x-auto"><table class="pt-table w-full text-sm">
                <thead><tr class="text-left text-gray-500 border-b border-gray-200 dark:border-white/10"><th class="py-2 pr-3">Node</th><th class="pr-3">Location</th><th class="pr-3">Reported</th><th class="pr-3">Health</th><th class="pr-3">Last heartbeat</th><th class="pr-3">API response</th><th class="pr-3">IPs</th>@if ($this->canManage())<th class="pt-actions-cell">Actions</th>@endif</tr></thead>
                <tbody>
                @foreach ($d['nodes'] as $n)
                    @continue ($search !== '' && !str_contains(strtolower($n['name'] . ' ' . $n['location']), strtolower($search)))
                    <tr class="border-b border-gray-100 dark:border-white/5">
                        <td class="pt-primary py-1 pr-3" data-label="Node">{{ $n['name'] }}</td><td class="pr-3" data-label="Location">{{ $n['location'] }}</td>
                        <td class="pr-3" data-label="Reported">{{ $n['status'] }}</td><td class="pr-3" data-label="Health">{{ $n['state'] ?? 'unknown' }}</td>
                        <td class="pr-3" data-label="Last heartbeat">{{ $n['last_heartbeat'] ?? 'never' }}</td>
                        <td class="pr-3" data-label="API response">{{ $n['response_ms'] !== null ? $n['response_ms'] . ' ms' : 'Not Available' }}</td>
                        <td data-label="IPs">{{ $n['ip_count'] ?? 'Not Available' }}</td>
                        @if ($this->canManage())
                            <td class="pt-actions-cell" data-label="Actions">
                                <x-filament::button color="warning" size="xs"
                                    wire:click="mountAction('restartNode', { id: {{ \Illuminate\Support\Js::from($n['id']) }}, name: {{ \Illuminate\Support\Js::from($n['name']) }} })">
                                    Restart proxies
                                </x-filament::button>
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </x-filament::section>

        <x-filament::section heading="Free IPs" description="Registered IPs with no live proxy bound to them, shown separately from the sold ones.">
            <div class="pt-toolbar" style="justify-content:space-between">
                <span class="pt-meta">{{ $d['free'] === null ? 'Not Available' : $d['free'] . ' free IP' . ($d['free'] === 1 ? '' : 's') }}</span>
                @if ($d['free'] !== null && $d['free'] > 0)
                    <x-filament::button color="gray" size="sm" wire:click="toggleFreeIps">{{ $showFreeIps ? 'Hide IPs' : 'Show IPs' }}</x-filament::button>
                @endif
            </div>
            @if ($showFreeIps)
            <x-filament::input.wrapper class="pt-search" style="margin-bottom:.75rem"><x-filament::input type="text" wire:model.live.debounce.300ms="ipSearch" placeholder="Search IP / node / pool…" /></x-filament::input.wrapper>
            @php $freeShown = array_values(array_filter($d['free_ips'], fn ($f) => $ipSearch === '' || str_contains(strtolower($f['address'] . ' ' . $f['node'] . ' ' . $f['location'] . ' ' . $f['pool']), strtolower($ipSearch)))); @endphp
            <p class="mb-2 text-xs text-gray-500">{{ $d['free'] === null ? 'Not Available' : count($freeShown) . ' free' . (count($freeShown) > 300 ? ' (showing first 300 — narrow the search)' : '') }}</p>
            <div class="overflow-x-auto"><table class="pt-table w-full text-sm">
                <thead><tr class="text-left text-gray-500 border-b border-gray-200 dark:border-white/10"><th class="py-2 pr-3">IP</th><th class="pr-3">Pool</th><th class="pr-3">Node</th><th class="pr-3">Location</th><th>Mode</th></tr></thead>
                <tbody>
                @forelse (array_slice($freeShown, 0, 300) as $f)
                    <tr class="border-b border-gray-100 dark:border-white/5">
                        <td class="pt-primary py-1 pr-3 font-mono" data-label="IP">{{ $f['address'] }}</td><td class="pr-3 font-mono" data-label="Pool">{{ $f['pool'] }}</td>
                        <td class="pr-3" data-label="Node">{{ $f['node'] }}</td><td class="pr-3" data-label="Location">{{ $f['location'] ?: '—' }}</td>
                        <td data-label="Mode">{{ $f['mode'] !== '' ? $f['mode'] . ($f['mode'] === 'oversell' && $f['max'] ? ' (max ' . $f['max'] . ')' : '') : '—' }}</td>
                    </tr>
                @empty
                    <tr class="pt-row-span"><td colspan="5" class="pt-span py-3 text-gray-500">{{ $d['free'] === null ? 'Not Available' : 'No free IPs.' }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @endif
        </x-filament::section>

        @php
            $custNeedle = strtolower(trim($customerSearch));
            $custHay = function (array $c): string {
                $parts = [$c['email'], $c['name']];
                foreach ($c['services'] as $sv) {
                    $parts[] = $sv['plan'] . ' #' . $sv['id'] . ' ' . $sv['status'];
                    $parts[] = implode(' ', array_column($sv['proxies'], 'address'));
                }
                $parts[] = implode(' ', array_column($c['unlinked'], 'address'));

                return strtolower(implode(' ', $parts));
            };
            $custAll = array_values(array_filter($d['customers'], fn ($c) => $custNeedle === '' || str_contains($custHay($c), $custNeedle)));
            $custShown = $custNeedle === '' ? array_slice($custAll, 0, $customerLimit) : $custAll;
            $custProxies = array_sum(array_column($custAll, 'total'));
        @endphp
        <x-filament::section heading="Customers" description="Tap a customer to see their plans, then change a plan's expiry date and renewal price.">
            <div class="pt-toolbar">
                <x-filament::input.wrapper class="pt-search">
                    <x-filament::input type="text" wire:model.live.debounce.300ms="customerSearch" placeholder="Search e-mail / name / plan / IP / service #…" />
                </x-filament::input.wrapper>
                <span class="pt-meta">{{ count($custAll) }} customer{{ count($custAll) === 1 ? '' : 's' }} · {{ $custProxies }} prox{{ $custProxies === 1 ? 'y' : 'ies' }}</span>
            </div>
            <div class="pt-stack">
                @forelse ($custShown as $c)
                    @php
                        $unlinked = str_starts_with($c['email'], '(');
                        $planCount = count($c['services']);
                    @endphp
                    <details class="pt-cust" wire:ignore.self @if ($custNeedle !== '') open @endif wire:key="pt-cust-{{ md5($c['email']) }}">
                        <summary class="pt-cust-head">
                            <span class="pt-avatar">{{ $unlinked ? '?' : strtoupper(mb_substr($c['email'], 0, 1)) }}</span>
                            <span class="pt-cust-id">
                                <span class="pt-cust-email">{{ $c['email'] }}</span>
                                @if ($c['name'] !== '')<span class="pt-meta">{{ $c['name'] }}</span>@endif
                            </span>
                            <span class="pt-cust-stats">
                                @if (!$unlinked)<span class="pt-stat"><b>{{ $planCount }}</b> plan{{ $planCount === 1 ? '' : 's' }}</span>@endif
                                <span class="pt-stat"><b>{{ $c['total'] }}</b> prox{{ $c['total'] === 1 ? 'y' : 'ies' }}</span>
                                <span class="pt-pill pt-pill--free">{{ $c['running'] }} running</span>
                                @if ($c['stopped'] > 0)<span class="pt-pill pt-pill--off">{{ $c['stopped'] }} stopped</span>@endif
                                @if ($c['soonest'] !== null && $c['soonest'] <= $this->expiringSoonDays())
                                    <span class="pt-pill pt-pill--warn">{{ $c['soonest'] < 0 ? 'expired' : 'expires in ' . $c['soonest'] . ' d' }}</span>
                                @endif
                            </span>
                        </summary>

                        @foreach ($c['services'] as $sv)
                            <div class="pt-svc" wire:key="pt-svc-{{ $sv['id'] }}">
                                <div class="pt-svc-head">
                                    <span class="pt-svc-title">{{ $sv['plan'] }}</span>
                                    <span class="pt-meta">Service #{{ $sv['id'] }}</span>
                                    <span class="pt-pill {{ $sv['status'] === 'active' ? 'pt-pill--free' : ($sv['status'] === 'suspended' ? 'pt-pill--warn' : 'pt-pill--off') }}">{{ $sv['status'] }}</span>
                                </div>
                                <div class="pt-svc-grid">
                                    <div><span class="pt-meta">Renewal price</span><b>{{ $sv['price'] !== '' ? $sv['price'] : '—' }}</b></div>
                                    <div>
                                        <span class="pt-meta">Expires</span>
                                        <b>{{ $sv['expires'] ?? '—' }}</b>
                                        @if ($sv['days'] !== null)
                                            <span class="pt-meta">{{ $sv['days'] < 0 ? 'expired ' . abs($sv['days']) . ' d ago' : ($sv['days'] === 0 ? 'today' : 'in ' . $sv['days'] . ' d') }}</span>
                                        @endif
                                    </div>
                                    <div><span class="pt-meta">Proxies</span><b>{{ count($sv['proxies']) }}</b></div>
                                </div>
                                @if (count($sv['proxies']) > 0)
                                    <div class="pt-prows" style="border-top:0;padding:0">
                                        @foreach ($sv['proxies'] as $p)
                                            <div class="pt-prow">
                                                <span class="pt-mono">{{ $p['address'] }}</span>
                                                <span class="pt-pill {{ $p['state'] === 'running' ? 'pt-pill--free' : 'pt-pill--off' }}">{{ $p['state'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="pt-actions" style="margin-top:.5rem">
                                    @if ($this->canManage())
                                        <x-filament::button color="primary" size="xs" wire:click="mountAction('editService', { id: {{ (int) $sv['id'] }} })">Edit expiry &amp; price</x-filament::button>
                                    @endif
                                    @if ($sv['url'])
                                        <x-filament::button color="gray" size="xs" tag="a" :href="$sv['url']" target="_blank">Open service</x-filament::button>
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        @if (count($c['unlinked']) > 0)
                            <div class="pt-prows">
                                @foreach ($c['unlinked'] as $p)
                                    <div class="pt-prow">
                                        <span class="pt-mono">{{ $p['address'] }}</span>
                                        <span class="pt-meta">Service {{ $p['service'] }}</span>
                                        <span class="pt-pill {{ $p['state'] === 'running' ? 'pt-pill--free' : 'pt-pill--off' }}">{{ $p['state'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </details>
                @empty
                    <p class="pt-meta">{{ $d['proxies']['total'] === null ? 'Not Available' : 'No customers.' }}</p>
                @endforelse
            </div>
            @if (count($custAll) > count($custShown))
                <div class="pt-actions" style="margin-top:.75rem">
                    <x-filament::button color="gray" size="sm" wire:click="showMoreCustomers">Show more ({{ count($custAll) - count($custShown) }} left)</x-filament::button>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="IP series (pools)" description="Registered IPs per pool. Active = a live proxy is bound to the IP; free = registered with no live proxy. IPs the node does not actually own are not detected here.">
            <div class="overflow-x-auto"><table class="pt-table w-full text-sm">
                <thead><tr class="text-left text-gray-500 border-b border-gray-200 dark:border-white/10"><th class="py-2 pr-3">Pool</th><th class="pr-3">Locations</th><th class="pr-3">IPs</th><th class="pr-3">Active</th><th>Free</th></tr></thead>
                <tbody>
                @forelse ($d['pools'] as $pool)
                    <tr class="border-b border-gray-100 dark:border-white/5">
                        <td class="pt-primary py-1 pr-3 font-mono" data-label="Pool">{{ $pool['pool'] }}</td>
                        <td class="pr-3" data-label="Locations">{{ implode(', ', array_keys($pool['locations'])) ?: '—' }}</td>
                        <td class="pr-3" data-label="IPs">{{ $pool['ips'] }}</td>
                        <td class="pr-3" data-label="Active">{{ $pool['active'] ?? 'Not Available' }}</td>
                        <td data-label="Free">{{ $pool['active'] === null ? 'Not Available' : $pool['ips'] - $pool['active'] }}</td>
                    </tr>
                @empty
                    <tr class="pt-row-span"><td colspan="5" class="pt-span py-3 text-gray-500">No IPs registered.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
