<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Models\UserPreference;
use Paymenter\Extensions\Servers\VirtPanel\Services\CustomerMailService;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpRotationService;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class Settings extends Component
{
    protected const PERMISSION = 'settings';

    use Concerns\ThrottlesActions;

    public bool $loaded = false;

    public string $hostname = '';

    public bool $onboot = false;

    // Feature gates resolved in mount — locked because saveHostname() and
    // updatedOnboot() trust them as the authorization decision.
    #[Locked]
    public bool $hostnameAllowed = true;

    #[Locked]
    public bool $onbootAllowed = true;

    #[Locked]
    public bool $reinstallAllowed = true;

    // IP rotation request state
    public array $rotateSelected = [];

    public bool $showRotateModal = false;

    public Collection $rotateRequests;

    // Privacy preference: prevent admins from opening this server's console/VNC.
    public bool $blockAdminConsole = false;

    // Root password change (set a new password without reinstalling).
    public string $newPassword = '';

    #[Locked]
    public bool $passwordAllowed = true;

    public function mount(Service $service): void
    {
        parent::mount($service);

        $this->hostname = $this->server->hostname;
        $this->hostnameAllowed = $this->server->cluster->feature('settings_hostname');
        $this->onbootAllowed = $this->server->cluster->feature('settings_onboot');
        $this->reinstallAllowed = $this->server->cluster->feature('reinstall');
        $this->passwordAllowed = $this->server->cluster->feature('settings_password');
        $this->rotateRequests = collect();

        if (request()->has('rotate')) {
            $raw = request()->input('rotate');
            $ids = is_array($raw) ? $raw : explode(',', (string) $raw);
            $this->rotateSelected = array_values(array_filter(array_map('intval', $ids)));
            if ($this->rotateSelected !== []) {
                $this->showRotateModal = true;
            }
        }
    }

    /**
     * wire:init loader — the live config read stays out of the render path.
     */
    public function load(): void
    {
        try {
            $config = (new VmService($this->server))->getConfig();
            $this->onboot = (bool) ($config['onboot'] ?? false);
            $this->hostname = (string) ($config['name'] ?? $this->server->hostname);
        } catch (Exception $e) {
            report($e);
        }

        $this->blockAdminConsole = UserPreference::blocksAdminConsole(auth()->user());
        $this->loadRotationRequests();
        $this->loaded = true;
    }

    public function loadRotationRequests(): void
    {
        $this->rotateRequests = $this->server->ipRotationRequests()
            ->with('ipAddress')
            ->latest('requested_at')
            ->get();
    }

    public function requestRotation(): void
    {
        $this->requireOwner();

        $this->throttle('ip-rotation-request', 3, 300);

        try {
            (new IpRotationService)->request($this->server, auth()->user(), $this->rotateSelected);
        } catch (Exception $e) {
            $this->fail($e, 'request IP rotation');

            return;
        }

        $this->rotateSelected = [];
        $this->showRotateModal = false;
        $this->loadRotationRequests();
        $this->notify(__('virtpanel::manage.rotation_requested'));
    }

    public function cancelRotation(array $requestIds): void
    {
        $this->requireOwner();

        $this->throttle('ip-rotation-cancel', 5, 60);

        try {
            (new IpRotationService)->cancel($this->server, auth()->user(), $requestIds);
        } catch (Exception $e) {
            $this->fail($e, 'cancel the rotation request');

            return;
        }

        $this->loadRotationRequests();
        $this->notify(__('virtpanel::manage.rotation_cancelled'));
    }

    public function saveHostname(): void
    {
        if (!$this->hostnameAllowed) {
            throw new DisplayException(__('virtpanel::manage.settings_not_allowed'));
        }

        $this->throttle('settings-hostname', 5, 300);

        $this->validate([
            'hostname' => ['required', 'string', 'max:63', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$/'],
        ]);

        if ($this->hostname === $this->server->hostname) {
            return;
        }

        try {
            (new VmService($this->server))->updateConfig(['name' => $this->hostname]);
        } catch (Exception $e) {
            $this->fail($e, 'rename the server');

            return;
        }

        $this->server->update(['hostname' => $this->hostname]);

        $this->notify(__('virtpanel::manage.settings_hostname_saved'));
    }

    public function updatedOnboot(bool $value): void
    {
        if (!$this->onbootAllowed) {
            $this->onboot = !$value;

            throw new DisplayException(__('virtpanel::manage.settings_not_allowed'));
        }

        $this->throttle('settings-onboot', 10, 60);

        try {
            (new VmService($this->server))->updateConfig(['onboot' => $value ? 1 : 0]);
        } catch (Exception $e) {
            $this->onboot = !$value;
            $this->fail($e, 'update the autostart setting');

            return;
        }

        $this->notify(__($value ? 'virtpanel::manage.settings_onboot_enabled' : 'virtpanel::manage.settings_onboot_disabled'));
    }

    public function saveBlockAdminConsole(): void
    {
        $this->requireOwner();

        $this->throttle('settings-privacy', 10, 60);

        try {
            UserPreference::setBlockAdminConsole(auth()->user(), $this->blockAdminConsole);
        } catch (Exception $e) {
            $this->fail($e, 'save the privacy setting');

            return;
        }

        $this->notify(__('virtpanel::manage.settings_privacy_saved'));
    }

    /**
     * Set a new root password (cloud-init templates: written straight to the
     * guest through the QEMU agent when possible, the config otherwise).
     */
    public function savePassword(): void
    {
        if (!$this->passwordAllowed) {
            throw new DisplayException(__('virtpanel::manage.settings_not_allowed'));
        }

        $this->throttle('settings-password', 5, 300);

        $this->validate([
            'newPassword' => ['required', 'string', 'min:8', 'max:64'],
        ], [], ['newPassword' => __('virtpanel::manage.settings_password_label')]);

        try {
            (new VmService($this->server))->setPassword($this->newPassword);
        } catch (Exception $e) {
            $this->fail($e, 'change the password');

            return;
        }

        // Branded mail (logo + IP/username/new password); guarded inside.
        (new CustomerMailService)->sendPasswordChanged($this->server, $this->newPassword);

        $this->newPassword = '';

        $this->notifyOwnerOfAction('changed the root password');

        $this->notify(__('virtpanel::manage.settings_password_saved'));
    }

    /**
     * Generate a strong random password into the field.
     */
    public function generatePassword(): void
    {
        $this->newPassword = Str::password(16, symbols: false);
    }

    public function render()
    {
        return $this->page('settings', __('virtpanel::virtpanel.settings'));
    }
}
