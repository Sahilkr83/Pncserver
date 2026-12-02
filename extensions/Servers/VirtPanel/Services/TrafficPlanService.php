<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Models\TrafficRequest;
use Throwable;

/**
 * Bandwidth plans a customer can ask for ("Request more bandwidth"): up to 5 plans, each with a
 * name, the extra GB per month and a price. An approved request is added to the server's extra
 * bandwidth and kept every month (traffic_extra_permanent), so it repeats with each cycle.
 */
class TrafficPlanService
{
    public const SLOTS = 5;

    /** Currencies the admin can choose per plan: code => [symbol, label]. */
    public const CURRENCIES = [
        'INR' => ['₹', 'Indian Rupee'],
        'USD' => ['$', 'US Dollar'],
        'EUR' => ['€', 'Euro'],
        'GBP' => ['£', 'British Pound'],
        'AED' => ['AED ', 'UAE Dirham'],
        'AUD' => ['A$', 'Australian Dollar'],
        'CAD' => ['C$', 'Canadian Dollar'],
        'SGD' => ['S$', 'Singapore Dollar'],
        'JPY' => ['¥', 'Japanese Yen'],
        'IDR' => ['Rp ', 'Indonesian Rupiah'],
        'BDT' => ['৳', 'Bangladeshi Taka'],
        'NPR' => ['Rs ', 'Nepalese Rupee'],
    ];

    public const DEFAULT_CURRENCY = 'INR';

    /** Options for the currency select in the admin form. */
    public static function currencyOptions(): array
    {
        $options = [];

        foreach (self::CURRENCIES as $code => [$symbol, $label]) {
            $options[$code] = trim($symbol) . ' ' . $code . ' - ' . $label;
        }

        return $options;
    }

    /** "200" -> 200.0; a leftover "₹199" from an older text price still works. Empty / 0 -> null. */
    private static function amount(mixed $value): ?float
    {
        $clean = preg_replace('/[^0-9.]/', '', (string) $value);
        $number = $clean === '' || $clean === null ? 0.0 : (float) $clean;

        return $number > 0 ? round($number, 2) : null;
    }

    /** The price as the customer sees it, e.g. "₹200" or "$4.99". */
    private static function display(?float $amount, string $currency): string
    {
        if ($amount === null) {
            return '';
        }

        $symbol = self::CURRENCIES[$currency][0] ?? '';
        $number = floor($amount) == $amount ? (string) (int) $amount : number_format($amount, 2, '.', '');

        return $symbol . $number;
    }

    /**
     * All 5 slots as the admin form edits them (empty slots included).
     *
     * @return array<int, array{name: string, gb: int, price: string, currency: string}>
     */
    public static function slots(): array
    {
        $raw = Setting::get('traffic_plans', '');
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        $data = is_array($data) ? array_values($data) : [];

        $slots = [];

        for ($i = 0; $i < self::SLOTS; $i++) {
            $row = is_array($data[$i] ?? null) ? $data[$i] : [];

            $currency = (string) ($row['currency'] ?? self::DEFAULT_CURRENCY);

            $slots[] = [
                'name' => trim((string) ($row['name'] ?? '')),
                'gb' => max(0, (int) ($row['gb'] ?? 0)),
                'price' => (string) (self::amount($row['price'] ?? '') ?? ''),
                'currency' => isset(self::CURRENCIES[$currency]) ? $currency : self::DEFAULT_CURRENCY,
            ];
        }

        return $slots;
    }

    /**
     * Plans the customer sees: only slots that have a name and more than 0 GB.
     *
     * @return array<int, array{id: int, name: string, gb: int, price: string, currency: string}> price = text shown to the customer
     */
    public static function plans(): array
    {
        $plans = [];

        foreach (self::slots() as $i => $slot) {
            if ($slot['name'] !== '' && $slot['gb'] > 0) {
                $plans[] = [
                    'id' => $i + 1,
                    'name' => $slot['name'],
                    'gb' => $slot['gb'],
                    'currency' => $slot['currency'],
                    'price' => self::display(self::amount($slot['price']), $slot['currency']),
                ];
            }
        }

        return $plans;
    }

