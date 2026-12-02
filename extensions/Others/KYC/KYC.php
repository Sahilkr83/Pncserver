<?php

namespace Paymenter\Extensions\Others\KYC;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\User\Deleted as UserDeleted;
use App\Helpers\ExtensionHelper;
use App\Jobs\Server\CreateJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\KYC\Http\Middleware\KycMiddleware;
use Paymenter\Extensions\Others\KYC\Livewire\Index;
use Paymenter\Extensions\Others\KYC\Models\Hold;
use Paymenter\Extensions\Others\KYC\Services\KycService;

#[ExtensionMeta(
    name: 'PNC KYC',
    description: 'Mandatory KYC after login (optionally only for selected categories / products) (Aadhaar / PAN / Driving Licence / Passport, front + back), top banner, customer dashboard, live selfie (camera), order holds, encrypted storage and audit logs.',
    version: '1.5.1',
    author: 'PNC Servers',
)]
class KYC extends Extension
{
    public function getConfig($values = [])
    {
        $yn = ['yes' => 'Yes', 'no' => 'No'];

        // Show admins the real ids next to the scope fields
        $cats = $prods = '';
        try {
            $cats = \App\Models\Category::orderBy('id')->get(['id', 'name'])->map(fn ($c) => $c->id . ' = ' . $c->name)->implode(' | ');
            $prods = \App\Models\Product::orderBy('id')->limit(200)->get(['id', 'name'])->map(fn ($p) => $p->id . ' = ' . $p->name)->implode(' | ');
        } catch (\Throwable) {
        }

        return [
            ['name' => 'kyc_enabled', 'label' => 'Turn KYC on', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true,
                'description' => 'Master switch. No: nothing is enforced (no forcing, blocking, holds, reminders or suspensions); stored data is kept. Tip: the simplified settings page is under PNC KYC > Settings in the admin menu.'],
            ['name' => 'force_login', 'label' => 'Force KYC after login', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true,
                'description' => 'Yes: customers who have not completed KYC are redirected to the KYC page on every page until they do. Staff are never forced.'],
            ['name' => 'force_until', 'label' => 'Keep forcing until', 'type' => 'select', 'default' => 'submitted', 'required' => true,
                'options' => ['submitted' => 'Documents are submitted (can browse while under review)', 'approved' => 'KYC is approved by staff'],
                'description' => 'Rejected customers are forced again until they re-submit.'],
            ['name' => 'force_scope', 'label' => 'Who is forced', 'type' => 'select', 'default' => 'all', 'required' => true,
                'options' => ['all' => 'All customers (new + existing)', 'new_users' => 'Only customers registered after install'],
                'description' => 'Existing customers with running services are forced too when "All" is selected.'],
            ['name' => 'force_allow_paths', 'label' => 'Pages still open while forced (comma separated)', 'type' => 'text', 'default' => 'invoices/*', 'required' => false,
                'description' => 'So customers can still pay invoices and keep services alive. /kyc, logout and admin are always open.'],
            ['name' => 'top_banner', 'label' => 'Show "Finish your KYC" banner at the top', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true,
                'description' => 'Shown on every page to customers whose KYC is not submitted or was rejected.'],
            ['name' => 'enforcement', 'label' => 'Enforcement', 'type' => 'select', 'default' => 'block', 'required' => true,
                'options' => ['block' => 'Block orders until KYC (every customer who is not verified)', 'hold' => 'Allow order, hold provisioning until KYC'],
                'description' => 'Block: no order can be created until KYC is verified. Hold: order is paid but service is not provisioned until KYC is approved.'],
            ['name' => 'blocked_paths', 'label' => 'Checkout paths to block (comma separated)', 'type' => 'text', 'default' => 'cart,cart/*,checkout,checkout/*', 'required' => false,
                'description' => 'Block mode: visiting these pages redirects to /kyc. Order creation itself is always blocked too.'],
            ['name' => 'require_mode', 'label' => 'Who needs KYC (Hold mode only)', 'type' => 'select', 'default' => 'all', 'required' => true,
                'options' => ['all' => 'All new orders', 'new_users' => 'Only new customers (registered after install)'],
                'description' => 'Renewals of already provisioned services are never blocked.'],
            ['name' => 'scope_mode', 'label' => 'KYC applies to', 'type' => 'select', 'default' => 'all', 'required' => true,
                'options' => ['all' => 'All products', 'only' => 'Only the selected categories / products', 'except' => 'All products EXCEPT the selected categories / products'],
                'description' => 'Works in Block and Hold mode. Order block, cart notice, holds, forced KYC, banner, existing-customer requests and deadline suspension then only touch products that need KYC. If nothing is selected below, All products is used.'],
            ['name' => 'scope_category_ids', 'label' => 'Category IDs (comma separated)', 'type' => 'text', 'required' => false,
                'description' => 'Sub-categories are included automatically. Example: 2,7. ' . ($cats !== '' ? 'Your categories: ' . $cats : '')],
            ['name' => 'scope_product_ids', 'label' => 'Product IDs (comma separated)', 'type' => 'text', 'required' => false,
                'description' => 'Example: 3,5,12. ' . ($prods !== '' ? 'Your products: ' . $prods : '')],
            ['name' => 'require_free_orders', 'label' => 'Require KYC for free orders', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true],
            ['name' => 'cart_notice', 'label' => 'Show heads-up on cart/checkout', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true],
            ['name' => 'deadline_days', 'label' => 'Verification deadline (days, 0 = none)', 'type' => 'text', 'default' => '7', 'required' => true, 'validation' => 'numeric'],
            ['name' => 'deadline_action', 'label' => 'When deadline passes', 'type' => 'select', 'default' => 'suspend', 'required' => true,
                'options' => ['suspend' => 'Suspend services (switched back on automatically after KYC)', 'none' => 'Only alert staff'],
                'description' => 'Customers who miss their deadline have all running services suspended (nothing is deleted). Held orders stay on hold. Everything is switched back on automatically once KYC is approved.'],
            ['name' => 'auto_request_existing', 'label' => 'Auto-request KYC from existing customers', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true,
                'description' => 'Yes: right after install/upgrade every existing customer is emailed once and their deadline clock starts (see "Verification deadline").'],
            ['name' => 'reminder_days', 'label' => 'Reminder interval (days, 0 = off)', 'type' => 'text', 'default' => '2', 'required' => true, 'validation' => 'numeric'],
            ['name' => 'retention_days', 'label' => 'Auto-delete documents after review (days, 0 = never)', 'type' => 'text', 'default' => '0', 'required' => true, 'validation' => 'numeric'],
            ['name' => 'selfie_required', 'label' => 'Require live selfie (camera capture)', 'type' => 'select', 'default' => 'yes', 'options' => $yn, 'required' => true,
                'description' => 'Yes: customer must take a selfie with the device camera (no gallery upload) along with the ID photos. Needs HTTPS.'],
            ['name' => 'max_file_mb', 'label' => 'Max file size (MB)', 'type' => 'text', 'default' => '5', 'required' => true, 'validation' => 'numeric'],
            ['name' => 'staff_emails', 'label' => 'Staff alert emails (comma separated)', 'type' => 'text', 'required' => false,
                'description' => 'Leave empty to alert every admin/staff user.'],
            ['name' => 'accent_color', 'label' => 'Accent color (CSS color, optional)', 'type' => 'text', 'required' => false, 'description' => 'Example: #2f6bff or hsl(215,100%,54%)'],

            ['name' => 'tpl_reminder_subject', 'label' => 'Email: reminder subject', 'type' => 'text', 'default' => KycService::defaultTemplate('reminder')['subject'], 'required' => false],
            ['name' => 'tpl_reminder_body', 'label' => 'Email: reminder body (HTML, vars: {name} {url} {deadline})', 'type' => 'text', 'default' => KycService::defaultTemplate('reminder')['body'], 'required' => false],
            ['name' => 'tpl_existing_subject', 'label' => 'Email: existing customer request subject', 'type' => 'text', 'default' => KycService::defaultTemplate('existing')['subject'], 'required' => false],
            ['name' => 'tpl_existing_body', 'label' => 'Email: existing customer request body (vars: {name} {url} {deadline})', 'type' => 'text', 'default' => KycService::defaultTemplate('existing')['body'], 'required' => false],
            ['name' => 'tpl_approved_subject', 'label' => 'Email: approved subject', 'type' => 'text', 'default' => KycService::defaultTemplate('approved')['subject'], 'required' => false],
            ['name' => 'tpl_approved_body', 'label' => 'Email: approved body (vars: {name})', 'type' => 'text', 'default' => KycService::defaultTemplate('approved')['body'], 'required' => false],
            ['name' => 'tpl_rejected_subject', 'label' => 'Email: rejected subject', 'type' => 'text', 'default' => KycService::defaultTemplate('rejected')['subject'], 'required' => false],
            ['name' => 'tpl_rejected_body', 'label' => 'Email: rejected body (vars: {name} {reason} {url})', 'type' => 'text', 'default' => KycService::defaultTemplate('rejected')['body'], 'required' => false],
            ['name' => 'tpl_staff_subject', 'label' => 'Email: staff alert subject', 'type' => 'text', 'default' => KycService::defaultTemplate('staff')['subject'], 'required' => false],
            ['name' => 'tpl_staff_body', 'label' => 'Email: staff alert body (vars: {name} {email} {url})', 'type' => 'text', 'default' => KycService::defaultTemplate('staff')['body'], 'required' => false],
        ];
    }

