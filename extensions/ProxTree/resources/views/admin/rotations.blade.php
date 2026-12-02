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

        @if ($outcome)
            @php
                [$outcomeType, $outcomeMessage] = explode(':', $outcome, 2);
            @endphp
            <x-filament::callout :color="$outcomeType === 'warning' ? 'warning' : 'success'" heading="Rotation resolved">
                <p class="text-sm">{{ $outcomeMessage }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="$set('outcome', null)">Dismiss</x-filament::button>
                </div>
            </x-filament::callout>
        @endif

        @if ($loadError)
            <x-filament::callout color="danger" heading="Control plane unavailable" icon="ri-error-warning-line">
                <p class="text-sm">{{ $loadError }}</p>
                <div class="mt-3">
                    <x-filament::button color="gray" size="sm" wire:click="loadRotations" wire:loading.attr="disabled">Retry</x-filament::button>
                </div>
            </x-filament::callout>
        @endif

        <x-filament::section heading="Pending requests" description="Customer IP-rotation requests awaiting review.">
            <div class="flex justify-end mb-3">
                <x-filament::button color="gray" size="xs" wire:click="loadRotations" wire:loading.attr="disabled">
                    Refresh
                </x-filament::button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                            <th class="py-2 pr-4 font-medium">Requested</th>
                            <th class="py-2 pr-4 font-medium">Node</th>
                            <th class="py-2 pr-4 font-medium">Instance</th>
                            <th class="py-2 pr-4 font-medium">Service</th>
                            <th class="py-2 pr-4 font-medium">Reason</th>
                            <th class="py-2 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pending as $rotation)
                            @php
                                $serviceId = $this->serviceFor($rotation['proxy_instance_id']);
                            @endphp
                            <tr class="border-b border-gray-100 dark:border-white/5" wire:key="proxtree-rotation-{{ $rotation['id'] }}">
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $rotation['requested_at'] ?? '—' }}</td>
                                <td class="py-2 pr-4">{{ $rotation['node_name'] ?? '—' }}</td>
                                <td class="py-2 pr-4 font-mono">{{ ($rotation['instance_ip'] ?? '') . ':' . ($rotation['instance_port'] ?? '') }}</td>
                                <td class="py-2 pr-4">
                                    @if ($serviceId)
                                        <a href="{{ rescue(fn () => \App\Admin\Resources\ServiceResource::getUrl('edit', ['record' => $serviceId]), '#', report: false) }}" class="text-primary-600 hover:underline">
                                            #{{ $serviceId }}
                                        </a>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 max-w-xs truncate" title="{{ $rotation['reason'] ?? '' }}">{{ ($rotation['reason'] ?? '') !== '' ? $rotation['reason'] : '—' }}</td>
                                <td class="py-2 text-right whitespace-nowrap">
                                    <x-filament::button color="success" size="xs"
                                        wire:click="mountAction('resolveRotation', { id: '{{ $rotation['id'] }}', action: 'accept' })">
                                        Accept
                                    </x-filament::button>
                                    <x-filament::button color="danger" size="xs" outlined
                                        wire:click="mountAction('resolveRotation', { id: '{{ $rotation['id'] }}', action: 'deny' })">
                                        Deny
                                    </x-filament::button>
                                    <x-filament::button color="gray" size="xs" outlined
                                        wire:click="mountAction('resolveRotation', { id: '{{ $rotation['id'] }}', action: 'ignore' })">
                                        Ignore
                                    </x-filament::button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-4 text-center text-gray-500 dark:text-gray-400">No pending rotation requests.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="Recently resolved" description="Last 50 resolved rotation requests." collapsible collapsed>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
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
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $rotation['requested_at'] ?? '—' }}</td>
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $rotation['resolved_at'] ?? '—' }}</td>
                                <td class="py-2 pr-4">{{ $rotation['node_name'] ?? '—' }}</td>
                                <td class="py-2 pr-4 font-mono">{{ ($rotation['instance_ip'] ?? '') . ':' . ($rotation['instance_port'] ?? '') }}</td>
                                <td class="py-2 pr-4">
                                    <x-filament::badge :color="($rotation['status'] ?? '') === 'accepted' ? 'success' : (($rotation['status'] ?? '') === 'no_slots' ? 'warning' : 'gray')">
                                        {{ $rotation['status'] ?? '—' }}
                                    </x-filament::badge>
                                </td>
                                <td class="py-2 pr-4">{{ $rotation['resolved_by'] ?? '—' }}</td>
                                <td class="py-2 max-w-xs truncate" title="{{ $rotation['reason'] ?? '' }}">{{ ($rotation['reason'] ?? '') !== '' ? $rotation['reason'] : '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-500 dark:text-gray-400">No resolved rotations yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
