<div class="kyc" @if($accent) style="--k-ac:{{ $accent }}" @endif>
    @include('kyc::_style')
    <div class="kyc-w st-{{ $v->status }}">
        <div>
            <b>{{ __('kyc::messages.title') }}</b>
            <span class="kyc-badge {{ $v->status }}" style="margin-left:6px">{{ __('kyc::messages.s_' . $v->status) }}</span>
            <div class="kyc-muted" style="margin-top:4px">
                @if($v->status === 'rejected' && $v->reason){{ $v->reason }}
                @elseif($v->status === 'pending'){{ __('kyc::messages.hero_pending_d') }}
                @elseif($suspended ?? 0){{ __('kyc::messages.suspended_notice', ['count' => $suspended]) }}
                @elseif($held){{ __('kyc::messages.held_notice', ['count' => $held]) }}
                @elseif($blocked){{ __('kyc::messages.blocked_notice') }}
                @else{{ __('kyc::messages.hero_unverified_d') }}
                @endif
            </div>
        </div>
        <a class="kyc-btn sm" href="{{ route('kyc.index') }}">{{ $v->status === 'pending' ? __('kyc::messages.open') : __('kyc::messages.bar_cta') }}</a>
    </div>
</div>
