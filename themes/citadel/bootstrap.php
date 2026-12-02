<?php

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Lang::addNamespace('citadel', __DIR__ . '/lang');



if (! function_exists('citadel_avatar_extensions')) {
    function citadel_avatar_extensions(): array
    {
        return ['webp', 'png', 'jpg', 'jpeg'];
    }
}

if (! function_exists('citadel_custom_avatar_path')) {
    function citadel_custom_avatar_path($user): ?string
    {
        $id = is_object($user) ? ($user->id ?? null) : null;
        if (! $id) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            foreach (citadel_avatar_extensions() as $ext) {
                $path = "citadel/avatars/{$id}.{$ext}";
                if ($disk->exists($path)) {
                    return $path;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }
}

if (! function_exists('citadel_avatar_url')) {
    function citadel_avatar_url($user): string
    {
        if (! is_object($user)) {
            return '';
        }

        static $cache = [];
        $id = $user->id ?? null;
        if ($id !== null && array_key_exists($id, $cache)) {
            return $cache[$id];
        }

        $url = (string) ($user->avatar ?? '');

        $path = citadel_custom_avatar_path($user);
        if ($path !== null) {
            try {
                $disk = Storage::disk('public');
                $url = $disk->url($path) . '?v=' . $disk->lastModified($path);
            } catch (\Throwable $e) {
            }
        }

        if ($id !== null) {
            $cache[$id] = $url;
        }

        return $url;
    }
}

if (! function_exists('citadel_plan_sale')) {
    function citadel_plan_sale($product, $plan): ?array
    {
        if (! $product || ! $plan) {
            return null;
        }

        if (! (bool) theme('sale_enabled', false)) {
            return null;
        }

        $productId = is_object($product) ? ($product->id ?? null) : null;
        if ($productId === null) {
            return null;
        }

        $saleProducts = json_decode((string) theme('sale_products_data', '[]'), true);
        if (! is_array($saleProducts) || ! in_array((int) $productId, array_map('intval', $saleProducts), true)) {
            return null;
        }

        $planName = is_object($plan) ? ($plan->name ?? null) : null;
        if ($planName === null) {
            return null;
        }

        $discounts = json_decode((string) theme('sale_plan_discounts_data', '[]'), true);
        if (! is_array($discounts)) {
            return null;
        }

        $pct = null;
        foreach ($discounts as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (($row['plan_name'] ?? null) === $planName && is_numeric($row['percentage'] ?? null)) {
                $candidate = (float) $row['percentage'];
                if ($candidate > 0 && $candidate < 100) {
                    $pct = $candidate;
                }
                break;
            }
        }

        if ($pct === null) {
            return null;
        }

        try {
            $price = $plan->price();
        } catch (\Throwable $e) {
            return null;
        }

        if (! $price || ! ($price->available ?? false) || ($price->is_free ?? false)) {
            return null;
        }

        $realFloat = (float) $price->price;
        if ($realFloat <= 0) {
            return null;
        }

        $originalFloat = $realFloat / (1 - $pct / 100);
        $savedFloat = $originalFloat - $realFloat;

        $fmtPct = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');

        $format = (string) theme('sale_badge_format', 'percentage_off');
        $badge = match ($format) {
            'save_amount' => 'Save ' . $price->format($savedFloat),
            'save_percentage' => 'Save ' . $fmtPct . '%',
            'amount_off' => $price->format($savedFloat) . ' OFF',
            default => $fmtPct . '% off',
        };

        return [
            'pct' => $pct,
            'real' => $price->formatted->price,
            'original' => $price->format($originalFloat),
            'saved' => $price->format($savedFloat),
            'badge' => $badge,
        ];
    }
}

if (! function_exists('citadel_product_sale')) {
    function citadel_product_sale($product): ?array
    {
        if (! $product) {
            return null;
        }

        if (! (bool) theme('sale_enabled', false)) {
            return null;
        }

        try {
            $plans = $product->availablePlans();
        } catch (\Throwable $e) {
            return null;
        }

        if (! $plans || $plans->isEmpty()) {
            return null;
        }

        $cheapest = null;
        $cheapestFloat = null;
        foreach ($plans as $plan) {
            try {
                $p = $plan->price();
            } catch (\Throwable $e) {
                continue;
            }
            if (! $p || ! ($p->available ?? false) || ($p->is_free ?? false)) {
                continue;
            }
            $f = (float) $p->price;
            if ($cheapestFloat === null || $f < $cheapestFloat) {
                $cheapestFloat = $f;
                $cheapest = $plan;
            }
        }

        if (! $cheapest) {
            return null;
        }

        return citadel_plan_sale($product, $cheapest);
    }
}

if (! function_exists('citadel_term_months')) {

    function citadel_term_months($period, $unit): float
    {
        $p = (float) $period;
        if ($p <= 0) {
            return 0.0;
        }

        return match ((string) $unit) {
            'year'  => $p * 12.0,
            'month' => $p,
            'week'  => $p * (7.0 / 30.0),
            'day'   => $p * (1.0 / 30.0),
            default => 0.0,
        };
    }
}

if (! function_exists('citadel_lowest_term_price')) {
    function citadel_lowest_term_price($product): ?array
    {
        if (! $product) {
            return null;
        }

        try {
            $plans = $product->availablePlans();
        } catch (\Throwable $e) {
            return null;
        }

        if (! $plans || $plans->isEmpty()) {
            return null;
        }

        $entries = [];
        foreach ($plans as $plan) {
            if (($plan->type ?? null) !== 'recurring') {
                continue;
            }

            try {
                $price = $plan->price();
            } catch (\Throwable $e) {
                continue;
            }

            if (! $price || ! ($price->available ?? false) || ($price->is_free ?? false)) {
                continue;
            }

            $amount = (float) $price->price;
            if ($amount <= 0) {
                continue;
            }

            $months = citadel_term_months($plan->billing_period ?? null, $plan->billing_unit ?? null);
            if ($months <= 0) {
                continue;
            }

            $entries[] = [
                'plan' => $plan,
                'price' => $price,
                'amount' => $amount,
                'months' => $months,
                'per_month' => $amount / $months,
            ];
        }

        if (count($entries) < 2) {
            return null;
        }

        $base = $entries[0];
        $best = $entries[0];
        foreach ($entries as $entry) {
            if ($entry['months'] < $base['months']) {
                $base = $entry;
            }
            if ($entry['per_month'] < $best['per_month']) {
                $best = $entry;
            }
        }

        $displayAmount = $best['per_month'] * $base['months'];

        return [
            'amount' => $displayAmount,
            'formatted' => $best['price']->format($displayAmount),
            'plan' => $base['plan'],
        ];
    }
}

if (! function_exists('citadel_safe_icon')) {
    function citadel_safe_icon($name, string $fallback = 'ri-circle-fill'): string
    {
        static $compiler = null;
        static $resolved = [];

        $name = is_string($name) ? trim($name) : '';
        if ($name === '') {
            return $fallback;
        }
        if (isset($resolved[$name])) {
            return $resolved[$name];
        }

        try {
            if ($compiler === null) {
                $blade = app('blade.compiler');
                $compiler = new \Illuminate\View\Compilers\ComponentTagCompiler(
                    $blade->getClassComponentAliases(),
                    $blade->getClassComponentNamespaces(),
                    $blade
                );
            }
        } catch (\Throwable $e) {
            return $name;
        }

        $candidates = array_values(array_unique([
            $name,
            preg_replace('/-(line|fill)-(line|fill)$/', '-$2', $name),
            preg_replace('/-(line|fill)$/', '', $name),
        ]));

        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || $candidate === '') {
                continue;
            }
            try {
                $compiler->componentClass($candidate);
                return $resolved[$name] = $candidate;
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $resolved[$name] = $fallback;
    }
}

if (! function_exists('citadel_service_cards')) {
    function citadel_service_cards(): ?string
    {
        if (! (theme('enable_service_cards') ?? true)) {
            return null;
        }
        $type = theme('service_cards_type') ?? 'carousel';
        if ($type === 'carousel') {
            $json = theme('service_carousel_data');
            $decoded = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : []);
            if (is_array($decoded)) {
                foreach ($decoded as $card) {
                    if (! empty($card['title']) && ! empty($card['background_image'])) {
                        return 'carousel';
                    }
                }
            }
            return null;
        }
        if ($type === 'cards') {
            $json = theme('service_cards_data');
            $decoded = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : []);
            return is_array($decoded) && count($decoded) > 0 ? 'cards' : null;
        }
        return null;
    }
}

