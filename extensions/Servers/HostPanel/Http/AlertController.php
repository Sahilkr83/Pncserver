<?php

namespace Paymenter\Extensions\Servers\HostPanel\Http;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Paymenter\Extensions\Servers\HostPanel\HostPanel;

/**
 * Receives the hosting agent's alert webhook and e-mails the customer who owns the account.
 */
class AlertController extends Controller
{
    private const EVENTS = [
        'backup.failed' => ['Backup failed', 'The latest backup of your hosting account failed. Open the Backups tab to try again and check the history.'],
        'backup.verify_failed' => ['Backup check failed', 'A backup you verified is damaged. Create a new backup from the Backups tab.'],
        'backup.upload_failed' => ['Off-server backup copy failed', 'Your backup was created, but copying it to remote storage failed.'],
        'ssl.expiring' => ['SSL certificate needs attention', 'An SSL certificate on your hosting account expires soon or has expired. Open the SSL tab to renew or replace it.'],
        'site.down' => ['Your website is not responding', 'The server could not get a normal answer from your website several times in a row.'],
        'site.up' => ['Your website is back', 'Your website is responding normally again.'],
        'bandwidth.high' => ['Most of your monthly bandwidth is used', 'Your websites have used about 90% of this month\'s bandwidth.'],
        'bandwidth.exceeded' => ['Monthly bandwidth used up', 'Your monthly bandwidth is used up, so your websites show a limit page until next month or until you upgrade your plan.'],
        'db.over_limit' => ['A database is over its size limit', 'A database on your hosting account is larger than your plan allows, so it is read-only for now. Delete data you do not need, then press Check again on the Databases tab.'],
        'malware.found' => ['Suspicious files found on your hosting', 'The malware scan found suspicious files in your hosting account. Open the Security tab to review them: quarantine or delete what you do not recognise, change your passwords and update your software.'],
        'mail.limit' => ['A mailbox reached its sending limit', 'A mailbox of your hosting account reached its hourly sending limit, so further mail waits. If you did not send that much, the mailbox password may have been stolen: change it now.'],
        'disk.high' => ['Your disk space is almost full', 'Your hosting account has used most of its disk space. Delete files or upgrade your plan.'],
    ];

    public function receive(int $server, string $secret)
    {
        $srv = Server::find($server);
        $settings = $srv ? ExtensionHelper::settingsToArray($srv->settings) : [];
        $want = (string) ($settings['alert_secret'] ?? '');
        // Same answer for every failure so the URL cannot be probed.
        if ($want === '' || !hash_equals($want, $secret)) {
            return response()->json(['ok' => false], 404);
        }

        $event = (string) request()->input('event', '');
        $account = (string) request()->input('account', '');
        $detail = mb_substr(strip_tags((string) request()->input('detail', '')), 0, 300);
        if (!isset(self::EVENTS[$event]) || !preg_match('/^hp[0-9]{1,9}$/', $account)) {
            return response()->json(['ok' => false], 422);
        }

        $service = Service::whereHas('product', fn ($q) => $q->where('server_id', $srv->id))
            ->whereHas('properties', fn ($q) => $q->where('key', HostPanel::USER_KEY)->where('value', $account))
            ->with('user')
            ->first();
        if (!$service || !$service->user?->email) {
            return response()->json(['ok' => true, 'sent' => false]);
        }

        // At most one mail per kind of event, account and detail every 6 hours.
        if (!Cache::add('hostpanel-alert:' . md5($event . $account . $detail), 1, now()->addHours(6))) {
            return response()->json(['ok' => true, 'sent' => false]);
        }

        [$subject, $text] = self::EVENTS[$event];
        $body = $text . ($detail !== '' ? "\n\nDetails: " . $detail : '')
            . "\n\nService: " . ($service->product->name ?? 'Hosting') . ' (' . $account . ')'
            . "\nOpen your hosting panel: " . route('hostpanel.services.index', ['service' => $service->id]);

        try {
            Mail::raw($body, fn ($m) => $m->to($service->user->email)->subject('[Hosting] ' . $subject));
        } catch (\Throwable $e) {
            Log::warning('HostPanel alert e-mail failed: ' . $e->getMessage());

            return response()->json(['ok' => true, 'sent' => false]);
        }

        return response()->json(['ok' => true, 'sent' => true]);
    }
}