    public function installed()
    {
        ExtensionHelper::runMigrations('extensions/Others/KYC/database/migrations');
    }

    public function upgraded($oldVersion = null)
    {
        ExtensionHelper::runMigrations('extensions/Others/KYC/database/migrations');
    }

    public function uninstalled()
    {
        // Intentionally NOT rolling back: KYC documents/logs must not be destroyed by accident.
    }

    public function boot()
    {
        require __DIR__ . '/routes/web.php';
        View::addNamespace('kyc', __DIR__ . '/resources/views');
        app('translator')->addNamespace('kyc', __DIR__ . '/lang');
        Livewire::component('kyc.index', Index::class);

        // ---- Order hold: stop CreateJob before it provisions, until KYC is cleared ----
        Event::listen(JobProcessing::class, function (JobProcessing $event) {
            try {
                $payload = $event->job->payload();
                if (($payload['displayName'] ?? null) !== CreateJob::class) {
                    return;
                }
                $command = unserialize($payload['data']['command']);
                $service = $command->service ?? null;
                if (!$service || !KycService::shouldHold($service)) {
                    return;
                }
                KycService::hold($service, (bool) ($command->sendNotification ?? true));
                $event->job->delete(); // worker skips deleted jobs
            } catch (\Throwable $e) {
                Log::error('KYC hold listener failed: ' . $e->getMessage());
            }
        });

        // ---- Customer deleted -> remove their documents ----
        ExtensionHelper::registerMiddleware('web', KycMiddleware::class);

        // ---- Block mode hard backstop: no Order row can be created without KYC ----
        Event::listen(\App\Events\Order\Creating::class, function ($event) {
            if (auth()->user()?->role_id) { // staff creating orders for customers
                return;
            }
            $customer = \App\Models\User::find($event->order->user_id);
            if (KycService::shouldBlockOrder($customer)) {
                abort(403, __('kyc::messages.order_blocked'));
            }
        });

        Event::listen(UserDeleted::class, fn ($e) => KycService::purgeUser($e->user->id));

        // ---- Scheduler: reminders, deadline alerts, retention cleanup ----
        $register = fn (Schedule $s) => $s->call(fn () => KycService::maintenance())->name('kyc-maintenance')->hourly()->onOneServer();
        app()->afterResolving(Schedule::class, $register);
        if (app()->resolved(Schedule::class)) {
            $register(app(Schedule::class));
        }

        Event::listen('permissions', fn () => [
            'admin.kyc.view' => 'View KYC verifications and documents',
            'admin.kyc.review' => 'Approve / reject / waive KYC',
            'admin.kyc.delete' => 'Delete KYC documents',
            'admin.kyc.settings' => 'Change KYC settings',
        ]);

        Event::listen('navigation.account-dropdown', fn () => [
            'name' => __('kyc::messages.nav'),
            'route' => 'kyc.index',
            'icon' => 'ri-shield-user-line',
            'priority' => 50,
        ]);

        Event::listen('pages.dashboard', function () {
            $user = Auth::user();
            if (!KycService::enabled() || !$user || $user->role_id || KycService::isCleared($user->id) || !KycService::userHasScopedService($user->id)) {
                return null;
            }
            $v = KycService::verification($user->id);

            return ['view' => view('kyc::widget', [
                'v' => $v,
                'held' => Hold::where('user_id', $user->id)->where('state', 'held')->count(),
                'suspended' => \Paymenter\Extensions\Others\KYC\Models\Suspension::where('user_id', $user->id)->where('state', 'suspended')->count(),
                'blocked' => KycService::shouldBlockOrder($user),
                'accent' => KycService::cfg('accent_color'),
            ])];
        });

        // Top banner ("Finish your KYC") + checkout heads-up, rendered together
        Event::listen('body', function () {
            $user = Auth::user();
            $accent = KycService::cfg('accent_color');

            if (!KycService::enabled()) {
                return null;
            }

            $showBar = false;
            $v = null;
            if ($user && !$user->role_id && KycService::flag('top_banner', true) && !request()->is('admin', 'admin/*', 'livewire/*')) {
                $v = KycService::verification($user->id);
                $showBar = !in_array($v->status, KycService::CLEARED, true) && KycService::userHasScopedService($user->id);
            }

            $showCart = KycService::flag('cart_notice', true)
                && request()->is('cart', 'cart/*', 'checkout', 'checkout/*')
                && !($user && (KycService::isCleared($user->id) || $user->role_id))
                && KycService::cartRequiresKyc();

            if (!$showBar && !$showCart) {
                return null;
            }

            return ['view' => view('kyc::body', ['showBar' => $showBar, 'showCart' => $showCart, 'v' => $v, 'accent' => $accent])];
        });
    }
}
