@props(['status', 'pulse' => false])

@php
$styles = [
    'running' => 'bg-success/10 text-success ring-success/20',
    'active' => 'bg-success/10 text-success ring-success/20',
    'started' => 'bg-success/10 text-success ring-success/20',
    'stopped' => 'bg-inactive/10 text-muted ring-inactive/20',
    'paused' => 'bg-warning/10 text-warning ring-warning/20',
    'unknown' => 'bg-inactive/10 text-muted ring-inactive/20',
    'installing' => 'bg-warning/10 text-warning ring-warning/20',
    'suspended' => 'bg-error/10 text-error ring-error/20',
    'failed' => 'bg-error/10 text-error ring-error/20',
    'error' => 'bg-error/10 text-error ring-error/20',
][$status] ?? 'bg-inactive/10 text-muted ring-inactive/20';
@endphp

<span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset {{ $styles }} dark:text-white/95">
    @if($pulse)
        <span class="relative flex size-2">
            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-current opacity-60"></span>
            <span class="relative inline-flex size-2 rounded-full bg-current"></span>
        </span>
    @else
        <span class="size-2 rounded-full bg-current"></span>
    @endif
    {{ $slot }}
</span>
