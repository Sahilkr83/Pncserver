@php
    $p = $pct === null ? null : max(0, min(100, (float) $pct));
    $tone = $p === null ? 'na' : ($p > 85 ? 'hi' : ($p > 65 ? 'mid' : ''));
@endphp
<div class="cx-gauge {{ $tone }} {{ !empty($stale) ? 'stale' : '' }}">
    <div class="wrap">
        <svg viewBox="0 0 36 36">
            <circle class="bg" cx="18" cy="18" r="15.9155"></circle>
            <circle class="fg" cx="18" cy="18" r="15.9155" stroke-dasharray="{{ $p ?? 0 }} 100"></circle>
        </svg>
        <div class="val">{{ $p === null ? '-' : round($p) . '%' }}</div>
    </div>
    <div class="lbl">{{ $label }}</div>
    <div class="sub">{{ $sub ?? '' }}</div>
</div>
