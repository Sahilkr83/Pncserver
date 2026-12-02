<?php

use App\Models\BillingAgreement;
use App\Models\Extension;
use App\Models\Gateway;
use App\Models\Server;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ini_set('display_errors', '0');
ini_set('log_errors', '0');

$root = dirname(__DIR__, 2);
$checks = [];
$expectedHostname = getenv('PAYMENTER_VERIFY_DB_HOSTNAME');
$checks['database_environment_matches'] = getenv('APP_ENV') === 'local'
    && getenv('DB_CONNECTION') === 'mariadb'
    && getenv('DB_HOST') === 'database'
    && getenv('DB_PORT') === '3306'
    && getenv('DB_DATABASE') === 'paymenter_local'
    && !getenv('DB_URL')
    && !getenv('DB_SOCKET')
    && !getenv('APP_CONFIG_CACHE')
    && !is_file($root . '/bootstrap/cache/config.php')
    && !is_file($root . '/.env.local')
    && is_string($expectedHostname)
    && preg_match('/^[a-zA-Z0-9-]+$/D', $expectedHostname) === 1;

ob_start();

$stage = 'oauth_and_filesystem';

try {
    $keyPaths = [$root . '/storage/oauth-private.key', $root . '/storage/oauth-public.key'];
    $checks['oauth_private_readable'] = is_readable($keyPaths[0]);
    $checks['oauth_public_readable'] = is_readable($keyPaths[1]);
    $private = $checks['oauth_private_readable'] ? @openssl_pkey_get_private('file://' . $keyPaths[0]) : false;
    $public = $checks['oauth_public_readable'] ? @openssl_pkey_get_public('file://' . $keyPaths[1]) : false;
    $checks['oauth_pair_matches'] = $private && $public
        && openssl_pkey_get_details($private)['key'] === openssl_pkey_get_details($public)['key'];

    foreach (['storage', 'storage/app/private', 'storage/framework', 'bootstrap/cache', 'public'] as $directory) {
        $path = $root . '/' . $directory;
        $checks[$directory . '_fpm_writable'] = is_writable($path);
        $checks[$directory . '_world_writable'] = ((fileperms($path) ?: 0) & 0002) !== 0;
    }
    $checks['dotenv_fpm_readable'] = is_readable($root . '/.env');
    $checks['dotenv_mode_0600'] = ((fileperms($root . '/.env') ?: 0) & 0777) === 0600;
    $checks['oauth_private_mode_0600'] = ((fileperms($keyPaths[0]) ?: 0) & 0777) === 0600;
    $checks['public_storage_symlink_present'] = is_link($root . '/public/storage');

    if ($checks['database_environment_matches']) {
        $stage = 'database_identity';
        $pdo = new PDO(
            'mysql:host=database;port=3306;dbname=paymenter_local',
            getenv('DB_USERNAME'),
            getenv('DB_PASSWORD'),
            [PDO::ATTR_TIMEOUT => 3],
        );

        $checks['database_identity_matches'] = $pdo->query('SELECT DATABASE(), @@hostname')->fetch(PDO::FETCH_NUM)
            === ['paymenter_local', $expectedHostname];
        unset($pdo);

        if ($checks['database_identity_matches']) {
            $stage = 'composer_autoload';
            require $root . '/vendor/autoload.php';
            $stage = 'application_creation';
            $app = require $root . '/bootstrap/app.php';
            $stage = 'laravel_bootstrap';
            $app->make(Kernel::class)->bootstrap();

            $stage = 'effective_database';

            $connection = DB::connection();
            $checks['effective_database_matches'] = $connection->getName() === 'mariadb'
                && $connection->getConfig('host') === 'database'
                && $connection->getDatabaseName() === 'paymenter_local';

            if ($checks['effective_database_matches']) {
                $stage = 'cache_and_session_config';
                $checks['cache_driver_is_redis'] = config('cache.default') === 'redis';
                $checks['session_driver_is_redis'] = config('session.driver') === 'redis';
                $checks['session_uses_default_redis_connection'] = config('session.connection') === 'default';
                $stage = 'redis_default_ping';
                $checks['redis_ping_ok'] = (bool) app('redis')->connection('default')->ping();
                $stage = 'redis_cache_ping';
                $checks['redis_cache_ping_ok'] = (bool) app('redis')->connection(config('cache.stores.redis.connection'))->ping();
                $stage = 'effective_url_and_mail';
                $checks['effective_url_is_loopback'] = config('app.url') === 'http://localhost:8080'
                    && url('/') === 'http://localhost:8080';
                $checks['effective_mail_is_mailpit'] = array_keys(config('mail.mailers')) === ['smtp']
                    && config('mail.default') === 'smtp'
                    && config('mail.mailers.smtp.host') === 'mailpit'
                    && (int) config('mail.mailers.smtp.port') === 1025
                    && !config('mail.mailers.smtp.url')
                    && !config('mail.mailers.smtp.username')
                    && !config('mail.mailers.smtp.password');
                $stage = 'extension_routes';
                $checks['extension_routes_absent'] = !app('router')->has('virtpanel.monitor-cron')
                    && !app('router')->has('extensions.gateways.stripe.webhook')
                    && !app('router')->has('proxtree.services.index');

                foreach (['server' => Server::class, 'gateway' => Gateway::class] as $type => $model) {
                    $stage = $type . '_records';
                    $records = Extension::where('type', $type);
                    $checks[$type . '_records'] = (clone $records)->count();
                    $checks[$type . '_enabled_records'] = (clone $records)->where('enabled', true)->count();
                    $checks[$type . '_records_with_settings'] = (clone $records)->whereExists(function ($query) use ($model) {
                        $query->selectRaw('1')->from('settings')
                            ->whereColumn('settings.settingable_id', 'extensions.id')
                            ->whereIn('settings.settingable_type', [$model, Extension::class])
                            ->whereNotNull('settings.value')->where('settings.value', '!=', '');
                    })->count();
                }
                $stage = 'product_associations';
                $checks['products_assigned_to_server'] = DB::table('products')->whereNotNull('server_id')->count();
                $stage = 'billing_agreements';
                $checks['billing_agreements'] = BillingAgreement::count();
            }
        }
    }
} catch (Throwable $exception) {
    $checks['runtime_check_error'] = true;
    $checks['runtime_error_stage'] = $stage;
    $class = get_class($exception);
    $checks['runtime_error_class'] = str_contains($class, '@') ? 'anonymous throwable' : $class;
    $file = $exception->getFile();
    if (str_starts_with($file, $root . '/')) {
        $checks['runtime_error_file'] = substr($file, strlen($root) + 1);
        $checks['runtime_error_line'] = $exception->getLine();
    }
    // Exception messages and traces can contain credentials, SQL, and connection strings.
}

ob_end_clean();
echo json_encode($checks, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;

$required = [
    'oauth_pair_matches', 'dotenv_mode_0600', 'oauth_private_mode_0600', 'effective_database_matches',
    'cache_driver_is_redis', 'session_driver_is_redis', 'session_uses_default_redis_connection',
    'redis_ping_ok', 'redis_cache_ping_ok', 'effective_url_is_loopback', 'effective_mail_is_mailpit',
    'extension_routes_absent',
];
foreach ($required as $check) {
    if (($checks[$check] ?? false) !== true) {
        exit(2);
    }
}

foreach ($checks as $check => $result) {
    if (($check === 'runtime_check_error' || str_ends_with($check, '_world_writable')) && $result === true) {
        exit(2);
    }
}

