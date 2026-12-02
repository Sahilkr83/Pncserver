@props(['value', 'label' => null, 'icon' => 'ri-server-line'])

<div class="vp-card" style="padding:1rem;" x-data="{ copied: false }">
    <div style="display:flex; align-items:center; justify-content:space-between; gap:.75rem;">
        <div style="display:flex; align-items:center; gap:.65rem; min-width:0;">
            <span class="vp-tile" style="width:2.25rem; height:2.25rem;">
                <x-dynamic-component :component="$icon" />
            </span>
            @if($label)
                <span style="font-size:.8125rem; color:var(--vp-muted);">{{ $label }}</span>
            @endif
        </div>
        <button
            type="button"
            class="vp-copy"
            x-on:click="navigator.clipboard?.writeText(@js($value ?? '')); copied = true; setTimeout(() => copied = false, 1500)"
            title="{{ __('virtpanel::virtpanel.copy') }}"
            aria-label="{{ __('virtpanel::virtpanel.copy') }}"
        >
            <x-ri-clipboard-line x-show="!copied" />
            <x-ri-check-line x-show="copied" x-cloak style="color:var(--vp-ok);" />
        </button>
    </div>
    <p style="margin-top:.7rem; font-size:.9375rem; font-weight:600; color:var(--vp-text); overflow-wrap:anywhere;">{{ $value ?? '—' }}</p>
</div>
