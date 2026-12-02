<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Services\CustomerMailService;

/**
 * Customer alert preferences (thresholds, which alerts, auto-restart, extra
 * e-mail) and the alert history of this server. Alerts are delivered by e-mail.
 */
class Alerts extends Component
{
    protected const PERMISSION = 'alerts';

    use Concerns\ThrottlesActions;

    public bool $enabled = true;

    public bool $cpu = true;

    public bool $mem = true;

    public bool $disk = true;

    public bool $down = true;

    public bool $traffic = true;

    public ?int $cpuThreshold = 90;

    public ?int $memThreshold = 90;

    public ?int $diskThreshold = 90;

    public bool $autoRestart = false;

    public string $extraEmail = '';

    #[Locked]
    public bool $autoRestartAllowed = true;

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('alerts')) {
            abort(404);
        }

        $this->autoRestartAllowed = (int) Setting::get('alert_auto_restart_allowed', 1) === 1;

        $prefs = $this->server->alertPreferences();

        $this->enabled = (bool) $prefs['enabled'];
        $this->cpu = (bool) $prefs['cpu'];
        $this->mem = (bool) $prefs['mem'];
        $this->disk = (bool) $prefs['disk'];
        $this->down = (bool) $prefs['down'];
        $this->traffic = (bool) $prefs['traffic'];
        $this->cpuThreshold = (int) $prefs['cpu_threshold'];
        $this->memThreshold = (int) $prefs['mem_threshold'];
        $this->diskThreshold = (int) $prefs['disk_threshold'];
        $this->autoRestart = (bool) $prefs['auto_restart'];
        $this->extraEmail = (string) $prefs['extra_email'];
    }

    public function save(): void
    {
        $this->throttle('alerts-save', 10, 60);

        $this->validate([
            'cpuThreshold' => ['required', 'integer', 'min:50', 'max:100'],
            'memThreshold' => ['required', 'integer', 'min:50', 'max:100'],
            'diskThreshold' => ['required', 'integer', 'min:50', 'max:100'],
            'extraEmail' => ['nullable', 'email', 'max:190'],
        ]);

        // quietUpdate: this is per-customer preference data, not an audited admin change.
        $this->server->quietUpdate(['alert_settings' => [
            'enabled' => $this->enabled,
            'cpu' => $this->cpu,
            'mem' => $this->mem,
            'disk' => $this->disk,
            'down' => $this->down,
            'traffic' => $this->traffic,
            'cpu_threshold' => (int) $this->cpuThreshold,
            'mem_threshold' => (int) $this->memThreshold,
            'disk_threshold' => (int) $this->diskThreshold,
            'auto_restart' => $this->autoRestartAllowed && $this->autoRestart,
            'extra_email' => trim($this->extraEmail),
        ]]);

        $this->notify(__('virtpanel::manage.alerts_saved'));
    }

    /**
     * Send a test e-mail to the account address and the extra address typed in the form.
     */
    public function sendTestEmail(): void
    {
        $this->throttle('alerts-test', 4, 60);

        $this->validate(['extraEmail' => ['nullable', 'email', 'max:190']]);

        $extra = trim($this->extraEmail);

        try {
            (new CustomerMailService)->sendNotice(
                $this->server,
                'Test alert',
                'Test alert from VirtPanel',
                'This is only a test. Your alert e-mails for this server will look like this and arrive at this address — there is nothing wrong with your server.',
                [],
                'info',
                $extra !== '' ? $extra : null,
                true,
            );
        } catch (\Throwable $e) {
            report($e);

            throw new DisplayException(__('virtpanel::manage.alerts_test_email_failed'));
        }

        $this->notify(__('virtpanel::manage.alerts_test_email_sent'));
    }

    public function render()
    {
        return $this->page('alerts', __('virtpanel::virtpanel.alerts'))->with([
            'history' => $this->server->alerts()->latest('id')->limit(20)->get(),
        ]);
    }
}
