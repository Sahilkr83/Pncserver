<x-filament-panels::page>
    <x-filament::section heading="Customer application queue">
        <div wire:poll.10s class="space-y-4">
            @if ($queue)
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div><dt>Active sessions</dt><dd>{{ $queue['active'] }} / {{ $queue['capacity'] }}</dd></div>
                    <div><dt>Waiting customers</dt><dd>{{ $queue['waiting'] }}</dd></div>
                    <div><dt>Average admission wait</dt><dd>{{ $queue['average_wait'] === null ? 'No admissions yet' : $queue['average_wait'] . 's' }}</dd></div>
                    <div><dt>New admissions</dt><dd>{{ $queue['paused'] ? 'Paused' : 'Open' }}</dd></div>
                </dl>
                <div class="flex flex-wrap gap-2">
                    <x-filament::button wire:click="setAdmissionsPaused({{ $queue['paused'] ? 'false' : 'true' }})"
                        wire:confirm="Change the application queue admission state?">
                        {{ $queue['paused'] ? 'Resume admissions' : 'Pause admissions' }}
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="sweepExpiredSessions">Release expired sessions</x-filament::button>
                </div>
            @else
                <p role="status">{{ __('reseller.queue.unavailable') }}</p>
            @endif
        </div>
    </x-filament::section>
    <x-filament::section heading="Application queue limits">
        <form wire:submit="saveLimits" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ([
                    'max_active' => 'Maximum active sessions',
                    'max_waiting' => 'Maximum waiting customers',
                    'inactivity_seconds' => 'Inactivity timeout (seconds)',
                    'duration_seconds' => 'Maximum session length (seconds)',
                    'waiting_seconds' => 'Waiting entry timeout (seconds)',
                ] as $key => $label)
                    <div>
                        <label for="reseller-limit-{{ $key }}">{{ $label }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="reseller-limit-{{ $key }}" type="number" required wire:model="limits.{{ $key }}" />
                        </x-filament::input.wrapper>
                        @error($key)<p role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <x-filament::button type="submit" wire:loading.attr="disabled">Save queue limits</x-filament::button>
        </form>
    </x-filament::section>
    <x-filament::section heading="Staff OCR worker">
        <x-filament::button color="gray" wire:click="checkOcr" wire:loading.attr="disabled" wire:target="checkOcr">
            Check worker health
        </x-filament::button>
        @if ($ocrChecked)
            <p role="status">{{ $ocrHealth === null ? 'OCR worker unavailable or busy' : 'Tesseract ready · 1 scan at a time' }}</p>
            @if ($ocrHealth && $ocrHealth['memory_mb'] !== null)
                <p>Container memory: {{ $ocrHealth['memory_mb'] }} MiB</p>
            @endif
            @if ($ocrHealth && $ocrHealth['cpu_seconds'] !== null)
                <p>Container CPU time: {{ $ocrHealth['cpu_seconds'] }} seconds</p>
            @endif
        @endif
    </x-filament::section>
    <x-filament::section heading="Customer document processing">
        <p>{{ __('reseller.queue.documents_unavailable') }}</p>
    </x-filament::section>
</x-filament-panels::page>
