<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Models\Service;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Throwable;

/**
 * Branded (logo + connection details) customer mails for the three events that
 * hand out or change server credentials:
 *
 *   installed         — new VPS provisioned
 *   reinstalled       — OS reinstall finished (new root password)
 *   password_changed  — root password changed from the client area
 *
 * Every send is guarded: a mail failure must never fail provisioning, a
 * reinstall job or a password change — it is reported and swallowed.
 */
class CustomerMailService
{
    public const EVENTS = [
        'installed' => [
            'subject' => 'Your VPS is ready — login details',
            'title' => 'Your VPS is ready',
            'intro' => 'Your virtual server has been installed and is ready to use. Here are your connection details.',
        ],
        'reinstalled' => [
            'subject' => 'Your VPS was reinstalled — new login details',
            'title' => 'Your VPS was reinstalled',
            'intro' => 'The operating system on your virtual server has been reinstalled. All previous data was wiped and a new root password was generated.',
        ],
        'password_changed' => [
            'subject' => 'Your VPS password was changed',
            'title' => 'Password changed',
            'intro' => 'The root password of your virtual server was just changed from your client area. If this was not you, please contact support immediately.',
        ],
    ];

    /**
     * New VPS: $data is the array returned by ProvisioningService::provision().
     */
    public function sendInstalled(Service $service, array $data): void
    {
        $this->send('installed', $service, $data);
    }

    /**
     * Reinstall finished: $password is the new root password.
     */
    public function sendReinstalled(Server $server, string $password): void
    {
        if ($server->service) {
            $this->send('reinstalled', $server->service, $this->dataFromServer($server, $password));
        }
    }

    /**
     * Root password changed from the client area.
     */
    public function sendPasswordChanged(Server $server, string $password): void
    {
        if ($server->service) {
            $this->send('password_changed', $server->service, $this->dataFromServer($server, $password));
        }
    }

    /**
     * Generic branded notice (alerts, traffic, DDoS hold …). Sent to the service
     * owner and, when given, one extra address the customer chose themselves.
     *
     * @param  array<string, string>  $rows  label => value lines shown in a table
     */
    public function sendNotice(Server $server, string $subject, string $title, string $intro, array $rows = [], string $tone = 'warning', ?string $extraEmail = null, bool $throw = false, ?string $advice = null): void
    {
        try {
            $server->loadMissing('service.user');
            $user = $server->service?->user;

            $recipients = [];
            if ($user && !empty($user->email)) {
                $recipients[$user->email] = $user->name ?? null;
            }
            if ($extraEmail && filter_var($extraEmail, FILTER_VALIDATE_EMAIL) && !isset($recipients[$extraEmail])) {
                $recipients[$extraEmail] = null;
            }

            if ($recipients === []) {
                return;
            }

            $brand = $this->brand();

            $html = View::make('virtpanel::mail.notice', [
                'title' => $title,
                'intro' => $intro,
                'brand' => $brand,
                'name' => $user?->name ?? null,
                'rows' => $rows,
                'tone' => $tone,
                'advice' => $advice,
                'panelUrl' => $server->service ? $this->panelUrl($server->service) : null,
            ])->render();

            foreach ($recipients as $email => $name) {
                Mail::html($html, function ($message) use ($email, $name, $subject, $brand) {
                    $message->to($email, $name)->subject('[' . $brand['company'] . '] ' . $subject);
                });
            }
        } catch (Throwable $e) {
            if ($throw) {
                throw $e;
            }

            report($e);
        }
    }

    /**
     * Same branded notice, sent to fixed addresses (admin notifications).
     *
     * @param  array<int, string>  $emails
     * @param  array<string, string>  $rows
     */
    public function sendToAddresses(array $emails, string $subject, string $title, string $intro, array $rows = [], string $tone = 'info', bool $throw = false, ?array $cta = null, ?string $footerNote = null): void
    {
        try {
            $brand = $this->brand();

            $html = View::make('virtpanel::mail.notice', [
                'title' => $title,
                'intro' => $intro,
                'brand' => $brand,
                'name' => null,
                'rows' => $rows,
                'tone' => $tone,
                'panelUrl' => $cta['url'] ?? null,
                'ctaLabel' => $cta['label'] ?? null,
                'footerNote' => $footerNote ?? 'This is an automatic VirtPanel administrator notification.',
            ])->render();

            foreach ($emails as $email) {
                Mail::html($html, function ($message) use ($email, $subject, $brand) {
                    $message->to($email)->subject('[' . $brand['company'] . '] ' . $subject);
                });
            }
        } catch (Throwable $e) {
            if ($throw) {
                throw $e;
            }

            report($e);
        }
    }

