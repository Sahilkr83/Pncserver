@php $account = $getRecord()->load(['user', 'application.events.actor']); @endphp
<div class="space-y-4">
    <x-filament::section>
        <x-slot name="heading">{{ $account->reference }}</x-slot>
        <p>{{ $account->user->name }} · {{ $account->user->email }}</p>
        <p>{{ $account->application->business_name ?? '—' }}</p>
        <p>{{ __('reseller.status.' . $account->status) }} · Approved {{ $account->created_at->format('Y-m-d H:i') }}</p>
        <p>Activation requirement: ₹{{ number_format($account->funding_minor / 100, 2) }}</p>
        <p>
            Application:
            @if (\App\Admin\Resources\ResellerApplicationResource::canViewAny())
                <a href="{{ \App\Admin\Resources\ResellerApplicationResource::getUrl('view', ['record' => $account->application]) }}">{{ $account->application->reference }}</a>
            @else
                {{ $account->application->reference }}
            @endif
        </p>
    </x-filament::section>
    @include('admin.reseller.history', ['events' => $account->application->events->whereIn('action', ['approved', 'suspended', 'reinstated'])])
</div>
