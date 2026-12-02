<x-filament-panels::page>
    {{ $this->form }}

    <x-filament::section heading="Checkout picker check" description="Shows why the node picker is or is not shown on the order form.">
        <x-filament::button wire:click="runPickerCheck" color="gray">Run check</x-filament::button>

        @if ($this->pickerReport !== [])
            <div style="margin-top:1rem;font-size:.875rem;line-height:1.6">
                @foreach ($this->pickerReport as $line)
                    <div style="white-space:pre-wrap">{{ $line }}</div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