    /**
     * Gateway + subnet mask of the primary address (IPv4 preferred), taken from
     * the address's own gateway or its pool. IPv4 mask is dotted (255.255.255.0),
     * IPv6 shows the prefix length (/64).
     *
     * @param  iterable<\Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress>  $addresses
     * @return array{gateway: ?string, netmask: ?string, prefix: ?int}
     */
    public static function networkDetails(iterable $addresses): array
    {
        $addresses = collect($addresses);
        $primary = $addresses->first(fn ($ip) => $ip->isIpv4()) ?? $addresses->first();
        $none = ['gateway' => null, 'netmask' => null, 'prefix' => null];

        if (!$primary) {
            return $none;
        }

        $pool = $primary->pool;
        $gateway = $primary->gateway ?: $pool?->gateway;
        $prefix = $pool ? $pool->prefix() : null;
        $netmask = null;

        if ($prefix !== null) {
            $netmask = $primary->isIpv4()
                ? long2ip((0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF)
                : '/' . $prefix;
        }

        return ['gateway' => $gateway ?: null, 'netmask' => $netmask, 'prefix' => $prefix];
    }

    /**
     * Shape the connection data from a stored server row.
     */
    protected function dataFromServer(Server $server, string $password): array
    {
        $server->loadMissing('service');

        $net = self::networkDetails($server->ipAddresses()->with('pool')->get());

        return [
            'gateway' => $net['gateway'],
            'netmask' => $net['netmask'],
            'hostname' => $server->hostname,
            'username' => $server->username ?: 'root',
            'password' => $password,
            'ip' => $server->primaryIpv4(),
            'ipv4' => $server->primaryIpv4(),
            'ipv6' => $server->primaryIpv6(),
            'ips' => collect($server->ips ?? [])->pluck('address')->all(),
            'node' => $server->node,
            'vmid' => $server->vmid,
        ];
    }

    protected function send(string $event, Service $service, array $data): void
    {
        try {
            $user = $service->user;

            if (!$user || empty($user->email)) {
                return;
            }

            $meta = self::EVENTS[$event];
            $brand = $this->brand();

            $ip = $data['ip'] ?? $data['ipv4'] ?? ($data['ipv6'] ?? null);
            $username = $data['username'] ?? 'root';

            $html = View::make('virtpanel::mail.credentials', [
                'event' => $event,
                'title' => $meta['title'],
                'intro' => $meta['intro'],
                'brand' => $brand,
                'name' => $user->name ?? $user->first_name ?? null,
                'hostname' => $data['hostname'] ?? null,
                'ip' => $ip,
                'ipv6' => $data['ipv6'] ?? null,
                'gateway' => $data['gateway'] ?? null,
                'netmask' => $data['netmask'] ?? null,
                'ips' => $data['ips'] ?? [],
                'username' => $username,
                'password' => $brand['include_password'] ? ($data['password'] ?? null) : null,
                'node' => $data['node'] ?? null,
                'vmid' => $data['vmid'] ?? null,
                'ssh' => $ip ? 'ssh ' . $username . '@' . $ip : null,
                'panelUrl' => $this->panelUrl($service),
            ])->render();

            Mail::html($html, function ($message) use ($user, $meta, $brand) {
                $message->to($user->email, $user->name ?? null)
                    ->subject('[' . $brand['company'] . '] ' . $meta['subject']);
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Company name, logo URL and footer text. Admin overrides (VirtPanel →
     * Settings → Email branding) win; otherwise Paymenter's own company name
     * and logo are used.
     *
     * @return array{company: string, logo: ?string, footer: string, include_password: bool}
     */
    public function brand(): array
    {
        $company = (string) Setting::get('mail_company_name', '');
        if ($company === '') {
            $company = (string) (config('settings.company_name') ?: config('app.name', 'Hosting'));
        }

        // Order: uploaded file → manual URL → Paymenter's own logo.
        $logo = $this->uploadedLogo();
        if ($logo === '') {
            $logo = (string) Setting::get('mail_logo_url', '');
        }
        if ($logo === '') {
            $logo = $this->paymenterLogo();
        }

        return [
            'company' => $company,
            'logo' => $logo !== '' ? $logo : null,
            'footer' => (string) Setting::get('mail_footer_text', ''),
            'include_password' => (int) Setting::get('mail_include_password', 1) === 1,
        ];
    }

    /**
     * Absolute public URL of the logo uploaded in VirtPanel → Settings, or ''.
     */
    protected function uploadedLogo(): string
    {
        try {
            $path = (string) Setting::get('mail_logo_path', '');

            if ($path === '' || !Storage::disk('public')->exists($path)) {
                return '';
            }

            $url = Storage::disk('public')->url($path);

            return preg_match('#^https?://#i', $url) ? $url : url($url);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Absolute URL of the logo configured in Paymenter's own settings (email
     * clients need an absolute, publicly reachable URL).
     */
    protected function paymenterLogo(): string
    {
        try {
            $path = config('settings.logo');

            if (!$path) {
                return '';
            }

            if (preg_match('#^https?://#i', (string) $path)) {
                return (string) $path;
            }

            $url = Storage::url($path);

            return preg_match('#^https?://#i', $url) ? $url : url($url);
        } catch (Throwable) {
            return '';
        }
    }

    protected function panelUrl(Service $service): ?string
    {
        try {
            return route('services.show', $service);
        } catch (Throwable) {
            return null;
        }
    }
}
