@php
    $citadelPtxIcons = [
        'info' => 'ri-information-2-fill',
        'analytics' => 'ri-area-chart-fill',
        'console' => 'ri-terminal-window-fill',
        'files' => 'ri-folder-2-fill',
        'network' => 'ri-global-fill',
        'schedules' => 'ri-time-fill',
        'mods' => 'ri-puzzle-2-fill',
        'plugins' => 'ri-puzzle-2-fill',
        'versions' => 'ri-stack-fill',
        'databases' => 'ri-database-2-fill',
        'backups' => 'ri-download-cloud-fill',
        'settings' => 'ri-settings-2-fill',
        'startup' => 'ri-rocket-2-fill',
        'default' => 'ri-server-fill',
    ];
@endphp
<div id="citadel-ptx-nav" class="hidden lg:block {{ empty($citadelHideQa) ? 'mt-8' : '' }}" data-normal-colors="{{ theme('quick_actions_use_normal_colors') ? '1' : '0' }}" wire:ignore hidden>
    <h3 class="secondary-title mb-6">{{ __('citadel::citadel.services.show.server_management') }}</h3>
    <div class="space-y-4" data-citadel-ptx-links></div>
</div>
<div id="citadel-ptx-icons" wire:ignore hidden>
    @foreach ($citadelPtxIcons as $citadelPtxPage => $citadelPtxIcon)
    <template data-citadel-ptx-icon="{{ $citadelPtxPage }}"><x-dynamic-component :component="citadel_safe_icon($citadelPtxIcon, 'ri-server-fill')" class="size-5" /></template>
    @endforeach
</div>
<style>
    @media (min-width: 1024px) {
        html.citadel-ptx-sidebar #ptxTabs { display: none !important; }
    }
</style>
<script>
    (function () {
        if (window.citadelPtxNav) {
            window.citadelPtxNav();
            return;
        }
        var primary = 'hsl(var(--color-primary))';
        var secondary = 'hsl(var(--color-secondary))';
        var watched = null;
        var tabObserver = null;
        var queued = false;
        var drawn = '';

        function icon(page) {
            var box = document.getElementById('citadel-ptx-icons');
            var tpl = box ? (box.querySelector('template[data-citadel-ptx-icon="' + page + '"]') || box.querySelector('template[data-citadel-ptx-icon="default"]')) : null;
            return tpl ? tpl.content.cloneNode(true) : document.createDocumentFragment();
        }

        function pagesOf(tabs) {
            return Array.prototype.slice.call(tabs.querySelectorAll('a[data-ptx-page]')).map(function (link) {
                return {
                    page: link.getAttribute('data-ptx-page'),
                    href: link.getAttribute('href') || '#',
                    text: (link.textContent || '').trim(),
                    active: link.classList.contains('is-active')
                };
            });
        }

        function link(item, normal) {
            var a = document.createElement('a');
            a.href = item.href;
            a.setAttribute('data-citadel-ptx-page', item.page);
            a.className = 'flex items-center gap-3 transition-all duration-200 group hover:translate-x-1 ' + (normal ? 'normal-text hover:text-base' : 'text-primary');
            if (item.active) {
                a.setAttribute('aria-current', 'page');
                a.style.transform = 'translateX(0.25rem)';
                if (normal) {
                    a.classList.add('text-primary');
                }
            }
            if (!normal) {
                var rest = item.active ? secondary : primary;
                a.style.color = rest;
                a.addEventListener('mouseover', function () {
                    a.style.color = secondary;
                });
                a.addEventListener('mouseout', function () {
                    a.style.color = rest;
                });
            }
            var box = document.createElement('div');
            box.className = 'flex-shrink-0';
            box.appendChild(icon(item.page));
            var span = document.createElement('span');
            span.className = 'normal-text' + (item.active ? ' font-semibold' : '');
            span.textContent = item.text;
            a.appendChild(box);
            a.appendChild(span);
            return a;
        }

        function sync() {
            queued = false;
            var nav = document.getElementById('citadel-ptx-nav');
            var list = nav ? nav.querySelector('[data-citadel-ptx-links]') : null;
            var tabs = document.getElementById('ptxTabs');
            if (tabs !== watched) {
                if (tabObserver) {
                    tabObserver.disconnect();
                    tabObserver = null;
                }
                watched = tabs;
                if (tabs && window.MutationObserver) {
                    tabObserver = new MutationObserver(schedule);
                    tabObserver.observe(tabs, {childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-current']});
                }
            }
            var pages = tabs ? pagesOf(tabs) : [];
            var on = !!list && pages.length > 0;
            document.documentElement.classList.toggle('citadel-ptx-sidebar', on);
            if (!nav || !list) {
                return;
            }
            if (!on) {
                nav.hidden = true;
                list.textContent = '';
                drawn = '';
                return;
            }
            var key = JSON.stringify(pages);
            if (key === drawn && list.firstChild) {
                nav.hidden = false;
                return;
            }
            drawn = key;
            var normal = nav.getAttribute('data-normal-colors') === '1';
            list.textContent = '';
            pages.forEach(function (item) {
                list.appendChild(link(item, normal));
            });
            nav.hidden = false;
        }

        function schedule() {
            if (!queued) {
                queued = true;
                requestAnimationFrame(sync);
            }
        }

        window.citadelPtxNav = schedule;

        document.addEventListener('click', function (event) {
            var a = event.target && event.target.closest ? event.target.closest('a[data-citadel-ptx-page]') : null;
            if (!a || event.ctrlKey || event.metaKey || event.shiftKey || event.button) {
                return;
            }
            var tabs = document.getElementById('ptxTabs');
            var target = tabs ? tabs.querySelector('a[data-ptx-page="' + a.getAttribute('data-citadel-ptx-page') + '"]') : null;
            if (!target) {
                return;
            }
            event.preventDefault();
            target.click();
        });

        if (window.MutationObserver) {
            new MutationObserver(schedule).observe(document.documentElement, {childList: true, subtree: true});
        }
        document.addEventListener('livewire:navigated', schedule);
        schedule();
    })();
</script>
