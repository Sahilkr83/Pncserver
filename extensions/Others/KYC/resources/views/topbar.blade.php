@php
    $st = $v->status === 'rejected' ? 'rejected' : ($v->status === 'pending' ? 'pending' : 'unverified');
@endphp
<style>
#kyc-topbar{position:fixed;top:0;left:0;right:0;z-index:2147483000;width:100%;color:#fff;background:linear-gradient(90deg,#f59e0b,#ef6c1a);box-shadow:0 2px 10px rgba(0,0,0,.18)}
#kyc-topbar.is-rejected{background:linear-gradient(90deg,#ef4444,#be123c)}
#kyc-topbar.is-pending{background:linear-gradient(90deg,#2563eb,#4f46e5)}
#kyc-topbar .in{max-width:1280px;margin:0 auto;display:flex;gap:12px;align-items:center;justify-content:center;flex-wrap:wrap;padding:9px 16px;font-size:.9rem;line-height:1.35;text-align:center}
#kyc-topbar svg{flex:none}
#kyc-topbar b{font-weight:800}
#kyc-topbar a{background:#fff;color:#111;font-weight:700;border-radius:999px;padding:5px 16px;text-decoration:none;font-size:.82rem;white-space:nowrap}
#kyc-topbar a:hover{filter:brightness(.93)}
</style>
<div id="kyc-topbar" class="is-{{ $st }}" role="alert">
    <div class="in">
        @if($st === 'pending')
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        @else
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        @endif
        <span>
            <b>{{ __('kyc::messages.bar_title_' . $st) }}</b>
            {{ __('kyc::messages.bar_text_' . $st) }}
            @if($v->deadline_at && $st !== 'pending')<b>· {{ __('kyc::messages.bar_deadline', ['date' => $v->deadline_at->format('d M Y')]) }}</b>@endif
        </span>
        <a href="{{ route('kyc.index') }}">{{ $st === 'pending' ? __('kyc::messages.bar_cta_pending') : __('kyc::messages.bar_cta') }} →</a>
    </div>
</div>
<script>
(function () {
    // The bar is pinned to the top of the screen and never scrolls away.
    // Page content and fixed/sticky headers are pushed down by the bar's height.
    var S = window.__kycBar = window.__kycBar || { els: [], h: 0, bound: false };

    function place() {
        var b = document.getElementById('kyc-topbar');
        if (!b) return;
        if (document.body.firstElementChild !== b) document.body.prepend(b);
        S.h = b.offsetHeight;
        document.body.style.paddingTop = S.h + 'px';
        document.querySelectorAll('header, nav').forEach(function (el) {
            if (el.dataset.kycFix === '1') return;
            var cs = getComputedStyle(el);
            if ((cs.position === 'fixed' || cs.position === 'sticky') && parseFloat(cs.top) === 0) {
                el.dataset.kycFix = '1';
                S.els.push(el);
            }
        });
        S.els = S.els.filter(function (el) { return el.isConnected; });
        S.els.forEach(function (el) { el.style.top = S.h + 'px'; });
    }

    place();
    if (!S.bound) {
        S.bound = true;
        window.addEventListener('resize', place);
        window.addEventListener('load', place);
        document.addEventListener('livewire:navigated', place);
        if (window.ResizeObserver) {
            new ResizeObserver(place).observe(document.getElementById('kyc-topbar'));
        }
    }
})();
</script>
