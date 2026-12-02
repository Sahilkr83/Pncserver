@php
    $mainDomains = collect($domains)->filter(fn ($x) => empty($x['sub']) && empty($x['alias_of']));
    $verifyNeeded = !empty($caps['verification_required']);
@endphp
<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Add a domain</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
        <div>
            <label class="text-xs text-muted">Domain</label>
            <input type="text" wire:model="domainName" placeholder="example.com" class="{{ $input }}" />
        </div>
        <div>
            <label class="text-xs text-muted">Folder (optional)</label>
            <input type="text" wire:model="domainRoot" placeholder="public_html/example.com" class="{{ $input }}" />
        </div>
        <div class="flex gap-2">
            <x-button.primary class="!w-fit" type="button" wire:click="addDomain" wire:loading.attr="disabled" wire:target="addDomain">Add domain</x-button.primary>
            @if ($verifyNeeded)
                <x-button.secondary class="!w-fit" type="button" wire:click="showVerification" wire:loading.attr="disabled" wire:target="showVerification">Ownership record</x-button.secondary>
            @endif
        </div>
    </div>
    @if ($verifyNeeded && $verifyInfo !== [])
        <div class="{{ $box }} text-sm">
            To prove you own <span class="font-mono">{{ $domainName }}</span>, add this DNS record, wait a few minutes, then press <strong>Add domain</strong>:
            <div class="font-mono mt-2 break-all">TXT &nbsp; {{ $verifyInfo['name'] ?? '' }} &nbsp; {{ $verifyInfo['value'] ?? '' }}</div>
            <div class="mt-1">Status: {{ !empty($verifyInfo['verified']) ? 'verified ✓' : 'not found yet' }}</div>
        </div>
    @endif
    <p class="text-xs text-muted">
        @if ($serverIp !== '') Point an <strong>A record</strong> for the domain (and <span class="font-mono">www</span>) to <span class="font-mono">{{ $serverIp }}</span>. @endif
        @if ($nameservers !== '') Or use the nameservers: <span class="font-mono">{{ $nameservers }}</span>. @endif
        SSL can be issued once the domain points here.
    </p>
</div>

@if ($limits['aliases'] > 0 && $mainDomains->isNotEmpty())
    <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Add a domain alias</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div><label class="text-xs text-muted">Alias domain</label><input type="text" wire:model="aliasName" placeholder="example.net" class="{{ $input }}" /></div>
            <div>
                <label class="text-xs text-muted">Shows the website of</label>
                <select wire:model="aliasTarget" class="{{ $input }}">@foreach ($mainDomains as $x)<option value="{{ $x['domain'] }}">{{ $x['domain'] }}</option>@endforeach</select>
            </div>
            <x-button.primary class="!w-fit" type="button" wire:click="addAlias" wire:loading.attr="disabled" wire:target="addAlias">Add alias</x-button.primary>
        </div>
        <p class="text-xs text-muted">An alias serves exactly the same files as the main domain. Aliases used: {{ collect($domains)->filter(fn ($x) => !empty($x['alias_of']))->count() }} of {{ $limits['aliases'] }}. Each alias gets its own SSL certificate.</p>
    </div>
@endif

