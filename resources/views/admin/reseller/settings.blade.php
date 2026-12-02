<x-filament-panels::page>
    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        <x-filament::button type="submit" wire:loading.attr="disabled">Save settings</x-filament::button>
    </form>
    <x-filament::section heading="Terms version history">
        <p>Current version {{ $termsVersion }}</p>
        @forelse (array_reverse($termsHistory, true) as $version => $terms)
            <details class="mt-3">
                <summary>Version {{ $version }}</summary>
                <p class="whitespace-pre-wrap">{{ $terms }}</p>
            </details>
        @empty
            <p>No prior versions were archived in settings.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
