<x-filament::section>
    <x-slot name="heading">Application history</x-slot>
    <ul class="space-y-3">
        @forelse ($events as $event)
            <li>
                <p>{{ __('reseller.events.' . $event->action) }} · {{ $event->created_at->format('Y-m-d H:i') }} · {{ $event->actor?->email ?? 'System or former user' }}</p>
                @if ($event->message && ($event->customer_visible || auth()->user()->hasPermission('admin.reseller.applications.review') || auth()->user()->hasPermission('admin.reseller.audit.view')))
                    <p class="whitespace-pre-wrap break-words">{{ $event->customer_visible ? 'Customer-facing' : 'Private note' }}: {{ $event->message }}</p>
                @endif
            </li>
        @empty
            <li>No application events yet.</li>
        @endforelse
    </ul>
</x-filament::section>
