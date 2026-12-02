@php
    $p = $pct === null ? null : max(0, min(100, (float) $pct));
    $tone = $p === null ? '' : ($p > 85 ? 'hi' : ($p > 65 ? 'mid' : ''));
@endphp
<div class="cx-card cx-res {{ !empty($stale) ? 'stale' : '' }}">
    <div class="cx-res-head"><b>{{ $label }}</b><b>{{ $p === null ? '-' : number_format($p, 1) . '%' }}</b></div>
    <div class="cx-bar"><i class="{{ $tone }}" style="width:{{ $p ?? 0 }}%"></i></div>
    <div class="cx-res-sub"><span>{{ $left ?? '' }}</span><span>{{ $right ?? '' }}</span></div>
</div>