    public static function save(array $slots, bool $autoApprove): void
    {
        $clean = [];

        for ($i = 0; $i < self::SLOTS; $i++) {
            $row = $slots[$i] ?? [];

            $currency = (string) ($row['currency'] ?? self::DEFAULT_CURRENCY);

            $clean[] = [
                'name' => mb_substr(trim((string) ($row['name'] ?? '')), 0, 60),
                'gb' => max(0, min(1000000, (int) ($row['gb'] ?? 0))),
                'price' => (string) (self::amount($row['price'] ?? '') ?? ''),
                'currency' => isset(self::CURRENCIES[$currency]) ? $currency : self::DEFAULT_CURRENCY,
            ];
        }

        Setting::set('traffic_plans', json_encode($clean, JSON_UNESCAPED_UNICODE));
        Setting::set('traffic_plans_auto_approve', $autoApprove ? 1 : 0);
    }

    public static function autoApprove(): bool
    {
        return (int) Setting::get('traffic_plans_auto_approve', 0) === 1;
    }

    /** The request of this server that still waits for the admin, if any. */
    public static function pending(Server $server): ?TrafficRequest
    {
        try {
            return TrafficRequest::where('server_id', $server->id)->where('status', 'pending')->latest('id')->first();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * A customer asks for a plan. Returns ['ok' => bool, 'status' => 'approved'|'pending'|null, 'message' => string].
     */
    public function request(Server $server, User $user, int $planId): array
    {
        $plan = collect(self::plans())->firstWhere('id', $planId);

        if (!$plan) {
            return ['ok' => false, 'status' => null, 'message' => 'plan_missing'];
        }

        $settings = $server->effectiveSettings();

        if ((new TrafficService)->limitGb($server, $settings) <= 0) {
            return ['ok' => false, 'status' => null, 'message' => 'unlimited'];
        }

        if (self::pending($server)) {
            return ['ok' => false, 'status' => null, 'message' => 'already_pending'];
        }

        $request = TrafficRequest::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'plan_name' => $plan['name'],
            'extra_gb' => $plan['gb'],
            'price' => $plan['price'] !== '' ? $plan['price'] : null,
            'status' => 'pending',
            'requested_at' => now(),
        ]);

        if (self::autoApprove() && $this->approve($request)) {
            return ['ok' => true, 'status' => 'approved', 'message' => 'approved'];
        }

        return ['ok' => true, 'status' => 'pending', 'message' => 'pending'];
    }

    /** Add the plan's GB to the server for every month. False when it was no longer pending. */
    public function approve(TrafficRequest $request): bool
    {
        $serverId = null;

        $done = DB::transaction(function () use ($request, &$serverId) {
            $locked = TrafficRequest::whereKey($request->id)->lockForUpdate()->first();

            if (!$locked || $locked->status !== 'pending') {
                return false;
            }

            $server = Server::whereKey($locked->server_id)->lockForUpdate()->first();

            if (!$server) {
                $locked->update(['status' => 'denied', 'admin_notes' => 'Server no longer exists', 'resolved_at' => now()]);

                return false;
            }

            $server->update([
                'traffic_extra_gb' => max(0, (int) $server->traffic_extra_gb) + (int) $locked->extra_gb,
                'traffic_extra_permanent' => true,
            ]);

            $locked->update(['status' => 'approved', 'resolved_at' => now()]);
            $serverId = $server->id;

            return true;
        });

        if ($done && $serverId) {
            try {
                // A server stopped or slowed for reaching its limit is released when the new limit is above its usage.
                $fresh = Server::find($serverId);
                (new TrafficService)->enforce($fresh, $fresh->effectiveSettings());
            } catch (Throwable $e) {
                report($e);
            }

            Cache::forget('virtpanel:bandwidth-summary');
        }

        return (bool) $done;
    }

    public function deny(TrafficRequest $request, ?string $notes = null): bool
    {
        $affected = TrafficRequest::whereKey($request->id)
            ->where('status', 'pending')
            ->update(['status' => 'denied', 'admin_notes' => $notes, 'resolved_at' => now(), 'updated_at' => now()]);

        return $affected > 0;
    }
}
