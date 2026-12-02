@php
    $buttons = $getLivewire()->seriesButtons();
@endphp

@if (count($buttons) > 1)
    <div style="display:flex;align-items:center;gap:.5rem;min-width:0;">
        <span class="text-sm text-gray-500 dark:text-gray-400" style="flex:none;">Series:</span>

        @if (count($buttons) > 7)
            {{-- Many series: one dropdown instead of a long row of buttons --}}
            <x-filament::input.wrapper style="min-width:0;width:100%;max-width:22rem;">
                <x-filament::input.select wire:change="setSeries($event.target.value)">
                    @foreach ($buttons as $button)
                        <option value="{{ $button['series'] }}" @selected($button['active'])>
                            {{ $button['name'] }} ({{ $button['free'] }} free / {{ $button['total'] }})
                        </option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @else
            {{-- A few series: scrollable row, never wraps over several lines --}}
            <div style="display:flex;gap:.5rem;overflow-x:auto;white-space:nowrap;padding-bottom:.25rem;min-width:0;">
                @foreach ($buttons as $button)
                    <x-filament::button
                        wire:key="ip-series-{{ md5((string) $button['series']) }}"
                        wire:click="setSeries(@js($button['series']))"
                        size="sm"
                        :color="$button['active'] ? 'primary' : 'gray'"
                        :outlined="! $button['active']"
                        icon="{{ $button['series'] === null ? 'heroicon-o-squares-2x2' : 'heroicon-o-queue-list' }}"
                        style="flex:none;"
                    >
                        {{ $button['name'] }}
                        <span class="ms-1 opacity-70">({{ $button['free'] }} free / {{ $button['total'] }})</span>
                    </x-filament::button>
                @endforeach
            </div>
        @endif
    </div>
@endif
