<x-filament-panels::page>
    @include('proxtree::admin.partials.styles')
    <div class="pt-wrap">
        @if (count($this->servers) > 1)
            <div class="max-w-xs">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="serverId">
                        @foreach ($this->servers as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        @endif

        @if ($this->insecureUrl)
            <div class="pt-alert">
                <p class="font-semibold">Control plane URL uses plain http://</p>
                <p class="text-sm">The admin API token is sent unencrypted to a public address. Use https:// (or a private network / VPN) for the control plane URL.</p>
            </div>
        @endif

        @if ($newNodeToken)
            <div class="pt-alert">
                <p class="font-semibold">Node token — shown once, copy now</p>
                @if ($newNodeTokenId)
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Token ID</p>
                    <code class="block font-mono text-sm break-all select-all mb-3">{{ $newNodeTokenId }}</code>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Token</p>
                @endif
                <code class="block font-mono text-sm break-all select-all">{{ $newNodeToken }}</code>
                <p class="mt-2 text-sm">{{ $newNodeHeartbeatHint }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="dismissNodeToken">Dismiss</x-filament::button>
                </div>
            </div>
        @endif

        @if ($loadError)
            <div class="pt-alert pt-alert--danger">
                <p class="font-semibold">Control plane unavailable</p>
                <p class="text-sm">{{ $loadError }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="loadNodes" wire:loading.attr="disabled">Retry</x-filament::button>
                </div>
            </div>
        @endif

        <x-filament::section heading="Add node" description="Register a proxy node. Its agent token is returned once." collapsible>
            <form wire:submit="createNode" class="pt-grid pt-grid-2 pt-grid-3">
                <div>
                    <label class="pt-label">Name</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="nodeName" placeholder="de-fra-1" required />
                    </x-filament::input.wrapper>
                    @error('nodeName') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="pt-label">Agent URL</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="nodeUrl" placeholder="http://10.0.0.5:9090" required />
                    </x-filament::input.wrapper>
                    @error('nodeUrl') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="pt-label">Location</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="nodeLocation" placeholder="de-fra" required />
                    </x-filament::input.wrapper>
                    @error('nodeLocation') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="pt-label">Port range start</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" wire:model="portStart" min="1" max="65535" />
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label class="pt-label">Port range end</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" wire:model="portEnd" min="1" max="65535" />
                    </x-filament::input.wrapper>
                </div>
                <div class="flex items-end">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="createNode">
                        Register node
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        @if (!$loadError && count($nodes) === 0)
            <x-filament::section>
                <x-filament::empty-state heading="No nodes registered" description="Register your first proxy node above." icon="ri-server-line" />
            </x-filament::section>
        @endif

        @foreach ($nodes as $node)
            @php
                $expanded = $expandedNodes[$node['id']] ?? null;
            @endphp
            <x-filament::section wire:key="proxtree-node-{{ $node['id'] }}">
                <div class="pt-node-head">
                    <div style="min-width:0;flex:1 1 16rem">
                        <div>
                            <div class="pt-node-name">
                                <span>{{ ($nodeAliases[$node['id']] ?? '') !== '' ? $nodeAliases[$node['id']] : $node['name'] }}</span>
                                <x-filament::badge :color="($node['status'] ?? 'offline') === 'online' ? 'success' : (($node['status'] ?? '') === 'degraded' ? 'warning' : 'danger')">
                                    {{ $node['status'] ?? 'offline' }}
                                </x-filament::badge>
                            </div>
                            @if (($nodeAliases[$node['id']] ?? '') !== '')
                                <p class="pt-meta" style="font-size:.75rem">Control plane name: {{ $node['name'] }}</p>
                            @endif
                            @if ($renameNodeId === $node['id'])
                                <form wire:submit="saveRename" class="flex flex-wrap items-center gap-2" style="margin:.5rem 0">
                                    <x-filament::input.wrapper style="min-width:14rem">
                                        <x-filament::input type="text" wire:model="renameValue" maxlength="120" placeholder="Display name" />
                                    </x-filament::input.wrapper>
                                    <x-filament::button type="submit" size="sm" wire:loading.attr="disabled" wire:target="saveRename">Save</x-filament::button>
                                    <x-filament::button type="button" color="gray" size="sm" wire:click="cancelRename">Cancel</x-filament::button>
                                </form>
                                @error('renameValue') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                                <p class="pt-meta" style="font-size:.75rem">Leave empty to use the control plane name. The name is kept in Paymenter (admin pages and checkout); the control plane and its alerts keep the original name.</p>
                            @endif
                            <p class="pt-meta">
                                {{ $node['location'] }} · {{ $node['url'] }} · ports {{ $node['port_range_start'] ?? '?' }}–{{ $node['port_range_end'] ?? '?' }}
                            </p>
                            <p class="pt-meta" style="font-size:.75rem">
                                Last heartbeat: {{ $node['last_heartbeat_at'] ?? 'never' }}
                            </p>
                        </div>
                    </div>
                    <div class="pt-actions">
                        @can('has-permission', 'admin.proxtree.manage')
                            <x-filament::button color="gray" size="sm" wire:click="startRename({{ \Illuminate\Support\Js::from($node['id']) }})" wire:loading.attr="disabled">
                                Rename
                            </x-filament::button>
                        @endcan
                        <x-filament::button color="gray" size="sm" wire:click="toggleNode({{ \Illuminate\Support\Js::from($node['id']) }})" wire:loading.attr="disabled">
                            {{ $expanded ? 'Hide IPs' : 'Manage IPs' }}
                        </x-filament::button>
                        <x-filament::button color="danger" size="sm" outlined wire:click="mountAction('deleteNode', { id: {{ \Illuminate\Support\Js::from($node['id']) }} })">
                            Delete
                        </x-filament::button>
                        <x-filament::button color="danger" size="sm" wire:click="mountAction('forceDeleteNode', { id: {{ \Illuminate\Support\Js::from($node['id']) }} })">
                            Force delete
                        </x-filament::button>
                    </div>
                </div>

                @if ($expanded)
                    <div class="pt-divider">
                        @php
                            $allIps = $expanded['ips'] ?? [];
                            $usageMap = $expanded['_usage'] ?? null;
                            $usage = $usageMap;
                            $normIp = fn ($a) => (string) (@inet_ntop(@inet_pton(trim((string) $a))) ?: trim((string) $a));
                            $tileActive = is_array($usageMap)
                                ? collect($allIps)->filter(fn ($i) => ($usageMap[$normIp($i['address'] ?? '')] ?? 0) > 0)->count()
                                : null;
                            $tileDedicated = collect($allIps)->filter(fn ($i) => ($i['mode'] ?? 'oversell') === 'dedicated')->count();
                            $tiles = [
                                ['Total IPs', count($allIps)],
                                ['Free (unsold)', $tileActive === null ? '—' : count($allIps) - $tileActive],
                                ['Active (sold)', $tileActive ?? '—'],
                                ['Live proxies', $expanded['active_instances'] ?? '—'],
                                ['Oversell / Dedicated', (count($allIps) - $tileDedicated) . ' / ' . $tileDedicated],
                                ['Free slots', $expanded['free_slots'] ?? 0],
                            ];
                            $needle = strtolower(trim($ipSearch));
                            $visibleIps = $needle === '' ? $allIps : array_values(array_filter($allIps, fn ($i) => str_contains(strtolower(($i['address'] ?? '') . ' ' . ($i['label'] ?? '') . ' ' . ($i['mode'] ?? '')), $needle)));
                            // All / Active (sold) / Free (unsold). Without usage data the filter cannot apply.
                            if ($ipFilter !== 'all' && is_array($usageMap)) {
                                $visibleIps = array_values(array_filter($visibleIps, function ($i) use ($usageMap, $normIp, $ipFilter) {
                                    $key = $normIp($i['address'] ?? '');
                                    $isActive = ($usageMap[$key] ?? 0) > 0;

                                    return $ipFilter === 'active' ? $isActive : !$isActive;
                                }));
                            }
                        @endphp
                        <div class="pt-tiles" style="margin-bottom:1rem">
                            @foreach ($tiles as [$tileLabel, $tileValue])
                                <div class="pt-tile">
                                    <p class="pt-tile-label">{{ $tileLabel }}</p>
                                    <p class="pt-tile-value">{{ $tileValue }}</p>
                                </div>
                            @endforeach
                        </div>
                        @if (($expanded['_usage_error'] ?? '') !== '')
                            <div class="pt-alert">
                                <p class="pt-alert-title">Live proxy list could not be loaded</p>
                                <p>{{ $expanded['_usage_error'] }} — Active / Free below is based on sold services only. Press Refresh to try again.</p>
                            </div>
                        @endif
                        @php
                            $reported = $expanded['active_instances'] ?? null;
                            $matched = is_array($usageMap) ? array_sum($usageMap) : null;
                            $diag = $expanded['_diag'] ?? [];
                        @endphp
                        @php
                            $unmatchedHere = (int) ($diag['unmatched_here'] ?? 0);
                            $unlocatable = (int) ($diag['unlocatable'] ?? 0);
                        @endphp
                        @if ($unmatchedHere > 0 || $unlocatable > 0)
                            <div class="pt-alert">
                                <p class="pt-alert-title">Some live proxies could not be matched to an IP</p>
                                <p>{{ $unmatchedHere }} live proxy(ies) listed on this node match none of the IPs below{{ $unlocatable > 0 ? ' and ' . $unlocatable . ' have no IP in the proxy list' : '' }}, so some IPs marked Free may already be sold. Details are under "Status details".</p>
                            </div>
                        @endif
                        <details class="pt-small pt-muted" style="margin-bottom:1rem">
                            <summary style="cursor:pointer">Status details</summary>
                            <div class="pt-stack" style="margin-top:.5rem">
                                <p>Status source: {{ $diag['source'] ?? '—' }} · sold proxies in Paymenter: {{ $diag['sold_total'] ?? '—' }} (on this node's IPs: {{ $diag['sold_here'] ?? '—' }})</p>
                                <p>Proxies returned by the control plane: {{ $diag['listed'] ?? '—' }} · live: {{ $diag['live'] ?? '—' }} · on this node: {{ $diag['on_node'] ?? '—' }}</p>
                                <p>Ignored as sold (stored in Paymenter but gone on the control plane): {{ empty($diag['stale']) ? 'none' : implode(' · ', $diag['stale']) }}</p>
                                <p>IPs where the control plane's IP counter and its live proxies disagree (live proxies are used): {{ empty($diag['mismatch']) ? 'none' : implode(' · ', $diag['mismatch']) }}</p>
                                <p>Node counter (may be stale, not used for the warning): {{ $reported ?? '—' }} · proxies matched to IPs: {{ $matched ?? '—' }} · unmatched on this node: {{ $diag['unmatched_here'] ?? '—' }} · without IP: {{ $diag['unlocatable'] ?? '—' }}</p>
                                <p>Control plane stock check, dedicated IPs in {{ $expanded['location'] ?? 'this location' }}: {{ empty($diag['avail_probe']) ? '—' : implode(' · ', $diag['avail_probe']) }}</p>
                                <p>IP record fields: {{ implode(', ', $diag['ip_keys'] ?? []) ?: '—' }}</p>
                                <p>Proxy record fields: {{ implode(', ', $diag['proxy_keys'] ?? []) ?: '—' }}</p>
                            </div>
                        </details>
                        @php
                            $nid = $node['id'];
                            $form = $ipForm[$nid] ?? [];
                            $tab = in_array($form['tab'] ?? 'single', ['single', 'range', 'cidr'], true) ? ($form['tab'] ?? 'single') : 'single';
                            $formMode = ($form['mode'] ?? 'oversell') === 'dedicated' ? 'dedicated' : 'oversell';
                            $rangePreview = null;
                            if ($tab === 'range' && trim((string) ($form['range_first'] ?? '')) !== '' && trim((string) ($form['range_last'] ?? '')) !== '') {
                                $rangePreview = \Paymenter\Extensions\Servers\ProxTree\Services\IpRange::expand(trim($form['range_first']) . '-' . trim($form['range_last']));
                            }
                        @endphp
                        <div class="pt-card" style="margin-bottom:1rem" x-data="{ open: false }" wire:key="proxtree-addips-{{ $nid }}">
                            <div class="pt-addhead">
                                <div style="min-width:0">
                                    <p class="font-semibold">Add IPs</p>
                                    <p class="pt-meta">Choose how you want to add addresses to this node.</p>
                                </div>
                                <button type="button" class="pt-ip-arrow" :class="{ 'is-open': open }" :aria-expanded="open ? 'true' : 'false'" aria-label="Show Add IPs form" @click="open = !open">
                                    <svg viewBox="0 0 20 20" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z"/></svg>
                                </button>
                            </div>

                            <div x-show="open" x-cloak style="margin-top:.75rem">
                            <x-filament::tabs>
                                <x-filament::tabs.item :active="$tab === 'single'" wire:click="setIpTab({{ \Illuminate\Support\Js::from($nid) }}, 'single')">Single IPs</x-filament::tabs.item>
                                <x-filament::tabs.item :active="$tab === 'range'" wire:click="setIpTab({{ \Illuminate\Support\Js::from($nid) }}, 'range')">Range</x-filament::tabs.item>
                                <x-filament::tabs.item :active="$tab === 'cidr'" wire:click="setIpTab({{ \Illuminate\Support\Js::from($nid) }}, 'cidr')">CIDR block</x-filament::tabs.item>
                            </x-filament::tabs>

                            <div style="margin-top:1rem">
                                @if ($tab === 'single')
                                    <label class="pt-label">IP addresses</label>
                                    <textarea wire:model="ipForm.{{ $nid }}.singles" rows="4" class="pt-textarea" style="font-family:ui-monospace,monospace" placeholder="203.0.113.10&#10;203.0.113.15&#10;203.0.113.22"></textarea>
                                    <p class="pt-hint">One IP per line (commas also work), up to {{ \Paymenter\Extensions\Servers\ProxTree\Admin\Pages\ProxTreeNodes::SINGLE_MAX }} at once. For a continuous series use the Range tab.</p>
                                @elseif ($tab === 'range')
                                    <div class="pt-grid pt-grid-2">
                                        <div>
                                            <label class="pt-label">First IP</label>
                                            <x-filament::input.wrapper>
                                                <x-filament::input type="text" wire:model.live.debounce.400ms="ipForm.{{ $nid }}.range_first" placeholder="203.0.113.10" />
                                            </x-filament::input.wrapper>
                                        </div>
                                        <div>
                                            <label class="pt-label">Last IP</label>
                                            <x-filament::input.wrapper>
                                                <x-filament::input type="text" wire:model.live.debounce.400ms="ipForm.{{ $nid }}.range_last" placeholder="203.0.113.50 (or just 50)" />
                                            </x-filament::input.wrapper>
                                        </div>
                                    </div>
                                    @if ($rangePreview && $rangePreview['ok'])
                                        <div class="pt-alert pt-alert--info" style="margin-top:.75rem">
                                            <strong>{{ count($rangePreview['addresses']) }}</strong> IP(s) will be added:
                                            <span class="font-mono">{{ $rangePreview['addresses'][0] }}</span> →
                                            <span class="font-mono">{{ end($rangePreview['addresses']) }}</span>
                                        </div>
                                    @elseif ($rangePreview)
                                        <div class="pt-alert pt-alert--danger">
                                            {{ $rangePreview['error'] }}
                                        </div>
                                    @endif
                                    <p class="pt-hint">Only the first and last IP are needed; every address in between is added. IPv4 only, max {{ \Paymenter\Extensions\Servers\ProxTree\Services\IpRange::MAX_ADDRESSES }} per range.</p>
                                @else
                                    <label class="pt-label">CIDR block</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="ipForm.{{ $nid }}.cidr" placeholder="203.0.113.0/29" />
                                    </x-filament::input.wrapper>
                                    <p class="pt-hint">The control plane expands the block itself (one request).</p>
                                @endif
                            </div>

                            <div class="pt-grid pt-grid-3" style="margin-top:1rem;align-items:end">
                                <div>
                                    <label class="pt-label">Label</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="ipForm.{{ $nid }}.label" placeholder="optional" />
                                    </x-filament::input.wrapper>
                                </div>
                                <div>
                                    <label class="pt-label">Mode</label>
                                    <div class="pt-actions">
                                        <x-filament::button size="sm" :color="$formMode === 'oversell' ? 'primary' : 'gray'" :outlined="$formMode !== 'oversell'" wire:click="setIpMode({{ \Illuminate\Support\Js::from($nid) }}, 'oversell')">Oversell</x-filament::button>
                                        <x-filament::button size="sm" :color="$formMode === 'dedicated' ? 'primary' : 'gray'" :outlined="$formMode !== 'dedicated'" wire:click="setIpMode({{ \Illuminate\Support\Js::from($nid) }}, 'dedicated')">Dedicated</x-filament::button>
                                    </div>
                                </div>
                                <div>
                                    @if ($formMode === 'oversell')
                                        <label class="pt-label">Max instances</label>
                                        <x-filament::input.wrapper>
                                            <x-filament::input type="number" min="1" wire:model="ipForm.{{ $nid }}.max_instances" placeholder="unlimited" />
                                        </x-filament::input.wrapper>
                                    @endif
                                </div>
                            </div>

                            <div class="pt-actions" style="margin-top:1rem">
                                @if ($tab === 'range' && $rangePreview && $rangePreview['ok'])
                                    <x-filament::button wire:click="addIps({{ \Illuminate\Support\Js::from($nid) }})" wire:loading.attr="disabled" wire:target="addIps"
                                        wire:confirm="Add {{ count($rangePreview['addresses']) }} IPs to this node?">
                                        Add {{ count($rangePreview['addresses']) }} IPs
                                    </x-filament::button>
                                @else
                                    <x-filament::button wire:click="addIps({{ \Illuminate\Support\Js::from($nid) }})" wire:loading.attr="disabled" wire:target="addIps">
                                        {{ $tab === 'cidr' ? 'Add block' : 'Add IP(s)' }}
                                    </x-filament::button>
                                @endif
                                <span wire:loading wire:target="addIps" class="pt-meta">Adding… large ranges can take a while.</span>
                            </div>
                            </div>
                        </div>
                        <div class="pt-toolbar" style="justify-content:space-between">
                            <div class="pt-search">
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model.live.debounce.300ms="ipSearch" placeholder="Search IP, label or mode…" />
                                </x-filament::input.wrapper>
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
                                @foreach (['all' => 'All', 'active' => 'Active', 'free' => 'Free'] as $filterKey => $filterLabel)
                                    <x-filament::button :color="$ipFilter === $filterKey ? 'primary' : 'gray'" size="xs" wire:click="setIpFilter('{{ $filterKey }}')">
                                        {{ $filterLabel }}
                                    </x-filament::button>
                                @endforeach
                                <x-filament::button color="gray" size="xs" wire:click="refreshNode({{ \Illuminate\Support\Js::from($node['id']) }})" wire:loading.attr="disabled">
                                    Refresh
                                </x-filament::button>
                            </div>
                        </div>

                        @php
                            $shownIds = array_map(fn ($i) => (string) $i['id'], $visibleIps);
                            $selHere = array_values(array_intersect(array_map('strval', $selectedIps), array_map(fn ($i) => (string) $i['id'], $allIps)));
                            $nodeJs = \Illuminate\Support\Js::from($node['id']);
                        @endphp
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-top:.5rem">
                            <x-filament::button color="gray" size="xs" wire:click="selectIps({{ \Illuminate\Support\Js::from($shownIds) }})">
                                Select all shown ({{ count($shownIds) }})
                            </x-filament::button>
                            @if (count($selHere) > 0)
                                <x-filament::button color="gray" size="xs" wire:click="clearIps">Clear</x-filament::button>
                            @endif
                        </div>
                        @if (count($selHere) > 0)
                            <div class="pt-alert" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
                                <span class="font-semibold">{{ count($selHere) }} selected</span>
                                <x-filament::button color="gray" size="xs" wire:click="bulkIps({{ $nodeJs }}, 'dedicated')" wire:confirm="Make the selected IPs dedicated?" wire:loading.attr="disabled">Make dedicated</x-filament::button>
                                <x-filament::button color="gray" size="xs" wire:click="bulkIps({{ $nodeJs }}, 'oversell')" wire:confirm="Make the selected IPs oversell?" wire:loading.attr="disabled">Make oversell</x-filament::button>
                                <x-filament::button color="danger" size="xs" wire:click="bulkIps({{ $nodeJs }}, 'delete')" wire:confirm="Delete {{ count($selHere) }} selected IP(s)? IPs with sold proxies are refused." wire:loading.attr="disabled">Delete</x-filament::button>
                                <span wire:loading wire:target="bulkIps" class="pt-meta">Working… this can take a while.</span>
                            </div>
                        @endif

                        @php $unreported = $expanded['ip_drift'] ?? []; @endphp
                        @php $unreachable = $expanded['unreachable_ips'] ?? []; @endphp
                        @if (!empty($unreachable))
                            <div class="pt-alert pt-alert--danger">
                                <p class="font-semibold">{{ count($unreachable) }} IP(s) exist on the server but cannot reach the network</p>
                                <p class="mt-1">
                                    They are bound on an interface, so they look present, but the network does not route them —
                                    any proxy sold on them would accept connections and pass no traffic. They are excluded from
                                    stock: <span class="font-mono">{{ implode(', ', $unreachable) }}</span>
                                </p>
                                <p class="mt-1">Ask your hosting provider to route these addresses, or remove them here.</p>
                            </div>
                        @endif
                        @if (!empty($unreported))
                            <div class="pt-alert">
                                <p class="font-semibold">{{ count($unreported) }} registered IP(s) are not present on this server</p>
                                <p class="mt-1">
                                    They are excluded from stock and can never be sold until the address exists on one of the
                                    server's network interfaces (then the agent reports it on its next heartbeat):
                                    <span class="font-mono">{{ implode(', ', $unreported) }}</span>
                                </p>
                                <p class="mt-1">Either configure them on the host, or remove them here.</p>
                            </div>
                        @endif

                        @php $poolGroups = \Paymenter\Extensions\Servers\ProxTree\Services\IpPools::group($visibleIps, $this->poolPrefixes[0], $this->poolPrefixes[1]); @endphp
                        @php $usage = $expanded['_usage'] ?? null; @endphp
                        <div class="pt-iplist">
                            @forelse ($poolGroups as $group)
                                <div class="pt-ipgroup" wire:key="proxtree-pool-{{ $node['id'] }}-{{ $group['pool'] }}">
                                    <span class="font-mono">{{ $group['pool'] }}</span>
                                    <span class="pt-ipgroup-meta">
                                        {{ $group['total'] }} IP{{ $group['total'] === 1 ? '' : 's' }}
                                        · {{ $group['oversell'] }} oversell · {{ $group['dedicated'] }} dedicated
                                        @if (is_array($usage))
                                            @php $groupActive = collect($group['ips'])->filter(fn ($i) => ($usage[(string) (@inet_ntop(@inet_pton(trim((string) $i['address']))) ?: trim((string) $i['address']))] ?? 0) > 0)->count(); @endphp
                                            · {{ $groupActive }} active · {{ $group['total'] - $groupActive }} free
                                        @endif
                                    </span>
                                </div>
                                @foreach ($group['ips'] as $ip)
                                    <div class="pt-ip" x-data="{ open: false }" wire:key="proxtree-ip-{{ $ip['id'] }}">
                                        <div class="pt-ip-head">
                                            <input type="checkbox" value="{{ $ip['id'] }}" wire:model.live="selectedIps" aria-label="Select {{ $ip['address'] }}" style="width:1.1rem;height:1.1rem;flex:0 0 auto">
                                            <span class="pt-ip-addr">
                                                {{ $ip['address'] }}
                                                @if (in_array($ip['address'], $unreachable, true))
                                                    <span class="pt-chip pt-chip--danger">unreachable</span>
                                                @elseif (in_array($ip['address'], $unreported, true))
                                                    <span class="pt-chip">not on server</span>
                                                @endif
                                            </span>
                                            <span class="pt-ip-status">
                                                @php $ipKey = (string) (@inet_ntop(@inet_pton(trim((string) $ip['address']))) ?: trim((string) $ip['address'])); @endphp
                                                @if (is_array($usage))
                                                    @php $ipUsed = (int) ($usage[$ipKey] ?? 0); @endphp
                                                    @if ($ipUsed > 0)
                                                        <span class="pt-pill pt-pill--active">Active{{ ($ip['mode'] ?? 'oversell') === 'oversell' ? ' · ' . $ipUsed . (($ip['max_instances'] ?? null) ? '/' . $ip['max_instances'] : '') : '' }}</span>
                                                    @else
                                                        <span class="pt-pill pt-pill--free">Free</span>
                                                    @endif
                                                @else
                                                    <span class="pt-pill pt-pill--off">Unknown</span>
                                                @endif
                                            </span>
                                            <button type="button" class="pt-ip-arrow" :class="{ 'is-open': open }" :aria-expanded="open ? 'true' : 'false'" aria-label="Show actions" @click="open = !open">
                                                <svg viewBox="0 0 20 20" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z"/></svg>
                                            </button>
                                        </div>
                                        <div class="pt-ip-body" x-show="open" x-cloak>
                                            <div class="pt-ip-grid">
                                                <div>
                                                    <span class="pt-ip-label">Mode</span>
                                                    <x-filament::badge :color="($ip['mode'] ?? '') === 'dedicated' ? 'info' : 'gray'">
                                                        {{ $ip['mode'] ?? 'oversell' }}
                                                    </x-filament::badge>
                                                </div>
                                                <div>
                                                    <span class="pt-ip-label">Max instances</span>
                                                    <span>{{ $ip['max_instances'] ?? '—' }}</span>
                                                </div>
                                                <div>
                                                    <span class="pt-ip-label">Label</span>
                                                    <span>{{ ($ip['label'] ?? '') !== '' ? $ip['label'] : '—' }}</span>
                                                </div>
                                            </div>
                                            <div class="pt-ip-actions">
                                                @if (($ip['mode'] ?? 'oversell') === 'oversell')
                                                    <x-filament::button color="gray" size="sm"
                                                        wire:click="updateIp({{ \Illuminate\Support\Js::from($ip['id']) }}, {{ \Illuminate\Support\Js::from($node['id']) }}, 'dedicated', null)"
                                                        wire:loading.attr="disabled">
                                                        Make dedicated
                                                    </x-filament::button>
                                                @else
                                                    <x-filament::button color="gray" size="sm"
                                                        wire:click="updateIp({{ \Illuminate\Support\Js::from($ip['id']) }}, {{ \Illuminate\Support\Js::from($node['id']) }}, 'oversell', {{ (int) ($ipForm[$node['id']]['max_instances'] ?? 10) }})"
                                                        wire:loading.attr="disabled">
                                                        Make oversell
                                                    </x-filament::button>
                                                @endif
                                                <x-filament::button color="danger" size="sm" outlined
                                                    wire:click="mountAction('deleteIp', { id: {{ \Illuminate\Support\Js::from($ip['id']) }}, nodeId: {{ \Illuminate\Support\Js::from($node['id']) }} })">
                                                    Delete
                                                </x-filament::button>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            @empty
                                <p class="pt-meta" style="text-align:center;padding:1rem 0">{{ ($needle !== '' || $ipFilter !== 'all') ? 'No IPs match your search / filter.' : 'No IPs registered on this node yet.' }}</p>
                            @endforelse
                        </div>

                    </div>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
