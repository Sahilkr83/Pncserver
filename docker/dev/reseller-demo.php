<?php

use App\Models\User;
use App\ResellerCore\Settings;
use App\ResellerCore\Workflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
$host = getenv('PAYMENTER_VERIFY_DB_HOSTNAME');
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['create', 'cleanup'], true)
    || getenv('APP_ENV') !== 'local' || getenv('DB_CONNECTION') !== 'mariadb'
    || getenv('DB_HOST') !== 'database' || getenv('DB_PORT') !== '3306'
    || getenv('DB_DATABASE') !== 'paymenter_local' || getenv('DB_URL') || getenv('DB_SOCKET')
    || getenv('APP_CONFIG_CACHE') || is_file("$root/bootstrap/cache/config.php") || is_file("$root/.env.local")
    || !$host || !preg_match('/^[a-zA-Z0-9-]+$/D', $host)) {
    fwrite(STDERR, "Refusing to run outside the verified local Compose application.\n");
    exit(1);
}
try {
    $pdo = new PDO('mysql:host=database;port=3306;dbname=paymenter_local', getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_TIMEOUT => 3]);
    if ($pdo->query('SELECT DATABASE(), @@hostname')->fetch(PDO::FETCH_NUM) !== ['paymenter_local', $host]) {
        throw new RuntimeException;
    }
} catch (Throwable) {
    fwrite(STDERR, "Could not verify the local database identity.\n");
    exit(1);
}
unset($pdo);

require "$root/vendor/autoload.php";
$app = require "$root/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();
$connection = DB::connection();
if (!$app->environment('local') || $connection->getName() !== 'mariadb'
    || $connection->getConfig('host') !== 'database' || $connection->getDatabaseName() !== 'paymenter_local'
    || !$connection->selectOne('SELECT @@hostname = ? AS verified', [$host])->verified
    || !Schema::hasTable('ext_virtpanel_servers')) {
    throw new RuntimeException('The verified local database must have the VirtPanel allocation schema.');
}

$marker = '[Local reseller demo]';
$slug = 'local-reseller-demo';
$scenarios = ['no-service', 'one-service', 'multiple-services', 'inactive-service', 'unsupported', 'pending', 'approved', 'admin'];
$emails = array_map(fn ($scenario) => "$scenario@reseller-demo.invalid", $scenarios);
$password = Str::random(24);