if (! function_exists('citadel_profile_menu_default')) {
    function citadel_profile_menu_default(): array
    {
        return [
            ['type' => 'account'],
            ['type' => 'security'],
            ['type' => 'credits'],
            ['type' => 'extensions'],
            ['type' => 'admin'],
            ['type' => 'reseller'],
        ];
    }
}

if (! function_exists('citadel_profile_menu_items')) {
    function citadel_profile_menu_items(string $context = 'dropdown'): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $raw = theme('profile_menu_items_data');
        $config = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($config)) {
            $config = citadel_profile_menu_default();
        }

        // Render the new system link alongside older saved configurations.
        if (! collect($config)->contains(fn ($entry) => is_array($entry) && ($entry['type'] ?? null) === 'reseller')) {
            $config[] = ['type' => 'reseller'];
        }

        $sidebar = $context === 'sidebar';
        $routeUrl = function (string $name): ?string {
            try {
                return \Illuminate\Support\Facades\Route::has($name) ? route($name) : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $text = function (string $key, string $fallback): string {
            $value = __($key);
            return is_string($value) && $value !== $key ? $value : $fallback;
        };
        $routeActive = function (string $pattern): bool {
            try {
                return request()->routeIs($pattern);
            } catch (\Throwable $e) {
                return false;
            }
        };

        $builtins = [
            'reseller' => ['route' => 'reseller.show', 'label' => \App\ResellerCore\ProfileMenu::label($user->id), 'icon' => 'ri-store-2-fill', 'active' => 'reseller.*'],
            'dashboard' => ['route' => 'dashboard', 'label' => $text('citadel::citadel.navigation.navbar.dashboard', 'Dashboard'), 'icon' => 'ri-dashboard-fill', 'active' => 'dashboard'],
            'services' => ['route' => 'services', 'label' => $text('citadel::citadel.navigation.sidebar.services', 'Services'), 'icon' => 'ri-server-fill', 'active' => 'services*'],
            'invoices' => ['route' => 'invoices', 'label' => $text('citadel::citadel.navigation.sidebar.invoices', 'Invoices'), 'icon' => 'ri-bill-fill', 'active' => 'invoices*'],
            'tickets' => ['route' => 'tickets', 'label' => $text('citadel::citadel.navigation.navbar.tickets', 'Tickets'), 'icon' => 'ri-customer-service-fill', 'active' => 'tickets*', 'show' => ! config('settings.tickets_disabled', false)],
            'account' => ['route' => 'account', 'label' => $sidebar ? $text('citadel::citadel.navigation.sidebar.profile', 'Profile') : $text('citadel::citadel.navigation.navbar.account', 'Account'), 'icon' => $sidebar ? 'ri-user-fill' : 'ri-profile-fill', 'active' => 'account'],
            'security' => ['route' => 'account.security', 'label' => $sidebar ? $text('citadel::citadel.navigation.sidebar.security', 'Security') : $text('citadel::citadel.navigation.navbar.security', 'Security'), 'icon' => 'ri-fingerprint-2-fill', 'active' => 'account.security'],
            'credits' => ['route' => 'account.credits', 'label' => $sidebar ? $text('citadel::citadel.navigation.sidebar.credits', 'Credits') : $text('citadel::citadel.navigation.navbar.credits', 'Credits'), 'icon' => 'ri-wallet-fill', 'active' => 'account.credits', 'show' => (bool) config('settings.credits_enabled')],
            'payment_methods' => ['route' => 'account.payment-methods', 'label' => $text('citadel::citadel.account.navigation.payment_methods', 'Payment Methods'), 'icon' => 'ri-bank-card-fill', 'active' => 'account.payment-methods'],
            'notifications' => ['route' => 'account.notifications', 'label' => $text('citadel::citadel.account.navigation.notifications', 'Notifications'), 'icon' => 'ri-notification-fill', 'active' => 'account.notifications'],
            'admin' => ['route' => 'filament.admin.pages.dashboard', 'label' => $sidebar ? $text('navigation.admin', 'Admin') : $text('citadel::citadel.navigation.navbar.admin', 'Admin'), 'icon' => $sidebar ? 'ri-lock-2-fill' : 'ri-admin-fill', 'spa' => false, 'show' => $user->role_id !== null],
        ];

        $extensionLinks = function () use ($routeUrl): array {
            $core = array_values(array_filter(array_map($routeUrl, [
                'dashboard', 'tickets', 'account', 'account.security', 'account.credits', 'reseller.show',
                'account.payment-methods', 'account.notifications', 'filament.admin.pages.dashboard',
            ])));
            $links = [];
            $seen = [];
            $collect = function ($items) use (&$links, &$seen, $core) {
                foreach ((array) $items as $link) {
                    if (! is_array($link)) {
                        continue;
                    }
                    $url = $link['url'] ?? '';
                    if (! is_string($url) || $url === '' || in_array($url, $core, true) || isset($seen[$url]) || ! ($link['condition'] ?? true)) {
                        continue;
                    }
                    $seen[$url] = true;
                    $links[] = $link;
                }
            };
            try {
                $collect(\App\Classes\Navigation::getAccountDropdownLinks());
            } catch (\Throwable $e) {
            }
            try {
                $accountUrl = $routeUrl('account');
                $dashboard = collect(\App\Classes\Navigation::getDashboardLinks());
                $accountNav = $dashboard->first(function ($nav) use ($accountUrl) {
                    return ! empty($nav['children']) && $accountUrl !== null
                        && collect($nav['children'])->contains(fn ($child) => ($child['url'] ?? null) === $accountUrl);
                }) ?? $dashboard->first(function ($nav) {
                    return ! empty($nav['children']) && isset($nav['icon']) && str_contains((string) $nav['icon'], 'settings');
                });
                $collect($accountNav['children'] ?? []);
            } catch (\Throwable $e) {
            }
            return $links;
        };

        $items = [];
        $used = [];
        foreach ($config as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $type = (string) ($entry['type'] ?? '');
            $label = trim((string) ($entry['label'] ?? ''));
            $icon = trim((string) ($entry['icon'] ?? ''));

            if (isset($builtins[$type])) {
                $def = $builtins[$type];
                if (isset($used[$type]) || ! ($def['show'] ?? true)) {
                    continue;
                }
                $url = $routeUrl($def['route']);
                if ($url === null) {
                    continue;
                }
                $used[$type] = true;
                $items[] = [
                    'key' => $type,
                    'label' => $type !== 'reseller' && $label !== '' ? $label : $def['label'],
                    'url' => $url,
                    'icon' => citadel_safe_icon($icon !== '' ? $icon : $def['icon'], $def['icon']),
                    'spa' => $def['spa'] ?? true,
                    'new_tab' => false,
                    'active' => $routeActive($def['active'] ?? ''),
                ];
                continue;
            }

            if ($type === 'extensions') {
                if (isset($used['extensions'])) {
                    continue;
                }
                $used['extensions'] = true;
                foreach ($extensionLinks() as $link) {
                    $items[] = [
                        'key' => 'extension',
                        'label' => (string) ($link['name'] ?? ''),
                        'url' => (string) $link['url'],
                        'icon' => citadel_safe_icon($link['icon'] ?? null, $sidebar ? 'ri-circle-fill' : 'ri-link'),
                        'spa' => (bool) ($link['spa'] ?? true),
                        'new_tab' => false,
                        'active' => (bool) ($link['active'] ?? false),
                    ];
                }
                continue;
            }

            if ($type === 'custom') {
                $url = trim((string) ($entry['url'] ?? ''));
                if ($url === '' || $label === '' || rtrim(url($url), '/') === $routeUrl('reseller.show')) {
                    continue;
                }
                $newTab = ! empty($entry['new_tab']);
                $host = parse_url($url, PHP_URL_HOST);
                $local = ($host === null && ! str_starts_with($url, '//') && preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) !== 1)
                    || (is_string($host) && strcasecmp($host, request()->getHost()) === 0);
                $items[] = [
                    'key' => 'custom',
                    'label' => $label,
                    'url' => $url,
                    'icon' => citadel_safe_icon($icon !== '' ? $icon : 'ri-link', 'ri-link'),
                    'spa' => ! $newTab && $local,
                    'new_tab' => $newTab,
                    'active' => $local && rtrim(url($url), '/') === rtrim(request()->url(), '/'),
                ];
            }
        }

        return $items;
    }
}

