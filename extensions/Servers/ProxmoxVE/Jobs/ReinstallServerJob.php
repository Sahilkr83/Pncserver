<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Jobs;

use App\Helpers\NotificationHelper;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Template;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProvisioningService;
use Throwable;

/**
 * Runs a UI-requested reinstall off the web request (destroy + full clone can
 * take several minutes) and reports coarse progress through a short-lived
 * cache marker the Reinstall page polls:
 *
 *   proxmoxve:reinstall:{serverId} => ['step' => queued|stopping|destroying|cloning|configuring|starting|done|failed, ...]
 *
 * The new root password is emailed (reliable channel) and kept in the marker
 * for a one-time in-page reveal; the page forgets the marker once displayed.
 */
class ReinstallServerJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public $tries = 1;

    /**
     * Generous: stop (60s) + destroy (300s) + clone (300s) inside ProvisioningService.
     * On the database queue driver retry_after must exceed this.
     */
    public $timeout = 900;

    public function __construct(
        public int $serverId,
        public int $templateId,
        public array $settings,
        public int $userId,
    ) {}

    public static function cacheKey(int $serverId): string
    {
        return 'proxmoxve:reinstall:' . $serverId;
    }

    public function handle(): void
    {
        $server = Server::with('service')->find($this->serverId);

        if (!$server) {
            Cache::forget(self::cacheKey($this->serverId));

            return;
        }

        $cacheKey = self::cacheKey($server->id);
        $template = Template::find($this->templateId);

        try {
            $password = (new ProvisioningService)->reinstall(
                $server,
                $this->settings,
                $template,
                fn (string $step) => Cache::put($cacheKey, ['step' => $step], 1800),
            );
        } catch (Throwable $e) {
            report($e);

            // Unlock the client area (layout swaps to a placeholder while 'installing')
            $server->update(['status' => 'active']);
            Cache::put($cacheKey, [
                'step' => 'failed',
                'error' => __('proxmoxve::manage.reinstall_failed_body'),
            ], 1800);

            return;
        }

        $server->refresh();

        try {
            $user = User::find($this->userId);

            if ($user && $server->service) {
                NotificationHelper::serverCreatedNotification($user, $server->service, [
                    'hostname' => $server->hostname,
                    'username' => $server->username,
                    'password' => $password,
                    'ip' => $server->primaryIpv4(),
                    'ipv4' => $server->primaryIpv4(),
                    'ipv6' => $server->primaryIpv6(),
                    'ips' => collect($server->ips ?? [])->pluck('address')->all(),
                    'node' => $server->node,
                    'vmid' => $server->vmid,
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }

        Cache::put($cacheKey, ['step' => 'done', 'password' => $password], 1800);
    }

    /**
     * Timeout / worker kill — make sure the UI does not wait forever.
     */
    public function failed(?Throwable $e): void
    {
        if ($e) {
            report($e);
        }

        $server = Server::find($this->serverId);
        $server?->update(['status' => 'active']);

        Cache::put(self::cacheKey($this->serverId), [
            'step' => 'failed',
            'error' => __('proxmoxve::manage.reinstall_failed_body'),
        ], 1800);
    }
}
