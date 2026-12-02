<?php

namespace Paymenter\Extensions\Others\PncPtero;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Others\PncPtero\Services\PterodactylClient;

#[ExtensionMeta(
    name: 'PncPtero',
    description: 'Game-server dashboard for customers (/game-dashboard) and an admin overview of all Pterodactyl servers linked to Paymenter services.',
    version: '1.1.0',
    author: 'PncDevs',
    url: 'https://pncdevs.com',
    icon: 'https://paymenter.org/logo-dark.svg'
)]
class PncPtero extends Extension
{
    public function boot()
    {
        View::addNamespace('pncptero', __DIR__ . '/resources/views');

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

        // Permission for the admin page (grant it to a role in Admin > Roles if needed).
        Event::listen('permissions', function () {
            return ['admin.pncptero.view' => 'View PncPtero game-server overview'];
        });

        // Link in the client navigation.
        Event::listen('navigation', function () {
            return [[
                'name' => 'Game Servers',
                'url' => route('pncptero.index'),
                'icon' => 'ri-server-line',
                'priority' => 15,
            ]];
        });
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
                'description' => 'Servers: Read is enough (also lists all servers for the admin page). Used server-side only.',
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
                'description' => 'Customer dashboard polling. Minimum 5. Default 10.',
                'min_value' => 5,
                'default' => 10,
            ],
        ];
    }
}
