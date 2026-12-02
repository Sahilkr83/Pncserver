<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;

/**
 * Admin notifications — by e-mail only.
 *
 * The recipients are the comma-separated addresses in VirtPanel → Settings →
 * "Admin alert e-mail". Each event type can be switched on or off there.
 * Best-effort: a mail problem must never break the monitor.
 */
class AdminNotifier
{
    public const ADMIN_EVENTS = [
        'new_vps' => 'New VPS provisioned',
        'provision_failed' => 'Provisioning failed',
        'traffic_limit' => 'Customer reached traffic limit',
        'ddos' => 'DDoS auto-protect triggered / released',
        'node_issue' => 'Node offline or storage nearly full',
        'vm_down' => 'Customer VPS went down unexpectedly',
        'low_ips' => 'IP pool running low',
        'ip_problem' => 'IP problem found in IP Storage (duplicate, wrong MAC, unusable)',
    ];

    /**
     * Valid recipient addresses from the setting.
     *
     * @return array<int, string>
     */
    public static function recipients(): array
    {
        return self::parse((string) Setting::get('admin_alert_email', ''));
    }

    /**
     * Valid, unique e-mail addresses from a comma / space / semicolon separated string.
     *
     * @return array<int, string>
     */
    public static function parse(string $raw): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[\s,;]+/', $raw) ?: []),
            fn ($email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL),
        )));
    }

    /**
     * E-mail the admin(s) about an event, if that event is enabled.
     */
    public function notifyAdmin(string $event, string $title, string $message, string $severity = 'info'): void
    {
        $enabled = array_filter(array_map('trim', explode(',', (string) Setting::get('admin_webhook_events', ''))));

        if (!in_array($event, $enabled, true)) {
            return;
        }

        $recipients = self::recipients();

        if ($recipients === []) {
            return;
        }

        (new CustomerMailService)->sendToAddresses($recipients, $title, $title, $message, [], $severity);
    }
}
