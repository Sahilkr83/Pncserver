@php
    $u = auth()->user();
    $st = $u ? \Paymenter\Extensions\Others\KYC\Services\KycService::verification($u->id)->status : 'unverified';
    $st = in_array($st, ['pending', 'rejected'], true) ? $st : 'unverified';
    $hold = \Paymenter\Extensions\Others\KYC\Services\KycService::cfg('enforcement', 'block') === 'hold';
    $tKey = $st === 'pending' ? 'cart_t_pending' : ($hold ? 'cart_t_hold' : 'cart_t_' . $st);
    $dKey = $st === 'pending' ? 'cart_d_pending' : ($hold ? 'cart_d_hold' : 'cart_d_' . $st);
@endphp
<style>
#kyc-cart-notice{--kc:#f59e0b;--kt:#1a1203;box-sizing:border-box;width:100%;max-width:100%;margin:0 0 22px;padding:14px 16px;display:flex;align-items:center;gap:14px;flex-wrap:wrap;color:inherit;line-height:1.4;border-radius:16px;border:1px solid color-mix(in srgb,var(--kc) 50%,transparent);background:linear-gradient(135deg,color-mix(in srgb,var(--kc) 18%,transparent),color-mix(in srgb,var(--kc) 6%,transparent));box-shadow:0 6px 22px -12px var(--kc)}
#kyc-cart-notice.is-pending{--kc:#3b82f6;--kt:#fff}
#kyc-cart-notice.is-rejected{--kc:#ef4444;--kt:#fff}
#kyc-cart-notice .ic{flex:none;width:44px;height:44px;border-radius:12px;display:grid;place-items:center;color:var(--kc);background:color-mix(in srgb,var(--kc) 22%,transparent);border:1px solid color-mix(in srgb,var(--kc) 40%,transparent)}
#kyc-cart-notice .tx{flex:1 1 220px;min-width:0;display:flex;flex-direction:column;gap:2px}
#kyc-cart-notice .tx b{font-size:1rem;font-weight:800}
#kyc-cart-notice .tx span{font-size:.88rem;opacity:.82}
#kyc-cart-notice a{flex:none;display:inline-flex;align-items:center;justify-content:center;background:var(--kc);color:var(--kt);font-weight:700;font-size:.88rem;text-decoration:none;white-space:nowrap;border-radius:999px;padding:9px 20px;transition:filter .15s}
#kyc-cart-notice a:hover{filter:brightness(1.08)}
#kyc-cart-notice.is-float{position:fixed;z-index:2147482000;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom,0px));max-width:560px;margin:0 auto;background-color:rgba(15,18,35,.94);color:#fff;backdrop-filter:blur(10px)}
@media (max-width:520px){#kyc-cart-notice a{width:100%}}
</style>
<div id="kyc-cart-notice" wire:ignore class="is-{{ $st }}" role="note">
    <span class="ic">
        @if($st === 'pending')
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        @else
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        @endif
    </span>
    <div class="tx">
        <b>{{ __('kyc::messages.' . $tKey) }}</b>
        <span>{{ __('kyc::messages.' . $dKey) }}</span>
    </div>
    <a href="{{ route('kyc.index') }}">{{ $st === 'pending' ? __('kyc::messages.bar_cta_pending') : __('kyc::messages.bar_cta') }} →</a>
</div>
<script>
(function () {
    var n = document.getElementById('kyc-cart-notice');
    if (!n) return;
    // Show it inline right under the page heading; if there is no heading, pin it to the bottom of the screen.
    function put() {
        var h = document.querySelector('main h1') || document.querySelector('h1');
        if (h && h.parentNode) {
            n.classList.remove('is-float');
            if (h.nextElementSibling !== n) h.insertAdjacentElement('afterend', n);
        } else {
            n.classList.add('is-float');
            if (n.parentNode !== document.body) document.body.appendChild(n);
        }
    }
    put();
    document.addEventListener('DOMContentLoaded', put);
    window.addEventListener('load', put);
    document.addEventListener('livewire:navigated', put);
})();
</script>
