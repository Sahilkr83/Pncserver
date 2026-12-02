<?php

namespace Paymenter\Extensions\Servers\HostPanel;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Servers\HostPanel\Livewire\Service\Index;
use Paymenter\Extensions\Servers\HostPanel\Services\AgentClient;
use Paymenter\Extensions\Servers\HostPanel\Services\AgentException;

#[ExtensionMeta(
    name: 'HostPanel',
    description: 'A cPanel-style hosting panel for customers: files (trash, zip, search), databases and users, domains and aliases, DNS zone editor, SSL, e-mail forwarders, scheduled and off-server backups, WordPress installer, Git deploy, Composer, Node.js/Python apps, DKIM, mailbox rules, phpMyAdmin sign-in, e-mail alerts, logs, statistics and uptime, PHP settings, cron jobs and more.',
    version: '1.9.0',
    author: 'HostPanel',
    url: 'https://example.com/hostpanel',
)]
class HostPanel extends Server
{
    public const USER_KEY = 'hostpanel_user';

    public function boot()
    {
        require __DIR__ . '/routes/web.php';

        View::addNamespace('hostpanel', __DIR__ . '/resources/views');

        Livewire::component('hostpanel.service.index', Index::class);
    }

    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'url',
                'type' => 'text',
                'label' => 'Agent URL',
                'description' => 'Address of the HostPanel agent on your hosting server, e.g. https://203.0.113.10:8750 (the installer prints it).',
                'placeholder' => 'https://203.0.113.10:8750',
                'required' => true,
                'validation' => 'url',
            ],
            [
                'name' => 'token',
                'type' => 'password',
                'label' => 'Agent token',
                'description' => 'The token printed by install.sh (also in /etc/hostpanel/agent.json on the hosting server).',
                'required' => true,
                'encrypted' => true,
            ],
            [
                'name' => 'verify_tls',
                'type' => 'checkbox',
                'label' => 'Verify the agent\'s TLS certificate',
                'description' => 'Turn OFF only for the installer\'s self-signed certificate on a private link. Turn ON if you gave the agent a certificate from a public CA.',
                'default' => false,
            ],
            [
                'name' => 'server_ip',
                'type' => 'text',
                'label' => 'Server IP shown to customers',
                'description' => 'The A-record target customers must use for their domains.',
                'placeholder' => '203.0.113.10',
            ],
            [
                'name' => 'nameservers',
                'type' => 'text',
                'label' => 'Nameservers (optional)',
                'description' => 'Shown to customers on the Domains tab, e.g. ns1.example.com, ns2.example.com',
            ],
            [
                'name' => 'pma_url',
                'type' => 'text',
                'label' => 'phpMyAdmin URL (optional)',
                'description' => 'Address of the phpMyAdmin you set up with the agent package (pma folder), e.g. https://pma.example.com. Customers get a one-click sign-in button on the Databases tab.',
                'validation' => 'nullable|url',
            ],
            [
                'name' => 'alert_secret',
                'type' => 'password',
                'label' => 'Alert e-mail secret (optional)',
                'description' => 'Long random text. Set the agent\'s alert_webhook to https://YOUR-PAYMENTER/hostpanel/alerts/SERVER-ID/THIS-SECRET and customers receive e-mails for failed backups, expiring SSL certificates, sites that go down and almost-full disks.',
                'encrypted' => true,
                'validation' => 'nullable|string|min:20',
            ],
            [
                'name' => 'sftp_host',
                'type' => 'text',
                'label' => 'SFTP host name (optional)',
                'description' => 'Shown to customers as the SFTP server. Empty = the host name of the agent URL.',
                'validation' => 'nullable|string|max:255',
            ],
            [
                'name' => 'sftp_port',
                'type' => 'number',
                'label' => 'SFTP / SSH port',
                'description' => 'Port of the hosting server\'s SSH service, shown to customers.',
                'default' => '22',
                'min_value' => 1,
                'validation' => 'nullable|integer|min:1|max:65535',
            ],
            [
                'name' => 'webmail_url',
                'type' => 'text',
                'label' => 'Webmail URL (optional)',
                'description' => 'If you run Roundcube or similar, customers get a link to it on the E-mail tab.',
                'validation' => 'nullable|url',
            ],
        ];
    }

    public function testConfig(): bool|string
    {
        try {
            $client = new AgentClient(
                rtrim((string) $this->config('url'), '/'),
                (string) $this->config('token'),
                (bool) $this->config('verify_tls'),
            );
            $client->call('/v1/health');

            return true;
        } catch (AgentException $e) {
            return $e->getMessage();
        } catch (\Throwable $e) {
            return 'Could not reach the agent: ' . $e->getMessage();
        }
    }

    public function getProductConfig($values = []): array
    {
        return [
            ['name' => 'disk_mb', 'type' => 'number', 'label' => 'Disk space (MB)', 'description' => 'Files plus databases count against this. Default 5120.', 'default' => '5120', 'min_value' => 100, 'validation' => 'nullable|integer|min:100'],
            ['name' => 'databases', 'type' => 'number', 'label' => 'MySQL databases', 'default' => '5', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'domains', 'type' => 'number', 'label' => 'Domains (websites)', 'default' => '3', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'mailboxes', 'type' => 'number', 'label' => 'E-mail accounts', 'description' => '0 disables e-mail for this plan.', 'default' => '5', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'backups', 'type' => 'number', 'label' => 'Backups kept', 'description' => 'Customer-made backups stored on the server (0-20).', 'default' => '3', 'min_value' => 0, 'validation' => 'nullable|integer|min:0|max:20'],
            ['name' => 'subdomains', 'type' => 'number', 'label' => 'Subdomains', 'description' => 'Subdomains of the customer\'s own domains (separate from the domain limit). 0 disables them.', 'default' => '10', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'cron_jobs', 'type' => 'number', 'label' => 'Cron jobs', 'description' => '0 disables cron jobs for this plan.', 'default' => '5', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'upload_mb', 'type' => 'number', 'label' => 'Upload size limit (MB)', 'description' => 'Largest single file a customer may upload or save in the file manager (1-64). Paymenter\'s own PHP and web server limits (upload_max_filesize, post_max_size, client_max_body_size) must be at least this large.', 'default' => '10', 'min_value' => 1, 'validation' => 'nullable|integer|min:1|max:64'],
            ['name' => 'aliases', 'type' => 'number', 'label' => 'Domain aliases', 'description' => 'Extra domains that show the same website as a main domain. 0 disables them.', 'default' => '5', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'forwarders', 'type' => 'number', 'label' => 'E-mail forwarders', 'description' => 'Addresses that forward to other addresses. 0 disables forwarders.', 'default' => '10', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'db_users', 'type' => 'number', 'label' => 'Extra database users', 'description' => 'Additional MySQL users (beyond the one that comes with each database). 0 disables them.', 'default' => '10', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'processes', 'type' => 'number', 'label' => 'PHP processes', 'description' => 'Most PHP workers that may run at the same time for the account (1-50). Applied as the PHP-FPM pool limit.', 'default' => '5', 'min_value' => 1, 'validation' => 'nullable|integer|min:1|max:50'],
            ['name' => 'staging_sites', 'type' => 'number', 'label' => 'WordPress staging copies', 'description' => '0 = off. A staging copy is a full copy of a WordPress site (files + database) on a sub-folder of one of the customer\'s domains; it counts toward disk space and the database limit.', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0|max:5'],
            ['name' => 'mail_per_hour', 'type' => 'number', 'label' => 'E-mails per mailbox per hour', 'description' => '0 = unlimited. Needs mail_rate_enabled on the agent. When a mailbox reaches the limit, further sending waits (temporary error) until the hour is over; useful against hacked mailboxes.', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'sftp_users', 'type' => 'number', 'label' => 'SFTP users', 'description' => 'How many extra SFTP logins a customer may create (each limited to one folder, password and/or SSH key). 0 disables SFTP. Needs agent 1.7 with --setup-sftp.', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0|max:20'],
            ['name' => 'db_size_mb', 'type' => 'number', 'label' => 'Size limit per database (MB)', 'description' => '0 = unlimited. A database above its limit becomes read-only (data can still be deleted) until it is below 95% of the limit.', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'bandwidth_gb', 'type' => 'number', 'label' => 'Monthly bandwidth (GB)', 'description' => '0 = unlimited. Counted from web access logs. When used up, the websites show a limit page until next month or a plan change.', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
            ['name' => 'domain_property', 'type' => 'text', 'label' => 'Checkout option that holds the domain (optional)', 'description' => 'Name of the configurable option / checkout field where the customer types their domain. If set, that domain is added to the account automatically after provisioning.', 'validation' => 'nullable|string|max:100'],
            ['name' => 'apps', 'type' => 'number', 'label' => 'Node.js / Python apps', 'description' => 'How many long-running apps a customer may host (0 disables app hosting). Needs Node.js / Python on the server and the agent 1.4.', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0|max:20'],
            ['name' => 'app_memory_mb', 'type' => 'number', 'label' => 'Memory per app (MB)', 'description' => 'Hard limit (cgroup) for each app. An app that exceeds it is killed and restarted.', 'default' => '256', 'min_value' => 64, 'validation' => 'nullable|integer|min:64|max:16384'],
            ['name' => 'app_cpu_pct', 'type' => 'number', 'label' => 'CPU per app (%)', 'description' => 'CPU time limit per app; 100 = one full core.', 'default' => '50', 'min_value' => 10, 'validation' => 'nullable|integer|min:10|max:800'],
            ['name' => 'inodes', 'type' => 'number', 'label' => 'Inode (file count) limit', 'description' => '0 = unlimited. Only enforced when kernel quota is enabled on the hosting server (agent setting quota_enabled).', 'default' => '0', 'min_value' => 0, 'validation' => 'nullable|integer|min:0'],
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function limits(Service $service): array
    {
        $s = ExtensionHelper::settingsToArray($service->product->settings);

        return [
            'disk_mb' => max(100, (int) ($s['disk_mb'] ?? 5120)),
            'databases' => max(0, (int) ($s['databases'] ?? 5)),
            'domains' => max(0, (int) ($s['domains'] ?? 3)),
            'mailboxes' => max(0, (int) ($s['mailboxes'] ?? 5)),
            'backups' => max(0, min(20, (int) ($s['backups'] ?? 3))),
            'subdomains' => max(0, (int) ($s['subdomains'] ?? 10)),
            'cron_jobs' => max(0, (int) ($s['cron_jobs'] ?? 5)),
            'upload_mb' => max(1, min(64, (int) ($s['upload_mb'] ?? 10))),
            'aliases' => max(0, (int) ($s['aliases'] ?? 5)),
            'forwarders' => max(0, (int) ($s['forwarders'] ?? 10)),
            'db_users' => max(0, (int) ($s['db_users'] ?? 10)),
            'processes' => max(1, min(50, (int) ($s['processes'] ?? 5))),
            'inodes' => max(0, (int) ($s['inodes'] ?? 0)),
            'sftp_users' => max(0, min(20, (int) ($s['sftp_users'] ?? 0))),
            'mail_per_hour' => max(0, (int) ($s['mail_per_hour'] ?? 0)),
            'staging_sites' => max(0, min(5, (int) ($s['staging_sites'] ?? 0))),
            'db_size_mb' => max(0, (int) ($s['db_size_mb'] ?? 0)),
            'bandwidth_gb' => max(0, (int) ($s['bandwidth_gb'] ?? 0)),
            'apps' => max(0, min(20, (int) ($s['apps'] ?? 0))),
            'app_memory_mb' => max(64, (int) ($s['app_memory_mb'] ?? 256)),
            'app_cpu_pct' => max(10, (int) ($s['app_cpu_pct'] ?? 50)),
        ];
    }

    public static function accountFor(Service $service): ?string
    {
        $value = $service->properties()->where('key', self::USER_KEY)->value('value');

        return is_string($value) && preg_match('/^hp[0-9]{1,9}$/', $value) ? $value : null;
    }

    public function createServer(Service $service, $settings, $properties)
    {
        return $this->logged($service, 'create', function () use ($service, $settings, $properties) {
            $user = self::accountFor($service) ?? 'hp' . $service->id;

            // The agent treats a repeated create for the same account as success, so
            // a retried job after a timeout does not fail; connection errors are retried here too.
            AgentClient::forService($service)->call('/v1/accounts/create', [
                'user' => $user,
                'limits' => self::limits($service),
            ], 120, 3);

            $service->properties()->updateOrCreate(
                ['key' => self::USER_KEY],
                ['name' => 'HostPanel Account', 'value' => $user],
            );

            $this->assignDomain($service, $settings, $properties, $user);

            return [];
        });
    }

    /**
     * Run a provisioning step; failures are written to the Laravel log with the service id and the agent's message
     * (storage/logs/laravel.log, search for "HostPanel provisioning") before they are passed on to Paymenter.
     */
    private function logged(Service $service, string $action, callable $fn)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::error('HostPanel provisioning failed', [
                'service' => $service->id,
                'action' => $action,
                'message' => $e->getMessage(),
                'agent_status' => $e instanceof AgentException ? $e->status : null,
            ]);

            throw $e;
        }
    }

    /** Add the domain the customer typed at checkout (optional product setting "domain_property"). */
    private function assignDomain(Service $service, $settings, $properties, string $user): void
    {
        $key = trim((string) (is_array($settings) ? ($settings['domain_property'] ?? '') : ''));
        if ($key === '') {
            return;
        }
        $value = is_array($properties) ? ($properties[$key] ?? null) : null;
        $value ??= $service->properties()->where('key', $key)->value('value');
        $domain = strtolower(trim((string) $value));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = preg_replace('#^www\.#', '', rtrim((string) $domain, '/'));
        if (!preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', (string) $domain)) {
            return;
        }

        try {
            AgentClient::forService($service)->call('/v1/domains/add', ['user' => $user, 'domain' => $domain], 120, 2);
        } catch (AgentException $e) {
            // The account itself exists; the customer can add the domain by hand.
            Log::warning('HostPanel could not add the checkout domain', ['service' => $service->id, 'domain' => $domain, 'message' => $e->getMessage()]);
        }
    }

    public function suspendServer(Service $service, $settings, $properties)
    {
        return $this->logged($service, 'suspend', function () use ($service) {
            AgentClient::forService($service)->call('/v1/accounts/suspend', ['user' => $this->requireUser($service)], 60, 3);

            return true;
        });
    }

    public function unsuspendServer(Service $service, $settings, $properties)
    {
        return $this->logged($service, 'unsuspend', function () use ($service) {
            AgentClient::forService($service)->call('/v1/accounts/unsuspend', ['user' => $this->requireUser($service)], 60, 3);

            return true;
        });
    }

    /**
     * Called by Paymenter when the customer changes plan: push the new limits to the server.
     * (Paymenter versions that do not call this hook: change a plan, then save the product again
     * or re-run it from the service's admin page.)
     */
    public function upgradeServer(Service $service, $settings, $properties)
    {
        return $this->logged($service, 'upgrade', function () use ($service) {
            AgentClient::forService($service)->call('/v1/accounts/limits', [
                'user' => $this->requireUser($service),
                'limits' => self::limits($service),
            ], 60, 3);

            return true;
        });
    }

    public function terminateServer(Service $service, $settings, $properties)
    {
        $user = self::accountFor($service);
        if ($user) {
            try {
                AgentClient::forService($service)->call('/v1/accounts/terminate', ['user' => $user], 300, 2);
            } catch (AgentException $e) {
                // Already gone on the server: nothing left to terminate.
                if ($e->status !== 404) {
                    throw $e;
                }
            }
        }
        $service->properties()->where('key', self::USER_KEY)->delete();

        return true;
    }

    public function getActions(Service $service, $settings = [], $properties = []): array
    {
        $user = self::accountFor($service);
        if (!$user) {
            return [];
        }

        return [
            [
                'type' => 'button',
                'label' => 'Open Hosting Panel',
                'url' => route('hostpanel.services.index', $service),
            ],
            [
                'type' => 'text',
                'label' => 'Account',
                'text' => $user,
            ],
        ];
    }

    private function requireUser(Service $service): string
    {
        return self::accountFor($service) ?? throw new Exception('Service #' . $service->id . ' has no HostPanel account yet');
    }
}
