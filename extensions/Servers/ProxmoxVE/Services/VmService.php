<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use Paymenter\Extensions\Servers\ProxmoxVE\Exceptions\ProxmoxApiException;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Task;

class VmService
{
    public const POWER_ACTIONS = ['start', 'shutdown', 'reboot', 'stop', 'reset'];

    private ProxmoxApiClient $api;

    public function __construct(public readonly Server $server)
    {
        $this->api = $server->api();
    }

    /**
     * Run a power action and wait for it to complete.
     *
     * @param  string  $action  start|shutdown|reboot|stop|reset
     */
    public function power(string $action, int $timeout = 90): Task
    {
        if (!in_array($action, self::POWER_ACTIONS, true)) {
            throw new ProxmoxApiException('Unknown power action: ' . $action);
        }

        $upid = $this->api->post($this->qemuPath() . '/status/' . $action);

        $task = $this->server->recordTask(is_string($upid) ? $upid : 'inline:' . $action, 'power:' . $action);

        if (ProxmoxApiClient::isTask($upid)) {
            $this->api->waitForTask($this->server->node, $upid, $timeout);
            $task->markFinished(['exitstatus' => 'OK']);
        } else {
            $task->markFinished(['exitstatus' => 'OK']);
        }

        return $task;
    }

    public function start(int $timeout = 90): Task
    {
        return $this->power('start', $timeout);
    }

    public function shutdown(int $timeout = 120): Task
    {
        return $this->power('shutdown', $timeout);
    }

    public function reboot(int $timeout = 180): Task
    {
        return $this->power('reboot', $timeout);
    }

    /**
     * Fire a power action WITHOUT waiting for completion (Wave B addition).
     * The recorded task row stays `running`; UIs poll syncTask() to learn the
     * outcome. Use this from web requests — power() blocks up to $timeout and
     * is meant for queued jobs.
     */
    public function powerAsync(string $action): Task
    {
        if (!in_array($action, self::POWER_ACTIONS, true)) {
            throw new ProxmoxApiException('Unknown power action: ' . $action);
        }

        $upid = $this->api->post($this->qemuPath() . '/status/' . $action);

        $task = $this->server->recordTask(is_string($upid) ? $upid : 'inline:' . $action, 'power:' . $action);

        // A non-UPID (synchronous) response has nothing to poll — close the row
        if (!ProxmoxApiClient::isTask($upid)) {
            $task->markFinished(['exitstatus' => 'OK']);
        }

        return $task;
    }

    /**
     * Force stop (pull the plug).
     */
    public function stop(int $timeout = 60): Task
    {
        return $this->power('stop', $timeout);
    }

    public function reset(int $timeout = 60): Task
    {
        return $this->power('reset', $timeout);
    }

    /**
     * Current live status (cached 10s): status, cpu (fraction), mem, maxmem,
     * uptime, agent (bool), netin/netout/diskread/diskwrite counters, lock.
     */
    public function status(): array
    {
        return $this->api->vmStatus($this->server->node, $this->server->vmid);
    }

    /**
     * VM config (cached 10s).
     */
    public function getConfig(): array
    {
        return $this->api->get($this->qemuPath() . '/config', [], 10) ?? [];
    }

    /**
     * Synchronous config update (PVE queues pending changes for hotplug itself).
     */
    public function updateConfig(array $params): void
    {
        $this->api->put($this->qemuPath() . '/config', $params);
    }

    /**
     * Apply product resources to the VM (used by create and upgrade).
     *
     * @param  array  $resources  keys: cores, sockets, cpu, cpulimit, cpuunits, memory, balloon
     */
    public function applyResources(array $resources): void
    {
        $config = [];

        foreach (['cores', 'sockets', 'cpu', 'cpuunits'] as $key) {
            if (isset($resources[$key]) && $resources[$key] !== '') {
                $config[$key] = is_numeric($resources[$key]) ? (int) $resources[$key] : $resources[$key];
            }
        }

        if (isset($resources['cpulimit']) && (int) $resources['cpulimit'] > 0) {
            $config['cpulimit'] = (int) $resources['cpulimit'];
        } elseif (array_key_exists('cpulimit', $resources)) {
            $config['delete'] = 'cpulimit';
        }

        if (isset($resources['memory']) && (int) $resources['memory'] > 0) {
            $config['memory'] = (int) $resources['memory'];
            $config['balloon'] = !empty($resources['balloon']) ? (int) $resources['memory'] : 0;
        }

        if ($config !== []) {
            $this->updateConfig($config);
        }
    }

