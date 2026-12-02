<?php

namespace Paymenter\Extensions\Others\KYC\Support;

use App\Models\Extension as ExtensionModel;
use Paymenter\Extensions\Others\KYC\Services\KycService;

/**
 * Reads / writes the SAME extension settings rows (same keys, same string formats) that
 * Paymenter's own "Extensions > KYC" form and KycService::cfg() use. Nothing is renamed.
 */
class KycSettings
{
    /** stored as "yes" / "no" */
    public const TOGGLES = ['kyc_enabled', 'force_login', 'top_banner', 'require_free_orders', 'cart_notice', 'auto_request_existing', 'selfie_required'];

    /** stored comma separated */
    public const LISTS = ['force_allow_paths', 'blocked_paths', 'staff_emails'];

    /** stored comma separated ids */
    public const IDS = ['scope_category_ids', 'scope_product_ids'];

    public const NUMBERS = ['deadline_days' => 0, 'reminder_days' => 0, 'retention_days' => 0, 'max_file_mb' => 1];

    public const TEMPLATES = ['reminder', 'existing', 'approved', 'rejected', 'staff'];

    public static function defaults(): array
    {
        $d = [
            'kyc_enabled' => 'yes',
            'force_login' => 'yes',
            'force_until' => 'submitted',
            'force_scope' => 'all',
            'force_allow_paths' => 'invoices/*',
            'top_banner' => 'yes',
            'enforcement' => 'block',
            'blocked_paths' => 'cart,cart/*,checkout,checkout/*',
            'require_mode' => 'all',
            'scope_mode' => 'all',
            'scope_category_ids' => '',
            'scope_product_ids' => '',
            'require_free_orders' => 'yes',
            'cart_notice' => 'yes',
            'deadline_days' => '7',
            'deadline_action' => 'suspend',
            'auto_request_existing' => 'yes',
            'reminder_days' => '2',
            'retention_days' => '0',
            'selfie_required' => 'yes',
            'max_file_mb' => '5',
            'staff_emails' => '',
            'accent_color' => '',
        ];
        foreach (self::TEMPLATES as $t) {
            $tpl = KycService::defaultTemplate($t);
            $d["tpl_{$t}_subject"] = $tpl['subject'];
            $d["tpl_{$t}_body"] = $tpl['body'];
        }

        return $d;
    }

    protected static function extension(): ?ExtensionModel
    {
        return ExtensionModel::where('extension', 'KYC')->first();
    }

    /** Stored values (fresh from the database, not the per-request cache). */
    public static function stored(): array
    {
        $e = self::extension();

        return $e ? $e->settings()->pluck('value', 'key')->toArray() : [];
    }

    public static function splitList($v): array
    {
        if (is_array($v)) {
            $parts = $v;
        } else {
            $parts = explode(',', (string) $v);
        }

        return array_values(array_unique(array_filter(array_map(fn ($p) => trim((string) $p), $parts), fn ($p) => $p !== '')));
    }

    public static function splitIds($v): array
    {
        $out = [];
        foreach (self::splitList($v) as $p) {
            if (ctype_digit($p)) {
                $out[(int) $p] = (int) $p;
            }
        }

        return array_values($out);
    }

    /** Values for the form (booleans / arrays), defaults filled in, old installs mapped. */
    public static function forForm(): array
    {
        $stored = self::stored();
        $vals = self::defaults();
        foreach ($stored as $k => $v) {
            if (array_key_exists($k, $vals) && $v !== null && $v !== '') {
                $vals[$k] = $v;
            }
        }

        // Old installs (before "scope_mode"): "Only selected products" lived in require_mode + product_ids
        $legacy = !array_key_exists('scope_mode', $stored) || $stored['scope_mode'] === null || $stored['scope_mode'] === '';
        if ($legacy) {
            $vals['scope_mode'] = (($stored['require_mode'] ?? 'all') === 'products') ? 'only' : 'all';
            if (!empty($stored['product_ids'])) {
                $vals['scope_product_ids'] = $stored['product_ids'];
            }
        }
        if (!in_array($vals['require_mode'], ['all', 'new_users'], true)) {
            $vals['require_mode'] = 'all';
        }

        foreach (self::TOGGLES as $k) {
            $vals[$k] = filter_var($vals[$k], FILTER_VALIDATE_BOOLEAN);
        }
        foreach (self::LISTS as $k) {
            $vals[$k] = self::splitList($vals[$k]);
        }
        foreach (self::IDS as $k) {
            $vals[$k] = self::splitIds($vals[$k]);
        }

        return $vals;
    }

    /**
     * Writes every known key from the form state back as the exact string format KycService expects.
     * Returns false when the extension row does not exist.
     */
    public static function save(array $state): bool
    {
        $e = self::extension();
        if (!$e) {
            return false;
        }
        $defaults = self::defaults();

        foreach ($defaults as $key => $default) {
            if (!array_key_exists($key, $state)) {
                continue; // never touch what the form did not provide
            }
            $v = $state[$key];

            if (in_array($key, self::TOGGLES, true)) {
                $v = $v ? 'yes' : 'no';
            } elseif (in_array($key, self::LISTS, true)) {
                $v = implode(',', self::splitList($v));
            } elseif (in_array($key, self::IDS, true)) {
                $v = implode(',', self::splitIds($v));
            } elseif (isset(self::NUMBERS[$key])) {
                $v = (string) max(self::NUMBERS[$key], (int) $v);
            } elseif (str_starts_with($key, 'tpl_')) {
                $v = trim((string) $v);
                if ($v === trim((string) $default)) {
                    $v = ''; // empty = "use the built-in default template"
                }
            } else {
                $v = trim((string) $v);
            }

            self::put($e, $key, (string) $v);
        }
        KycService::resetConfigCache();

        return true;
    }

    protected static function put(ExtensionModel $e, string $key, string $value): void
    {
        $row = $e->settings()->where('key', $key)->first();
        if ($row) {
            if ((string) $row->value !== $value) {
                $row->value = $value;
                $row->save();
            }

            return;
        }
        try {
            $e->settings()->create(['key' => $key, 'value' => $value, 'type' => 'string']);
        } catch (\Throwable) {
            $e->settings()->create(['key' => $key, 'value' => $value]);
        }
    }

    /** id => "Parent / Child" for the category dropdown. */
    public static function categoryOptions(): array
    {
        try {
            $all = \App\Models\Category::query()->get(['id', 'name', 'parent_id'])->keyBy('id');
            $out = [];
            foreach ($all as $c) {
                $path = [$c->name];
                $p = $c->parent_id;
                $guard = 0;
                while ($p && isset($all[$p]) && $guard++ < 10) {
                    array_unshift($path, $all[$p]->name);
                    $p = $all[$p]->parent_id;
                }
                $out[(int) $c->id] = implode(' / ', $path);
            }
            asort($out, SORT_NATURAL | SORT_FLAG_CASE);

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** id => product name for the product dropdown. */
    public static function productOptions(): array
    {
        try {
            return \App\Models\Product::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
