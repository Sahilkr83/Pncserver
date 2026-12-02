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

        @if ($outcome)
            @php
                [$outcomeType, $outcomeMessage] = explode(':', $outcome, 2);
            @endphp
            <div class="pt-alert {{ $outcomeType === 'warning' ? '' : 'pt-alert--ok' }}">
                <p class="font-semibold">Rotation resolved</p>
                <p class="text-sm">{{ $outcomeMessage }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="$set('outcome', null)">Dismiss</x-filament::button>
                </div>
            </div>
        @endif

        @if ($loadError)
            <div class="pt-alert pt-alert--danger">
                <p class="font-semibold">Control plane unavailable</p>
                <p class="text-sm">{{ $loadError }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="loadRotations" wire:loading.attr="disabled">Retry</x-filament::button>
                </div>
            </div>
        @endif

        <x-filament::section heading="Pending requests" description="Customer IP-rotation requests awaiting review.">
            <div class="pt-toolbar" style="justify-content:space-between;flex-wrap:wrap;gap:.5rem">
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem">
                    @if (count($pending) > 0)
                        <x-filament::button color="gray" size="xs" outlined wire:click="selectAllRotations">
                            Select all ({{ count($pending) }})
                        </x-filament::button>
                    @endif
                    @if (count($selectedRotations) > 0)
                        <span class="text-sm font-semibold">{{ count($selectedRotations) }} selected</span>
                        <x-filament::button color="success" size="xs"
                            wire:click="bulkResolve('accept')"
                            wire:confirm="Accept {{ count($selectedRotations) }} rotation request(s)? Each proxy moves to a new IP/port on its node."
                            wire:loading.attr="disabled" wire:target="bulkResolve">
                            Accept selected
                        </x-filament::button>
                        <x-filament::button color="danger" size="xs" outlined
                            wire:click="bulkResolve('deny')"
                            wire:confirm="Deny {{ count($selectedRotations) }} rotation request(s)? The proxies keep their current IP."
                            wire:loading.attr="disabled" wire:target="bulkResolve">
                            Deny selected
                        </x-filament::button>
                        <x-filament::button color="gray" size="xs" outlined
                            wire:click="bulkResolve('ignore')"
                            wire:confirm="Ignore {{ count($selectedRotations) }} rotation request(s)?"
                            wire:loading.attr="disabled" wire:target="bulkResolve">
                            Ignore selected
                        </x-filament::button>
                        <x-filament::button color="gray" size="xs" wire:click="clearRotationSelection">Clear</x-filament::button>
                    @endif
                    <span class="text-sm text-gray-500" wire:loading wire:target="bulkResolve">Working… this can take up to a minute.</span>
                </div>
                <x-filament::button color="gray" size="xs" wire:click="loadRotations" wire:loading.attr="disabled">
                    Refresh
                </x-filament::button>
            </div>
            <div class="overflow-x-auto">
                <table class="pt-table w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                            <th class="py-2 pr-2 font-medium" style="width:1.5rem"></th>
                            <th class="py-2 pr-4 font-medium">Requested</th>
                            <th class="py-2 pr-4 font-medium">Node</th>
                            <th class="py-2 pr-4 font-medium">Instance</th>
                            <th class="py-2 pr-4 font-medium">Service</th>
                            <th class="py-2 pr-4 font-medium">Reason</th>
                            <th class="pt-actions-cell py-2 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pending as $rotation)
                            @php
                                $serviceId = $this->serviceFor($rotation['proxy_instance_id']);
                            @endphp
                            <tr class="border-b border-gray-100 dark:border-white/5" wire:key="proxtree-rotation-{{ $rotation['id'] }}">
                                <td class="py-2 pr-2" data-label="Select">
                                    <input type="checkbox" value="{{ $rotation['id'] }}" wire:model.live="selectedRotations" aria-label="Select rotation request {{ ($rotation['instance_ip'] ?? '') . ':' . ($rotation['instance_port'] ?? '') }}" />
                                </td>
                                <td class="py-2 pr-4 whitespace-nowrap" data-label="Requested">{{ $rotation['requested_at'] ?? '—' }}</td>
                                <td class="py-2 pr-4" data-label="Node">{{ $rotation['node_name'] ?? '—' }}</td>
                                <td class="pt-primary py-2 pr-4 font-mono" data-label="Instance">{{ ($rotation['instance_ip'] ?? '') . ':' . ($rotation['instance_port'] ?? '') }}</td>
                                <td class="py-2 pr-4" data-label="Service">
                                    @if ($serviceId)
                                        <a href="{{ rescue(fn () => \App\Admin\Resources\ServiceResource::getUrl('edit', ['record' => $serviceId]), '#', report: false) }}" class="text-primary-600 hover:underline">
                                            #{{ $serviceId }}
                                        </a>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 max-w-xs truncate" title="{{ $rotation['reason'] ?? '' }}" data-label="Reason">{{ ($rotation['reason'] ?? '') !== '' ? $rotation['reason'] : '—' }}</td>
                                <td class="pt-actions-cell py-2 text-right whitespace-nowrap" data-label="Actions">
                                    <x-filament::button color="success" size="xs"
                                        wire:click="mountAction('resolveRotation', { id: {{ \Illuminate\Support\Js::from($rotation['id']) }}, action: 'accept' })">
                                        Accept
                                    </x-filament::button>
                                    <x-filament::button color="primary" size="xs" outlined
                                        wire:click="startAssign({{ \Illuminate\Support\Js::from($rotation['id']) }})" wire:loading.attr="disabled">
                                        Assign IP…
                                    </x-filament::button>
                                    <x-filament::button color="danger" size="xs" outlined
                                        wire:click="mountAction('resolveRotation', { id: {{ \Illuminate\Support\Js::from($rotation['id']) }}, action: 'deny' })">
                                        Deny
                                    </x-filament::button>
                                    <x-filament::button color="gray" size="xs" outlined
                                        wire:click="mountAction('resolveRotation', { id: {{ \Illuminate\Support\Js::from($rotation['id']) }}, action: 'ignore' })">
                                        Ignore
                                    </x-filament::button>
                                </td>
                            </tr>
                            @if ($assignFor === $rotation['id'])
                                <tr class="pt-row-span border-b border-gray-100 dark:border-white/5" wire:key="proxtree-rotation-assign-{{ $rotation['id'] }}">
                                    <td colspan="7" class="pt-span py-3">
                                        <div class="pt-alert pt-alert--info">
                                            <p class="font-semibold">Assign a specific IP (any node)</p>
                                            <p class="text-sm text-gray-600 dark:text-gray-300">
                                                The proxy moves to the chosen IP, gets a new port and new credentials, and the old binding is deleted.
                                                Needs a control plane that honours the <code>ip_pool</code> filter; otherwise nothing changes.
                                            </p>
                                            @if ($assignError)
                                                <p class="mt-2 text-sm text-danger-600 dark:text-danger-400">{{ $assignError }}</p>
                                            @endif
                                            <div class="mt-3 max-w-2xl">
                                                <x-filament::input.wrapper>
                                                    <x-filament::input.select wire:model="assignAddress">
                                                        <option value="">— select an IP ({{ count($candidates) }} available) —</option>
                                                        @foreach ($candidates as $candidate)
                                                            <option value="{{ $candidate['address'] }}">{{ $candidate['label'] }}</option>
                                                        @endforeach
                                                    </x-filament::input.select>
                                                </x-filament::input.wrapper>
                                            </div>
                                            <div class="pt-actions" style="margin-top:.75rem">
                                                <x-filament::button color="success" size="sm" wire:click="confirmAssign"
                                                    wire:confirm="Move this proxy to the selected IP? The customer gets a new address and new credentials."
                                                    wire:loading.attr="disabled" wire:target="confirmAssign">
                                                    Assign &amp; resolve
                                                </x-filament::button>
                                                <x-filament::button color="gray" size="sm" wire:click="cancelAssign">Cancel</x-filament::button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr class="pt-row-span">
                                <td colspan="7" class="pt-span py-4 text-center text-gray-500 dark:text-gray-400">No pending rotation requests.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="Recently resolved" description="Last 50 resolved rotation requests." collapsible collapsed>
            <div class="overflow-x-auto">
                <table class="pt-table w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                            <th class="py-2 pr-4 font-medium">Requested</th>
                            <th class="py-2 pr-4 font-medium">Resolved</th>
                            <th class="py-2 pr-4 font-medium">Node</th>
                            <th class="py-2 pr-4 font-medium">Instance</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2 pr-4 font-medium">By</th>
                            <th class="py-2 font-medium">Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($resolved as $rotation)
                            <tr class="border-b border-gray-100 dark:border-white/5" wire:key="proxtree-rotation-resolved-{{ $rotation['id'] }}">
                                <td class="py-2 pr-4 whitespace-nowrap" data-label="Requested">{{ $rotation['requested_at'] ?? '—' }}</td>
                                <td class="py-2 pr-4 whitespace-nowrap" data-label="Resolved">{{ $rotation['resolved_at'] ?? '—' }}</td>
                                <td class="py-2 pr-4" data-label="Node">{{ $rotation['node_name'] ?? '—' }}</td>
                                <td class="pt-primary py-2 pr-4 font-mono" data-label="Instance">{{ ($rotation['instance_ip'] ?? '') . ':' . ($rotation['instance_port'] ?? '') }}</td>
                                <td class="py-2 pr-4" data-label="Status">
                                    <x-filament::badge :color="($rotation['status'] ?? '') === 'accepted' ? 'success' : (($rotation['status'] ?? '') === 'no_slots' ? 'warning' : 'gray')">
                                        {{ $rotation['status'] ?? '—' }}
                                    </x-filament::badge>
                                </td>
                                <td class="py-2 pr-4" data-label="By">{{ $rotation['resolved_by'] ?? '—' }}</td>
                                <td class="py-2 max-w-xs truncate" title="{{ $rotation['reason'] ?? '' }}" data-label="Reason">{{ ($rotation['reason'] ?? '') !== '' ? $rotation['reason'] : '—' }}</td>
                            </tr>
                        @empty
                            <tr class="pt-row-span">
                                <td colspan="7" class="pt-span py-4 text-center text-gray-500 dark:text-gray-400">No resolved rotations yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
