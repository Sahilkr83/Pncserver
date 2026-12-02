@if ($issued)
    @php
        $issuedVps = \Paymenter\Extensions\Others\ControlX\Models\MonitoredVps::find($issued['vps_id']);
        $connected = $issuedVps && $issuedVps->status === 'active' && $issuedVps->pairing_used_at !== null;
    @endphp
    @if ($connected)
        <div class="cx-cmd done">
            <div class="cx-head">
                <div>
                    <b>"{{ $issued['name'] }}" is connected</b>
                    <div class="cx-muted">The install command has been used and is now invalid. The VPS stays connected until you disconnect it here.</div>
                </div>
                <button type="button" class="cx-btn" wire:click="dismissIssued">Close</button>
            </div>
        </div>
    @else
        <div class="cx-cmd" x-data="{ copied: false }">
            <div class="cx-head">
                <div>
                    <b>Install command for "{{ $issued['name'] }}"</b>
                    <div class="cx-muted">Run it once on the Ubuntu 22.04 / 24.04 server (user with sudo). It works until {{ $issued['expires_at'] }}, only once, and is shown only now. After the VPS connects, it stays connected even when this command expires.</div>
                </div>
                <button type="button" class="cx-btn" wire:click="dismissIssued">Dismiss</button>
            </div>
            <pre x-ref="cmd" data-cmd="{{ $issued['command'] }}">{{ trim($issued['command']) }}</pre>
            <div style="display:flex; gap:.6rem; align-items:center; flex-wrap:wrap">
                <button type="button" class="cx-btn primary"
                    x-on:click="navigator.clipboard.writeText($refs.cmd.dataset.cmd).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-show="!copied">Copy command</span><span x-show="copied" x-cloak>Copied!</span>
                </button>
                <span class="cx-muted">Waiting for the VPS to connect ... this card updates by itself.</span>
            </div>
        </div>
    @endif
@endif
