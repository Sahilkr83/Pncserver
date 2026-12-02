{{-- Needs: $uploads, $uploadErrors, $accept, $maxFiles, $maxMb on the component --}}
<div x-data="{ over: false, up: false, pct: 0 }"
     x-on:livewire-upload-start="up = true; pct = 0"
     x-on:livewire-upload-finish="up = false"
     x-on:livewire-upload-error="up = false"
     x-on:livewire-upload-progress="pct = $event.detail.progress">
    <label class="pncs-drop" :class="{ 'is-over': over }"
           @dragover.prevent="over = true" @dragleave.prevent="over = false"
           @drop.prevent="over = false; $refs.f.files = $event.dataTransfer.files; $refs.f.dispatchEvent(new Event('change', { bubbles: true }))">
        <input type="file" class="sr-only" multiple x-ref="f" wire:model="{{ $target }}" accept="{{ $accept }}">
        <b>Drop files here</b> or tap to choose<br>
        <span class="pncs-small">Up to {{ $maxFiles }} files, {{ rtrim(rtrim(number_format($maxMb, 1), '0'), '.') }} MB each</span>
    </label>

    <div class="pncs-bar" x-show="up" x-cloak><i :style="'width:' + pct + '%'"></i></div>

    @foreach ($uploadErrors as $err)
        <div class="pncs-err">{{ $err }}</div>
    @endforeach
    @error('uploads')<div class="pncs-err">{{ $message }}</div>@enderror

    @if (count($uploads))
        <div class="pncs-att">
            @foreach ($uploads as $i => $file)
                <div class="pncs-chip" wire:key="up-{{ $i }}">
                    @if (\Paymenter\Extensions\Others\PNCSupport\Services\Attachments::isRasterImage($file->getClientOriginalName()) && $file->isPreviewable())
                        <img src="{{ $file->temporaryUrl() }}" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:6px">
                    @endif
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:200px">{{ $file->getClientOriginalName() }}</span>
                    <span class="pncs-small">{{ number_format($file->getSize() / 1024, 0) }} KB</span>
                    <button type="button" wire:click="removeUpload({{ $i }})" aria-label="Remove file" style="border:0;background:none;color:var(--er);cursor:pointer;font-size:16px">×</button>
                </div>
            @endforeach
        </div>
    @endif
</div>