if (! function_exists('citadel_balance_html')) {
    function citadel_balance_html(string $html): string
    {
        $void = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr', 'keygen'];
        $optional = ['p', 'li', 'dt', 'dd', 'option', 'optgroup', 'tr', 'td', 'th', 'thead', 'tbody', 'tfoot', 'colgroup', 'caption', 'rb', 'rt', 'rtc', 'rp'];
        $pattern = '/<!--.*?-->|<(script|style|textarea|title|template)\b[^>]*>.*?<\/\1\s*>|<\/?([a-zA-Z][a-zA-Z0-9:-]*)\b[^>]*>/is';
        if (! preg_match_all($pattern, $html, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $stack = [];
        $out = '';
        $pos = 0;
        foreach ($tokens as $token) {
            [$text, $offset] = $token[0];
            $out .= substr($html, $pos, $offset - $pos);
            $pos = $offset + strlen($text);
            $raw = isset($token[1]) && $token[1][1] >= 0 && $token[1][0] !== '';
            $name = strtolower($token[2][0] ?? '');
            if ($raw || $name === '' || str_starts_with($text, '<!--')) {
                $out .= $text;
                continue;
            }
            if ($text[1] !== '/') {
                if (in_array($name, $optional, true) && end($stack) === $name) {
                    array_pop($stack);
                }
                $foreign = in_array('svg', $stack, true) || in_array('math', $stack, true) || in_array($name, ['svg', 'math'], true);
                $selfClosing = $foreign && str_ends_with(rtrim($text), '/>');
                $out .= $text;
                if (! in_array($name, $void, true) && ! $selfClosing) {
                    $stack[] = $name;
                }
                continue;
            }
            $found = null;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i] === $name) {
                    $found = $i;
                    break;
                }
            }
            if ($found === null) {
                continue;
            }
            $stack = array_slice($stack, 0, $found);
            $out .= $text;
        }
        $out .= substr($html, $pos);
        while (($name = array_pop($stack)) !== null) {
            if (! in_array($name, $optional, true)) {
                $out .= '</' . $name . '>';
            }
        }
        return $out;
    }
}

