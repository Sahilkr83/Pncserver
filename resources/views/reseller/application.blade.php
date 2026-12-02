<div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">
    @php
        $program = $settings->configuration;
        $money = fn ($minor) => '₹' . number_format($minor / 100, $minor % 100 ? 2 : 0);
        $area = 'rounded-lg border border-neutral bg-background-secondary p-4 sm:p-6 space-y-4';
        $status = $account?->status ?? $application?->status;
    @endphp
    <header class="{{ $area }} border-l-4 border-l-primary sm:p-8">
        <h1 class="page-title">{{ $program['title'] }}</h1>
        <p class="normal-text text-base/80 whitespace-pre-line">{{ $program['description'] }}</p>
        <ul class="grid gap-2 md:grid-cols-2">
            @foreach (preg_split('/\R/u', $program['benefits'], -1, PREG_SPLIT_NO_EMPTY) as $benefit)
                <li class="flex items-start gap-2">
                    <span aria-hidden="true" class="font-bold text-primary">✓</span>{{ $benefit }}
                </li>
            @endforeach
        </ul>
        @if ($status)
            <span class="inline-flex rounded-md border border-neutral px-3 py-1 text-sm" role="status">{{ __('reseller.status.' . $status) }}</span>
        @endif
    </header>

    @if (session('reseller_success'))
        <p class="{{ $area }}" role="status">{{ session('reseller_success') }}</p>
    @endif
    @foreach (['application', 'service_id', 'answers'] as $key)
        @error($key) <p role="alert" class="text-red-500">{{ $message }}</p> @enderror
    @endforeach

    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div class="space-y-6 min-w-0">
            @if ($application)
                <section class="{{ $area }}">
                    <h2 class="text-xl font-semibold">{{ __('reseller.menu.application') }}</h2>
                    <p class="break-words">{{ $application->reference }} · {{ $application->created_at->format('Y-m-d H:i') }}</p>
                    <p>{{ __('reseller.status.' . $application->status) }} · {{ $application->machine_label }}</p>
                    <details>
                        <summary class="cursor-pointer font-medium">{{ __('reseller.answers') }}</summary>
                        @include('reseller.answers')
                    </details>
                    <details>
                        <summary class="cursor-pointer font-medium">{{ __('reseller.terms') }} ({{ $application->terms_version }})</summary>
                        <p class="whitespace-pre-wrap break-words">{{ $application->terms }}</p>
                    </details>
                    <h3 class="text-lg font-semibold">{{ __('reseller.timeline') }}</h3>
                    <ol class="space-y-3 border-l border-neutral pl-4">
                        @foreach ($application->events as $event)
                            <li>
                                <p class="font-medium">{{ __('reseller.events.' . $event->action) }}</p>
                                <time class="text-sm text-base/80" datetime="{{ $event->created_at->toAtomString() }}">{{ $event->created_at->format('Y-m-d H:i') }}</time>
                                @if ($event->message)<p class="whitespace-pre-wrap break-words">{{ $event->message }}</p>@endif
                            </li>
                        @endforeach
                    </ol>
                    @if ($application->status === 'needs_information')
                        <form wire:submit="respond" class="space-y-2">
                            <label for="reseller-response" class="font-medium">{{ __('reseller.response') }}</label>
                            <textarea id="reseller-response" required maxlength="4000" wire:model="message" class="form-input w-full rounded-lg border border-neutral bg-background px-3 py-2"></textarea>
                            @error('message') <p role="alert" class="text-red-500">{{ $message }}</p> @enderror
                            <button type="submit" wire:loading.attr="disabled" wire:target="respond" class="rounded-lg bg-primary px-4 py-2 text-white">{{ __('reseller.send_response') }}</button>
                        </form>
                    @endif
                    @if (in_array($application->status, \App\ResellerCore\Application::OPEN, true))
                        <button type="button" wire:click="withdraw" wire:confirm="{{ __('reseller.confirm_withdraw') }}" wire:loading.attr="disabled" class="rounded-lg border border-neutral px-4 py-2">{{ __('reseller.withdraw') }}</button>
                    @endif
                </section>
            @endif

            @if ($canApply)
                <section class="{{ $area }}">
                    <h2 class="text-xl font-semibold">{{ __('reseller.apply') }}</h2>
                    @if (!$settings->activeForm)
                        <p role="status">{{ __('reseller.form_unavailable') }}</p>
                    @else
                        <div @if($queueToken || $queuePosition) wire:poll.5s="refreshQueue" @endif class="space-y-3">
                            @error('queue') <p role="alert" class="text-warning">{{ $message }}</p> @enderror
                            @if ($requiresDocuments)
                                <p role="status">{{ __('reseller.queue.documents_unavailable') }}</p>
                            @elseif ($queueToken)
                                <p role="status">
                                    {{ __('reseller.queue.active') }}
                                    <time wire:key="reseller-expiry-{{ $queueExpiry }}" datetime="{{ gmdate(DATE_ATOM, $queueExpiry) }}"
                                        x-data="{ expiry: {{ $queueExpiry }}, now: Math.floor(Date.now() / 1000) }"
                                        x-init="setTimeout(function tick() { if (!$el.isConnected) return; now = Math.floor(Date.now() / 1000); setTimeout(tick, 1000) }, 1000)"
                                        x-text="Math.max(0, Math.ceil((expiry - now) / 60)) + ' min'">
                                        {{ gmdate('H:i', $queueExpiry) }} UTC
                                    </time>
                                </p>
                            @elseif ($queuePosition)
                                <p role="status">{{ __('reseller.queue.waiting', ['position' => $queuePosition]) }}</p>
                            @elseif ($eligibleToJoin)
                                <button type="button" wire:click="joinQueue" wire:loading.attr="disabled" wire:target="joinQueue"
                                    class="rounded-lg bg-primary px-4 py-2 text-white">{{ __('reseller.queue.join') }}</button>
                            @endif
                            @if ($queueToken || $queuePosition)
                                <button type="button" wire:click="leaveQueue" wire:loading.attr="disabled" wire:target="leaveQueue"
                                    class="rounded-lg border border-neutral px-4 py-2">{{ __('reseller.queue.leave') }}</button>
                            @endif
                        </div>
                        <p class="{{ $canSubmit ? 'text-base/80' : 'rounded-lg border border-warning p-3 text-warning' }}" id="reseller-form-status" role="status">
                            {{ $eligibleToJoin ? __('reseller.eligible') : __('reseller.ineligible') . ' ' . __('reseller.form_preview') }}
                        </p>
                        <form wire:submit="submit" @if($canSubmit) wire:change="saveDraft" @endif aria-describedby="reseller-form-status" class="space-y-4">
                            <details id="reseller-current-terms">
                                <summary class="cursor-pointer font-semibold">{{ __('reseller.terms') }} ({{ $settings->terms_version }})</summary>
                                <p class="whitespace-pre-wrap break-words">{{ $program['terms'] }}</p>
                            </details>
                            <fieldset @disabled(!$canSubmit) class="min-w-0 space-y-4">
                                <div class="space-y-2">
                                    <label for="reseller-machine" class="font-medium">{{ __('reseller.machine') }}</label>
                                    <select required id="reseller-machine" @if($canSubmit) wire:model="serviceId" @endif class="form-select w-full rounded-lg border border-neutral bg-background px-3 py-2">
                                        <option value="">{{ __('reseller.select') }}</option>
                                        @foreach ($machines as $machine)
                                            <option value="{{ $machine->id }}">{{ $machine->baseLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('serviceId') <p role="alert" class="text-red-500">{{ $message }}</p> @enderror
                                </div>
                                @include('reseller.fields', ['fields' => $settings->activeForm->fields, 'preview' => !$canSubmit])
                                <label class="flex items-start gap-2">
                                    <input type="checkbox" class="form-checkbox" required @if($canSubmit) wire:model="accepted" @endif>
                                    {{ __('reseller.accept') }}
                                </label>
                                @error('accepted') <p role="alert" class="text-red-500">{{ $message }}</p> @enderror
                            </fieldset>
                            @if ($canSubmit)
                                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" wire:target="saveDraft"
                                    class="rounded-lg border border-neutral px-4 py-2">{{ __('reseller.queue.save_draft') }}</button>
                            @endif
                            <button id="reseller-submit" type="submit" @disabled(!$canSubmit) wire:loading.attr="disabled" wire:target="submit" class="rounded-lg bg-primary px-4 py-2 font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">
                                <span wire:loading.remove wire:target="submit">{{ __('reseller.submit') }}</span>
                                <span wire:loading wire:target="submit">{{ __('reseller.submitting') }}</span>
                            </button>
                        </form>
                    @endif
                </section>
            @elseif (!$account && (!$application || in_array($application->status, ['rejected', 'withdrawn'], true)))
                <p class="{{ $area }}">{{ __('reseller.unavailable') }}</p>
            @endif
        </div>
        <aside class="min-w-0 space-y-6">
            @if (!$account)
                <section class="{{ $area }}" aria-labelledby="reseller-checklist">
                    <h2 id="reseller-checklist" class="text-xl font-semibold">{{ __('reseller.checklist.title') }}</h2>
                    @php
                        $checks = [
                            [true, __('reseller.checklist.registered'), null],
                            [$program['enabled'], __('reseller.checklist.open'), __('reseller.checklist.closed')],
                            [(bool) $settings->activeForm, __('reseller.checklist.published'), __('reseller.form_unavailable')],
                        ];
                        $checks[] = [$ownsEligibleProduct, __('reseller.checklist.ownership'), __('reseller.checklist.ownership_missing')];
                        $checks[] = [$machines->isNotEmpty(), __('reseller.checklist.allocation'),
                            $ownsEligibleProduct && !$ownsActiveEligibleService ? __('reseller.checklist.service_inactive') : __('reseller.checklist.allocation_missing')];
                        $checks[] = [$machines->count() >= $minimum, __('reseller.checklist.minimum', ['count' => $machines->count(), 'minimum' => $minimum]), null];
                    @endphp
                    <ul class="space-y-3">
                        @foreach ($checks as [$satisfied, $label, $detail])
                            <li class="flex items-start gap-2">
                                <span class="font-bold {{ $satisfied ? 'text-success' : 'text-warning' }}" aria-hidden="true">{{ $satisfied ? '✓' : '⚠' }}</span>
                                <div>
                                    <span class="sr-only">{{ __($satisfied ? 'reseller.checklist.met' : 'reseller.checklist.missing') }} </span>
                                    <p class="font-medium">{{ $label }}</p>
                                    @if (!$satisfied && $detail)<p class="text-sm text-base/80">{{ $detail }}</p>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            <section class="{{ $area }}">
                <h2 class="font-semibold">{{ __('reseller.funding') }}</h2>
                <p class="text-2xl font-bold">{{ $money($account?->funding_minor ?? $application?->funding_minor ?? $program['funding_minor']) }}</p>
                <p>{{ __('reseller.funding_description') }}</p>
                @if ($account?->status === 'pending_activation') <p>{{ __('reseller.activation_later') }}</p> @endif
                @if ($account?->status === 'suspended') <p>{{ __('reseller.suspension') }}</p> @endif
            </section>
            @if (!$canApply || !$settings->activeForm)
                <section class="{{ $area }}">
                    <details>
                        <summary class="cursor-pointer font-semibold">{{ __('reseller.terms') }} ({{ $settings->terms_version }})</summary>
                        <p class="whitespace-pre-wrap break-words">{{ $program['terms'] }}</p>
                    </details>
                </section>
            @endif
            <section class="{{ $area }}">
                <h2 class="font-semibold">{{ __('reseller.history') }}</h2>
                <ul class="space-y-2">
                    @forelse ($history as $entry)
                        <li><a wire:navigate class="text-primary underline" href="{{ route('reseller.show', $entry->reference) }}">{{ $entry->created_at->format('Y-m-d') }} · {{ __('reseller.status.' . $entry->status) }}</a></li>
                    @empty
                        <li>{{ __('reseller.empty') }}</li>
                    @endforelse
                </ul>
                {{ $history->links() }}
            </section>
        </aside>
    </div>
    <section class="{{ $area }}" aria-labelledby="reseller-products">
        <h2 id="reseller-products" class="text-xl font-semibold">{{ __('reseller.products.title') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($publicProducts as $product)
                <article class="flex h-full flex-col gap-3 rounded-lg border border-neutral bg-background p-4">
                    <div>
                        <p class="text-sm text-base/80">{{ $product->category->name }}</p>
                        <h3 class="text-lg font-semibold">{{ $product->name }}</h3>
                    </div>
                    <p class="whitespace-pre-line break-words">{{ trim(html_entity_decode(strip_tags(str_ireplace(['</p>', '</li>', '<br>', '<br/>', '<br />'], "
", $product->description ?? '')))) }}</p>
                    <div class="flex items-baseline gap-2">
                        <span class="text-sm">{{ __('reseller.products.from') }}</span>
                        @if (config('settings.theme') === 'citadel' && function_exists('citadel_product_sale'))
                            <x-dynamic-component component="product-price" :product="$product" price-class="text-lg font-semibold" />
                        @else
                            <span class="text-lg font-semibold">{{ $product->price()->formatted->price }}</span>
                        @endif
                    </div>
                    <a class="mt-auto font-semibold text-primary underline" wire:navigate href="{{ route('products.show', ['category' => $product->category, 'product' => $product->slug]) }}">
                        {{ __('reseller.products.view') }}
                    </a>
                </article>
            @empty
                <p>{{ __('reseller.products.empty') }}
                    @if (!config('settings.tickets_disabled'))
                        <a class="text-primary underline" wire:navigate href="{{ route('tickets.create') }}">{{ __('reseller.products.support') }}</a>
                    @endif
                </p>
            @endforelse
        </div>
    </section>
</div>
