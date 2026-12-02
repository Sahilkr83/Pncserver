<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Exceptions\ProxmoxApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;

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

        $this->rememberExpectedState($action);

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

        $this->rememberExpectedState($action);

        $task = $this->server->recordTask(is_string($upid) ? $upid : 'inline:' . $action, 'power:' . $action);

        // A non-UPID (synchronous) response has nothing to poll — close the row
        if (!ProxmoxApiClient::isTask($upid)) {
            $task->markFinished(['exitstatus' => 'OK']);
        }

        return $task;
    }

    /**
     * Remember whether the VM is supposed to be running, so the downtime alert
     * can tell an intentional shutdown from a crash. Never throws.
     */
    private function rememberExpectedState(string $action): void
    {
        try {
            $this->server->setMeta(['expected' => in_array($action, ['shutdown', 'stop'], true) ? 'stopped' : 'running', 'down_count' => 0]);
        } catch (\Throwable) {
            // bookkeeping only
        }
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
     * Set the guest's root password. Uses the QEMU guest agent when it is
     * running (applies inside the running guest immediately) and falls back to
     * the VM config (`cipassword`, picked up on the next cloud-init reconfigure
     * / reinstall). Reports which channel actually carried the password.
     *
     * @return string 'agent' | 'config'
     */
    public function setPassword(string $password): string
    {
        $agentRunning = false;

        try {
            $agentRunning = (bool) ($this->status()['agent'] ?? false);
        } catch (ProxmoxApiException) {
            // status read failure must not block the config fallback
        }

        if ($agentRunning) {
            try {
                $response = $this->api->post($this->qemuPath() . '/agent/set-password', [
                    'username' => 'root',
                    'password' => $password,
                ]);

                if ($response === null || $response === '' || $response === []) {
                    return 'agent';
                }
            } catch (ProxmoxApiException) {
                // fall through to the config channel
            }
        }

        $this->updateConfig(['cipassword' => $password]);

        return 'config';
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
     * Grow a disk, retrying when Proxmox's own qemu-img call times out.
     *
     * PVE gives `qemu-img resize` only a few seconds ("got timeout"); on slow or
     * large qcow2 storage the first attempt often fails while the next one
     * (warm cache) goes through. Absolute sizes make a repeat harmless.
     *
     * @throws ProxmoxApiException when every attempt failed
     */
    public function resizeDiskWithRetry(string $disk, string $size, int $attempts = 4, int $pauseSeconds = 8): Task
    {
        $last = null;

        for ($i = 1; $i <= $attempts; $i++) {
            try {
                return $this->resizeDisk($disk, $size);
            } catch (ProxmoxApiException $e) {
                $last = $e;
                logger()->warning('VirtPanel: disk resize attempt ' . $i . '/' . $attempts . ' failed on VM ' . $this->server->vmid . ' — ' . $e->getMessage());

                if ($i < $attempts) {
                    sleep($pauseSeconds);
                }
            }
        }

        throw $last;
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
     * Current size in GiB of a disk from its config string. PVE spells sizes
     * with an explicit unit suffix ("local:vm-100-disk-0,size=3584M",
     * ",size=40G", ",size=1T") so every unit is normalised to GiB.
     */
    public function diskSizeGb(?string $diskConfig): ?int
    {
        if (!$diskConfig || !preg_match('/size=(\d+(?:\.\d+)?)([KMGT])?/i', $diskConfig, $m)) {
            return null;
        }

        $value = (float) $m[1];

        return match (strtoupper($m[2] ?? 'G')) {
            'K' => (int) ceil($value / 1048576),
            'M' => (int) ceil($value / 1024),
            'T' => (int) round($value * 1024),
            default => (int) $value,
        };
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
     * Real disk usage of the guest.
     *
     * Proxmox always reports `disk = 0` for QEMU VMs (only LXC reports it), so the
     * used space has to come from the QEMU guest agent (`agent/get-fsinfo`).
     * Needs the agent running inside the VM and the VM.GuestAgent.Audit privilege.
     *
     * @return array{known: bool, used: int, total: int}
     */
    public function diskUsage(): array
    {
        $unknown = ['known' => false, 'used' => 0, 'total' => 0];

        try {
            $result = $this->api->get($this->qemuPath() . '/agent/get-fsinfo', [], 30);
        } catch (\Throwable) {
            return $unknown;
        }

        $skipTypes = ['tmpfs', 'devtmpfs', 'squashfs', 'overlay', 'proc', 'sysfs', 'cgroup', 'cgroup2', 'efivarfs', 'ramfs', 'iso9660', 'udf', 'fuse.lxcfs', 'autofs'];
        $skipMounts = ['/snap', '/run', '/dev', '/sys', '/proc', '/boot/efi', '/var/lib/docker', '/var/lib/containers'];

        $seen = [];
        $used = 0;
        $total = 0;

        foreach (($result['result'] ?? []) as $fs) {
            $t = (int) ($fs['total-bytes'] ?? 0);
            $u = $fs['used-bytes'] ?? null;
            $type = strtolower((string) ($fs['type'] ?? ''));
            $mount = (string) ($fs['mountpoint'] ?? '');

            if ($t <= 0 || $u === null || in_array($type, $skipTypes, true)) {
                continue;
            }
            foreach ($skipMounts as $prefix) {
                if ($mount === $prefix || str_starts_with($mount, $prefix . '/')) {
                    continue 2;
                }
            }

            // Bind mounts / subvolumes report the same device more than once.
            $key = ($fs['name'] ?? '') . '|' . $t;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $used += (int) $u;
            $total += $t;
        }

        if ($total <= 0) {
            return $unknown;
        }

        return ['known' => true, 'used' => min($used, $total), 'total' => $total];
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
