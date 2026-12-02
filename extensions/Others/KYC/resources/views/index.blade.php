@php
    $P = [
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'check' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'x' => '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'camera' => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
        'aadhaar' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2"/><path d="M13 10h5M13 14h4"/>',
        'pan' => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'driving_licence' => '<path d="M5 17h14M3 13l2-6h14l2 6v4H3z"/><circle cx="7.5" cy="17" r="1.5"/><circle cx="16.5" cy="17" r="1.5"/>',
        'passport' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
    ];
    $ico = fn ($n, $s = 20) => '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($P[$n] ?? '') . '</svg>';

    $heroIcon = ['unverified' => 'shield', 'pending' => 'clock', 'approved' => 'check', 'waived' => 'check', 'rejected' => 'x'][$v->status] ?? 'shield';
    $steps = [1 => __('kyc::messages.step_submit'), 2 => __('kyc::messages.step_review'), 3 => __('kyc::messages.step_done')];
    $frontLabel = $kind === 'passport' ? __('kyc::messages.passport_front') : __('kyc::messages.front_side');
    $backLabel = $kind === 'passport' ? __('kyc::messages.passport_back') : ($backRequired ? __('kyc::messages.back_side') : __('kyc::messages.back_optional'));
@endphp
<div class="kyc st-{{ $v->status }}" @if($accent) style="--k-ac:{{ $accent }}" @endif>
    @include('kyc::_style')

    {{-- ============ PAGE HEADER ============ --}}
    <div class="kyc-top">
        <div>
            <div class="kyc-eyebrow">{{ __('kyc::messages.eyebrow') }}</div>
            <h1>{{ __('kyc::messages.title') }}</h1>
            <p class="sub">{{ __('kyc::messages.page_sub') }}</p>
        </div>
        <span class="kyc-pill"><i></i>{{ __('kyc::messages.s_' . $v->status) }}</span>
    </div>

    <div class="kyc-layout">
        {{-- ================= MAIN COLUMN ================= --}}
        <div class="kyc-main">

            {{-- status + progress --}}
            <div class="kyc-card">
                <div class="kyc-status">
                    <div class="ic">{!! $ico($heroIcon, 26) !!}</div>
                    <div>
                        <h2>{{ __('kyc::messages.hero_' . $v->status . '_t') }}</h2>
                        <p>{{ __('kyc::messages.hero_' . $v->status . '_d') }}</p>
                    </div>
                </div>
                <ol class="kyc-steps">
                    @foreach($steps as $i => $label)
                        @php $cls = ($step > $i || $step === 3) ? 'done' : ($step === $i ? ($v->status === 'rejected' ? 'bad' : 'cur') : ''); @endphp
                        <li class="{{ $cls }}">
                            <span class="dot">@if($cls === 'done')✓@elseif($cls === 'bad')!@else{{ $i }}@endif</span>
                            <span>{{ $label }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>

            {{-- alerts --}}
            @if($v->status === 'rejected')
                <div class="kyc-alert bad">{!! $ico('x') !!}
                    <div><b>{{ __('kyc::messages.rejected_title') }}</b>
                        @if($v->reason)<div>{{ __('kyc::messages.reason') }}: {{ $v->reason }}</div>@endif
                        <div class="kyc-muted">{{ __('kyc::messages.rejected_hint') }}</div>
                    </div>
                </div>
            @elseif($forced && $canEdit)
                <div class="kyc-alert warn">{!! $ico('lock') !!}<div><b>{{ __('kyc::messages.forced_title') }}</b><div class="kyc-muted">{{ __('kyc::messages.forced_notice') }}</div></div></div>
            @endif
            @if($notice === 'purchase' && !$cleared)
                <div class="kyc-alert warn">{!! $ico('lock') !!}<div><b>{{ __('kyc::messages.purchase_title') }}</b><div class="kyc-muted">{{ __('kyc::messages.purchase_notice') }}</div></div></div>
            @endif
            @if($suspended)
                <div class="kyc-alert bad">{!! $ico('alert') !!}<div><b>{{ __('kyc::messages.suspended_title') }}</b><div class="kyc-muted">{{ __('kyc::messages.suspended_notice', ['count' => $suspended]) }}</div></div></div>
            @endif
            @if($blocked && !$forced && $notice !== 'purchase')
                <div class="kyc-alert warn">{!! $ico('alert') !!}<div>{{ __('kyc::messages.blocked_notice') }}</div></div>
            @endif
            @if($holds)
                <div class="kyc-alert warn">{!! $ico('clock') !!}<div>{{ __('kyc::messages.held_notice', ['count' => $holds]) }}</div></div>
            @endif

            {{-- ============ SUBMIT FORM ============ --}}
            @if($canEdit)
                <div class="kyc-card kyc-wz">
                    <div class="kyc-sec">
                        <div class="kyc-sec-h"><span class="n">1</span>{{ __('kyc::messages.choose_doc') }}<small>{{ __('kyc::messages.choose_hint') }}</small></div>
                        <div class="kyc-kinds">
                            @foreach($kinds as $k)
                                <button type="button" class="kyc-kind {{ $kind === $k ? 'on' : '' }}" wire:click="selectKind('{{ $k }}')" wire:key="kind-{{ $k }}">
                                    <span class="e">{!! $ico($k, 20) !!}</span>
                                    <span><b>{{ __('kyc::messages.k_' . $k) }}</b><span class="s">{{ __('kyc::messages.kd_' . $k) }}</span></span>
                                    <span class="rd"></span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="kyc-sec">
                        <div class="kyc-sec-h"><span class="n">2</span>{{ __('kyc::messages.details') }}</div>
                        <div class="kyc-grid2">
                            <label class="f">{{ __('kyc::messages.full_name') }}
                                <input class="kyc-input" type="text" wire:model="full_name" maxlength="100" autocomplete="name">
                                @error('full_name')<div class="kyc-err">{{ $message }}</div>@enderror
                            </label>
                            <label class="f">{{ __('kyc::messages.doc_number') }} · {{ __('kyc::messages.k_' . $kind) }}
                                <input class="kyc-input" type="text" wire:model="doc_number" maxlength="30" placeholder="{{ __('kyc::messages.ph_' . $kind) }}" autocomplete="off" style="text-transform:uppercase">
                                @error('doc_number')<div class="kyc-err">{{ $message }}</div>@enderror
                            </label>
                        </div>
                    </div>

                    <div class="kyc-sec">
                        <div class="kyc-sec-h"><span class="n">3</span>{{ __('kyc::messages.upload_title') }}<small>{{ __('kyc::messages.upload_hint', ['mb' => $maxMb]) }}</small></div>
                        <div class="kyc-grid2" x-data="{
                            busy: { front: false, back: false },
                            @include('kyc::_shrink')
                            async pick(field, e) {
                                const input = e.target, f = input.files && input.files[0];
                                if (!f) { return; }
                                this.busy[field] = true;
                                const out = await this.shrink(f, 1600);
                                this.$wire.upload(field, out, () => { this.busy[field] = false; }, () => { this.busy[field] = false; });
                                input.value = '';
                            }
                        }">
                            @foreach(['front' => $frontLabel, 'back' => $backLabel] as $field => $label)
                                <div wire:key="drop-{{ $field }}-{{ $kind }}">
                                    @php $file = $this->{$field}; $canPreview = $file && method_exists($file, 'isPreviewable') && $file->isPreviewable(); @endphp
                                    <label class="kyc-drop {{ $file ? 'has' : '' }}">
                                        @if($canPreview)
                                            <img src="{{ $file->temporaryUrl() }}" alt="">
                                            <span class="tag">✓ {{ $label }} · {{ __('kyc::messages.change') }}</span>
                                        @else
                                            <span class="ic">{!! $ico('camera', 20) !!}</span>
                                            <b>{{ $label }}</b>
                                            <span class="kyc-muted">{{ __('kyc::messages.tap_upload') }}</span>
                                        @endif
                                        <span class="load" :class="{ on: busy['{{ $field }}'] }">{{ __('kyc::messages.uploading') }}</span>
                                        <input type="file" accept="image/jpeg,image/png,image/webp" hidden @change="pick('{{ $field }}', $event)">
                                    </label>
                                    @error($field)<div class="kyc-err">{{ $message }}</div>@enderror
                                </div>
                            @endforeach
                        </div>
                        <div class="kyc-note">{!! $ico('info', 16) !!}<span>{{ __('kyc::messages.photo_tips') }}</span></div>
                    </div>

                    @if($selfieRequired)
                    <div class="kyc-sec" wire:key="selfie-sec">
                        <div class="kyc-sec-h"><span class="n">4</span>{{ __('kyc::messages.selfie_title') }}<small>{{ __('kyc::messages.selfie_hint') }}</small></div>
                        @php $selfiePrev = $this->selfie && method_exists($this->selfie, 'isPreviewable') && $this->selfie->isPreviewable(); @endphp
                        @if($selfiePrev)
                            <div class="kyc-selfie has">
                                <img src="{{ $this->selfie->temporaryUrl() }}" alt="">
                                <span class="tag">✓ {{ __('kyc::messages.selfie_ready') }}</span>
                            </div>
                            <div class="kyc-selfie-act"><button type="button" class="kyc-btn ghost sm" wire:click="clearSelfie">{{ __('kyc::messages.retake') }}</button></div>
                        @else
                            <div wire:ignore class="kyc-selfie"
                                 x-data="{
                                    live: false, busy: false, err: '', stream: null, fallback: false,
                                    @include('kyc::_shrink')
                                    async pickFile(e) { const f = e.target.files && e.target.files[0]; if (!f) { return; } this.busy = true; this.send(await this.shrink(f, 1280)); e.target.value = ''; },
                                    m: { denied: @js(__('kyc::messages.cam_denied')), fail: @js(__('kyc::messages.cam_fail')) },
                                    async start() {
                                        this.err = '';
                                        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { this.fallback = true; return; }
                                        try {
                                            this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false });
                                            this.live = true;
                                            this.$nextTick(() => { this.$refs.v.srcObject = this.stream; this.$refs.v.play().catch(() => {}); });
                                        } catch (e) { this.err = this.m.denied; }
                                    },
                                    stop() { if (this.stream) { this.stream.getTracks().forEach(t => t.stop()); this.stream = null; } this.live = false; },
                                    snap() {
                                        const v = this.$refs.v, c = this.$refs.c;
                                        if (!v.videoWidth) { return; }
                                        const w = Math.min(v.videoWidth, 1280), h = Math.round(v.videoHeight * w / v.videoWidth);
                                        c.width = w; c.height = h;
                                        c.getContext('2d').drawImage(v, 0, 0, w, h);
                                        c.toBlob(b => {
                                            if (!b) { this.err = this.m.fail; return; }
                                            this.stop(); this.send(new File([b], 'selfie.jpg', { type: 'image/jpeg' }));
                                        }, 'image/jpeg', 0.9);
                                    },
                                    send(file) {
                                        this.busy = true;
                                        this.$wire.upload('selfie', file, () => { this.busy = false; }, () => { this.busy = false; this.err = this.m.fail; });
                                    },
                                    destroy() { this.stop(); }
                                 }">
                                <div class="kyc-cam" x-show="live" x-cloak>
                                    <video x-ref="v" autoplay playsinline muted></video>
                                    <div class="kyc-cam-ring"></div>
                                </div>
                                <canvas x-ref="c" hidden></canvas>
                                <div class="kyc-selfie-idle" x-show="!live && !busy && !fallback">
                                    <span class="ic">{!! $ico('camera', 22) !!}</span>
                                    <b>{{ __('kyc::messages.selfie_title') }}</b>
                                    <span class="kyc-muted">{{ __('kyc::messages.selfie_tip') }}</span>
                                </div>
                                <div class="kyc-selfie-act">
                                    <button type="button" class="kyc-btn" x-show="!live && !busy && !fallback" @click="start()">{{ __('kyc::messages.open_camera') }}</button>
                                    <button type="button" class="kyc-btn" x-show="live" x-cloak @click="snap()">{{ __('kyc::messages.capture') }}</button>
                                    <button type="button" class="kyc-btn ghost" x-show="live" x-cloak @click="stop()">{{ __('kyc::messages.cancel') }}</button>
                                </div>
                                <label class="kyc-btn ghost" x-show="fallback" x-cloak>
                                    {{ __('kyc::messages.cam_unsupported') }}
                                    <input type="file" accept="image/*" capture="user" hidden @change="pickFile($event)">
                                </label>
                                <div class="kyc-selfie-load" x-show="busy" x-cloak>{{ __('kyc::messages.uploading') }}</div>
                                <div class="kyc-err" x-show="err" x-text="err" x-cloak></div>
                            </div>
                        @endif
                        @error('selfie')<div class="kyc-err">{{ $message }}</div>@enderror
                    </div>
                    @endif

                    <div class="kyc-foot">
                        <div>
                            <label class="kyc-check">
                                <input type="checkbox" wire:model="agree">
                                <span>{{ __('kyc::messages.agree') }}</span>
                            </label>
                            @error('agree')<div class="kyc-err">{{ $message }}</div>@enderror
                        </div>
                        <button type="button" class="kyc-btn" wire:click="submit" wire:loading.attr="disabled" wire:target="submit,front,back,selfie">
                            <span wire:loading.remove wire:target="submit">{{ __('kyc::messages.submit_btn') }} →</span>
                            <span wire:loading wire:target="submit">{{ __('kyc::messages.submitting') }}</span>
                        </button>
                    </div>
                </div>
            @endif

            {{-- ============ SUBMITTED DOCUMENTS ============ --}}
            @if($docs->count() && !$canEdit)
                <div class="kyc-card">
                    <div class="kyc-card-h">{{ __('kyc::messages.docs_title') }}<small>{{ $v->doc_kind ? __('kyc::messages.k_' . $v->doc_kind) : '' }}</small></div>
                    <div class="kyc-card-b">
                        <div class="kyc-gallery">
                            @foreach($docs as $d)
                                <div class="kyc-doc" wire:key="doc{{ $d->id }}">
                                    <div class="pic">
                                        @if(str_starts_with($d->mime, 'image/'))
                                            <a href="{{ route('kyc.document', $d->id) }}" target="_blank"><img loading="lazy" src="{{ route('kyc.document', $d->id) }}" alt=""></a>
                                        @else {!! $ico('file', 34) !!} @endif
                                    </div>
                                    <div class="cap">
                                        <span>{{ __('kyc::messages.t_' . $d->type) }}</span>
                                        <a class="kyc-btn ghost sm" target="_blank" href="{{ route('kyc.document', $d->id) }}">{{ __('kyc::messages.view') }}</a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            @if(!$canEdit)
                <div><a class="kyc-btn" href="{{ url('/') }}">{{ __('kyc::messages.go_dashboard') }} →</a></div>
            @endif
        </div>

        {{-- ================= SIDEBAR ================= --}}
        <div class="kyc-side">
            <div class="kyc-card">
                <div class="kyc-card-h">{{ __('kyc::messages.summary') }}</div>
                <dl class="kyc-dl">
                    <div><dt>{{ __('kyc::messages.status') }}</dt><dd>{{ __('kyc::messages.s_' . $v->status) }}</dd></div>
                    <div><dt>{{ __('kyc::messages.tile_doc') }}</dt><dd>{{ $v->doc_kind ? __('kyc::messages.k_' . $v->doc_kind) : '—' }}</dd></div>
                    @if($v->masked_number)<div><dt>{{ __('kyc::messages.doc_number') }}</dt><dd>{{ $v->masked_number }}</dd></div>@endif
                    <div><dt>{{ __('kyc::messages.tile_submitted') }}</dt><dd>{{ $v->submitted_at ? $v->submitted_at->format('d M Y') : '—' }}</dd></div>
                    <div><dt>{{ __('kyc::messages.tile_reviewed') }}</dt><dd>{{ $v->reviewed_at ? $v->reviewed_at->format('d M Y') : '—' }}</dd></div>
                    @if(!$cleared && $v->deadline_at)
                        <div><dt>{{ __('kyc::messages.tile_deadline') }}</dt>
                            <dd class="{{ $daysLeft !== null && $daysLeft <= 1 ? 'late' : '' }}">{{ $v->deadline_at->format('d M Y') }}<br><span class="kyc-muted">{{ $daysLeft < 0 ? __('kyc::messages.overdue') : __('kyc::messages.days_left', ['n' => $daysLeft]) }}</span></dd></div>
                    @endif
                </dl>
            </div>

            @if($canEdit)
                <div class="kyc-card">
                    <div class="kyc-card-h">{{ __('kyc::messages.accepted_title') }}</div>
                    <ul class="kyc-acc">
                        @foreach($kinds as $k)
                            <li>{!! $ico($k, 18) !!}<span>{{ __('kyc::messages.k_' . $k) }}</span><span class="t">{{ \Paymenter\Extensions\Others\KYC\Services\KycService::backRequired($k) ? __('kyc::messages.both_sides') : __('kyc::messages.front_only') }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($timeline->count())
                <div class="kyc-card">
                    <div class="kyc-card-h">{{ __('kyc::messages.activity') }}</div>
                    <ul class="kyc-tl">
                        @foreach($timeline as $e)
                            <li class="{{ in_array($e->action, ['approve', 'waive', 'release']) ? 'ok' : (in_array($e->action, ['reject', 'suspend']) ? 'no' : '') }}">
                                {{ __('kyc::messages.a_' . $e->action) }}
                                <small>{{ $e->created_at?->format('d M Y, h:i A') }}</small>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="kyc-card">
                <div class="kyc-sec-card">{!! $ico('lock', 22) !!}<div><b>{{ __('kyc::messages.security_title') }}</b>{{ __('kyc::messages.privacy') }}</div></div>
            </div>
        </div>
    </div>
</div>
