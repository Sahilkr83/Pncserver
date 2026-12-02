<x-filament-panels::page>
    @if ($active === null)
        <x-filament::section heading="No published application form">
            <p>New customer applications are unavailable until a form is published.</p>
            @if ($canInitialize && auth()->user()->hasPermission('admin.reseller.forms.publish'))
                <x-filament::button type="button" wire:click="initializeDefault" wire:confirm="Publish the default application form?" wire:loading.attr="disabled">
                    Initialize default form
                </x-filament::button>
            @endif
        </x-filament::section>
    @endif
    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        @error('data.fields') <p role="alert">{{ $message }}</p> @enderror
        @error('options') <p role="alert">{{ $message }}</p> @enderror
        @error('options.*') <p role="alert">{{ $message }}</p> @enderror
        <div class="flex flex-wrap gap-2">
            @if (auth()->user()->hasPermission('admin.reseller.forms.manage'))
                <x-filament::button type="submit" wire:loading.attr="disabled">Save draft</x-filament::button>
            @endif
            <x-filament::button type="button" color="gray" wire:click="preview">Preview form</x-filament::button>
            @if (auth()->user()->hasPermission('admin.reseller.forms.publish'))
                <x-filament::button type="button" wire:click="publish" wire:confirm="Publish the saved draft? Unsaved edits will not be published.">Publish saved draft</x-filament::button>
            @endif
        </div>
    </form>

    @if ($previewFields !== null)
        <x-filament::section>
            <x-slot name="heading">Application preview</x-slot>
            <p>Customers must select an eligible machine and accept the current terms.</p>
            <fieldset disabled class="space-y-4">
                @include('reseller.fields', ['fields' => $previewFields, 'preview' => true])
            </fieldset>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Published form history</x-slot>
        <ul class="space-y-3">
            @foreach ($versions as $version)
                <li class="flex flex-wrap items-center gap-3">
                    <span>Version {{ $version->id }} · {{ $version->published_at->format('Y-m-d H:i') }}</span>
                    @if ($version->id === $active) <x-filament::badge>Active</x-filament::badge> @endif
                    <x-filament::button size="sm" color="gray" wire:click="previewVersion({{ $version->id }})">Preview version</x-filament::button>
                    @if (auth()->user()->hasPermission('admin.reseller.forms.manage'))
                        <x-filament::button size="sm" color="gray" wire:click="restore({{ $version->id }})" wire:confirm="Replace the current draft with this version?">Restore as draft</x-filament::button>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $versions->links() }}
    </x-filament::section>
</x-filament-panels::page>
