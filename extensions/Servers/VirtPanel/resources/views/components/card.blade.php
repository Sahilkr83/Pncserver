@props(['title' => null, 'icon' => null, 'action' => null])

<div {{ $attributes->merge(['class' => 'vp-card']) }}>
    @if($title)
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; margin-bottom:1.1rem; padding-bottom:1rem; border-bottom:1px solid var(--vp-border);">
            <div style="display:flex; align-items:center; gap:.75rem;">
                @if($icon)
                    <span class="vp-tile">
                        <x-dynamic-component :component="$icon" />
                    </span>
                @endif
                <h3 style="font-size:1.0625rem; font-weight:600; color:var(--vp-text);">{{ $title }}</h3>
            </div>
            @if($action)
                <div>{!! $action !!}</div>
            @endif
        </div>
    @endif

    {{ $slot }}
</div>
