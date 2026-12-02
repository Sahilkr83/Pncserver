<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Models\Service;
use Exception;
use Paymenter\Extensions\Servers\VirtPanel\Services\FirewallService;

class Firewall extends Component
{
    protected const PERMISSION = 'firewall';

    use Concerns\ThrottlesActions;

    public const MACROS = ['HTTP', 'HTTPS', 'SSH', 'Ping'];

    public bool $loaded = false;

    public ?string $loadError = null;

    public bool $firewallEnabled = false;

    public string $policyIn = 'DROP';

    public string $policyOut = 'ACCEPT';

    public array $fwRules = [];

    // Rule form (editingPos null = adding)
    public bool $showRuleForm = false;

    public ?int $editingPos = null;

    public string $type = 'in';

    public string $action = 'ACCEPT';

    public string $macro = '';

    public string $proto = '';

    public string $source = '';

    public string $dest = '';

    public string $dport = '';

    public string $sport = '';

    public string $comment = '';

    public bool $ruleEnabled = true;

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('firewall')) {
            abort(404);
        }
    }

    /**
     * wire:init loader — keeps PVE calls out of the render path.
     */
    public function load(): void
    {
        $this->refreshFirewall();
        $this->loaded = true;
    }

    public function updatedFirewallEnabled(bool $value): void
    {
        $this->throttle('firewall-toggle', 6, 60);

        try {
            (new FirewallService($this->server))->setEnabled($value);
        } catch (Exception $e) {
            $this->firewallEnabled = !$value;
            $this->fail($e, 'update the firewall');

            return;
        }

        $this->notify(__($value ? 'virtpanel::manage.firewall_enabled' : 'virtpanel::manage.firewall_disabled'));
    }

    public function openRuleForm(?int $pos = null): void
    {
        $this->resetValidation();

        if ($pos === null || !($rule = collect($this->fwRules)->firstWhere('pos', $pos))) {
            $this->editingPos = null;
            $this->type = 'in';
            $this->action = 'ACCEPT';
            $this->macro = '';
            $this->proto = '';
            $this->source = '';
            $this->dest = '';
            $this->dport = '';
            $this->sport = '';
            $this->comment = '';
            $this->ruleEnabled = true;
        } else {
            $this->editingPos = (int) $pos;
            $this->type = (string) ($rule['type'] ?? 'in');
            $this->action = (string) ($rule['action'] ?? 'ACCEPT');
            $this->macro = (string) ($rule['macro'] ?? '');
            $this->proto = (string) ($rule['proto'] ?? '');
            $this->source = (string) ($rule['source'] ?? '');
            $this->dest = (string) ($rule['dest'] ?? '');
            $this->dport = (string) ($rule['dport'] ?? '');
            $this->sport = (string) ($rule['sport'] ?? '');
            $this->comment = (string) ($rule['comment'] ?? '');
            $this->ruleEnabled = (bool) ($rule['enable'] ?? true);
        }

        $this->showRuleForm = true;
    }

    public function cancelRuleForm(): void
    {
        $this->showRuleForm = false;
        $this->editingPos = null;
        $this->resetValidation();
    }

    public function saveRule(): void
    {
        $this->throttle('firewall-save', 10, 60);

        $this->validate([
            'type' => 'required|in:in,out',
            'action' => 'required|in:ACCEPT,DROP,REJECT',
            'macro' => 'nullable|in:' . implode(',', self::MACROS),
            'proto' => 'nullable|in:tcp,udp,icmp,icmpv6',
            'source' => ['nullable', 'regex:/^[0-9a-fA-F:.\/]{2,45}$/', $this->ipOrCidrRule()],
            'dest' => ['nullable', 'regex:/^[0-9a-fA-F:.\/]{2,45}$/', $this->ipOrCidrRule()],
            'dport' => ['nullable', 'regex:/^\d{1,5}(:\d{1,5})?$/', $this->portRangeRule()],
            'sport' => ['nullable', 'regex:/^\d{1,5}(:\d{1,5})?$/', $this->portRangeRule()],
            'comment' => 'nullable|string|max:128',
            'ruleEnabled' => 'boolean',
        ], [
            'source.regex' => __('virtpanel::manage.firewall_source_error'),
            'dest.regex' => __('virtpanel::manage.firewall_source_error'),
            'dport.regex' => __('virtpanel::manage.firewall_port_error'),
            'sport.regex' => __('virtpanel::manage.firewall_port_error'),
        ]);

        $rule = [
            'type' => $this->type,
            'action' => $this->action,
            'enable' => $this->ruleEnabled ? 1 : 0,
        ];

        if ($this->macro !== '') {
            $rule['macro'] = $this->macro;
        } else {
            if ($this->proto !== '') {
                $rule['proto'] = $this->proto;
            }
            if ($this->dport !== '') {
                $rule['dport'] = $this->dport;
            }
            if ($this->sport !== '') {
                $rule['sport'] = $this->sport;
            }
        }

        if ($this->source !== '') {
            $rule['source'] = $this->source;
        }
        if ($this->dest !== '') {
            $rule['dest'] = $this->dest;
        }
        if ($this->comment !== '') {
            $rule['comment'] = $this->comment;
        }

        try {
            $service = new FirewallService($this->server);
            if ($this->editingPos === null) {
                $service->addRule($rule);
            } else {
                $service->updateRule($this->editingPos, $rule);
            }
        } catch (Exception $e) {
            $this->fail($e, 'save the firewall rule');

            return;
        }

        $this->cancelRuleForm();
        $this->refreshFirewall();
        $this->notify(__('virtpanel::manage.firewall_rule_saved'));
    }

    public function deleteRule(int $pos): void
    {
        $this->throttle('firewall-delete', 10, 60);

        try {
            (new FirewallService($this->server))->deleteRule($pos);
        } catch (Exception $e) {
            $this->fail($e, 'delete the firewall rule');

            return;
        }

        $this->refreshFirewall();
        $this->notify(__('virtpanel::manage.firewall_rule_deleted'));
    }

    /**
     * Reorder via PVE's moveto digest (swap with the neighbour).
     */
    public function moveRule(int $pos, string $direction): void
    {
        $this->throttle('firewall-move', 20, 60);

        $target = $direction === 'up' ? $pos - 1 : $pos + 1;

        if ($target < 0 || $target >= count($this->fwRules)) {
            return;
        }

        try {
            (new FirewallService($this->server))->updateRule($pos, ['moveto' => $target]);
        } catch (Exception $e) {
            $this->fail($e, 'reorder the firewall rules');

            return;
        }

        $this->refreshFirewall();
    }

    private function refreshFirewall(): void
    {
        try {
            $service = new FirewallService($this->server);
            $options = $service->options();
            $this->firewallEnabled = (bool) ($options['enable'] ?? false);
            $this->policyIn = (string) ($options['policy_in'] ?? 'DROP');
            $this->policyOut = (string) ($options['policy_out'] ?? 'ACCEPT');
            $this->fwRules = $service->rules();
            $this->loadError = null;
        } catch (\Throwable $e) {
            report($e);
            $this->fwRules = [];
            $this->loadError = __('virtpanel::manage.load_error');
        }
    }

    /**
     * Plain IP or CIDR (v4/v6) closure validator.
     */
    private function ipOrCidrRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $ip = strtok((string) $value, '/');

            if ($ip === false || !filter_var($ip, FILTER_VALIDATE_IP)) {
                $fail(__('virtpanel::manage.firewall_source_error'));
            }
        };
    }

    /**
     * Ports must be 1-65535; ranges must be low-high.
     */
    private function portRangeRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $ports = array_map('intval', explode(':', (string) $value));

            foreach ($ports as $port) {
                if ($port < 1 || $port > 65535) {
                    $fail(__('virtpanel::manage.firewall_port_error'));

                    return;
                }
            }

            if (count($ports) === 2 && $ports[0] > $ports[1]) {
                $fail(__('virtpanel::manage.firewall_port_error'));
            }
        };
    }

    public function render()
    {
        return $this->page('firewall', __('virtpanel::virtpanel.firewall'));
    }
}
