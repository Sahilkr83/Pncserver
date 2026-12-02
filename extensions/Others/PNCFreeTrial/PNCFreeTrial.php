<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use App\Events\Invoice\Paid as InvoicePaid;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCFreeTrial\Listeners\HandleInvoicePaid;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\Settings;

#[ExtensionMeta(
    name: 'PNC Free Trial',
    description: 'Free and paid trials with manual approval, per-product eligibility, anti-abuse limits, adapter-based provisioning and verified automatic deletion.',
    version: '0.2.0',
    author: 'PNC Servers',
)]
class PNCFreeTrial extends Extension
{
    private const MIGRATIONS = 'extensions/Others/PNCFreeTrial/database/migrations';

    /**
     * No extension-level settings here: all configuration lives in the
     * PNC Free Trial admin pages (pnc_trial_settings / pnc_trial_products).
     */
    public function getConfig($values = []): array
    {
        return [];
    }

    public function boot()
    {
        // Admin permissions (shown in Admin -> Roles).
        $permissions = fn () => [
            'admin.pnc-free-trial.view' => 'PNC Free Trial: view requests, trials and logs',
            'admin.pnc-free-trial.approve' => 'PNC Free Trial: approve, reject and request information',
            'admin.pnc-free-trial.manage' => 'PNC Free Trial: extend, suspend and terminate trials',
            'admin.pnc-free-trial.settings' => 'PNC Free Trial: products, pricing, restrictions and settings',
        ];
        Event::listen('permissions', $permissions);
        Event::listen('api.permissions', $permissions);

        // Paid trials: provisioning is triggered only from Paymenter's own paid-invoice event.
        Event::listen(InvoicePaid::class, HandleInvoicePaid::class);

        // Next phases register here: expiry/deletion scheduler, routes, Livewire components, admin pages.
    }

    public function installed()
    {
        ExtensionHelper::runMigrations(self::MIGRATIONS);
        $this->ensureSecret();
    }

    public function upgraded($oldVersion = null)
    {
        ExtensionHelper::runMigrations(self::MIGRATIONS);
        $this->ensureSecret();
    }

    /**
     * Intentionally does NOT drop tables: trial history must survive.
     * See README -> Uninstall for the explicit, manual rollback.
     */
    public function uninstalled() {}

    /** Key for hashing anti-abuse signals. Generated once. Changing it later orphans old signals. */
    private function ensureSecret(): void
    {
        if (Schema::hasTable('pnc_trial_settings') && !Settings::get('signal_secret')) {
            Settings::set('signal_secret', Str::random(64));
        }
    }
}
