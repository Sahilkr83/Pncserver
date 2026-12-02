@php
    $buttons = $getLivewire()->orphanClusterButtons();
@endphp

@if (count($buttons) > 0)
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-sm text-gray-500 dark:text-gray-400">Cluster:</span>

        @foreach ($buttons as $button)
            <x-filament::button
                wire:key="orphan-cluster-{{ $button['id'] ?? 'all' }}"
                wire:click="setOrphanCluster({{ $button['id'] ?? 'null' }})"
                size="sm"
                :color="$button['active'] ? 'primary' : 'gray'"
                :outlined="! $button['active']"
                icon="{{ $button['id'] === null ? 'heroicon-o-squares-2x2' : 'heroicon-o-server-stack' }}"
            >
                {{ $button['name'] }}
                <span class="ms-1 opacity-70">({{ $button['count'] }})</span>
            </x-filament::button>
        @endforeach
    </div>
@endif
