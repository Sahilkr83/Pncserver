<?php

namespace App\Providers;

use App\Classes\Settings;
use App\Models\Setting;
use App\Support\LocalIntegrations;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Qirolab\Theme\Theme;

class SettingsProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        if (!LocalIntegrations::restricted()) {
            return;
        }

        $testing = $this->app->environment('testing');
        $url = LocalIntegrations::safeSettings()['app_url'];
        config([
            'app.url' => $url,
            'app.telemetry_enabled' => false,
            'app.debug' => false,
            'filament.cache_path' => storage_path('framework/filament-local'),
            'filesystems.disks.public.url' => $url . '/storage',
            'mail.default' => $testing ? 'array' : 'smtp',
            'mail.mailers' => $testing
                ? ['array' => ['transport' => 'array']]
                : ['smtp' => [
                    'transport' => 'smtp',
                    'scheme' => 'smtp',
                    'host' => 'mailpit',
                    'port' => 1025,
                    'auto_tls' => false,
                    'timeout' => 5,
                ]],
        ]);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->getSettings();

        if (LocalIntegrations::restricted()) {
            URL::forceScheme('http');
            URL::forceRootUrl(config('app.url'));
        }

        // Register the active theme's view folders.
        $theme = config('settings.theme', 'default');
        $themeViews = base_path('themes/' . $theme . '/views');
        $themeLayouts = $themeViews . '/layouts';

        if (is_dir($themeViews)) {
            app('view')->addLocation($themeViews);
        }

        if (is_dir($themeLayouts)) {
            app('view')->addNamespace('layouts', $themeLayouts);
        }
    }

    public static function getSettings($force = false): void
    {
        if (config('settings') && !empty(config('settings')) && !$force) {
            return;
        }
        try {
            // Load settings from cache
            $settings = Cache::get('settings', []);
            if (empty($settings)) {
                $settings = Setting::where('settingable_type', null)->get()->pluck('value', 'key');
                Cache::put('settings', $settings);
            }
            // Is the current command a config:cache command?
            if (isset($_SERVER['argv']) && (in_array('config:cache', $_SERVER['argv']) || in_array('optimize', $_SERVER['argv']) || in_array('app:optimize', $_SERVER['argv']))) {
                return;
            }
            if (LocalIntegrations::restricted()) {
                $settings = collect($settings)->merge(LocalIntegrations::safeSettings());
            }

            config(['settings' => $settings]);
            foreach (Settings::settings() as $settings) {
                foreach ($settings as $setting) {
                    $override = $setting['override'] ?? null;
                    if (!$override || config("settings.$setting[name]") === null) {
                        continue;
                    }

                    if (LocalIntegrations::blocksSettingOverride($override)) {
                        continue;
                    }

                    config([$override => config("settings.$setting[name]")]);
                }
            }

            include_once app_path('Classes/helpers.php');

            date_default_timezone_set(config('settings.timezone', 'UTC'));

            Theme::set(config('settings.theme', 'default'), 'default');

            if (Str::startsWith(config('app.url') ?? '', 'https://')) {
                URL::forceScheme('https');
            }
            URL::forceRootUrl(config('app.url'));

            Config::set('filesystems.disks.public.url', config('app.url') . '/storage');
        } catch (Exception $e) {
            // Do nothing
        }
    }

    public static function flushCache()
    {
        Cache::forget('settings');
        // Restart queue worker
        Artisan::call('queue:restart');
        self::getSettings(true);
    }
}
