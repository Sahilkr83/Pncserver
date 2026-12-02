@php
    $health = $getLivewire()->healthSummary();
    $problems = \Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService::PROBLEMS;
    $bad = $health['ips'] > 0;
@endphp

<style>
    .vp-iph { display: flex; flex-wrap: wrap; align-items: center; gap: .625rem .875rem; padding: .75rem 1rem; border-radius: 1rem; border: 1px solid rgba(34, 197, 94, .35); background: rgba(34, 197, 94, .07); }
    .vp-iph-bad { border-color: rgba(239, 68, 68, .35); background: rgba(239, 68, 68, .07); }
    .vp-iph-icon { flex: none; width: 2.25rem; height: 2.25rem; border-radius: .75rem; display: flex; align-items: center; justify-content: center; color: #16a34a; background: rgba(34, 197, 94, .16); }
    .vp-iph-bad .vp-iph-icon { color: #dc2626; background: rgba(239, 68, 68, .16); }
    .dark .vp-iph-bad .vp-iph-icon { color: #f87171; }
    .vp-iph-main { flex: 1 1 14rem; min-width: 0; }
    .vp-iph-chips { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .375rem; }
    .vp-iph-chip { display: inline-flex; align-items: center; gap: .25rem; font-size: .75rem; padding: .1875rem .5rem; border-radius: 9999px; border: 1px solid rgba(148, 163, 184, .35); background: rgba(148, 163, 184, .12); cursor: pointer; }
    .vp-iph-chip:hover { border-color: rgba(239, 68, 68, .5); }
    .vp-iph-chip-w:hover { border-color: rgba(245, 158, 11, .6); }
    .vp-iph-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
</style>

<div class="vp-iph {{ $bad ? 'vp-iph-bad' : '' }}">
    <span class="vp-iph-icon">
        <x-filament::icon :icon="$bad ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-shield-check'" class="size-5" />
    </span>

    <div class="vp-iph-main">
        @if ($bad)
            <div class="text-gray-950 dark:text-white" style="font-weight:600;font-size:.9375rem;">
                {{ $health['ips'] }} {{ \Illuminate\Support\Str::plural('IP', $health['ips']) }} need attention
            </div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ $health['errors'] }} with an error · {{ $health['warnings'] }} with a warning. IPs with an error are never given to a new VPS.
            </div>
            <div class="vp-iph-chips">
                @foreach ($health['by_code'] as $code => $n)
                    @php $error = ($problems[$code][0] ?? 'warning') === 'error'; @endphp
                    <button type="button" wire:click="showProblems('{{ $code }}')" class="vp-iph-chip {{ $error ? '' : 'vp-iph-chip-w' }} text-gray-700 dark:text-gray-200" title="{{ $problems[$code][2] ?? '' }}">
                        <span style="width:.5rem;height:.5rem;border-radius:9999px;background:{{ $error ? '#ef4444' : '#f59e0b' }};"></span>
                        {{ $problems[$code][1] ?? $code }} <strong>{{ $n }}</strong>
                    </button>
                @endforeach
            </div>
        @else
            <div class="text-gray-950 dark:text-white" style="font-weight:600;font-size:.9375rem;">No IP problems found</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">No duplicates, no MAC differences, nothing outside its pool subnet. Checked from the stored data; a Scan refreshes what the VMs really use.</div>
        @endif
    </div>

    <div class="vp-iph-actions">
        @if ($bad)
            <x-filament::button size="sm" color="danger" wire:click="showProblems()">Show problems</x-filament::button>
        @endif
        <x-filament::button size="sm" color="gray" outlined wire:click="recheckProblems" icon="heroicon-o-arrow-path">Re-check</x-filament::button>
    </div>
</div>
