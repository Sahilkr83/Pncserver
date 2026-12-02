@props(['value', 'label' => null])

<div class="group flex items-center gap-3 rounded-xl bg-base/[0.03] p-3.5 transition-all hover:bg-base/[0.05]" x-data="{ copied: false }">
    <div class="min-w-0 flex-1">
        @if($label)
            <p class="text-xs text-muted">{{ $label }}</p>
        @endif
        <p class="truncate font-mono text-sm text-base">{{ $value ?? '—' }}</p>
    </div>
    <button
        type="button"
        class="shrink-0 rounded-lg p-1.5 text-muted transition-all hover:bg-base/10 hover:text-base"
        x-on:click="navigator.clipboard?.writeText(@js($value ?? '')); copied = true; setTimeout(() => copied = false, 1500)"
        title="{{ __('proxmoxve::proxmoxve.copy') }}"
    >
        <x-ri-clipboard-line class="size-4" x-show="!copied" />
        <x-ri-check-line class="size-4 text-success" x-show="copied" x-cloak />
    </button>
</div>