DB::transaction(function () use ($argv, $marker, $slug, $scenarios, $emails, $password) {
    $settings = Settings::query()->lockForUpdate()->findOrFail(1);
    $users = DB::table('users')->whereIn('email', $emails)->where('first_name', $marker);
    $category = DB::table('categories')->where('slug', $slug)->where('name', $marker);
    $providers = DB::table('extensions')->where('type', 'server')->where('name', $marker);
    $cluster = DB::table('ext_virtpanel_clusters')->where('name', $marker)->where('host', 'reseller-demo.invalid');
    $roles = DB::table('roles')->where('name', $marker);
    $configuration = $settings->configuration;

    if ($argv[1] === 'cleanup') {
        $userIds = $users->pluck('id');
        $productIds = DB::table('products')->whereIn('category_id', $category->pluck('id'))
            ->whereIn('server_id', $providers->pluck('id'))->whereIn('slug', ["$slug-a", "$slug-b", "$slug-unsupported"])->pluck('id');
        $services = DB::table('services')->whereIn('user_id', $userIds)->whereIn('product_id', $productIds)->whereNull('order_id');
        $serviceIds = $services->pluck('id');
        $applications = DB::table('reseller_applications')->whereIn('user_id', $userIds)->whereIn('service_id', $serviceIds);
        $applicationIds = $applications->pluck('id');
        if (array_intersect($configuration['products'], $productIds->all())
            || DB::table('services')->whereIn('product_id', $productIds)->whereNotIn('id', $serviceIds)->exists()
            || DB::table('services')->whereIn('user_id', $userIds)->whereNotIn('id', $serviceIds)->exists()
            || DB::table('reseller_applications')->whereIn('user_id', $userIds)->whereNotIn('id', $applicationIds)->exists()
            || DB::table('products')->whereIn('server_id', $providers->pluck('id'))->whereNotIn('id', $productIds)->exists()
            || DB::table('products')->whereIn('category_id', $category->pluck('id'))->whereNotIn('id', $productIds)->exists()
            || DB::table('ext_virtpanel_servers')->whereIn('cluster_id', $cluster->pluck('id'))->where(fn ($query) => $query->whereNull('service_id')->orWhereNotIn('service_id', $serviceIds))->exists()
            || DB::table('ext_virtpanel_servers')->whereIn('service_id', $serviceIds)->whereNotIn('cluster_id', $cluster->pluck('id'))->exists()
            || DB::table('users')->whereIn('role_id', $roles->pluck('id'))->whereNotIn('id', $userIds)->exists()
            || DB::table('reseller_form_versions')->whereIn('published_by', $userIds)->exists()
            || DB::table('reseller_events')->whereIn('actor_id', $userIds)
                ->where(fn ($query) => $query->whereNull('application_id')->orWhereNotIn('application_id', $applicationIds))->exists()
            || DB::table('reseller_events')->whereIn('application_id', $applicationIds)->whereNotNull('actor_id')->whereNotIn('actor_id', $userIds)->exists()
            || DB::table('orders')->whereIn('user_id', $userIds)->exists()
            || DB::table('tickets')->whereIn('user_id', $userIds)->exists()) {
            throw new RuntimeException('Remove demo products from the reseller allowlist and review records attached to the demo before cleanup.');
        }

        DB::table('reseller_events')->whereIn('application_id', $applicationIds)->delete();
        DB::table('resellers')->whereIn('application_id', $applicationIds)->whereIn('user_id', $userIds)->delete();
        $applications->delete();
        $services->delete();
        foreach (\App\Models\Product::whereKey($productIds->all())->get() as $product) {
            $product->plans()->delete();
        }
        DB::table('products')->whereIn('id', $productIds)->delete();
        $category->delete();
        $cluster->delete();
        $providers->delete();
        $users->delete();
        $roles->delete();

        return;
    }

    if (DB::table('users')->whereIn('email', $emails)->exists() || DB::table('categories')->where('slug', $slug)->exists()
        || $providers->exists() || $cluster->exists() || $roles->exists() || !$settings->activeForm) {
        throw new RuntimeException('Demo records already exist or no published form is available.');
    }

    $role = DB::table('roles')->insertGetId(['name' => $marker, 'permissions' => json_encode([
        'admin.reseller.applications.view', 'admin.reseller.applications.review', 'admin.reseller.applications.decide',
        'admin.reseller.accounts.manage', 'admin.reseller.settings.manage', 'admin.reseller.forms.manage',
        'admin.reseller.forms.publish', 'admin.reseller.audit.view',
    ], JSON_THROW_ON_ERROR)]);
    $hashed = Hash::make($password);
    $actors = [];
    foreach ($scenarios as $scenario) {
        $actors[$scenario] = User::withoutEvents(fn () => User::forceCreate([
            'first_name' => $marker, 'last_name' => $scenario, 'email' => "$scenario@reseller-demo.invalid",
            'email_verified_at' => now(), 'password' => $hashed, 'role_id' => $scenario === 'admin' ? $role : null,
        ]));
    }

    $categoryId = DB::table('categories')->insertGetId(['name' => $marker, 'slug' => $slug, 'full_slug' => $slug]);
    $virtPanel = DB::table('extensions')->insertGetId(['name' => $marker, 'extension' => 'VirtPanel', 'type' => 'server', 'enabled' => false]);
    $unsupported = DB::table('extensions')->insertGetId(['name' => $marker, 'extension' => 'Pterodactyl', 'type' => 'server', 'enabled' => false]);
    $clusterId = DB::table('ext_virtpanel_clusters')->insertGetId([
        'name' => $marker, 'host' => 'reseller-demo.invalid', 'token_id' => 'synthetic', 'token_secret' => 'synthetic', 'active' => false,
    ]);
    $products = [];
    foreach (['a' => $virtPanel, 'b' => $virtPanel, 'unsupported' => $unsupported] as $type => $provider) {
        $product = \App\Models\Product::create([
            'name' => "$marker $type", 'slug' => "$slug-$type", 'description' => 'Synthetic local test product.',
            'category_id' => $categoryId, 'server_id' => $provider, 'hidden' => $type !== 'a',
        ]);
        $product->plans()->create(['name' => 'Synthetic local plan', 'type' => 'free', 'billing_period' => 1, 'billing_unit' => 'month']);
        $products[$type] = $product->id;
    }

    $addService = function ($scenario, $product, $vmid) use ($actors, $products, $clusterId) {
        $id = DB::table('services')->insertGetId([
            'user_id' => $actors[$scenario]->id, 'product_id' => $products[$product],
            'status' => $scenario === 'inactive-service' ? 'suspended' : 'active',
            'currency_code' => config('settings.default_currency'), 'price' => 0,
        ]);
        if ($vmid) {
            DB::table('ext_virtpanel_servers')->insert([
                'service_id' => $id, 'cluster_id' => $clusterId, 'vmid' => $vmid,
                'node' => 'demo', 'hostname' => 'demo', 'status' => 'active',
            ]);
        }

        return $id;
    };
    $addService('one-service', 'a', 101);
    $addService('multiple-services', 'a', 102);
    $addService('multiple-services', 'b', 103);
    $addService('inactive-service', 'a', 104);
    $addService('unsupported', 'unsupported', null);

    // Use real workflow checks for the seeded statuses. Restore settings before committing.
    $settings->configuration = array_replace($configuration, [
        'enabled' => true, 'minimum_services' => 1, 'products' => [$products['a']],
        'notify_customer' => false, 'notify_admins' => false,
    ]);
    $settings->saveOrFail();
    $answers = [];
    foreach ($settings->activeForm->fields as $field) {
        if ($field['enabled'] && $field['required'] && !in_array($field['type'], ['section', 'help'], true)) {
            $answers[$field['id']] = match ($field['type']) {
                'email' => 'applicant@reseller-demo.invalid', 'tel' => '+91 1234567890', 'url' => 'https://reseller-demo.invalid',
                'date' => '2026-12-01', 'number' => $field['min_value'] ?? 1, 'checkbox' => true,
                'select', 'radio' => $field['options'][0], 'multiple' => [$field['options'][0]],
                default => 'Synthetic local reseller application',
            };
        }
    }
    foreach (['pending' => 105, 'approved' => 106] as $scenario => $vmid) {
        $application = Workflow::submit($actors[$scenario], [
            'service_id' => $addService($scenario, 'a', $vmid), 'accepted' => true, 'answers' => $answers,
            'form_version' => $settings->active_form_id, 'terms_version' => $settings->terms_version,
            'settings_revision' => $settings->revision,
        ]);
        if ($scenario === 'approved') {
            Workflow::review($actors['admin'], $application, 'approve');
        }
    }
    $settings->configuration = $configuration;
    $settings->saveOrFail();
});

if ($argv[1] === 'create') {
    echo implode("\n", $emails), "\nSynthetic local password: $password\n";
} else {
    echo "Removed synthetic reseller demo records.\n";
}
