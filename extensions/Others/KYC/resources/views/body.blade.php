@if($showBar)
    @include('kyc::topbar', ['v' => $v])
@endif
@if($showCart)
    @include('kyc::cart-notice', ['accent' => $accent])
@endif
