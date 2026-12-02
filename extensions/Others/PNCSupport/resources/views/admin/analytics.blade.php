<x-filament-panels::page>
    @php extract($this->pncData()); @endphp
    @include('pncsupport::partials.styles')

    <div class="pncs">
        @if (! $ready)
            <div class="pncs-card">The PNC Support tables do not exist yet. Disable and re-enable the extension.</div>
        @else
            <div class="pncs-card" style="display:grid;gap:10px;margin-bottom:16px">
                <div class="pncs-two" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr))">
                    <div><label class="pncs-label">From</label><input type="date" class="pncs-in" wire:model.live="from"></div>
                    <div><label class="pncs-label">To</label><input type="date" class="pncs-in" wire:model.live="until"></div>
                    <div>
                        <label class="pncs-label">Department</label>
                        <select class="pncs-in" wire:model.live="department">
                            <option value="">All departments</option>
                            @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                        </select>
                    </div>
                </div>
                @if ($stats['truncated'])<div class="pncs-small">Showing the first 5000 tickets of this period. Narrow the dates for exact numbers.</div>@endif
            </div>

            <div class="pncs-stats" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
                <div class="pncs-stat"><b>{{ $stats['created'] }}</b><span>Tickets created</span></div>
                <div class="pncs-stat"><b>{{ $stats['resolved'] }}</b><span>Resolved / closed</span></div>
                <div class="pncs-stat"><b>{{ \Paymenter\Extensions\Others\PNCSupport\Services\Analytics::human($stats['first_response']) }}</b><span>Avg first response</span></div>
                <div class="pncs-stat"><b>{{ \Paymenter\Extensions\Others\PNCSupport\Services\Analytics::human($stats['resolution']) }}</b><span>Avg resolution</span></div>
                <div class="pncs-stat"><b>{{ $stats['csat'] !== null ? $stats['csat'] . ' / 5' : '—' }}</b><span>Satisfaction ({{ $stats['csat_count'] }})</span></div>
                <div class="pncs-stat"><b>{{ $stats['sla'] !== null ? $stats['sla'] . '%' : '—' }}</b><span>SLA compliance</span></div>
                <div class="pncs-stat"><b>{{ $stats['backlog'] }}</b><span>Backlog (open now)</span></div>
            </div>

            <div class="pncs-card" style="margin-bottom:16px">
                <h3 class="pncs-h2">Tickets per day <span class="pncs-small">(blue created, green resolved)</span></h3>
                @php $max = max(1, collect($stats['days'])->map(fn ($d) => max($d['created'], $d['resolved']))->max()); @endphp
                <div class="pncs-bars" role="img" aria-label="Tickets created and resolved per day">
                    @foreach ($stats['days'] as $day => $v)
                        <div title="{{ $day }}: {{ $v['created'] }} created, {{ $v['resolved'] }} resolved">
                            <i style="height:{{ round($v['created'] / $max * 100) }}%"></i>
                            <i class="r" style="height:{{ round($v['resolved'] / $max * 100) }}%"></i>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="pncs-grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
                <div class="pncs-card" style="overflow-x:auto">
                    <h3 class="pncs-h2">Staff performance</h3>
                    <table class="pncs-tbl">
                        <thead><tr><th>Staff</th><th>Tickets</th><th>Resolved</th><th>First response</th><th>Rating</th></tr></thead>
                        <tbody>
                            @forelse ($stats['staff'] as $s)
                                <tr><td>{{ $s['name'] }}</td><td>{{ $s['tickets'] }}</td><td>{{ $s['resolved'] }}</td><td>{{ \Paymenter\Extensions\Others\PNCSupport\Services\Analytics::human($s['first_response']) }}</td><td>{{ $s['rating'] ?? '—' }}</td></tr>
                            @empty
                                <tr><td colspan="5" class="pncs-mu">No assigned tickets in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="pncs-card" style="overflow-x:auto">
                    <h3 class="pncs-h2">Department performance</h3>
                    <table class="pncs-tbl">
                        <thead><tr><th>Department</th><th>Tickets</th><th>Resolved</th><th>First response</th><th>Resolution</th></tr></thead>
                        <tbody>
                            @forelse ($stats['departments'] as $d)
                                <tr><td>{{ $d['name'] }}</td><td>{{ $d['tickets'] }}</td><td>{{ $d['resolved'] }}</td><td>{{ \Paymenter\Extensions\Others\PNCSupport\Services\Analytics::human($d['first_response']) }}</td><td>{{ \Paymenter\Extensions\Others\PNCSupport\Services\Analytics::human($d['resolution']) }}</td></tr>
                            @empty
                                <tr><td colspan="5" class="pncs-mu">No tickets in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
