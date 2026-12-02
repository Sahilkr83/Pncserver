<?php

namespace Paymenter\Extensions\Others\ControlX;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use App\Models\Extension as ExtensionModel;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Others\ControlX\Services\CleanupService;
use Paymenter\Extensions\Others\ControlX\Services\CommandService;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

#[ExtensionMeta(
    name: 'ControlX',
    description: 'Your VPS Our Panel',
    version: '1.1.2',
    author: 'PncDevs',
    url: 'https://pncdevs.com',
    icon: 'https://paymenter.org/logo-dark.svg'
)]
class ControlX extends Extension
{
    public const VERSION = '1.1.2';

    /** Version of the bundled agent archive (agent/dist/controlx-agent-<version>.tar.gz). */
    public const AGENT_VERSION = '1.1.2';

    private const MIGRATIONS = 'database/migrations';

    public function boot()
    {
        View::addNamespace('controlx', __DIR__ . '/resources/views');

        $this->registerRateLimiters();
        $this->ensureSchema();

        require __DIR__ . '/routes/web.php';

        Event::listen('permissions', function () {
            return [
                'admin.controlx.view' => 'View ControlX dashboard',
                'admin.controlx.manage' => 'ControlX: add, rename, remove, revoke VPS and generate install commands',
                'admin.controlx.restart' => 'ControlX: restart VPS',
                'admin.controlx.password' => 'ControlX: change the system password of a VPS',
                'admin.controlx.access' => 'ControlX: give users access to a VPS and set their permissions',
            ];
        });

        // Home page: a logged-in customer sees the VPS an administrator gave them access to.
        // Always returns a view (it renders nothing for guests / users without access), so the theme never gets null.
        // Portal/default layouts call hook('pages.home'); the Citadel landing layout calls pages.home1/2/3 instead;
        // the client dashboard (/dashboard) calls pages.dashboard.
        // home1 sits right under the hero section. To move it lower on the landing page use 'pages.home2' or 'pages.home3'.
        $homeSection = function () {
            $grants = collect();
            try {
                if (Auth::check() && Schema::hasTable('controlx_access')) {
                    $grants = Models\VpsAccess::with('vps')->where('user_id', Auth::id())->get()
                        ->filter(fn ($a) => $a->vps)->values();
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return ['view' => view('controlx::client.home', ['grants' => $grants])];
        };
        foreach (['pages.home', 'pages.home1', 'pages.dashboard'] as $hookName) {
            Event::listen($hookName, $homeSection);
        }

        // Piggy-back on Paymenter's own cron (php artisan schedule:run).
        app()->booted(function () {
            $schedule = app(Schedule::class);
            $schedule->call(fn () => CleanupService::run())->name('controlx-cleanup')->hourly()->withoutOverlapping();
            $schedule->call(fn () => (new CommandService())->expireStale())->name('controlx-expire-commands')->everyMinute();
        });
    }

    public function getConfig($values = [])
    {
        $link = '';
        try {
            $link = Admin\Pages\ControlXDashboardPage::getUrl();
        } catch (\Throwable $e) {
            // Only available once the extension is enabled.
        }

        $d = Settings::DEFAULTS;

        return [
            [
                'name' => 'Notice',
                'type' => 'placeholder',
                'label' => new HtmlString($link
                    ? 'ControlX dashboard: <a class="text-primary-600" href="' . e($link) . '">open ControlX</a> (see the admin sidebar).'
                    : 'Enable this extension above, then open <b>ControlX</b> from the admin sidebar.'),
            ],
            [
                'name' => 'api_base_url', 'label' => 'Public base URL (HTTPS)', 'type' => 'text', 'required' => false,
                'default' => '', 'validation' => 'nullable|url',
                'description' => 'Leave empty to use APP_URL. Agents connect here, so it must be a public https:// address, e.g. https://billing.example.com',
            ],
            ['name' => 'metrics_interval', 'label' => 'Metrics interval (seconds)', 'type' => 'text', 'default' => (string) $d['metrics_interval'], 'validation' => 'nullable|integer|min:5|max:60', 'description' => '5-60. How often the agent sends CPU/RAM/network samples.'],
            ['name' => 'heartbeat_interval', 'label' => 'Heartbeat interval (seconds)', 'type' => 'text', 'default' => (string) $d['heartbeat_interval'], 'validation' => 'nullable|integer|min:10|max:300', 'description' => '10-300.'],
            ['name' => 'disk_interval', 'label' => 'Disk collection interval (seconds)', 'type' => 'text', 'default' => (string) $d['disk_interval'], 'validation' => 'nullable|integer|min:30|max:3600', 'description' => '30-3600.'],
            ['name' => 'command_poll_interval', 'label' => 'Command polling interval (seconds)', 'type' => 'text', 'default' => (string) $d['command_poll_interval'], 'validation' => 'nullable|integer|min:5|max:60', 'description' => '5-60. How quickly a restart request reaches the VPS.'],
            ['name' => 'offline_threshold', 'label' => 'Offline threshold (seconds)', 'type' => 'text', 'default' => (string) $d['offline_threshold'], 'validation' => 'nullable|integer|min:30|max:3600', 'description' => 'A VPS without a heartbeat for this long is shown as offline.'],
            ['name' => 'pairing_ttl_minutes', 'label' => 'Install command validity (minutes)', 'type' => 'text', 'default' => (string) $d['pairing_ttl_minutes'], 'validation' => 'nullable|integer|min:1|max:1440', 'description' => 'Pairing tokens expire after this time and work only once.'],
            ['name' => 'command_timeout_minutes', 'label' => 'Restart timeout (minutes)', 'type' => 'text', 'default' => (string) $d['command_timeout_minutes'], 'validation' => 'nullable|integer|min:2|max:60', 'description' => 'A restart without confirmation after this time is shown as timed out.'],
            ['name' => 'metrics_retention_days', 'label' => 'Metrics retention (days)', 'type' => 'text', 'default' => (string) $d['metrics_retention_days'], 'validation' => 'nullable|integer|min:7|max:365', 'description' => 'Minimum 7 (needed for the 7-day graph). Older samples are deleted hourly.'],
            ['name' => 'audit_retention_days', 'label' => 'Audit log retention (days)', 'type' => 'text', 'default' => (string) $d['audit_retention_days'], 'validation' => 'nullable|integer|min:30|max:3650', 'description' => 'Also applies to restart history.'],
        ];
    }

    /** Server-side permission check used by every admin page, action and endpoint. */
    public static function can(string $ability): bool
    {
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        // Paymenter's own role check (a role with "*" passes everything).
        return method_exists($user, 'hasPermission')
            ? (bool) $user->hasPermission($ability)
            : $user->can($ability);
    }

    public function installed(...$args)
    {
        ExtensionHelper::runMigrations($this->migrationsPath());
    }

    public function enabled(...$args)
    {
        // Idempotent: also covers extensions that were copied in and enabled in one go.
        ExtensionHelper::runMigrations($this->migrationsPath());
        Settings::flush();
    }

    public function upgraded(...$args)
    {
        ExtensionHelper::runMigrations($this->migrationsPath());
    }

    public function updated(...$args)
    {
        Settings::flush();
    }

    // uninstalled(): the tables are intentionally kept so no monitoring history is lost by accident.
    // See README ("Removing ControlX completely") to drop them.

    private function migrationsPath(): string
    {
        return ltrim(str_replace(base_path(), '', __DIR__ . '/' . self::MIGRATIONS), '/\\');
    }

    /** Files were copied over an existing install: create the new table/column once, without a manual step. */
    private function ensureSchema(): void
    {
        try {
            if (Cache::get('controlx.schema.v111')) {
                return;
            }
            if (Schema::hasTable('controlx_vps')
                && (! Schema::hasTable('controlx_access') || ! Schema::hasColumn('controlx_commands', 'secret') || ! Schema::hasColumn('controlx_access', 'can_rename'))) {
                ExtensionHelper::runMigrations($this->migrationsPath());
            }
            if (Schema::hasColumn('controlx_access', 'can_rename')) {
                Cache::forever('controlx.schema.v111', true);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('controlx-pair', fn (Request $r) => Limit::perMinute(10)->by('cx-pair|' . $r->ip()));

        RateLimiter::for('controlx-agent', function (Request $r) {
            $id = explode('.', substr((string) $r->bearerToken(), 0, 40))[0] ?? '';

            // Keyed by agent id AND ip, so a stranger spamming an id cannot lock the real agent out.
            return Limit::perMinute(120)->by('cx-agent|' . $id . '|' . $r->ip());
        });

        RateLimiter::for('controlx-download', fn (Request $r) => Limit::perMinute(30)->by('cx-dl|' . $r->ip()));
    }
}
