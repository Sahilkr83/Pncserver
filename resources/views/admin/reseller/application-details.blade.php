@php
    $application = $getRecord()->load(['user', 'reviewer', 'form', 'events.actor']);
    $eligible = \App\ResellerCore\Eligibility::forCustomer($application->user_id, \App\ResellerCore\Settings::findOrFail(1)->configuration['products'])->contains('id', $application->service_id);
@endphp
<div class="space-y-4">
    <x-filament::section>
        <x-slot name="heading">{{ $application->reference }}</x-slot>
        <p>{{ $application->user->name }} · {{ $application->user->email }}</p>
        <p>{{ __('reseller.status.' . $application->status) }} · {{ $application->created_at->format('Y-m-d H:i') }}</p>
        <p>Machine: {{ $application->machine_label }} · {{ $eligible ? 'Ownership and eligibility verified' : 'Current ownership or eligibility could not be verified' }}</p>
        <p>Reviewer: {{ $application->reviewer?->email ?? 'Unassigned' }}</p>
        <p>Form version {{ $application->form_version_id }} · Terms version {{ $application->terms_version }}</p>
        <details><summary>Accepted terms</summary><p class="whitespace-pre-wrap">{{ $application->terms }}</p></details>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Submitted answers</x-slot>
        @include('reseller.answers')
    </x-filament::section>
    @include('admin.reseller.history', ['events' => $application->events])
</div>
