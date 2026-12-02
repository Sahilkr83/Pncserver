<?php

namespace Tests\Feature;

use App\Admin\Pages\Reseller\FormBuilder;
use App\Admin\Pages\Reseller\ProgramSettings;
use App\Http\Middleware\ResolveUserSession;
use App\Livewire\Client\ResellerApplication as CustomerApplication;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\ResellerCore\Account;
use App\ResellerCore\Application;
use App\ResellerCore\ApplicationDraft;
use App\ResellerCore\ApplicationQueue;
use App\ResellerCore\Eligibility;
use App\ResellerCore\FormSchema;
use App\ResellerCore\KycOcr;
use App\ResellerCore\Settings;
use App\ResellerCore\StatusNotification;
use App\ResellerCore\Workflow;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ResellerApplicationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Install the reviewed allocation schema only in the guarded MariaDB test project.
        foreach (['VirtPanel' => 'ext_virtpanel_servers', 'ProxmoxVE' => 'ext_proxmoxve_servers'] as $provider => $table) {
            if (!Schema::hasTable($table)) {
                $directory = base_path("extensions/Servers/$provider/database/migrations");
                foreach (['000001_create_ext_proxmoxve_clusters_table', '000003_create_ext_proxmoxve_templates_table', '000005_create_ext_proxmoxve_servers_table'] as $migration) {
                    (require "$directory/2026_08_04_$migration.php")->up();
                }
            }
        }
        if ($this->name() === 'test_kyc_scan_uses_only_the_owned_encrypted_front_document') {
            $directory = base_path('extensions/Others/KYC/database/migrations');
            (require "$directory/2026_11_24_000001_create_kyc_tables.php")->up();
            (require "$directory/2026_11_24_000003_add_document_details_to_kyc_verifications.php")->up();
        }
        if (!in_array($this->name(), ['test_concurrent_submissions_and_approvals_are_serialized', 'test_notifications_dispatch_only_after_commit'], true)) {
            DB::beginTransaction();
            $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        }
    }

    public function test_kyc_scan_requires_both_reviewer_permissions_and_is_disabled_by_default(): void
    {
        $record = new Application;
        $resellerReviewer = $this->reviewer();
        $kycReviewer = $this->reviewer(['admin.kyc.view', 'admin.kyc.review']);
        $authorized = $this->reviewer([
            'admin.reseller.applications.view', 'admin.reseller.applications.review', 'admin.kyc.view', 'admin.kyc.review',
        ]);
        \Illuminate\Support\Facades\Http::fake();

        $this->forbidden(fn () => KycOcr::scan($resellerReviewer, $record));
        $this->forbidden(fn () => KycOcr::scan($kycReviewer, $record));
        $this->assertSame('unavailable', KycOcr::scan($authorized, $record));
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_kyc_scan_uses_only_the_owned_encrypted_front_document(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $application = Workflow::submit($customer, $this->payload($service));
        $staff = $this->reviewer([
            'admin.reseller.applications.view', 'admin.reseller.applications.review', 'admin.kyc.view', 'admin.kyc.review',
        ]);
        $token = str_repeat('t', 32);
        config(['reseller.kyc_ocr_enabled' => true, 'reseller.kyc_ocr_token' => $token]);
        $storage = \Illuminate\Support\Facades\Storage::fake('local');
        $http = \Illuminate\Support\Facades\Http::getFacadeRoot();
        $url = 'http://kyc-ocr:8081/scan';
        $http->fake([$url => \Illuminate\Support\Facades\Http::response(['text' => 'ABCD-1234'], 200)]);
        $verification = \Paymenter\Extensions\Others\KYC\Models\Verification::create([
            'user_id' => $customer->id, 'status' => 'pending', 'doc_kind' => 'passport', 'doc_number' => 'ABCD1234',
        ]);
        $oldBytes = 'fixture for a foreign document';
        $newBytes = 'fixture for the owned document';
        $addDocument = function (int $owner, string $bytes) use ($storage, $verification): void {
            $path = 'kyc/test/' . \Illuminate\Support\Str::uuid() . '.enc';
            $storage->put($path, \Illuminate\Support\Facades\Crypt::encryptString($bytes));
            $verification->documents()->create([
                'user_id' => $owner, 'type' => 'front', 'original_name' => 'fixture.png', 'path' => $path,
                'mime' => 'image/png', 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            ]);
        };
        $addDocument($customer->id, $newBytes);
        $addDocument(User::factory()->create()->id, $oldBytes);

        $this->assertSame('number_located', KycOcr::scan($staff, $application));
        $http->assertSentCount(1);
        $http->assertSent(fn ($request) => $request->url() === $url
            && $request->hasHeader('Authorization', 'Bearer ' . $token)
            && $request->body() === $newBytes);
        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame('pending', $verification->fresh()->status);
        $this->assertDatabaseHas('reseller_events', [
            'application_id' => $application->id, 'action' => 'kyc_ocr_scanned', 'metadata' => null,
        ]);
    }

    public function test_kyc_number_matching_requires_a_complete_identifier(): void
    {
        $this->assertTrue(KycOcr::containsNumber("Document number: ABCD-1234\n", 'ABCD1234'));
        $this->assertFalse(KycOcr::containsNumber('XABCD1234A', 'ABCD1234'));
        $this->assertFalse(KycOcr::containsNumber("ABCD\n1234", 'ABCD1234'));
        $this->assertFalse(KycOcr::containsNumber('ABCD1235', 'ABCD1234'));
        $this->assertFalse(KycOcr::containsNumber('anything', '.*'));
    }

    public function test_guests_are_redirected_and_authenticated_customers_can_use_the_page(): void
    {
        $this->get('/reseller')->assertRedirect(route('login'));
        $this->withoutMiddleware(ResolveUserSession::class)->actingAs(User::factory()->create());
        $this->get('/reseller')->assertOk()->assertSee(__('reseller.ineligible'));
    }

    public function test_citadel_includes_the_system_link_with_an_existing_saved_menu(): void
    {
        $saved = '[{"type":"dashboard"},{"type":"tickets"},{"type":"account","label":"My account"}]';
        config([
            'settings.theme' => 'citadel',
            'settings.tickets_disabled' => false,
            'settings.theme_citadel_profile_menu_items_data' => $saved,
        ]);
        require_once base_path('themes/citadel/bootstrap.php');

        foreach (['dropdown', 'sidebar'] as $context) {
            $this->assertSame([], citadel_profile_menu_items($context));
        }

        $this->actingAs(User::factory()->create());
        foreach (['dropdown', 'sidebar'] as $context) {
            $menu = collect(citadel_profile_menu_items($context));
            $this->assertSame(['dashboard', 'tickets', 'account', 'reseller'], $menu->pluck('key')->all());
            $this->assertSame('My account', $menu[2]['label']);
            $this->assertSame(route('reseller.show'), $menu[3]['url']);
            $this->assertSame(__('reseller.menu.become'), $menu[3]['label']);
        }
        $this->assertSame($saved, theme('profile_menu_items_data'));
        config(['settings.tickets_disabled' => true]);
        $this->assertSame(['dashboard', 'account', 'reseller'], array_column(citadel_profile_menu_items(), 'key'));

        config(['settings.theme_citadel_profile_menu_items_data' => [
            ['type' => 'custom', 'label' => 'Old reseller link', 'url' => '/reseller'],
            ['type' => 'reseller', 'label' => 'Static label'],
            ['type' => 'account'],
            ['type' => 'reseller'],
        ]]);
        $menu = collect(citadel_profile_menu_items());
        $this->assertSame(['reseller', 'account'], $menu->pluck('key')->all());
        $this->assertSame(__('reseller.menu.become'), $menu[0]['label']);
    }

    public function test_citadel_menu_does_not_depend_on_the_audit_table(): void
    {
        $this->actingAs(User::factory()->create());
        config(['settings.theme' => 'citadel', 'settings.theme_citadel_profile_menu_items_data' => []]);
        require_once base_path('themes/citadel/bootstrap.php');
        $schema = Schema::getFacadeRoot();
        Schema::shouldReceive('hasTable')->andReturnUsing(
            fn (string $table) => $table !== 'reseller_events' && $schema->hasTable($table),
        );

        $menu = citadel_profile_menu_items();
        $this->assertSame(['reseller'], array_column($menu, 'key'));
        $this->assertSame(__('reseller.menu.become'), $menu[0]['label']);
    }

    #[DataProvider('resellerMenuStatuses')]
    public function test_citadel_menu_uses_the_customer_status(string $applicationStatus, ?string $accountStatus, string $label): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $application = Workflow::submit($customer, $this->payload($service));
        $application->status = $applicationStatus;
        $application->saveOrFail();
        if ($accountStatus !== null) {
            $account = new Account;
            $account->forceFill([
                'user_id' => $customer->id, 'application_id' => $application->id,
                'reference' => (string) \Illuminate\Support\Str::ulid(), 'status' => $accountStatus,
                'funding_minor' => $application->funding_minor,
            ])->saveOrFail();
        }

        $this->actingAs($customer);
        config(['settings.theme' => 'citadel', 'settings.theme_citadel_profile_menu_items_data' => []]);
        require_once base_path('themes/citadel/bootstrap.php');

        $this->assertSame($label, collect(citadel_profile_menu_items())->firstWhere('key', 'reseller')['label']);
    }

    public static function resellerMenuStatuses(): array
    {
        return [
            'pending' => ['pending', null, 'Reseller Application'],
            'under review' => ['under_review', null, 'Reseller Application'],
            'needs information' => ['needs_information', null, 'Complete Application'],
            'rejected' => ['rejected', null, 'Reseller Application'],
            'approved application' => ['approved', null, 'Activate Reseller'],
            'pending activation' => ['approved', 'pending_activation', 'Activate Reseller'],
            'active' => ['approved', 'active', 'Reseller Dashboard'],
            'suspended' => ['approved', 'suspended', 'Reseller Account'],
        ];
    }

    public function test_application_requires_owned_active_allocation_and_legal_acceptance(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $other = User::factory()->create();
        $eligibleProducts = Settings::findOrFail(1)->configuration['products'];
        $this->assertSame([$service], Eligibility::forCustomer($customer->id, $eligibleProducts)->modelKeys());
        $this->assertSame([], Eligibility::forCustomer($other->id, $eligibleProducts)->all());
        $this->assertSame([], Eligibility::forCustomer($customer->id, [])->all());
        $this->validationError('service_id', fn () => Workflow::submit($other, $this->payload($service)));
        $this->actingAs($customer);
        config(['settings.theme' => 'citadel', 'settings.theme_citadel_profile_menu_items_data' => []]);
        require_once base_path('themes/citadel/bootstrap.php');
        $this->assertSame(['reseller'], array_column(citadel_profile_menu_items(), 'key'));

        $this->validationError('accepted', fn () => Workflow::submit($customer, array_replace($this->payload($service), ['accepted' => false])));
        DB::table('ext_virtpanel_servers')->where('service_id', $service)->update(['status' => 'suspended']);
        $this->validationError('service_id', fn () => Workflow::submit($customer, $this->payload($service)));
        $this->assertSame(['reseller'], array_column(citadel_profile_menu_items(), 'key'));
        $this->assertSame(0, Application::where('user_id', $customer->id)->count());
    }

    public function test_customer_preview_shows_published_fields_and_only_public_supported_products(): void
    {
        [, $service, $productId, $extension] = $this->eligibleFixture();
        $public = Product::findOrFail($productId);
        $public->plans()->save(\Database\Factories\PlanFactory::new()->make(['type' => 'free']));
        $hidden = Product::factory()->create(['server_id' => $extension, 'hidden' => true, 'name' => 'Private plan']);
        $hidden->plans()->save(\Database\Factories\PlanFactory::new()->make(['type' => 'free']));
        $unsupported = Product::factory()->create(['name' => 'Unsupported public plan']);
        $unsupported->plans()->save(\Database\Factories\PlanFactory::new()->make(['type' => 'free']));
        $settings = Settings::findOrFail(1);
        $settings->configuration = array_replace($settings->configuration, ['products' => [$public->id, $hidden->id, $unsupported->id]]);
        $settings->saveOrFail();

        $fields = $settings->fresh()->activeForm->fields;
        $fields[0]['label'] = 'Published synthetic business name';
        $version = (new \App\ResellerCore\FormVersion)->forceFill(['fields' => $fields, 'published_at' => now()]);
        $version->saveOrFail();
        $settings->active_form_id = $version->id;
        $settings->saveOrFail();

        $customer = User::factory()->create();
        $this->actingAs($customer);
        Livewire::test(CustomerApplication::class)
            ->assertSee('Published synthetic business name')
            ->assertSeeHtml('id="reseller-submit" type="submit" disabled')
            ->assertSee($public->name)
            ->assertSee(route('products.show', ['category' => $public->category, 'product' => $public->slug]))
            ->assertDontSee('Private plan')
            ->assertDontSee('Unsupported public plan')
            ->set('serviceId', $service)
            ->set('answers', $this->payload($service)['answers'])
            ->set('accepted', true)
            ->call('submit')->assertHasErrors('service_id');
        $this->assertFalse(Application::where('user_id', $customer->id)->exists());
    }

    public function test_minimum_counts_distinct_active_services_across_supported_products_and_rechecks_approval(): void
    {
        [$customer, $first, $firstProduct] = $this->eligibleFixture();
        [$other, $second, $secondProduct] = $this->eligibleFixture('ProxmoxVE');
        $this->assertSame([$first], Eligibility::forCustomer($customer->id, [$firstProduct, $secondProduct])->modelKeys());
        $this->assertSame([$second], Eligibility::forCustomer($other->id, [$firstProduct, $secondProduct])->modelKeys());
        DB::table('services')->where('id', $second)->update(['user_id' => $customer->id]);
        $settings = Settings::findOrFail(1);
        $settings->configuration = array_replace($settings->configuration, [
            'products' => [$firstProduct], 'minimum_services' => 2,
        ]);
        $settings->saveOrFail();

        $this->assertSame([$first], Eligibility::forCustomer($customer->id, [$firstProduct])->modelKeys());
        $this->validationError('service_id', fn () => Workflow::submit($customer, $this->payload($first)));
        $settings->configuration = array_replace($settings->configuration, ['products' => [$firstProduct, $secondProduct]]);
        $settings->saveOrFail();
        $this->assertSame([$first, $second], Eligibility::forCustomer($customer->id, [$firstProduct, $secondProduct])->modelKeys());

        $this->actingAs($customer);
        Livewire::test(CustomerApplication::class)
            ->assertSee(__('reseller.checklist.minimum', ['count' => 2, 'minimum' => 2]))
            ->call('joinQueue')->assertHasNoErrors()
            ->assertSeeHtml('id="reseller-submit" type="submit"')
            ->assertDontSeeHtml('id="reseller-submit" type="submit" disabled');
        $application = Workflow::submit($customer, $this->payload($second));
        $staff = $this->reviewer();
        DB::table('services')->where('id', $first)->update(['status' => 'suspended']);
        $this->validationError('application', fn () => Workflow::review($staff, $application, 'approve'));
        DB::table('services')->where('id', $first)->update(['status' => 'active']);
        Workflow::review($staff, $application, 'approve');
        $this->assertSame('pending_activation', Account::where('user_id', $customer->id)->sole()->status);
    }

    public function test_unsupported_provider_and_duplicate_assignments_do_not_inflate_eligibility(): void
    {
        [$customer, $service, $product, , $cluster] = $this->eligibleFixture();
        try {
            DB::table('ext_virtpanel_servers')->insert([
                'service_id' => $service, 'cluster_id' => $cluster, 'node' => 'fixture', 'vmid' => 200,
                'hostname' => 'fixture-duplicate.invalid', 'status' => 'active',
            ]);
            $this->fail('The allocation table must enforce a single assignment per service.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
        }
        $this->assertCount(1, Eligibility::forCustomer($customer->id, [$product]));

        $provider = DB::table('extensions')->insertGetId(['name' => 'Synthetic', 'extension' => 'Pterodactyl', 'type' => 'server']);
        DB::table('products')->where('id', $product)->update(['server_id' => $provider]);
        $this->assertCount(0, Eligibility::forCustomer($customer->id, [$product]));
        $this->validationError('service_id', fn () => Workflow::submit($customer, $this->payload($service)));
    }

    public function test_settings_persist_multiple_supported_products_and_reject_invalid_selections(): void
    {
        [, , $firstProduct] = $this->eligibleFixture();
        [, , $secondProduct] = $this->eligibleFixture('ProxmoxVE');
        $unsupported = Product::factory()->create();
        $admin = $this->reviewer(['admin.reseller.settings.manage']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ProgramSettings::class)
            ->set('data.products', [$firstProduct, $secondProduct])
            ->set('data.minimum_services', 2)
            ->call('save')->assertHasNoErrors();
        $settings = Settings::findOrFail(1);
        $this->assertEqualsCanonicalizing([$firstProduct, $secondProduct], $settings->configuration['products']);
        $this->assertSame(2, $settings->configuration['minimum_services']);
        Livewire::test(ProgramSettings::class)->assertSee('2 selected');
        Livewire::test(ProgramSettings::class)
            ->set('data.products', [$firstProduct, $unsupported->id])->call('save')->assertHasErrors();
        Livewire::test(ProgramSettings::class)
            ->set('data.products', [$firstProduct, $firstProduct])->call('save')->assertHasErrors();
        $this->assertSame($settings->configuration, Settings::findOrFail(1)->configuration);
        $this->assertDatabaseHas('reseller_events', ['action' => 'settings_updated', 'actor_id' => $admin->id]);
        $this->actingAs(User::factory()->create());
        $this->forbidden(fn () => (new ProgramSettings)->save());
    }

    public function test_missing_published_form_has_safe_customer_and_administrator_states(): void
    {
        $settings = Settings::findOrFail(1);
        $settings->active_form_id = null;
        $settings->saveOrFail();

        $this->actingAs(User::factory()->create());
        Livewire::test(CustomerApplication::class)
            ->assertSee(__('reseller.form_unavailable'))
            ->assertDontSeeHtml('id="reseller-submit"');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->reviewer(['admin.reseller.forms.publish']));
        Livewire::test(FormBuilder::class)
            ->assertSee('No published application form')
            ->call('initializeDefault')->assertHasErrors('data.fields')
            ->call('publish')->assertHasNoErrors();
        $this->assertNotNull($settings->fresh()->active_form_id);
    }

    public function test_queued_customer_recovers_encrypted_draft_and_submission_releases_the_slot(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        config(['reseller.queue.max_active' => 1]);
        $redis = \Illuminate\Support\Facades\Redis::connection('cache');
        $redis->del(ApplicationQueue::STATE_KEY);
        $this->beforeApplicationDestroyed(fn () => $redis->del(ApplicationQueue::STATE_KEY));
        $queue = app(ApplicationQueue::class);
        $this->actingAs($customer);
        $payload = $this->payload($service);

        Livewire::test(CustomerApplication::class)->set('serviceId', $service)->set('accepted', true)
            ->set('answers', $payload['answers'])->call('submit')->assertHasErrors('queue');
        Livewire::test(CustomerApplication::class)->call('joinQueue')->assertHasNoErrors()
            ->set('serviceId', $service)->set('answers', $payload['answers'])->call('saveDraft')->assertHasNoErrors()
            ->call('leaveQueue');
        $raw = ApplicationDraft::where('user_id', $customer->id)->firstOrFail()->getRawOriginal('payload');
        $this->assertStringNotContainsString('Synthetic business', $raw);

        $page = Livewire::test(CustomerApplication::class)->call('joinQueue')->assertHasNoErrors()
            ->assertSet('answers', $payload['answers'])->assertSet('accepted', false);
        $waiting = User::factory()->create();
        $this->assertSame(1, $queue->join($waiting->id)['position']);
        $page->set('accepted', true)->call('submit')->assertRedirect();
        $this->assertFalse(ApplicationDraft::where('user_id', $customer->id)->exists());
        $this->assertNull($queue->status($customer->id)['token']);
        $this->assertNotNull($queue->status($waiting->id)['token']);
        $this->assertDatabaseHas('reseller_applications', ['user_id' => $customer->id, 'status' => 'pending']);
    }

    public function test_dynamic_form_rejects_unknown_missing_and_invalid_fields(): void
    {
        $field = ['id' => FormSchema::BUSINESS_NAME, 'label' => 'Plan', 'type' => 'select', 'required' => true, 'enabled' => true, 'options' => ['Starter']];
        $id = $field['id'];
        $this->validationError('answers', fn () => FormSchema::answers([$field], ['user_id' => 'forged']));
        $this->validationError('answers.' . $id, fn () => FormSchema::answers([$field], []));
        $this->validationError('answers.' . $id, fn () => FormSchema::answers([$field], [$id => 'unknown']));
        $this->assertSame([$id => 'Starter'], FormSchema::answers([$field], [$id => 'Starter']));
        $this->validationError('fields.0.type', fn () => FormSchema::normalize([
            ['label' => 'Unsafe', 'type' => '<script>', 'required' => true, 'enabled' => true],
        ], []));
    }

    public function test_draft_and_publish_permissions_and_versions_preserve_historical_answers(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $payload = $this->payload($service);
        $application = Workflow::submit($customer, $payload);
        $prior = $application->form;
        $other = User::factory()->create();
        $this->actingAs($other);
        $this->assertFalse(FormBuilder::canAccess());
        $this->forbidden(fn () => (new FormBuilder)->save());
        $this->forbidden(fn () => (new FormBuilder)->publish());
        $this->forbidden(fn () => (new ProgramSettings)->save());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $editor = $this->reviewer(['admin.reseller.forms.manage']);
        $this->actingAs($editor);
        $page = Livewire::test(FormBuilder::class);
        $page->call('save')->assertHasNoErrors();
        $page->call('publish')->assertForbidden();

        $publisher = $this->reviewer(['admin.reseller.forms.publish']);
        $this->actingAs($publisher);
        $draft = Settings::findOrFail(1);
        $fields = $draft->draft_fields;
        $fields[0]['label'] = 'Updated label';
        $draft->draft_fields = $fields;
        $draft->saveOrFail();
        Livewire::test(FormBuilder::class)->call('publish')->assertHasNoErrors();

        $this->assertNotSame($prior->id, Settings::findOrFail(1)->active_form_id);
        $this->assertSame('Business name', $application->fresh()->form->fields[0]['label']);
        $this->assertSame('Synthetic business', $application->fresh()->answers[FormSchema::BUSINESS_NAME]);
        $this->assertFalse($prior->forceFill(['fields' => []])->save());
        $this->assertFalse($prior->delete());
        $this->assertSame('Business name', $prior->fresh()->fields[0]['label']);
        Workflow::customerAction($customer, $application->reference, 'withdrawn', null);
        $this->validationError('application', fn () => Workflow::submit($customer, $payload));
    }

    public function test_settings_revision_preserves_accepted_terms_and_invalidates_stale_forms(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $payload = $this->payload($service);
        $application = Workflow::submit($customer, $payload);
        $terms = $application->terms;
        $admin = $this->reviewer(['admin.reseller.settings.manage']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        Livewire::test(ProgramSettings::class)
            ->set('data.terms', 'Revised synthetic reseller terms')
            ->set('data.funding_minor', 600000)
            ->call('save')->assertHasNoErrors();

        $settings = Settings::findOrFail(1);
        $this->assertSame(2, $settings->terms_version);
        $this->assertSame($terms, $application->fresh()->terms);
        $this->assertSame(500000, $application->fresh()->funding_minor);
        Workflow::customerAction($customer, $application->reference, 'withdrawn', null);
        $this->validationError('application', fn () => Workflow::submit($customer, $payload));
        $this->assertDatabaseHas('reseller_events', ['action' => 'settings_updated', 'actor_id' => $admin->id]);
    }

    public function test_review_workflow_preserves_customer_privacy_and_requires_valid_transitions(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $staff = $this->reviewer();
        $outsider = User::factory()->create();
        $payload = $this->payload($service);
        $payload['answers'][FormSchema::BUSINESS_NAME] = '<script>alert(1)</script>';
        $application = Workflow::submit($customer, $payload);
        $this->validationError('application', fn () => Workflow::submit($customer, $payload));
        $this->forbidden(fn () => Workflow::review($outsider, $application, 'approve'));
        $this->validationError('message', fn () => Workflow::review($staff, $application, 'reject', ' '));
        Workflow::review($staff, $application, 'start_review');
        Workflow::review($staff, $application, 'note', 'Internal only');
        Workflow::review($staff, $application, 'request_information', 'Please provide more detail');
        $this->validationError('application', fn () => Workflow::review($staff, $application, 'request_information', 'Duplicate request'));
        $this->validationError('application', fn () => Workflow::review($staff, $application, 'approve'));
        Workflow::customerAction($customer, $application->reference, 'responded', 'Synthetic response');
        $this->assertSame('under_review', $application->fresh()->status);
        $this->assertSame($payload['answers'], $application->fresh()->answers);

        $this->withoutMiddleware(ResolveUserSession::class)->actingAs($outsider);
        $this->get(route('reseller.show', $application->reference))->assertNotFound();
        $this->actingAs($customer);
        $this->get(route('reseller.show', $application->reference))->assertOk()
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Synthetic response')->assertDontSee('Internal only');

        Workflow::review($staff, $application, 'reject', 'Rejected for synthetic reasons');
        $this->assertSame('rejected', $application->fresh()->status);
        $this->validationError('application', fn () => Workflow::submit($customer, $payload));
        $settings = Settings::findOrFail(1);
        $settings->configuration = array_replace($settings->configuration, ['reapply' => true, 'wait_days' => 0]);
        $settings->saveOrFail();
        $this->travel(1)->seconds();
        $new = Workflow::submit($customer, $this->payload($service));
        Workflow::customerAction($customer, $new->reference, 'withdrawn', null);
        $this->assertNull($new->fresh()->open_user_id);
        $event = $new->events()->reorder('id', 'desc')->firstOrFail();
        $this->assertSame('withdrawn', $event->action);
        $this->assertFalse($event->delete());
    }

    public function test_approval_revalidates_machine_rolls_back_and_creates_one_pending_account(): void
    {
        [$customer, $service] = $this->eligibleFixture();
        $staff = $this->reviewer();
        $application = Workflow::submit($customer, $this->payload($service));
        DB::table('ext_virtpanel_servers')->where('service_id', $service)->update(['status' => 'suspended']);
        $this->validationError('application', fn () => Workflow::review($staff, $application, 'approve'));
        $this->assertSame('pending', $application->fresh()->status);
        $this->assertFalse(Account::where('user_id', $customer->id)->exists());
        DB::table('ext_virtpanel_servers')->where('service_id', $service)->update(['status' => 'active']);
        try {
            DB::transaction(function () use ($staff, $application) {
                Workflow::review($staff, $application, 'approve');
                throw new \RuntimeException('rollback fixture');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback fixture', $exception->getMessage());
        }
        $this->assertFalse(Account::where('user_id', $customer->id)->exists());
        $this->assertFalse($application->events()->where('action', 'approved')->exists());

        $settings = Settings::findOrFail(1);
        $settings->configuration = array_replace($settings->configuration, ['funding_minor' => 900000]);
        $settings->saveOrFail();
        Workflow::review($staff, $application, 'approve');
        $this->validationError('application', fn () => Workflow::review($staff, $application, 'approve'));
        $account = Account::where('user_id', $customer->id)->sole();
        $this->assertSame(500000, $account->funding_minor);
        $this->assertSame('pending_activation', $account->status);
        $this->assertNull($customer->fresh()->role_id);
        Workflow::manageAccount($staff, $account, 'suspended', 'Synthetic hold');
        $this->assertSame('suspended', $account->fresh()->status);
        Workflow::manageAccount($staff, $account, 'reinstated', 'Synthetic release');
        $this->assertSame('pending_activation', $account->fresh()->status);
    }

    public function test_notifications_dispatch_only_after_commit(): void
    {
        $this->withCommittedFixture(function (User $customer, int $service, User $staff) {
            $settings = Settings::findOrFail(1);
            $settings->configuration = array_replace($settings->configuration, ['recipients' => [$staff->id]]);
            $settings->saveOrFail();
            DB::transaction(function () use ($customer, $service) {
                Workflow::submit($customer, $this->payload($service));
                Notification::assertNothingSent();
            });
            Notification::assertSentOnDemandTimes(StatusNotification::class, 2);
        });
    }

    public function test_concurrent_submissions_and_approvals_are_serialized(): void
    {
        $this->withCommittedFixture(function (User $customer, int $service, User $staff) {
            $this->race($customer, 'submit', $customer->id, $service, $this->payload($service)['answers']);
            $application = Application::where('user_id', $customer->id)->sole();
            $this->race($customer, 'approve', $staff->id, $application->id);
            $this->assertSame('pending_activation', Account::where('user_id', $customer->id)->sole()->status);
            $this->assertSame(1, $application->events()->where('action', 'approved')->count());
        });
    }

    private function race(User $customer, string $action, int $actor, int $record, array $answers = []): void
    {
        DB::beginTransaction();
        $processes = [];
        try {
            User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/reseller-race.php'), $action, (string) $actor, (string) $record],
                    base_path(), input: json_encode($answers, JSON_THROW_ON_ERROR), timeout: 30);
                $processes[] = $process;
                $process->start();
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            }
        } finally {
            DB::rollBack();
        }
        try {
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());
                $lines = explode("\n", trim($process->getOutput()));
                $results[] = end($lines);
            }
            $this->assertEqualsCanonicalizing(['accepted', 'rejected'], $results);
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }

    private function withCommittedFixture(callable $run): void
    {
        $previous = Settings::findOrFail(1)->getRawOriginal('configuration');
        [$customer, $service, $product, $extension, $cluster, $category] = $this->eligibleFixture();
        $staff = $this->reviewer();

        try {
            $run($customer, $service, $staff);
        } finally {
            $applications = Application::where('user_id', $customer->id)->pluck('id');
            DB::table('reseller_events')->whereIn('application_id', $applications)->delete();
            DB::table('resellers')->where('user_id', $customer->id)->delete();
            DB::table('reseller_applications')->where('user_id', $customer->id)->delete();
            DB::table('services')->where('id', $service)->delete();
            DB::table('ext_virtpanel_clusters')->where('id', $cluster)->delete();
            DB::table('products')->where('id', $product)->delete();
            DB::table('categories')->where('id', $category)->delete();
            DB::table('extensions')->where('id', $extension)->delete();
            DB::table('users')->whereIn('id', [$customer->id, $staff->id])->delete();
            DB::table('roles')->where('id', $staff->role_id)->delete();
            DB::table('reseller_settings')->where('id', 1)->update(['configuration' => $previous]);
        }
    }

    private function eligibleFixture(string $provider = 'VirtPanel'): array
    {
        $customer = User::factory()->create();
        $extension = DB::table('extensions')->insertGetId(['name' => 'Synthetic', 'extension' => $provider, 'type' => 'server']);
        $product = Product::factory()->create(['server_id' => $extension]);
        $service = DB::table('services')->insertGetId([
            'user_id' => $customer->id, 'product_id' => $product->id, 'status' => 'active', 'currency_code' => config('settings.default_currency'), 'price' => 1,
        ]);
        $prefix = $provider === 'VirtPanel' ? 'ext_virtpanel' : 'ext_proxmoxve';
        $cluster = DB::table($prefix . '_clusters')->insertGetId([
            'name' => 'Synthetic', 'host' => 'fixture.invalid', 'token_id' => 'fixture', 'token_secret' => 'fixture',
        ]);
        DB::table($prefix . '_servers')->insert([
            'service_id' => $service, 'cluster_id' => $cluster, 'node' => 'fixture', 'vmid' => 100, 'hostname' => 'fixture.invalid', 'status' => 'active',
        ]);
        $settings = Settings::findOrFail(1);
        $settings->configuration = array_replace($settings->configuration, ['products' => [$product->id]]);
        $settings->saveOrFail();

        return [$customer, $service, $product->id, $extension, $cluster, $product->category_id];
    }

    private function reviewer(array $permissions = ['admin.reseller.applications.view', 'admin.reseller.applications.review', 'admin.reseller.applications.decide', 'admin.reseller.accounts.manage']): User
    {
        $role = Role::create(['name' => 'Synthetic role ' . \Illuminate\Support\Str::ulid(), 'permissions' => $permissions]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function payload(int $service): array
    {
        $settings = Settings::with('activeForm')->findOrFail(1);
        $answers = [];
        foreach ($settings->activeForm->fields as $field) {
            if ($field['required']) {
                $answers[$field['id']] = match ($field['type']) {
                    'email' => 'customer@example.test', 'tel' => '+91 1234567890', default => 'Synthetic business',
                };
            }
        }

        return [
            'form_version' => $settings->active_form_id, 'terms_version' => $settings->terms_version,
            'settings_revision' => $settings->revision, 'service_id' => $service, 'accepted' => true, 'answers' => $answers,
        ];
    }

    private function forbidden(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected a forbidden action.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    private function validationError(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected a validation failure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
