<?php

namespace Paymenter\Extensions\Others\PterodactylDashboard;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Others\PterodactylDashboard\Services\PterodactylClient;

#[ExtensionMeta(
    name: 'Pterodactyl Dashboard',
    description: 'Customer game-server dashboard: live CPU/RAM/disk, power controls, billing and renewals. Page: /game-dashboard',
    version: '1.0.0',
    author: 'PncDevs',
    url: 'https://pncdevs.com',
    icon: 'https://paymenter.org/logo-dark.svg'
)]
class PterodactylDashboard extends Extension
{
    public function boot()
    {
        View::addNamespace('pterodactyldashboard', __DIR__ . '/resources/views');

        // Credentials are read lazily and only on the server. They never reach a view or JS.
        app()->singleton(PterodactylClient::class, function () {
            return new PterodactylClient(
                (string) ($this->config('host') ?? ''),
                (string) ($this->config('app_key') ?? ''),
                (string) ($this->config('client_key') ?? ''),
                (int) ($this->config('poll_interval') ?? 10)
            );
        });

        Route::group([], __DIR__ . '/routes/web.php');
    }

    public function getConfig($values = [])
    {
        return [
            [
                'name' => 'host',
                'label' => 'Pterodactyl URL',
                'type' => 'text',
                'description' => 'Example: https://panel.example.com',
                'required' => true,
                'validation' => 'url',
            ],
            [
                'name' => 'app_key',
                'label' => 'Application API key',
                'type' => 'text',
                'description' => 'Read access to Servers is enough. Used only to find the server for a Paymenter service (external ID).',
                'required' => true,
                'encrypted' => true,
            ],
            [
                'name' => 'client_key',
                'label' => 'Client API key (dedicated root-admin user)',
                'type' => 'text',
                'description' => 'Client API key of a dedicated Pterodactyl admin user. Used server-side only for live stats and power actions.',
                'required' => true,
                'encrypted' => true,
            ],
            [
                'name' => 'poll_interval',
                'label' => 'Refresh interval (seconds)',
                'type' => 'number',
                'description' => 'Minimum 5. Default 10.',
                'min_value' => 5,
                'default' => 10,
            ],
        ];
    }
}