if (! function_exists('citadel_seo_text')) {
    function citadel_seo_text($value, int $limit = 160): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return '';
        }
        try {
            $text = (string) \Illuminate\Support\Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        } catch (\Throwable $e) {
            $text = (string) preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $text);
            $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);
            $text = (string) preg_replace('/^\s{0,3}(#{1,6}|>|[-*+]|\d+\.)\s+/mu', '', $text);
            $text = (string) preg_replace('/(\*\*|\*|~~|`)(\S(?:.*?\S)?)\1/u', '$2', $text);
        }
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return $text === '' ? '' : \Illuminate\Support\Str::limit($text, $limit, '…');
    }
}

if (! function_exists('citadel_page_seo')) {
    function citadel_page_seo($title = null, $description = null, $image = null): array
    {
        $site = theme('seo_title') ?: config('app.name', 'Paymenter');
        $title = trim(strip_tags((string) $title));
        $description = trim((string) $description);
        $image = is_string($image) && trim($image) !== '' ? trim($image) : null;
        $fullTitle = null;
        $robots = theme('seo_robots', 'index, follow') ?: 'index, follow';
        $base = rtrim((string) (theme('seo_canonical_url') ?: config('app.url')), '/');
        $canonical = $base . request()->getPathInfo();

        try {
            $page = request()->attributes->get('citadel_page');
            if (is_array($page)) {
                if (! empty($page['seo_title'])) {
                    $fullTitle = trim((string) $page['seo_title']);
                }
                $candidates = [$page['seo_description'] ?? '', $page['description'] ?? ''];
                if (($page['page_type'] ?? 'custom') === 'product') {
                    if (! empty($page['category_id'])) {
                        $category = \App\Models\Category::find($page['category_id']);
                        $candidates[] = $category?->description ?? '';
                    }
                } else {
                    $candidates[] = $page['content'] ?? '';
                }
                foreach ($candidates as $candidate) {
                    if (citadel_seo_text($candidate) !== '') {
                        $description = (string) $candidate;
                        break;
                    }
                }
                if (! empty($page['seo_image'])) {
                    $image = trim((string) $page['seo_image']);
                }
                if (! empty($page['seo_noindex'])) {
                    $robots = 'noindex, follow';
                }
                $slug = (string) ($page['slug'] ?? '');
                $isReplace = ($page['page_type'] ?? 'custom') === 'product' && ($page['url_strategy'] ?? 'replace') === 'replace';
                if (! $isReplace && $slug !== '' && \Illuminate\Support\Facades\Route::has('citadel.custom-page.root.' . $slug)) {
                    $canonical = $base . '/' . $slug;
                }
            } elseif ($description === '') {
                $route = request()->route();
                $name = $route ? $route->getName() : null;
                if ($name === 'category.show') {
                    $category = $route->parameter('category');
                    if (is_string($category)) {
                        $category = \App\Models\Category::where('slug', $category)->first();
                    }
                    $description = (string) ($category->description ?? '');
                } elseif (in_array($name, ['products.show', 'products.checkout'], true)) {
                    $product = $route->parameter('product');
                    if (is_string($product)) {
                        $product = \App\Models\Product::where('slug', $product)->first();
                    }
                    $description = (string) ($product->description ?? '');
                }
            }
        } catch (\Throwable $e) {
        }

        $description = citadel_seo_text($description);
        if ($description === '') {
            $description = theme('seo_description') ?: (citadel_seo_text(theme('site_description')) ?: config('app.name', 'Paymenter') . ' - Professional hosting services');
        }

        return [
            'title' => $fullTitle ?: ($title !== '' ? $title . ' - ' . $site : $site),
            'description' => $description,
            'image' => $image ?: (theme('seo_og_image') ?: null),
            'robots' => $robots,
            'canonical' => $canonical,
            'alt' => $title !== '' ? $title : config('app.name', 'Paymenter'),
        ];
    }
}

