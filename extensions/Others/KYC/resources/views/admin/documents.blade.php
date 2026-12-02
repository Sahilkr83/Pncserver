@php
    try { $number = $record->doc_number; } catch (\Throwable) { $number = null; }
@endphp
<div style="display:flex;flex-direction:column;gap:14px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">
        @foreach([
            'Document' => $record->doc_kind ? __('kyc::messages.k_' . $record->doc_kind) : '—',
            'Name on document' => $record->full_name ?: '—',
            'Document number' => $number ?: '—',
            'Status' => __('kyc::messages.s_' . $record->status),
        ] as $label => $val)
            <div style="border:1px solid rgba(128,128,128,.3);border-radius:10px;padding:10px 12px">
                <div style="font-size:.7rem;opacity:.65;text-transform:uppercase;letter-spacing:.05em">{{ $label }}</div>
                <div style="font-weight:700;word-break:break-all">{{ $val }}</div>
            </div>
        @endforeach
    </div>

    @forelse($record->documents as $d)
        <div style="border:1px solid rgba(128,128,128,.3);border-radius:12px;overflow:hidden">
            @if(str_starts_with($d->mime, 'image/'))
                <a href="{{ route('kyc.document', $d->id) }}" target="_blank"><img src="{{ route('kyc.document', $d->id) }}" loading="lazy" alt="" style="width:100%;max-height:340px;object-fit:contain;background:rgba(128,128,128,.12);display:block"></a>
            @endif
            <div style="display:flex;justify-content:space-between;gap:8px;padding:8px 12px;font-size:.85rem">
                <span><strong>{{ __('kyc::messages.t_' . $d->type) }}</strong> <small style="opacity:.7">({{ number_format($d->size / 1024) }} KB · {{ $d->mime }})</small></span>
                <a href="{{ route('kyc.document', $d->id) }}" target="_blank" style="text-decoration:underline">Open (logged)</a>
            </div>
        </div>
    @empty
        <p>No documents.</p>
    @endforelse
    @if($record->reason)<p><strong>Reason:</strong> {{ $record->reason }}</p>@endif
</div>
