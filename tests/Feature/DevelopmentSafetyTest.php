<?php

namespace Tests\Feature;

use App\Events\Setting\Saved;
use App\Helpers\ExtensionHelper;
use App\Jobs\Server\CreateJob;
use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\InvoicePolicy;
use App\Policies\ServicePolicy;
use App\Policies\TicketPolicy;
use App\Providers\SettingsProvider;
use App\Support\LocalIntegrations;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DevelopmentSafetyTest extends TestCase
{
    public function test_application_boots_with_provider_routes_absent(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertTrue(Route::has('home'));
        $this->assertTrue(Route::has('login'));
        $this->assertFalse(Route::has('extensions.gateways.stripe.webhook'));
        $this->assertFalse(Route::has('virtpanel.monitor-cron'));
        $this->assertFalse(Route::has('proxtree.services.index'));
        $this->withoutVite()->get('/oauth/google/callback')->assertNotFound();
    }

    public function test_provider_records_are_excluded_from_boot_and_admin_discovery(): void
    {
        DB::beginTransaction();

        try {
            DB::table('extensions')->insert([
                ['name' => 'Test', 'extension' => 'Stripe', 'type' => 'gateway', 'enabled' => false],
                ['name' => 'Test', 'extension' => 'VirtPanel', 'type' => 'server', 'enabled' => true],
                ['name' => 'Test', 'extension' => 'DiscordNotifications', 'type' => 'other', 'enabled' => true],
                ['name' => 'Test', 'extension' => 'CitadelEditor', 'type' => 'other', 'enabled' => true],
            ]);

            $this->assertSame(['CitadelEditor'], ExtensionHelper::getBootableExtensions()->pluck('extension')->all());
        } finally {
            DB::rollBack();
        }
    }

    public static function restrictedEnvironments(): array
    {
        return [['local', 'smtp'], ['testing', 'array']];
    }

    #[DataProvider('restrictedEnvironments')]
    public function test_database_settings_cannot_override_safe_url_or_mail(string $environment, string $mailer): void
    {
        $this->app->instance('env', $environment);
        (new SettingsProvider($this->app))->register();
        Cache::put('settings', collect([
            'app_url' => 'https://outside.invalid',
            'mail_host' => 'outside.invalid',
            'mail_port' => 587,
            'mail_username' => 'synthetic-user',
            'oauth_google' => true,
        ]));

        SettingsProvider::getSettings(force: true);

        foreach (['app_url' => 'https://outside.invalid', 'mail_host' => 'outside.invalid', 'oauth_google' => true] as $key => $value) {
            new Saved(new Setting(['key' => $key, 'value' => $value]));
        }

        $this->assertSame('http://localhost:8080', config('app.url'));
        $this->assertSame('http://localhost:8080', url('/'));
        $this->assertSame($mailer, config('mail.default'));
        $this->assertSame([$mailer], array_keys(config('mail.mailers')));
        $this->assertFalse(config('settings.oauth_google'));

        if ($mailer === 'smtp') {
            $this->assertSame('mailpit', config('mail.mailers.smtp.host'));
            $this->assertSame(1025, config('mail.mailers.smtp.port'));
            $this->assertNull(config('mail.mailers.smtp.url'));
            $this->assertNull(config('mail.mailers.smtp.username'));
        } else {
            $this->assertSame('array', config('mail.mailers.array.transport'));
        }
    }

    public function test_payment_initiation_is_rejected_before_adapter_resolution(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(LocalIntegrations::BLOCKED);

        ExtensionHelper::pay(new Gateway, new Invoice);
    }

    public function test_recurring_charge_is_rejected_before_adapter_resolution(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(LocalIntegrations::BLOCKED);

        ExtensionHelper::charge(new Gateway, new Invoice, new BillingAgreement);
    }

    public static function providerLifecycleActions(): array
    {
        return [['createServer'], ['suspendServer'], ['unsuspendServer'], ['terminateServer'], ['upgradeServer']];
    }

    #[DataProvider('providerLifecycleActions')]
    public function test_provisioning_is_rejected_before_adapter_resolution(string $action): void
    {
        $service = (new Service)->setRelation('product', (new Product)->setRelation('server', new Server));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(LocalIntegrations::BLOCKED);

        ExtensionHelper::{$action}($service);
    }

    public function test_provider_config_test_reports_that_it_was_blocked(): void
    {
        $this->assertSame(LocalIntegrations::BLOCKED, ExtensionHelper::testConfig(new Server, []));
        $this->assertSame([], ExtensionHelper::getCheckoutGateways(0, 'USD', 'cart'));
    }

    public function test_synthetic_transports_can_be_faked_without_running_provider_code(): void
    {
        Http::fake(['https://payments.invalid/test' => Http::response(['reference' => 'test-payment'])]);
        $this->assertSame('test-payment', Http::post('https://payments.invalid/test')->json('reference'));

        CreateJob::dispatch(new Service);
        Queue::assertPushed(CreateJob::class);
    }

    public function test_unexpected_http_requests_are_rejected(): void
    {
        $url = 'https://unexpected.invalid/';

        $this->expectException(StrayRequestException::class);
        $this->expectExceptionMessage($url);

        Http::get($url);
    }

    public function test_customer_policies_allow_owner_and_deny_other_customer(): void
    {
        $owner = (new User)->forceFill(['id' => 1]);
        $other = (new User)->forceFill(['id' => 2]);

        foreach ([Service::class => new ServicePolicy, Invoice::class => new InvoicePolicy, Ticket::class => new TicketPolicy] as $model => $policy) {
            $record = (new $model)->forceFill(['user_id' => 1]);
            $this->assertTrue($policy->view($owner, $record));
            $this->assertFalse($policy->view($other, $record));
        }
    }
}
