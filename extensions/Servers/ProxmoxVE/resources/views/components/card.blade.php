@props(['title' => null, 'icon' => null, 'action' => null])

<div {{ $attributes->merge(['class' => 'rounded-2xl bg-background-secondary p-5 lg:p-6 shadow-[0_2px_8px_-2px_hsl(var(--color-base)/0.04)] transition-all duration-200 hover:shadow-[0_8px_24px_-4px_hsl(var(--color-base)/0.08)]']) }}>
    @if($title)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                @if($icon)
                    <span class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <x-dynamic-component :component="$icon" class="size-5" />
                    </span>
                @endif
                <h3 class="text-sm font-semibold uppercase tracking-wide text-muted dark:text-white/80">{{ $title }}</h3>
            </div>
            @if($action)
                <div>{!! $action !!}</div>
            @endif
        </div>
    @endif

    {{ $slot }}
</div>
