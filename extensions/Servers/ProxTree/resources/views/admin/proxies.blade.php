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

        @if ($loadError)
            <div class="pt-alert pt-alert--danger">
                <p class="font-semibold">Control plane unavailable</p>
                <p class="text-sm">{{ $loadError }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="loadInstances" wire:loading.attr="disabled">Retry</x-filament::button>
                </div>
            </div>
        @endif

        @if (!$loadError && $listNote !== '')
            <p class="pt-small pt-muted" style="margin-bottom:.5rem">Loaded {{ count($instances) }} proxies from the control plane ({{ $listNote }}).</p>
        @endif

        @php($view = $this->filtered())
        @php($meta = $this->meta)
        <x-filament::section heading="Proxies" description="Start, stop or restart any proxy. Stop = the proxy refuses connections but the customer can start it again. Suspend = stopped and locked: the customer cannot start it and renewals will not switch it on until you Unsuspend.">
            <div class="pt-toolbar">
                <div class="pt-search">
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model.live.debounce.400ms="search" placeholder="Search IP, port, service #, customer e-mail…" />
                    </x-filament::input.wrapper>
                </div>
                <div class="pt-field" style="flex:0 1 10rem">
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="stateFilter">
                            <option value="all">All</option>
                            <option value="running">Running</option>
                            <option value="stopped">Stopped</option>
                            <option value="locked">Suspended by admin</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <x-filament::button color="gray" size="sm" wire:click="loadInstances" wire:loading.attr="disabled" wire:target="loadInstances">Refresh</x-filament::button>
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $view['total'] }} proxies{{ $view['total'] > count($view['rows']) ? ' (showing first ' . count($view['rows']) . ' — narrow the search)' : '' }}
                </span>
            </div>

            <div class="pt-toolbar pt-actions-wide">
                <x-filament::button color="gray" size="xs" wire:click="selectFiltered">Select shown (max 100)</x-filament::button>
                @if (count($selected) > 0)
                    <span class="text-sm">{{ count($selected) }} selected</span>
                    <x-filament::button color="success" size="xs" wire:click="mountAction('bulkPower', { action: 'start' })">Start</x-filament::button>
                    <x-filament::button color="gray" size="xs" wire:click="mountAction('bulkPower', { action: 'restart' })">Restart</x-filament::button>
                    <x-filament::button color="warning" size="xs" outlined wire:click="mountAction('bulkPower', { action: 'stop' })">Stop</x-filament::button>
                    <x-filament::button color="danger" size="xs" wire:click="mountAction('bulkPower', { action: 'suspend' })">Suspend</x-filament::button>
                    <x-filament::button color="success" size="xs" outlined wire:click="mountAction('bulkPower', { action: 'unsuspend' })">Unsuspend</x-filament::button>
                    <x-filament::button color="danger" size="xs" wire:click="mountAction('bulkForceDelete')">Force delete</x-filament::button>
                    <x-filament::button color="gray" size="xs" outlined wire:click="clearSelection">Clear</x-filament::button>
                @endif
            </div>

            @if (count($bulkResults) > 0)
                <div class="pt-card pt-small" style="margin-bottom:1rem">
                    <p class="mb-2 font-semibold">Last bulk run</p>
                    @foreach ($bulkResults as $result)
                        <div style="display:flex;flex-wrap:wrap;gap:.25rem .75rem;padding:.25rem 0;border-bottom:1px solid rgba(128,128,128,.15)">
                            <span class="font-mono">{{ $result['address'] }}</span>
                            <span class="font-semibold">{{ $result['status'] }}</span>
                            <span class="text-gray-500">{{ $result['message'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="pt-table w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                            <th class="py-2 pr-2 w-6"></th>
                            <th class="py-2 pr-4 font-medium">Proxy</th>
                            <th class="py-2 pr-4 font-medium">State</th>
                            <th class="py-2 pr-4 font-medium">Service</th>
                            <th class="py-2 pr-4 font-medium">Customer</th>
                            <th class="py-2 pr-4 font-medium">Expires</th>
                            <th class="pt-actions-cell py-2 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($view['rows'] as $instance)
                            @php($stopped = \Paymenter\Extensions\Servers\ProxTree\Admin\Pages\ProxTreeProxies::isStopped($instance))
                            @php($state = strtolower((string) ($instance['status'] ?? '')))
                            @php($serviceId = $this->serviceFor((string) $instance['id']))
                            @php($owner = $meta[(string) $instance['id']] ?? [])
                            @php($locked = (bool) ($owner['locked'] ?? false))
                            <tr class="border-b border-gray-100 dark:border-white/5" wire:key="proxtree-proxy-{{ $instance['id'] }}">
                                <td class="py-2 pr-2" data-label=""><input type="checkbox" value="{{ $instance['id'] }}" wire:model.live="selected" class="rounded border-gray-300" /></td>
                                <td class="pt-primary py-2 pr-4 font-mono" data-label="Proxy">{{ $instance['ip'] ?? '?' }}:{{ $instance['port'] ?? '?' }}</td>
                                <td class="py-2 pr-4" data-label="State">
                                    @if ($locked)
                                        <x-filament::badge color="danger">suspended (admin)</x-filament::badge>
                                    @else
                                        <x-filament::badge :color="$stopped ? 'warning' : ($state === 'active' || $state === '' ? 'success' : 'danger')">
                                            {{ $stopped ? 'stopped' : ($state === 'active' || $state === '' ? 'running' : $state) }}
                                        </x-filament::badge>
                                    @endif
                                </td>
                                <td class="py-2 pr-4" data-label="Service">{{ $serviceId ? '#' . $serviceId : '—' }}</td>
                                <td class="py-2 pr-4" data-label="Customer">{{ ($owner['email'] ?? '') !== '' ? $owner['email'] : '—' }}</td>
                                <td class="py-2 pr-4" data-label="Expires">{{ isset($instance['expires_at']) ? \Illuminate\Support\Carbon::parse($instance['expires_at'])->toFormattedDateString() : '—' }}</td>
                                <td class="pt-actions-cell py-2 text-right whitespace-nowrap" data-label="Actions">
                                    @if ($locked)
                                        <x-filament::button color="success" size="xs"
                                            wire:click="mountAction('adminSuspend', { id: {{ \Illuminate\Support\Js::from($instance['id']) }}, action: 'unsuspend' })">
                                            Unsuspend
                                        </x-filament::button>
                                    @elseif ($stopped)
                                        <x-filament::button color="success" size="xs"
                                            wire:click="mountAction('proxyPower', { id: {{ \Illuminate\Support\Js::from($instance['id']) }}, action: 'start' })">
                                            Start
                                        </x-filament::button>
                                        <x-filament::button color="danger" size="xs" outlined
                                            wire:click="mountAction('adminSuspend', { id: {{ \Illuminate\Support\Js::from($instance['id']) }}, action: 'suspend' })">
                                            Suspend
                                        </x-filament::button>
                                    @elseif (in_array($state, ['active', ''], true))
                                        <x-filament::button color="gray" size="xs"
                                            wire:click="mountAction('proxyPower', { id: {{ \Illuminate\Support\Js::from($instance['id']) }}, action: 'restart' })">
                                            Restart
                                        </x-filament::button>
                                        <x-filament::button color="warning" size="xs" outlined
                                            wire:click="mountAction('proxyPower', { id: {{ \Illuminate\Support\Js::from($instance['id']) }}, action: 'stop' })">
                                            Stop
                                        </x-filament::button>
                                        <x-filament::button color="danger" size="xs" outlined
                                            wire:click="mountAction('adminSuspend', { id: {{ \Illuminate\Support\Js::from($instance['id']) }}, action: 'suspend' })">
                                            Suspend
                                        </x-filament::button>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                    <x-filament::button color="danger" size="xs"
                                        wire:click="mountAction('forceDeleteProxy', { id: {{ \Illuminate\Support\Js::from($instance['id']) }} })">
                                        Force delete
                                    </x-filament::button>
                                </td>
                            </tr>
                        @empty
                            <tr class="pt-row-span">
                                <td colspan="7" class="pt-span py-4 text-center text-gray-500 dark:text-gray-400">No proxies match.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