@if ($limits['subdomains'] > 0 && $subParent !== '')
    <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Add a subdomain</h2>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">Name</label>
                <input type="text" wire:model="subLabel" placeholder="blog" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">Domain</label>
                <select wire:model="subParent" class="{{ $input }}">
                    @foreach ($mainDomains as $x)
                        <option value="{{ $x['domain'] }}">.{{ $x['domain'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-muted">Folder (optional)</label>
                <input type="text" wire:model="subRoot" placeholder="public_html/blog.example.com" class="{{ $input }}" />
            </div>
            <x-button.primary class="!w-fit" type="button" wire:click="addSubdomain" wire:loading.attr="disabled" wire:target="addSubdomain">Add subdomain</x-button.primary>
        </div>
        <p class="text-xs text-muted">
            Subdomains used: {{ collect($domains)->filter(fn ($x) => !empty($x['sub']))->count() }} of {{ $limits['subdomains'] }}.
            Point an A record for <span class="font-mono">name.domain</span> to {{ $serverIp !== '' ? $serverIp : 'the server IP' }}.
        </p>
    </div>
@endif

@if ($domainCheck !== [])
    <div class="card p-5 text-sm" style="{{ $cardStyle }}">
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-semibold">DNS check for <span class="font-mono">{{ $domainCheck['domain'] ?? '' }}</span></h2>
        </div>
        <ul class="flex flex-col gap-1">
            <li>{{ !empty($domainCheck['points_here']) ? '✅' : '⚠️' }} A record: <span class="font-mono">{{ implode(', ', $domainCheck['a'] ?? []) ?: 'none found' }}</span>
                @if (empty($domainCheck['points_here'])) <span class="text-muted">— should be {{ implode(', ', $domainCheck['server_ips'] ?? []) }}</span> @endif</li>
            <li>{{ !empty($domainCheck['www_points_here']) ? '✅' : '⚠️' }} www: <span class="font-mono">{{ implode(', ', $domainCheck['www'] ?? []) ?: 'none found' }}</span></li>
            @if (!empty($domainCheck['ns'])) <li>Nameservers: <span class="font-mono">{{ implode(', ', $domainCheck['ns']) }}</span></li> @endif
            @if (!empty($domainCheck['verify']['verified'])) <li>✅ Ownership record found</li> @endif
        </ul>
        <p class="text-xs text-muted mt-2">DNS changes can take up to a few hours to be visible everywhere.</p>
    </div>
@endif

@if ($manageDomain !== null)
    <div class="card p-5 flex flex-col gap-6" style="{{ $cardStyle }}">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">Manage <span class="font-mono">{{ $manageDomain }}</span></h2>
            <x-button.secondary class="!w-fit" type="button" wire:click="closeManage">Close</x-button.secondary>
        </div>

        <div class="flex flex-col gap-3">
            <h3 class="font-medium text-sm">Website folder</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <div class="md:col-span-2"><input type="text" wire:model="newDocroot" class="{{ $input }} font-mono" placeholder="public_html/example.com" /></div>
                <x-button.secondary class="!w-fit" type="button" wire:click="saveDocroot" wire:loading.attr="disabled" wire:target="saveDocroot">Change folder</x-button.secondary>
            </div>
            <p class="text-xs text-muted">The folder is created if it does not exist. Aliases of this domain follow it.</p>
        </div>

        <div class="flex flex-col gap-3 border-t border-neutral pt-5">
            <h3 class="font-medium text-sm">Redirect</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <div class="md:col-span-2">
                    <label class="text-xs text-muted">Send visitors to (leave empty for no redirect)</label>
                    <input type="text" wire:model="redirectUrl" placeholder="https://new-site.com" class="{{ $input }}" />
                </div>
                <div>
                    <label class="text-xs text-muted">Type</label>
                    <select wire:model="redirectCode" class="{{ $input }}">
                        <option value="301">301 – permanent</option>
                        <option value="302">302 – temporary</option>
                    </select>
                </div>
            </div>
            <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="redirectKeep" /> Keep the page path (example.com/a → target/a)</label>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveRedirect" wire:loading.attr="disabled" wire:target="saveRedirect">Save redirect</x-button.primary></div>
            <p class="text-xs text-muted">While a redirect is active, this domain no longer serves its own website.</p>
        </div>

        <div class="flex flex-col gap-3 border-t border-neutral pt-5">
            <h3 class="font-medium text-sm">Custom error pages</h3>
            <p class="text-xs text-muted">File paths are relative to this domain's folder (<span class="font-mono">{{ collect($domains)->firstWhere('domain', $manageDomain)['docroot'] ?? '' }}</span>). Leave a field empty to use the default page.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div><label class="text-xs text-muted">403 Forbidden</label><input type="text" wire:model="err403" placeholder="errors/403.html" class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">404 Not found</label><input type="text" wire:model="err404" placeholder="errors/404.html" class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">500 / 502 / 503 / 504</label><input type="text" wire:model="err500" placeholder="errors/500.html" class="{{ $input }}" /></div>
            </div>
            <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="errCreate" /> Create a simple template if the file does not exist yet</label>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveErrorPages" wire:loading.attr="disabled" wire:target="saveErrorPages">Save error pages</x-button.primary></div>
        </div>

        <div class="flex flex-col gap-3 border-t border-neutral pt-5">
            <h3 class="font-medium text-sm">Maintenance mode</h3>
            <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="maintOn" /> Show a maintenance page to visitors (HTTP 503) instead of the website</label>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div><label class="text-xs text-muted">Message (optional)</label><input type="text" wire:model="maintMsg" placeholder="We will be back at 5 pm." class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">These IP addresses still see the real website (one per line, e.g. yours)</label><textarea wire:model="maintAllow" rows="2" class="{{ $input }} font-mono"></textarea></div>
            </div>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveMaintenance" wire:loading.attr="disabled" wire:target="saveMaintenance">Save maintenance setting</x-button.primary></div>
        </div>

        <div class="flex flex-col gap-3 border-t border-neutral pt-5">
            <h3 class="font-medium text-sm">Web rules</h3>
            <p class="text-xs text-muted"><strong>Redirects</strong> (exact page, e.g. /old-page → /new-page or a full https:// address)</p>
            @foreach ($webRedirects as $i => $r)
                <div class="grid grid-cols-1 md:grid-cols-5 gap-2" wire:key="wr-{{ $i }}">
                    <input type="text" wire:model="webRedirects.{{ $i }}.from" placeholder="/old-page" class="{{ $input }} font-mono md:col-span-2" />
                    <input type="text" wire:model="webRedirects.{{ $i }}.to" placeholder="/new-page" class="{{ $input }} font-mono md:col-span-2" />
                    <select wire:model="webRedirects.{{ $i }}.code" class="{{ $input }}"><option value="301">301 permanent</option><option value="302">302 temporary</option></select>
                </div>
            @endforeach
            <div><button type="button" class="text-primary-600 text-sm cursor-pointer" wire:click="addRedirectRow">+ Add a redirect</button></div>
            <p class="text-xs text-muted mt-2"><strong>Security headers</strong></p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-1 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="hdFrame" /> X-Frame-Options: SAMEORIGIN (no embedding by other sites)</label>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="hdNosniff" /> X-Content-Type-Options: nosniff</label>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="hdReferrer" /> Referrer-Policy: strict-origin-when-cross-origin</label>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="hdHsts" /> HSTS for one year (only with SSL — browsers will refuse plain HTTP)</label>
            </div>
            <div class="md:w-1/3"><label class="text-xs text-muted">Browser caching for images, CSS, JS, fonts and media (days, 0 = off)</label><input type="number" min="0" max="365" wire:model="webCacheDays" class="{{ $input }}" /></div>
            <p class="text-xs text-muted mt-2"><strong>File types</strong> (extra file extensions and the content type the server should send)</p>
            @foreach ($webMime as $i => $r)
                <div class="grid grid-cols-2 gap-2" wire:key="wm-{{ $i }}">
                    <input type="text" wire:model="webMime.{{ $i }}.ext" placeholder="webmanifest" class="{{ $input }} font-mono" />
                    <input type="text" wire:model="webMime.{{ $i }}.type" placeholder="application/manifest+json" class="{{ $input }} font-mono" />
                </div>
            @endforeach
            <div><button type="button" class="text-primary-600 text-sm cursor-pointer" wire:click="addMimeRow">+ Add a file type</button></div>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveWebRules" wire:loading.attr="disabled" wire:target="saveWebRules">Save web rules</x-button.primary></div>
            <p class="text-xs text-muted">Custom server configuration text is not offered: it could affect other customers. Script file types (php, cgi …) cannot be re-typed.</p>
        </div>

        @php($mgEntry = collect($domains)->firstWhere('domain', $manageDomain))
        @if ($mgEntry && empty($mgEntry['sub']) && empty($mgEntry['alias_of']))
            <div class="flex flex-col gap-3 border-t border-neutral pt-5">
                <h3 class="font-medium text-sm">Wildcard subdomains</h3>
                <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="wildcardOn" /> Any name under this domain (shop.{{ $manageDomain }}, anything.{{ $manageDomain }}) shows this website</label>
                <div><x-button.secondary class="!w-fit" type="button" wire:click="saveWildcard" wire:loading.attr="disabled" wire:target="saveWildcard">Save</x-button.secondary></div>
                <p class="text-xs text-muted">Needs a DNS record <span class="font-mono">*  A  {{ $serverIp !== '' ? $serverIp : 'server IP' }}</span>. Works over HTTP only — a certificate for all names would need DNS validation, which is not available here. Subdomains you add yourself keep their own folder and SSL.</p>
            </div>
        @endif

        <div class="flex flex-col gap-3 border-t border-neutral pt-5">
            <h3 class="font-medium text-sm">PHP values for this domain</h3>
            <p class="text-xs text-muted">Leave a field empty to use your account's PHP settings (PHP tab). Filled fields apply to this domain only. Upload size must not exceed post size.</p>
            <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                <div><label class="text-xs text-muted">memory_limit</label><input type="text" wire:model="dphpMem" placeholder="e.g. 512M" class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">upload_max_filesize</label><input type="text" wire:model="dphpUpload" placeholder="e.g. 128M" class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">post_max_size</label><input type="text" wire:model="dphpPost" placeholder="e.g. 128M" class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">max_execution_time</label><input type="text" wire:model="dphpExec" placeholder="e.g. 120" class="{{ $input }}" /></div>
                <div><label class="text-xs text-muted">max_input_vars</label><input type="text" wire:model="dphpVars" placeholder="e.g. 5000" class="{{ $input }}" /></div>
            </div>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveDomainPhp" wire:loading.attr="disabled" wire:target="saveDomainPhp">Save PHP values</x-button.primary></div>
        </div>

        <div class="flex flex-col gap-3 border-t border-neutral pt-5">
            <h3 class="font-medium text-sm">Access and security</h3>
            <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="secAutoindex" /> Show a file listing for folders that have no index file (directory listing)</label>
            <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="secHotlink" /> Block hotlinking (other sites embedding your images, videos, PDFs and archives)</label>
            <div>
                <label class="text-xs text-muted">Sites that may still embed them (one domain per line)</label>
                <textarea wire:model="secHotlinkAllowed" rows="2" class="{{ $input }} font-mono"></textarea>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="text-xs text-muted">Only allow these IP addresses / ranges (empty = everyone)</label>
                    <textarea wire:model="secIpAllow" rows="3" class="{{ $input }} font-mono" placeholder="203.0.113.7&#10;198.51.100.0/24"></textarea>
                </div>
                <div>
                    <label class="text-xs text-muted">Block these IP addresses / ranges</label>
                    <textarea wire:model="secIpDeny" rows="3" class="{{ $input }} font-mono"></textarea>
                </div>
            </div>
            <div><x-button.primary class="!w-fit" type="button" wire:click="saveSecurity" wire:loading.attr="disabled" wire:target="saveSecurity">Save access settings</x-button.primary></div>
            <p class="text-xs text-muted">Careful: if you list allowed addresses, everyone else (including you, if your address is missing) gets "403 Forbidden". Password-protected folders are in the Security tab.</p>
        </div>
    </div>
@endif

<div class="card overflow-hidden" style="{{ $cardStyle }}">
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr class="text-left text-muted border-b border-neutral">
            <th class="py-2 px-4 font-medium">Domain</th><th class="py-2 px-4 font-medium">Folder</th><th class="py-2 px-4 font-medium">SSL</th><th class="py-2 px-4 font-medium text-right">Actions</th>
        </tr></thead>
        <tbody>
            @forelse ($domains as $d)
                <tr class="border-b border-neutral" wire:key="d-{{ $d['domain'] }}">
                    <td class="py-2 px-4 font-mono">
                        {{ $d['domain'] }}
                        @if (!empty($d['sub'])) <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-background text-muted font-sans">subdomain</span> @endif
                        @if (!empty($d['app'])) <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-background text-muted font-sans">app</span> @endif
                        @if (!empty($d['alias_of'])) <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-background text-muted font-sans">alias of {{ $d['alias_of'] }}</span> @endif
                    </td>
                    <td class="py-2 px-4 font-mono text-muted">
                        @if (!empty($d['redirect']))
                            <span class="font-sans text-warning">{{ $d['redirect']['code'] }} →</span> {{ $d['redirect']['url'] }}
                        @else
                            {{ $d['docroot'] }}
                        @endif
                    </td>
                    <td class="py-2 px-4">
                        @if ($d['ssl']) <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-success/20 text-success">{{ !empty($d['ssl_custom']) ? 'Custom' : 'Active' }}</span>
                        @else <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-background text-muted">None</span> @endif
                    </td>
                    <td class="py-2 px-4 text-right whitespace-nowrap">
                        <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="checkDomain({{ \Illuminate\Support\Js::from($d['domain']) }})" wire:loading.attr="disabled" wire:target="checkDomain">Check DNS</button>
                        <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="openManage({{ \Illuminate\Support\Js::from($d['domain']) }})">Manage</button>
                        @unless ($d['ssl'])
                            <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="issueSsl({{ \Illuminate\Support\Js::from($d['domain']) }})" wire:loading.attr="disabled" wire:target="issueSsl">
                                <span wire:loading.remove wire:target="issueSsl">Issue free SSL</span><span wire:loading wire:target="issueSsl">Working…</span>
                            </button>
                        @endunless
                        <button type="button" class="text-error cursor-pointer"
                            wire:click="removeDomain({{ \Illuminate\Support\Js::from($d['domain']) }})"
                            wire:confirm="Remove {{ $d['domain'] }}? Its mailboxes, aliases and DNS zone are deleted too; your files stay.">Remove</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-muted">No domains yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>
