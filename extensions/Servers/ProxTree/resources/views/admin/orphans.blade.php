<x-filament-panels::page>
    @include('proxtree::admin.partials.styles')
    <div class="pt-wrap">
        @if (count($this->servers()) > 1)
            <div class="max-w-xs"><x-filament::input.wrapper><x-filament::input.select wire:model.live="serverId">
                @foreach ($this->servers() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </x-filament::input.select></x-filament::input.wrapper></div>
        @endif

        @if ($loadError)
            <div class="pt-alert pt-alert--danger">{{ $loadError }}</div>
        @endif

        <x-filament::section heading="Control plane vs Paymenter" description="Detection is read-only. Nothing is deleted unless you confirm a row.">
            <div class="pt-toolbar">
                <x-filament::button color="gray" size="sm" wire:click="scan" wire:loading.attr="disabled" wire:target="scan">Rescan</x-filament::button>
                <span class="text-sm text-gray-500">{{ count($rows) }} discrepancy(ies)</span>
            </div>
            @if ($truncated)
                <p class="mb-3 text-sm text-warning-700">The control plane returned {{ 1000 }}+ proxies: the list may be cut off, so the "missing on control plane" check was skipped.</p>
            @endif
            <p class="mb-3 text-xs text-gray-500">"Unlinked" also lists proxies that were created outside Paymenter. Check before deleting.</p>

            <div class="overflow-x-auto"><table class="pt-table w-full text-sm">
                <thead><tr class="text-left text-gray-500 border-b border-gray-200 dark:border-white/10"><th class="py-2 pr-3">Proxy</th><th class="pr-3">Problem</th><th class="pr-3">Service</th><th class="pr-3">State</th><th class="pr-3">External ref</th><th class="pt-actions-cell text-right">Action</th></tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr class="border-b border-gray-100 dark:border-white/5" wire:key="orphan-{{ $row['kind'] }}-{{ $row['id'] }}">
                        <td class="pt-primary py-1 pr-3 font-mono" data-label="Proxy">{{ $row['address'] }}</td>
                        <td class="pr-3" data-label="Problem">{{ match ($row['kind']) {
                            'unlinked' => 'On control plane, no Paymenter service',
                            'missing_service' => 'Service no longer exists',
                            'ended_service' => 'Service cancelled / terminated, proxy still alive',
                            'missing_on_cp' => 'Active service, proxy missing on control plane',
                            default => $row['kind'],
                        } }}</td>
                        <td class="pr-3" data-label="Service">{{ $row['service_id'] ? '#' . $row['service_id'] : '—' }}</td>
                        <td class="pr-3" data-label="State">{{ $row['state'] !== '' ? $row['state'] : '—' }}</td>
                        <td class="pr-3 font-mono text-xs" data-label="External ref">{{ $row['external_ref'] !== '' ? $row['external_ref'] : '—' }}</td>
                        <td class="pt-actions-cell text-right" data-label="Action">
                            @if (in_array($row['kind'], ['unlinked', 'missing_service', 'ended_service'], true))
                                <x-filament::button color="danger" size="xs" outlined
                                    wire:click="mountAction('deleteOrphan', { id: {{ \Illuminate\Support\Js::from($row['id']) }} })">Delete…</x-filament::button>
                            @else
                                <span class="text-xs text-gray-400">review manually</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="pt-row-span"><td colspan="6" class="pt-span py-4 text-center text-gray-500">No discrepancies found.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
