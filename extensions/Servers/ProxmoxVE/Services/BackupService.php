<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use Exception;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Task;

class BackupService
{
    public const MODES = ['snapshot', 'suspend', 'stop'];

    public const COMPRESSION = ['zstd', 'gzip', 'lzo', '0'];

    private ProxmoxApiClient $api;

    public function __construct(public readonly Server $server)
    {
        $this->api = $server->api();
    }

    /**
     * Backups of this VM on the backup storage, newest first.
     *
     * @return array<int, array{volid: string, size: int, ctime: int, notes: string, protected: bool, format: string}>
     */
    public function list(): array
    {
        $backups = $this->api->get($this->storagePath() . '/content', [
            'content' => 'backup',
            'vmid' => $this->server->vmid,
        ]) ?? [];

        $backups = array_filter($backups, fn ($backup) => (int) ($backup['vmid'] ?? 0) === $this->server->vmid);

        usort($backups, fn ($a, $b) => ($b['ctime'] ?? 0) <=> ($a['ctime'] ?? 0));

        return array_map(fn ($backup) => [
            'volid' => $backup['volid'],
            'size' => (int) ($backup['size'] ?? 0),
            'ctime' => (int) ($backup['ctime'] ?? 0),
            'notes' => $backup['notes'] ?? '',
            'protected' => (bool) ($backup['protected'] ?? false),
            'format' => $backup['format'] ?? '',
        ], array_values($backups));
    }

    /**
     * Fire a vzdump job. Returns immediately with the running task — poll it
     * via the tasks page (backups of large VMs can take a long time).
     *
     * @param  int  $quota  product backup quota (0 = feature disabled)
     *
     * @throws Exception when the quota is disabled or exhausted
     */
    public function create(int $quota, string $mode = 'snapshot', string $compress = 'zstd', ?string $notes = null): Task
    {
        if ($quota <= 0) {
            throw new Exception('Backups are disabled for this product');
        }

        if (count($this->list()) >= $quota) {
            throw new Exception('Backup quota reached (' . $quota . ') — delete an old backup first');
        }

        if (!in_array($mode, self::MODES, true)) {
            throw new Exception('Invalid backup mode: ' . $mode);
        }

        if (!in_array($compress, self::COMPRESSION, true)) {
            throw new Exception('Invalid backup compression: ' . $compress);
        }

        $params = [
            'vmid' => $this->server->vmid,
            'storage' => $this->backupStorage(),
            'mode' => $mode,
            'compress' => $compress === '0' ? 0 : $compress,
            'notes-template' => $notes ?: 'Paymenter backup - {{guestname}}',
        ];

        $upid = $this->api->post('/nodes/' . $this->server->node . '/vzdump', $params);

        return $this->server->recordTask(is_string($upid) ? $upid : 'inline:vzdump', 'vzdump');
    }

    /**
     * Delete a backup volume.
     */
    public function delete(string $volid): void
    {
        $this->assertOwnsBackup($volid);

        $this->api->delete($this->storagePath() . '/content/' . rawurlencode($volid));
    }

    /**
     * Restore: stop the VM (must complete), then fire qmrestore over the
     * existing VMID. Returns the running task — when it finishes successfully,
     * start the VM again via VmService::start().
     */
    public function restore(string $volid): Task
    {
        $this->assertOwnsBackup($volid);

        $vm = new VmService($this->server);
        $vm->stopIfRunning();

        $upid = $this->api->post('/nodes/' . $this->server->node . '/qemu', [
            'vmid' => $this->server->vmid,
            'archive' => $volid,
            'force' => 1,
        ]);

        return $this->server->recordTask(is_string($upid) ? $upid : 'inline:qmrestore', 'qmrestore');
    }

    /**
     * Delete every backup of this VM (used on terminate; best-effort per item).
     */
    public function deleteAll(): void
    {
        foreach ($this->list() as $backup) {
            try {
                $this->delete($backup['volid']);
            } catch (Exception $e) {
                report($e);
            }
        }
    }

    /**
     * The backup storage for this server's node.
     */
    public function backupStorage(): string
    {
        $node = $this->server->cluster->nodes()->where('name', $this->server->node)->first();

        if ($node) {
            return (new ClusterService($this->server->cluster))->backupStorageFor($node);
        }

        return $this->server->cluster->backup_storage ?? 'local';
    }

    /**
     * Guard against deleting/restoring volumes that do not belong to this VM.
     */
    private function assertOwnsBackup(string $volid): void
    {
        if (!preg_match('/vzdump-qemu-' . $this->server->vmid . '-/', $volid)) {
            throw new Exception('Backup does not belong to this server');
        }
    }

    private function storagePath(): string
    {
        return '/nodes/' . $this->server->node . '/storage/' . $this->backupStorage();
    }
}
