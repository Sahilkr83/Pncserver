<x-filament-panels::page>
    <div class="flex flex-col gap-6">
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

        @if ($newNodeToken)
            <x-filament::callout color="warning" heading="Node token — shown once, copy now" icon="ri-key-2-line">
                <code class="block font-mono text-sm break-all select-all">{{ $newNodeToken }}</code>
                <p class="mt-2 text-sm">{{ $newNodeHeartbeatHint }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="$set('newNodeToken', null)">Dismiss</x-filament::button>
                </div>
            </x-filament::callout>
        @endif

        @if ($loadError)
            <x-filament::callout color="danger" heading="Control plane unavailable" icon="ri-error-warning-line">
                <p class="text-sm">{{ $loadError }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="loadNodes" wire:loading.attr="disabled">Retry</x-filament::button>
                </div>
            </x-filament::callout>
        @endif

        <x-filament::section heading="Add node" description="Register a proxy node. Its agent token is returned once." collapsible>
            <form wire:submit="createNode" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="fi-input-label text-sm font-medium mb-1 block">Name</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="nodeName" placeholder="de-fra-1" required />
                    </x-filament::input.wrapper>
                    @error('nodeName') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="fi-input-label text-sm font-medium mb-1 block">Agent URL</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="nodeUrl" placeholder="http://10.0.0.5:9090" required />
                    </x-filament::input.wrapper>
                    @error('nodeUrl') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="fi-input-label text-sm font-medium mb-1 block">Location</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="nodeLocation" placeholder="de-fra" required />
                    </x-filament::input.wrapper>
                    @error('nodeLocation') <p class="fi-fo-field-wrp-error-message text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="fi-input-label text-sm font-medium mb-1 block">Port range start</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" wire:model="portStart" min="1" max="65535" />
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label class="fi-input-label text-sm font-medium mb-1 block">Port range end</label>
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
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-base">{{ $node['name'] }}</span>
                                <x-filament::badge :color="($node['status'] ?? 'offline') === 'online' ? 'success' : (($node['status'] ?? '') === 'degraded' ? 'warning' : 'danger')">
                                    {{ $node['status'] ?? 'offline' }}
                                </x-filament::badge>
                            </div>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                                {{ $node['location'] }} · {{ $node['url'] }} · ports {{ $node['port_range_start'] ?? '?' }}–{{ $node['port_range_end'] ?? '?' }}
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Last heartbeat: {{ $node['last_heartbeat_at'] ?? 'never' }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-filament::button color="gray" size="sm" wire:click="toggleNode('{{ $node['id'] }}')" wire:loading.attr="disabled">
                            {{ $expanded ? 'Hide IPs' : 'Manage IPs' }}
                        </x-filament::button>
                        <x-filament::button color="danger" size="sm" outlined wire:click="mountAction('deleteNode', { id: '{{ $node['id'] }}' })">
                            Delete
                        </x-filament::button>
                    </div>
                </div>

                @if ($expanded)
                    <div class="mt-6 border-t border-gray-200 dark:border-white/10 pt-4">
                        <div class="flex items-center justify-between mb-3">
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ $expanded['active_instances'] ?? 0 }} instances · {{ $expanded['free_slots'] ?? 0 }} free slots · {{ count($expanded['ips'] ?? []) }} IPs
                            </p>
                            <x-filament::button color="gray" size="xs" wire:click="refreshNode('{{ $node['id'] }}')" wire:loading.attr="disabled">
                                Refresh
                            </x-filament::button>
                        </div>

                        @php($unreported = $expanded['ip_drift'] ?? [])
                        @php($unreachable = $expanded['unreachable_ips'] ?? [])
                        @if (!empty($unreachable))
                            <div class="mb-4 rounded-lg border border-danger-300 bg-danger-50 px-4 py-3 text-sm text-danger-800 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-danger-300">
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
                            <div class="mb-4 rounded-lg border border-warning-300 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-500/40 dark:bg-warning-500/10 dark:text-warning-300">
                                <p class="font-semibold">{{ count($unreported) }} registered IP(s) are not present on this server</p>
                                <p class="mt-1">
                                    They are excluded from stock and can never be sold until the address exists on one of the
                                    server's network interfaces (then the agent reports it on its next heartbeat):
                                    <span class="font-mono">{{ implode(', ', $unreported) }}</span>
                                </p>
                                <p class="mt-1">Either configure them on the host, or remove them here.</p>
                            </div>
                        @endif

                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                                        <th class="py-2 pr-4 font-medium">Address</th>
                                        <th class="py-2 pr-4 font-medium">Mode</th>
                                        <th class="py-2 pr-4 font-medium">Max instances</th>
                                        <th class="py-2 pr-4 font-medium">Label</th>
                                        <th class="py-2 font-medium text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($expanded['ips'] ?? [] as $ip)
                                        <tr class="border-b border-gray-100 dark:border-white/5" wire:key="proxtree-ip-{{ $ip['id'] }}">
                                            <td class="py-2 pr-4 font-mono">
                                                {{ $ip['address'] }}
                                                @if (in_array($ip['address'], $unreachable, true))
                                                    <span class="ml-2 rounded bg-danger-100 px-1.5 py-0.5 text-xs text-danger-800 dark:bg-danger-500/20 dark:text-danger-300">unreachable</span>
                                                @elseif (in_array($ip['address'], $unreported, true))
                                                    <span class="ml-2 rounded bg-warning-100 px-1.5 py-0.5 text-xs text-warning-800 dark:bg-warning-500/20 dark:text-warning-300">not on server</span>
                                                @endif
                                            </td>
                                            <td class="py-2 pr-4">
                                                <x-filament::badge :color="($ip['mode'] ?? '') === 'dedicated' ? 'info' : 'gray'">
                                                    {{ $ip['mode'] ?? 'oversell' }}
                                                </x-filament::badge>
                                            </td>
                                            <td class="py-2 pr-4">{{ $ip['max_instances'] ?? '—' }}</td>
                                            <td class="py-2 pr-4">{{ ($ip['label'] ?? '') !== '' ? $ip['label'] : '—' }}</td>
                                            <td class="py-2 text-right whitespace-nowrap">
                                                @if (($ip['mode'] ?? 'oversell') === 'oversell')
                                                    <x-filament::button color="gray" size="xs"
                                                        wire:click="updateIp('{{ $ip['id'] }}', '{{ $node['id'] }}', 'dedicated', null)"
                                                        wire:loading.attr="disabled">
                                                        Make dedicated
                                                    </x-filament::button>
                                                @else
                                                    <x-filament::button color="gray" size="xs"
                                                        wire:click="updateIp('{{ $ip['id'] }}', '{{ $node['id'] }}', 'oversell', {{ (int) ($ipForm[$node['id']]['max_instances'] ?? 10) }})"
                                                        wire:loading.attr="disabled">
                                                        Make oversell
                                                    </x-filament::button>
                                                @endif
                                                <x-filament::button color="danger" size="xs" outlined
                                                    wire:click="mountAction('deleteIp', { id: '{{ $ip['id'] }}', nodeId: '{{ $node['id'] }}' })">
                                                    Delete
                                                </x-filament::button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="py-4 text-center text-gray-500 dark:text-gray-400">No IPs registered on this node yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                            <div class="lg:col-span-2">
                                <label class="fi-input-label text-sm font-medium mb-1 block">Address or CIDR</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model="ipForm.{{ $node['id'] }}.address" placeholder="203.0.113.10 or 203.0.113.0/29" />
                                </x-filament::input.wrapper>
                            </div>
                            <div>
                                <label class="fi-input-label text-sm font-medium mb-1 block">Label</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model="ipForm.{{ $node['id'] }}.label" placeholder="optional" />
                                </x-filament::input.wrapper>
                            </div>
                            <div>
                                <label class="fi-input-label text-sm font-medium mb-1 block">Mode</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model.live="ipForm.{{ $node['id'] }}.mode">
                                        <option value="oversell">Oversell</option>
                                        <option value="dedicated">Dedicated</option>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </div>
                            <div>
                                @if (($ipForm[$node['id']]['mode'] ?? 'oversell') === 'oversell')
                                    <label class="fi-input-label text-sm font-medium mb-1 block">Max instances</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="number" min="1" wire:model="ipForm.{{ $node['id'] }}.max_instances" placeholder="unlimited" />
                                    </x-filament::input.wrapper>
                                @endif
                            </div>
                        </div>
                        <div class="mt-3">
                            <x-filament::button size="sm" wire:click="addIps('{{ $node['id'] }}')" wire:loading.attr="disabled" wire:target="addIps">
                                Add IP(s)
                            </x-filament::button>
                        </div>
                    </div>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
