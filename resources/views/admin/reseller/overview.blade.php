<x-filament-panels::page>
    @foreach ($groups as $heading => $counts)
        <x-filament::section>
            <x-slot name="heading">{{ $heading }}</x-slot>
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($counts as $label => $count)
                    <div><dt>{{ $label }}</dt><dd class="text-xl font-semibold">{{ $count }}</dd></div>
                @endforeach
            </dl>
        </x-filament::section>
    @endforeach
    <x-filament::section>
        <x-slot name="heading">Recent application activity</x-slot>
        <ul class="space-y-2">
            @forelse ($activity as $event)
                <li>
                    <a href="{{ \App\Admin\Resources\ResellerApplicationResource::getUrl('view', ['record' => $event->application]) }}">
                        {{ $event->application->reference }}
                    </a>
                    · {{ __('reseller.events.' . $event->action) }} · {{ $event->created_at->format('Y-m-d H:i') }}
                </li>
            @empty
                <li>No application activity yet.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-panels::page>
