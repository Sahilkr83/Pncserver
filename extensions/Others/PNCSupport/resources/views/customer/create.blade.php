<div class="pncs" x-data="{!! trim(view('pncsupport::partials.editor-data')->render()) !!}">
    @include('pncsupport::partials.styles')

    <div class="pncs-head">
        <div>
            <h1 class="pncs-h1">Open a new ticket</h1>
            <p class="pncs-mu" style="margin:2px 0 0">Tell us what you need. The more detail, the faster we can help.</p>
        </div>
        <a href="{{ route('pncsupport.index') }}" wire:navigate class="pncs-btn">Back to tickets</a>
    </div>

    <form wire:submit="create" class="pncs-card" style="display:grid;gap:14px;max-width:820px">
        <div>
            <label class="pncs-label" for="pncs-subject">Subject</label>
            <input id="pncs-subject" class="pncs-in" type="text" maxlength="150" wire:model="subject" placeholder="Short summary of the problem">
            @error('subject')<div class="pncs-err">{{ $message }}</div>@enderror
        </div>

        <div class="pncs-two">
            <div>
                <label class="pncs-label" for="pncs-dept">Department</label>
                <select id="pncs-dept" class="pncs-in" wire:model="departmentId">
                    <option value="">Select a department</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                    @endforeach
                </select>
                @error('departmentId')<div class="pncs-err">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="pncs-label" for="pncs-prio">Priority</label>
                <select id="pncs-prio" class="pncs-in" wire:model="priorityId">
                    @foreach ($priorities as $p)
                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </select>
                @error('priorityId')<div class="pncs-err">{{ $message }}</div>@enderror
            </div>
        </div>

        <div>
            <label class="pncs-label" for="pncs-service">Related service <span class="pncs-mu">(optional)</span></label>
            <select id="pncs-service" class="pncs-in" wire:model="serviceId">
                <option value="">None</option>
                @foreach ($services as $svc)
                    <option value="{{ $svc->id }}">{{ $svc->product?->name ?? 'Service' }} (#{{ $svc->id }}, {{ ucfirst((string) $svc->status) }})</option>
                @endforeach
            </select>
            @error('serviceId')<div class="pncs-err">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="pncs-label" for="pncs-msg">Description</label>
            @include('pncsupport::partials.toolbar')
            <textarea id="pncs-msg" x-ref="ta" class="pncs-in" wire:model="message" placeholder="Describe the issue. Markdown is supported."></textarea>
            @error('message')<div class="pncs-err">{{ $message }}</div>@enderror
        </div>

        @include('pncsupport::partials.dropzone', ['target' => 'newUploads'])

        <div style="display:flex;gap:8px;justify-content:flex-end">
            <a href="{{ route('pncsupport.index') }}" wire:navigate class="pncs-btn">Cancel</a>
            <button type="submit" class="pncs-btn pncs-btn-primary" wire:loading.attr="disabled" wire:target="create,newUploads">
                <span wire:loading.remove wire:target="create">Submit ticket</span>
                <span wire:loading wire:target="create">Sending…</span>
            </button>
        </div>
    </form>

</div>
