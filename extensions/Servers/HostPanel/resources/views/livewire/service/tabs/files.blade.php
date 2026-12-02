@if ($editPath !== null)
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold font-mono text-sm break-all">{{ $editPath }}</h2>
            <div class="flex gap-2">
                <x-button.primary class="!w-fit" type="button" wire:click="saveFile" wire:loading.attr="disabled" wire:target="saveFile">Save</x-button.primary>
                <x-button.secondary class="!w-fit" type="button" wire:click="cancelEdit">Close</x-button.secondary>
            </div>
        </div>
        <textarea wire:model="editContent" rows="22" spellcheck="false"
            class="{{ $input }} font-mono" style="min-height: 22rem; white-space: pre; overflow: auto"></textarea>
    </div>
@else
    <div class="card overflow-hidden" style="{{ $cardStyle }}">
        <div class="p-4 border-b border-neutral flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1 text-sm font-mono">
                <button type="button" class="text-primary-600 cursor-pointer" wire:click="openDir('')">home</button>
                @php($acc = '')
                @foreach ($segments as $seg)
                    @php($acc = $acc === '' ? $seg : $acc . '/' . $seg)
                    <span class="text-muted">/</span>
                    <button type="button" class="text-primary-600 cursor-pointer" wire:click="openDir({{ \Illuminate\Support\Js::from($acc) }})">{{ $seg }}</button>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" wire:model="newName" placeholder="new-name" class="{{ $input }}" style="width: 11rem" />
                <x-button.secondary class="!w-fit" type="button" wire:click="makeFolder" wire:loading.attr="disabled" wire:target="makeFolder">New folder</x-button.secondary>
                <x-button.secondary class="!w-fit" type="button" wire:click="makeFile" wire:loading.attr="disabled" wire:target="makeFile">New file</x-button.secondary>
                <x-button.secondary class="!w-fit" type="button" wire:click="toggleTrash">{{ $showTrash ? 'Hide trash' : 'Trash' }}</x-button.secondary>
            </div>
        </div>

        {{-- Search --}}
        <div class="p-4 border-b border-neutral flex flex-wrap items-end gap-3">
            <div><label class="text-xs text-muted">File or folder name contains</label><input type="text" wire:model="searchQ" class="{{ $input }}" style="width: 13rem" /></div>
            <div><label class="text-xs text-muted">Text inside files (up to 1 MB each)</label><input type="text" wire:model="searchContent" class="{{ $input }}" style="width: 13rem" /></div>
            <div>
                <label class="text-xs text-muted">Type</label>
                <select wire:model="searchType" class="{{ $input }}"><option value="any">Any</option><option value="file">Files</option><option value="dir">Folders</option></select>
            </div>
            <x-button.secondary class="!w-fit" type="button" wire:click="searchFiles" wire:loading.attr="disabled" wire:target="searchFiles">Search this folder</x-button.secondary>
            @if ($searchResults !== null)
                <x-button.secondary class="!w-fit" type="button" wire:click="clearSearch">Clear results</x-button.secondary>
            @endif
        </div>

        @if ($searchResults !== null)
            <div class="p-4 border-b border-neutral">
                <h3 class="font-medium text-sm mb-2">{{ count($searchResults) }} result(s)</h3>
                <ul class="text-sm flex flex-col gap-1">
                    @forelse ($searchResults as $r)
                        <li wire:key="sr-{{ md5($r['path']) }}" class="font-mono break-all">
                            <button type="button" class="text-primary-600 cursor-pointer" wire:click="openFound({{ \Illuminate\Support\Js::from($r['path']) }}, {{ \Illuminate\Support\Js::from($r['type']) }})">{{ $r['path'] }}{{ $r['type'] === 'dir' ? '/' : '' }}</button>
                            @if ($r['type'] === 'file') <span class="font-sans text-muted"> · {{ $bytes($r['size']) }}</span> @endif
                        </li>
                    @empty
                        <li class="text-muted">Nothing found.</li>
                    @endforelse
                </ul>
            </div>
        @endif

        {{-- Trash --}}
        @if ($showTrash)
            <div class="p-4 border-b border-neutral">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-medium text-sm">Trash <span class="text-muted font-normal">— deleted items are kept for 30 days and still count against your disk space</span></h3>
                    @if ($trashItems !== [])
                        <button type="button" class="text-error text-sm cursor-pointer" wire:click="purgeTrash('all')" wire:confirm="Empty the trash? This cannot be undone.">Empty trash</button>
                    @endif
                </div>
                <table class="w-full text-sm">
                    <tbody>
                        @forelse ($trashItems as $t)
                            <tr class="border-b border-neutral" wire:key="tr-{{ $t['id'] }}">
                                <td class="py-1.5 pr-3 font-mono break-all">{{ $t['name'] }}{{ $t['type'] === 'dir' ? '/' : '' }} <span class="font-sans text-muted">from /{{ $t['from'] }}</span></td>
                                <td class="py-1.5 pr-3 text-muted whitespace-nowrap">{{ $bytes($t['size']) }} · {{ $when($t['time']) }}</td>
                                <td class="py-1.5 text-right whitespace-nowrap">
                                    <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="restoreTrash({{ \Illuminate\Support\Js::from($t['id']) }})">Restore</button>
                                    <button type="button" class="text-error cursor-pointer" wire:click="purgeTrash({{ \Illuminate\Support\Js::from($t['id']) }})" wire:confirm="Delete permanently?">Delete forever</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-muted">The trash is empty.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Upload (several files at once) --}}
        <div class="p-4 border-b border-neutral flex flex-wrap items-center gap-3">
            <input type="file" wire:model="uploads" multiple class="text-sm" />
            <x-button.primary class="!w-fit" type="button" wire:click="uploadFiles" wire:loading.attr="disabled" wire:target="uploadFiles,uploads">
                <span wire:loading.remove wire:target="uploadFiles,uploads">Upload (up to 20 files, {{ $limits['upload_mb'] }} MB each)</span>
                <span wire:loading wire:target="uploadFiles,uploads">Uploading…</span>
            </x-button.primary>
            @error('uploads') <span class="text-sm text-error">{{ $message }}</span> @enderror
            @error('uploads.*') <span class="text-sm text-error">{{ $message }}</span> @enderror
        </div>

        {{-- Actions for ticked items --}}
        <div class="p-4 border-b border-neutral flex flex-wrap items-end gap-3">
            <span class="text-sm text-muted">With the {{ count($selected) }} ticked item(s):</span>
            <div><label class="text-xs text-muted">Archive name</label><input type="text" wire:model="zipName" class="{{ $input }}" style="width: 10rem" /></div>
            <x-button.secondary class="!w-fit" type="button" wire:click="zipSelected" wire:loading.attr="disabled" wire:target="zipSelected">Compress to ZIP</x-button.secondary>
            <div><label class="text-xs text-muted">Destination folder (empty = home)</label><input type="text" wire:model="destPath" placeholder="public_html/example.com" class="{{ $input }} font-mono" style="width: 15rem" /></div>
            <x-button.secondary class="!w-fit" type="button" wire:click="copySelected" wire:loading.attr="disabled" wire:target="copySelected">Copy</x-button.secondary>
            <x-button.secondary class="!w-fit" type="button" wire:click="moveSelected" wire:loading.attr="disabled" wire:target="moveSelected">Move</x-button.secondary>
            <button type="button" class="text-error text-sm cursor-pointer" wire:click="deleteSelected" wire:confirm="Move the ticked items to the trash?">Delete</button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-muted border-b border-neutral">
                        <th class="py-2 px-4 w-8"></th>
                        <th class="py-2 px-4 font-medium">Name</th>
                        <th class="py-2 px-4 font-medium">Size</th>
                        <th class="py-2 px-4 font-medium">Modified</th>
                        <th class="py-2 px-4 font-medium text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($path !== '')
                        <tr class="border-b border-neutral">
                            <td class="py-2 px-4" colspan="5"><button type="button" class="text-primary-600 cursor-pointer" wire:click="goUp">↑ Up one level</button></td>
                        </tr>
                    @endif
                    @forelse ($entries as $e)
                        <tr class="border-b border-neutral" wire:key="f-{{ md5($e['name']) }}">
                            <td class="py-2 px-4"><input type="checkbox" wire:model="selected" value="{{ $e['name'] }}" /></td>
                            <td class="py-2 px-4 font-mono break-all">
                                @if ($e['type'] === 'dir')
                                    <button type="button" class="text-primary-600 font-semibold cursor-pointer" wire:click="openChild({{ \Illuminate\Support\Js::from($e['name']) }})">{{ $e['name'] }}/</button>
                                @else
                                    {{ $e['name'] }}@if ($e['type'] === 'link') <span class="text-muted">(link)</span>@endif
                                @endif
                            </td>
                            <td class="py-2 px-4 text-muted whitespace-nowrap">{{ $e['type'] === 'file' ? $bytes($e['size']) : '—' }}</td>
                            <td class="py-2 px-4 text-muted whitespace-nowrap">{{ date('Y-m-d H:i', $e['mtime']) }}</td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">
                                @if ($e['type'] === 'dir')
                                    <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="calcSize({{ \Illuminate\Support\Js::from($e['name']) }})">Size</button>
                                @endif
                                @if ($e['type'] === 'file')
                                    @if (str_ends_with(strtolower($e['name']), '.zip'))
                                        <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="unzipEntry({{ \Illuminate\Support\Js::from($e['name']) }})" wire:loading.attr="disabled" wire:target="unzipEntry">Extract</button>
                                    @endif
                                    <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="editFile({{ \Illuminate\Support\Js::from($e['name']) }})">Edit</button>
                                    <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="downloadFile({{ \Illuminate\Support\Js::from($e['name']) }})">Download</button>
                                @endif
                                <button type="button" class="text-primary-600 cursor-pointer mr-3"
                                    x-on:click="let n = prompt('New name', {{ \Illuminate\Support\Js::from($e['name']) }}); if (n && n !== {{ \Illuminate\Support\Js::from($e['name']) }}) $wire.renameEntry({{ \Illuminate\Support\Js::from($e['name']) }}, n)">Rename</button>
                                <button type="button" class="text-error cursor-pointer"
                                    wire:click="deleteEntry({{ \Illuminate\Support\Js::from($e['name']) }})"
                                    wire:confirm="Move {{ $e['name'] }} to the trash? You can restore it for 30 days.">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-muted">This folder is empty.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
