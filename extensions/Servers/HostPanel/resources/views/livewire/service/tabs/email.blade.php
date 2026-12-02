@if (!($caps['mail_enabled'] ?? false))
    <div class="{{ $box }} text-sm text-muted">E-mail is not enabled on this server.</div>
@elseif ($limits['mailboxes'] === 0 && $limits['forwarders'] === 0)
    <div class="{{ $box }} text-sm text-muted">E-mail accounts are not included in your plan.</div>
@else
    @if ($limits['mailboxes'] > 0)
        <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
            <h2 class="font-semibold">Create an e-mail account</h2>
            @if ($domains === [])
                <p class="text-sm text-muted">Add a domain first, then you can create mailboxes for it.</p>
            @else
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    <div><label class="text-xs text-muted">Name</label><input type="text" wire:model="mailLocal" placeholder="info" class="{{ $input }}" /></div>
                    <div>
                        <label class="text-xs text-muted">Domain</label>
                        <select wire:model="mailDomain" class="{{ $input }}">@foreach ($domains as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
                    </div>
                    <div><label class="text-xs text-muted">Password</label><input type="text" wire:model="mailPassword" autocomplete="off" class="{{ $input }}" /></div>
                    <x-button.primary class="!w-fit" type="button" wire:click="createMailbox" wire:loading.attr="disabled" wire:target="createMailbox">Create</x-button.primary>
                </div>
                <p class="text-xs text-muted">
                    Set the domain's <strong>MX record</strong> to {{ $serverIp !== '' ? $serverIp : 'this server' }}. Use IMAP/SMTP with the full address as username.
                    @if ($webmailUrl !== '') <a class="text-primary-600" href="{{ $webmailUrl }}" target="_blank" rel="noopener">Open webmail</a> @endif
                </p>
            @endif
        </div>
        <div class="card overflow-hidden" style="{{ $cardStyle }}">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-muted border-b border-neutral">
                    <th class="py-2 px-4 font-medium">Address</th><th class="py-2 px-4 font-medium">Mail stored</th><th class="py-2 px-4 font-medium text-right">Actions</th>
                </tr></thead>
                <tbody>
                    @forelse ($mailboxes as $m)
                        <tr class="border-b border-neutral" wire:key="m-{{ $m }}">
                            <td class="py-2 px-4 font-mono">{{ $m }}</td>
                            <td class="py-2 px-4 text-muted">{{ $bytes($mailUsage[$m] ?? 0) }}</td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">
                                <button type="button" class="text-primary-600 cursor-pointer mr-3"
                                    x-on:click="let p = prompt('New password for {{ $m }} (8-64 characters)'); if (p) $wire.changeMailPassword({{ \Illuminate\Support\Js::from($m) }}, p)">Change password</button>
                                @if (!empty($caps['sieve']))
                                    <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="editRules({{ \Illuminate\Support\Js::from($m) }})">Auto-reply &amp; filters</button>
                                @endif
                                <button type="button" class="text-error cursor-pointer"
                                    wire:click="deleteMailbox({{ \Illuminate\Support\Js::from($m) }})"
                                    wire:confirm="Delete {{ $m }} and all its mail?">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 text-center text-muted">No mailboxes yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($rulesFor !== null)
        <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Auto-reply and filters for <span class="font-mono">{{ $rulesFor }}</span></h2>
                <x-button.secondary class="!w-fit" type="button" wire:click="cancelRules">Close</x-button.secondary>
            </div>
            <div class="flex flex-col gap-3">
                <label class="text-sm flex items-center gap-2 font-medium"><input type="checkbox" wire:model.live="arOn" /> Send an automatic reply (vacation message)</label>
                @if ($arOn)
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                        <div class="md:col-span-2"><label class="text-xs text-muted">Subject</label><input type="text" wire:model="arSubject" class="{{ $input }}" /></div>
                        <div><label class="text-xs text-muted">Start date (optional)</label><input type="text" wire:model="arStart" placeholder="2026-12-01" class="{{ $input }}" /></div>
                        <div><label class="text-xs text-muted">End date (optional)</label><input type="text" wire:model="arEnd" placeholder="2026-12-31" class="{{ $input }}" /></div>
                    </div>
                    <div><label class="text-xs text-muted">Message</label><textarea wire:model="arBody" rows="4" class="{{ $input }}"></textarea></div>
                    <div class="md:w-1/4"><label class="text-xs text-muted">Reply to the same sender at most once every … days (1-30)</label><input type="number" min="1" max="30" wire:model="arDays" class="{{ $input }}" /></div>
                @endif
            </div>
            <div class="flex flex-col gap-2 border-t border-neutral pt-4">
                <h3 class="font-medium text-sm">Filters (applied in this order; leave the text empty to skip a row)</h3>
                @foreach ($ruleRows as $i => $row)
                    <div class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end" wire:key="rr-{{ $i }}">
                        <select wire:model="ruleRows.{{ $i }}.field" class="{{ $input }}"><option value="from">From</option><option value="to">To</option><option value="subject">Subject</option></select>
                        <select wire:model="ruleRows.{{ $i }}.op" class="{{ $input }}"><option value="contains">contains</option><option value="is">is exactly</option></select>
                        <input type="text" wire:model="ruleRows.{{ $i }}.value" placeholder="text" class="{{ $input }} md:col-span-2" />
                        <select wire:model.live="ruleRows.{{ $i }}.action" class="{{ $input }}"><option value="folder">Move to folder</option><option value="discard">Delete</option></select>
                        @if (($row['action'] ?? 'folder') === 'folder')
                            <input type="text" wire:model="ruleRows.{{ $i }}.folder" placeholder="Folder name" class="{{ $input }}" />
                        @else
                            <span class="text-xs text-muted">The message is deleted without a trace.</span>
                        @endif
                    </div>
                @endforeach
                <div><button type="button" class="text-primary-600 text-sm cursor-pointer" wire:click="addRuleRow">+ Add a row</button></div>
            </div>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveRules" wire:loading.attr="disabled" wire:target="saveRules">Save rules</x-button.primary></div>
        </div>
    @endif

    @if (($dkimInfo['domains'] ?? []) !== [] && !empty($dkimInfo['ready']))
        <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
            <h2 class="font-semibold">DKIM signing</h2>
            <p class="text-xs text-muted">DKIM adds a digital signature to your outgoing mail so receivers (Gmail, Outlook) can trust it. Turn it on per domain, then make sure the TXT record exists in your DNS.</p>
            @foreach ($dkimInfo['domains'] as $dk)
                <div class="{{ $box }} text-sm" wire:key="dk-{{ $dk['domain'] }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono">{{ $dk['domain'] }}</span>
                        @if ($dk['enabled'])
                            <span class="flex items-center gap-3"><span class="text-success">● signing on</span>
                                <button type="button" class="text-error cursor-pointer" wire:click="disableDkim({{ \Illuminate\Support\Js::from($dk['domain']) }})" wire:confirm="Turn DKIM signing off for this domain?">Turn off</button></span>
                        @else
                            <x-button.secondary class="!w-fit" type="button" wire:click="enableDkim({{ \Illuminate\Support\Js::from($dk['domain']) }})" wire:loading.attr="disabled" wire:target="enableDkim">Turn on</x-button.secondary>
                        @endif
                    </div>
                    @if ($dk['enabled'])
                        @if (($dk['in_dns'] ?? null) === true && !empty($dk['dns_matches']))
                            <p class="text-xs text-success mt-1">✓ The DKIM record is published in your DNS zone on this server.</p>
                        @else
                            <p class="text-xs text-muted mt-2">Add this TXT record at your DNS provider{{ ($dk['in_dns'] ?? null) === false ? ' (or in the DNS tab)' : '' }}:</p>
                            <div class="font-mono text-xs break-all mt-1">{{ $dk['record']['name'] }}.{{ $dk['domain'] }} &nbsp;TXT&nbsp; {{ $dk['record']['value'] }}</div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($forwards !== [] && $domains !== [])
        <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
            <h2 class="font-semibold">Forwarders <span class="text-sm text-muted font-normal">({{ count($forwards['forwards'] ?? []) }} of {{ $forwards['limit'] ?? 0 }})</span></h2>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                <div><label class="text-xs text-muted">Address</label><input type="text" wire:model="fwdLocal" placeholder="sales" class="{{ $input }}" /></div>
                <div>
                    <label class="text-xs text-muted">Domain</label>
                    <select wire:model="fwdDomain" class="{{ $input }}">@foreach ($domains as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
                </div>
                <div><label class="text-xs text-muted">Forward to (up to 5, comma separated)</label><input type="text" wire:model="fwdTo" placeholder="me@example.org, info@example.com" class="{{ $input }}" /></div>
                <x-button.primary class="!w-fit" type="button" wire:click="addForwarder" wire:loading.attr="disabled" wire:target="addForwarder">Save forwarder</x-button.primary>
            </div>
            <p class="text-xs text-muted">Forwarding to outside addresses can make the receiving provider treat mail as spam when the original sender's SPF fails. Prefer a mailbox if you can.</p>
            <table class="w-full text-sm">
                <tbody>
                    @forelse ($forwards['forwards'] ?? [] as $f)
                        <tr class="border-b border-neutral" wire:key="fw-{{ $f['address'] }}">
                            <td class="py-2 pr-3 font-mono break-all">{{ $f['address'] }} <span class="font-sans text-muted">→</span> {{ implode(', ', $f['to']) }}</td>
                            <td class="py-2 text-right"><button type="button" class="text-error cursor-pointer" wire:click="deleteForwarder({{ \Illuminate\Support\Js::from($f['address']) }})" wire:confirm="Delete this forwarder?">Delete</button></td>
                        </tr>
                    @empty
                        <tr><td class="py-3 text-muted">No forwarders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($mailboxes !== [])
            <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
                <h2 class="font-semibold">Catch-all</h2>
                <p class="text-xs text-muted">Mail sent to an address that does not exist on the domain lands in the mailbox you choose. Existing addresses are never affected. Catch-alls attract spam — leave it off unless you need it.</p>
                @foreach ($forwards['catchall'] ?? [] as $dom => $to)
                    <div class="text-sm font-mono">{{ $dom }} → {{ $to }}
                        <button type="button" class="text-error font-sans cursor-pointer ml-2" wire:click="clearCatchAll({{ \Illuminate\Support\Js::from($dom) }})">turn off</button></div>
                @endforeach
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                    <div>
                        <label class="text-xs text-muted">Domain</label>
                        <select wire:model="catchDomain" class="{{ $input }}">@foreach ($domains as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
                    </div>
                    <div>
                        <label class="text-xs text-muted">Deliver to mailbox</label>
                        <select wire:model="catchTo" class="{{ $input }}"><option value="">Choose…</option>@foreach ($mailboxes as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select>
                    </div>
                    <x-button.secondary class="!w-fit" type="button" wire:click="saveCatchAll" wire:loading.attr="disabled" wire:target="saveCatchAll">Set catch-all</x-button.secondary>
                </div>
            </div>
        @endif

        @if ((int) ($caps['api'] ?? 1) >= 8)
            <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">Mail queue</h2>
                    <x-button.secondary class="!w-fit" type="button" wire:click="loadMailQueue" wire:loading.attr="disabled" wire:target="loadMailQueue">Show queue</x-button.secondary>
                </div>
                @if (($mailRate['limit'] ?? 0) > 0)
                    <p class="text-xs text-muted">Sending limit: {{ $mailRate['limit'] }} messages per mailbox per hour. @if (!empty($mailRate['counts'])) In the last hour: @foreach ($mailRate['counts'] as $addr => $n)<span class="font-mono">{{ $addr }}</span> {{ $n }}@if (!$loop->last), @endif @endforeach @endif</p>
                @endif
                @if ($mailQueue !== [])
                    <p class="text-sm">{{ $mailQueue['total'] ?? 0 }} message(s) waiting for your domains.</p>
                    <table class="w-full text-sm">
                        <tbody>
                            @foreach ($mailQueue['queue'] ?? [] as $qm)
                                <tr class="border-b border-neutral align-top" wire:key="q-{{ $qm['id'] }}">
                                    <td class="py-2 pr-3"><div class="font-mono text-xs break-all">{{ $qm['sender'] }} → {{ implode(', ', $qm['recipients']) }}@if ($qm['more'] > 0) +{{ $qm['more'] }} @endif</div>
                                        <div class="text-xs text-muted">{{ $qm['queue'] }} · {{ $when($qm['time']) }} · {{ $bytes($qm['size']) }}@if ($qm['reason']) · {{ $qm['reason'] }}@endif</div></td>
                                    <td class="py-2 text-right whitespace-nowrap">
                                        <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="queueAction({{ \Illuminate\Support\Js::from($qm['id']) }}, 'retry')">Retry now</button>
                                        <button type="button" class="text-error cursor-pointer" wire:click="queueAction({{ \Illuminate\Support\Js::from($qm['id']) }}, 'delete')" wire:confirm="Remove this message from the queue? It will not be delivered.">Delete</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif

        <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Delivery log</h2>
                <x-button.secondary class="!w-fit" type="button" wire:click="loadMailLog" wire:loading.attr="disabled" wire:target="loadMailLog">Show recent mail log</x-button.secondary>
            </div>
            @if ($mailLogLines !== [])
                <pre class="text-xs font-mono overflow-x-auto p-3 rounded-md border border-neutral" style="max-height: 24rem; white-space: pre-wrap; word-break: break-all">{{ implode("\n", $mailLogLines) }}</pre>
            @endif
        </div>
    @endif
@endif
