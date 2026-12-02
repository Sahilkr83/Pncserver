@props(['status', 'pulse' => false])

@php
$styles = [
    'running' => 'success',
    'active' => 'success',
    'started' => 'success',
    'stopped' => 'neutral',
    'paused' => 'warning',
    'unknown' => 'neutral',
    'installing' => 'warning',
    'suspended' => 'error',
    'failed' => 'error',
    'error' => 'error',
][$status] ?? 'neutral';
@endphp

<span class="vp-badge vp-badge-{{ $styles }}">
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