    /**
     * Grow a disk. PVE does not support shrinking; callers must compare first.
     *
     * @param  string  $size  absolute ("50G") or relative ("+10G")
     */
    public function resizeDisk(string $disk, string $size, int $timeout = 300): Task
    {
        $upid = $this->api->put($this->qemuPath() . '/resize', ['disk' => $disk, 'size' => $size]);

        $task = $this->server->recordTask(is_string($upid) ? $upid : 'inline:resize', 'resize');

        if (ProxmoxApiClient::isTask($upid)) {
            $this->api->waitForTask($this->server->node, $upid, $timeout);
        }

        $task->markFinished(['exitstatus' => 'OK']);

        return $task;
    }

    /**
     * First present disk key (scsi0/virtio0/sata0/ide0) of the VM config.
     */
    public function bootDisk(?array $config = null): ?string
    {
        $config ??= $this->getConfig();

        foreach (['scsi', 'virtio', 'sata', 'ide'] as $bus) {
            for ($i = 0; $i <= 30; $i++) {
                if (isset($config[$bus . $i]) && is_string($config[$bus . $i]) && !str_contains($config[$bus . $i], 'media=cdrom') && !str_contains($config[$bus . $i], 'cloudinit')) {
                    return $bus . $i;
                }
            }
        }

        return null;
    }

    /**
     * Current size in GiB of a disk from its config string ("local-lvm:vm-100-disk-0,size=32G").
     */
    public function diskSizeGb(?string $diskConfig): ?int
    {
        if (!$diskConfig || !preg_match('/size=(\d+)G/i', $diskConfig, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * Guest IPs via the QEMU guest agent. Returns [] when the agent is not
     * installed/running instead of throwing (agent flag tolerant).
     */
    public function guestIps(): array
    {
        try {
            $result = $this->api->get($this->qemuPath() . '/agent/network-get-interfaces');
        } catch (ProxmoxApiException) {
            return [];
        }

        $interfaces = $result['result'] ?? [];

        return collect($interfaces)->map(fn ($iface) => [
            'name' => $iface['name'] ?? '',
            'mac' => $iface['hardware-address'] ?? '',
            'addresses' => collect($iface['ip-addresses'] ?? [])->map(fn ($ip) => [
                'address' => $ip['ip-address'] ?? '',
                'type' => $ip['ip-address-type'] ?? '',
                'prefix' => $ip['prefix'] ?? null,
            ])->all(),
        ])->all();
    }

    /**
     * One-shot (non-blocking) sync of a recorded task against PVE.
     * Marks it finished when the task has stopped on the node.
     */
    public function syncTask(Task $task): Task
    {
        if ($task->status !== 'running' || !ProxmoxApiClient::isTask($task->upid)) {
            return $task;
        }

        try {
            $status = $this->api->taskStatus($this->server->node, $task->upid);
        } catch (ProxmoxApiException) {
            return $task;
        }

        if (($status['status'] ?? '') === 'stopped') {
            $task->markFinished($status);
        }

        return $task;
    }

    /**
     * Stop the VM if it is running, tolerating "already stopped" failures.
     */
    public function stopIfRunning(): void
    {
        try {
            if (($this->status()['status'] ?? '') === 'running') {
                $this->stop();
            }
        } catch (ProxmoxApiException) {
            // VM may already be stopped or locked — callers follow up with a hard delete anyway
        }
    }

    public function qemuPath(): string
    {
        return '/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid;
    }
}