app()->booted(function () {
    $locale = config('app.locale', 'en');
    app()->setLocale($locale);
});

$citadelBuildingRouteCache = app()->runningInConsole()
    && ! empty(array_intersect(['route:cache', 'optimize'], (array) ($_SERVER['argv'] ?? [])));

if (! $citadelBuildingRouteCache) {

    $loadCustomPages = function (): array {
        try {
            $raw = (string) (\App\Models\Setting::where('key', 'theme_citadel_custom_pages_data')->value('value') ?? '[]');
        } catch (\Throwable $e) {
            return [];
        }
        $pages = json_decode($raw, true);
        return is_array($pages) ? $pages : [];
    };

    $renderPage = function (array $page) {
        request()->attributes->set('citadel_page', $page);
        $type = $page['page_type'] ?? 'custom';
        if ($type === 'product') {
            return view('custom-product-page', ['page' => $page]);
        }
        return view('custom-page', ['page' => $page]);
    };

    $resolveBySlug = function (string $slug) use ($loadCustomPages): ?array {
        foreach ($loadCustomPages() as $page) {
            if (! is_array($page)) {
                continue;
            }
            if (! ($page['enabled'] ?? true)) {
                continue;
            }
            $pageType = $page['page_type'] ?? 'custom';
            $pageSlug = $page['slug'] ?? null;


            if ($pageType === 'product' && ($page['url_strategy'] ?? 'replace') === 'replace') {
                continue;
            }
            if ($pageSlug === $slug) {
                return $page;
            }
        }
        return null;
    };

    $resolveByCategorySlug = function (string $categorySlug) use ($loadCustomPages): ?array {
        $matches = [];
        foreach ($loadCustomPages() as $page) {
            if (! is_array($page) || ($page['page_type'] ?? null) !== 'product') {
                continue;
            }
            if (! ($page['enabled'] ?? true)) {
                continue;
            }
            if (($page['url_strategy'] ?? 'replace') !== 'replace') {
                continue;
            }
            $matches[] = $page;
        }
        if (empty($matches)) {
            return null;
        }
        try {
            $category = \App\Models\Category::where('slug', $categorySlug)->first();
        } catch (\Throwable $e) {
            return null;
        }
        if (! $category) {
            return null;
        }
        foreach ($matches as $page) {
            if ((int) ($page['category_id'] ?? 0) === (int) $category->id) {
                return $page;
            }
        }
        return null;
    };

    Route::middleware('web')->group(function () use ($renderPage, $resolveBySlug, $resolveByCategorySlug, $loadCustomPages) {

        
        Route::get('/p/{slug}', function (string $slug) use ($renderPage, $resolveBySlug) {
            $page = $resolveBySlug($slug);
            abort_if(! $page, 404);
            return $renderPage($page);
        })->where('slug', '[A-Za-z0-9\-_]+')->name('citadel.custom-page');

        Route::get('/sitemap.xml', function () {
            $own = url('/sitemap-pages.xml');
            $maps = [$own];
            try {
                foreach (\Illuminate\Support\Facades\Route::getRoutes()->getRoutes() as $route) {
                    $uri = $route->uri();
                    if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{')) {
                        continue;
                    }
                    if (str_ends_with($uri, 'sitemap.xml') && ! in_array($uri, ['sitemap.xml', 'sitemap-pages.xml'], true)) {
                        $maps[] = url('/' . ltrim($uri, '/'));
                    }
                }
            } catch (\Throwable $e) {
            }
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach (array_unique($maps) as $map) {
                $xml .= '  <sitemap><loc>' . htmlspecialchars($map, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></sitemap>' . "\n";
            }
            $xml .= '</sitemapindex>' . "\n";
            return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
        })->name('citadel.sitemap');

        Route::get('/sitemap-pages.xml', function () use ($loadCustomPages) {
            $urls = [];
            $add = function (string $loc, $lastmod = null) use (&$urls) {
                if (! array_key_exists($loc, $urls)) {
                    $urls[$loc] = $lastmod;
                }
            };
            $add(url('/'));

            $pages = array_values(array_filter($loadCustomPages(), 'is_array'));
            $skipCategories = [];
            foreach ($pages as $page) {
                if (($page['page_type'] ?? 'custom') === 'product' && ($page['url_strategy'] ?? 'replace') === 'replace'
                    && (! ($page['enabled'] ?? true) || ! empty($page['seo_noindex'])) && ! empty($page['category_id'])) {
                    $skipCategories[] = (int) $page['category_id'];
                }
            }

            try {
                foreach (\App\Models\Category::query()->get() as $category) {
                    if (empty($category->slug) || in_array((int) $category->id, $skipCategories, true)) {
                        continue;
                    }
                    $visible = $category->products()->where('hidden', false)->exists() || $category->children()->exists();
                    if ($visible) {
                        $add(route('category.show', ['category' => $category->slug]), $category->updated_at);
                    }
                }
            } catch (\Throwable $e) {
            }

            if (! theme('direct_checkout')) {
                try {
                    foreach (\App\Models\Product::query()->where('hidden', false)->with('category')->get() as $product) {
                        if (! empty($product->slug) && $product->category && ! empty($product->category->slug)
                            && ! in_array((int) $product->category->id, $skipCategories, true)) {
                            $add(route('products.show', ['category' => $product->category->slug, 'product' => $product->slug]), $product->updated_at);
                        }
                    }
                } catch (\Throwable $e) {
                }
            }

            foreach ($pages as $page) {
                if (! ($page['enabled'] ?? true) || ! empty($page['seo_noindex'])) {
                    continue;
                }
                if (($page['page_type'] ?? 'custom') === 'product' && ($page['url_strategy'] ?? 'replace') === 'replace') {
                    continue;
                }
                $slug = (string) ($page['slug'] ?? '');
                if ($slug === '' || ! preg_match('/^[A-Za-z0-9_\-]+$/', $slug)) {
                    continue;
                }
                $add(\Illuminate\Support\Facades\Route::has('citadel.custom-page.root.' . $slug) ? url('/' . $slug) : url('/p/' . $slug));
            }

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($urls as $loc => $lastmod) {
                $xml .= '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
                if ($lastmod instanceof \DateTimeInterface) {
                    $xml .= '<lastmod>' . $lastmod->format(\DateTimeInterface::ATOM) . '</lastmod>';
                }
                $xml .= '</url>' . "\n";
            }
            $xml .= '</urlset>' . "\n";
            return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
        })->name('citadel.sitemap.pages');


        $replaceSlugs = [];
        try {
            foreach ($loadCustomPages() as $page) {
                if (! is_array($page) || ($page['page_type'] ?? null) !== 'product') {
                    continue;
                }
                if (! ($page['enabled'] ?? true)) {
                    continue;
                }
                if (($page['url_strategy'] ?? 'replace') !== 'replace') {
                    continue;
                }
                $catId = $page['category_id'] ?? null;
                if (! $catId) {
                    continue;
                }
                $cat = \App\Models\Category::find($catId);
                if ($cat) {
                    $replaceSlugs[] = preg_quote($cat->slug, '/');
                }
            }
        } catch (\Throwable $e) {}

        if (! empty($replaceSlugs)) {
            $constraint = '^(' . implode('|', $replaceSlugs) . ')$';
            Route::get('/products/{slug}', function (string $slug) use ($renderPage, $resolveByCategorySlug) {
                $page = $resolveByCategorySlug($slug);
                abort_if(! $page, 404);
                return $renderPage($page);
            })->where('slug', $constraint);
        }

        
    });

    app()->booted(function () use ($loadCustomPages, $resolveBySlug, $renderPage) {
        foreach ($loadCustomPages() as $page) {
            if (! is_array($page) || ! ($page['enabled'] ?? true)) {
                continue;
            }
            $pageType = $page['page_type'] ?? 'custom';
            if ($pageType === 'product' && ($page['url_strategy'] ?? 'replace') === 'replace') {
                continue;
            }
            $pageSlug = $page['slug'] ?? null;
            if (! is_string($pageSlug) || ! preg_match('/^[A-Za-z0-9_\-]+$/', $pageSlug)) {
                continue;
            }

            $taken = false;
            try {
                $match = Route::getRoutes()->match(\Illuminate\Http\Request::create('/' . $pageSlug, 'GET'));
                $taken = ! ($match->isFallback ?? false);
            } catch (\Throwable $e) {
                $taken = false;
            }
            if ($taken) {
                continue;
            }

            Route::get('/' . $pageSlug, function () use ($resolveBySlug, $renderPage, $pageSlug) {
                $matchedPage = $resolveBySlug($pageSlug);
                abort_if(! $matchedPage, 404);
                return $renderPage($matchedPage);
            })->middleware('web')->name('citadel.custom-page.root.' . $pageSlug);
        }
    });
}
