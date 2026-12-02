            <div>
                @unless($citadelHideQa)
                <h3 class="secondary-title mb-6">{{ __('citadel::citadel.services.quick_actions') }}</h3>
                
                <div class="space-y-4">
                    @php
                        
                        $firstCategory = \App\Models\Category::whereNull('parent_id')
                            ->where(function ($query) {
                                $query->whereHas('children')->orWhereHas('products', function ($query) {
                                    $query->where('hidden', false);
                                });
                            })
                            ->orderBy('sort')
                            ->first();
                    @endphp
                    
                    @if($firstCategory)
                    
                    <a href="{{ route('category.show', ['category' => $firstCategory->slug]) }}" 
                       wire:navigate 
                       class="flex items-center gap-3 transition-all duration-200 group hover:translate-x-1 {{ theme('quick_actions_use_normal_colors') ? 'normal-text hover:text-base' : 'text-primary' }}"
                       @if(!theme('quick_actions_use_normal_colors'))
                       style="color: hsl(var(--color-primary));"
                       onmouseover="this.style.color = 'hsl(var(--color-secondary))'"
                       onmouseout="this.style.color = 'hsl(var(--color-primary))'"
                       @endif>
                        <div class="flex-shrink-0">
                            <x-ri-shopping-cart-fill class="size-5" />
                        </div>
                        <span class="normal-text">{{ __('citadel::citadel.services.order_new_service') }}</span>
                    </a>
                    @endif
                    
                    
                    <a href="{{ route('services') }}" 
                       wire:navigate 
                       class="flex items-center gap-3 transition-all duration-200 group hover:translate-x-1 {{ theme('quick_actions_use_normal_colors') ? 'normal-text hover:text-base' : 'text-primary' }}"
                       @if(!theme('quick_actions_use_normal_colors'))
                       style="color: hsl(var(--color-primary));"
                       onmouseover="this.style.color = 'hsl(var(--color-secondary))'"
                       onmouseout="this.style.color = 'hsl(var(--color-primary))'"
                       @endif>
                        <div class="flex-shrink-0">
                            <x-ri-server-fill class="size-5" />
                        </div>
                        <span class="normal-text">{{ __('citadel::citadel.services.show.view_all_services') }}</span>
                    </a>
                    
                    
                    <a href="/tickets" 
                       wire:navigate 
                       class="flex items-center gap-3 transition-all duration-200 group hover:translate-x-1 {{ theme('quick_actions_use_normal_colors') ? 'normal-text hover:text-base' : 'text-primary' }}"
                       @if(!theme('quick_actions_use_normal_colors'))
                       style="color: hsl(var(--color-primary));"
                       onmouseover="this.style.color = 'hsl(var(--color-secondary))'"
                       onmouseout="this.style.color = 'hsl(var(--color-primary))'"
                       @endif>
                        <div class="flex-shrink-0">
                            <x-ri-lifebuoy-line class="size-5" />
                        </div>
                        <span class="normal-text">{{ __('citadel::citadel.services.contact_support') }}</span>
                    </a>
                </div>
                @endunless

                @if(!empty($citadelPtx))
                    @include('services.partials.ptx-nav')
                @endif

                @if($citadelServiceCards === 'carousel')
                    <div class="hidden lg:block w-full aspect-[10/12] {{ ($citadelHideQa && empty($citadelPtx)) ? '' : 'mt-6' }}">
                        @include('services.category-carousel')
                    </div>
                @elseif($citadelServiceCards === 'cards')
                    <div class="hidden lg:block {{ ($citadelHideQa && empty($citadelPtx)) ? '' : 'mt-6' }} space-y-4">
                        @include('services.category-cards')
                    </div>
                @endif
            </div>
