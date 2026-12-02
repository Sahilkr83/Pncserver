<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;

class SnapshotService
{
    private ProxmoxApiClient $api;

    public function __construct(public readonly Server $server)
    {
        $this->api = $server->api();
    }

    /**
     * All snapshots (without PVE's synthetic "current" entry), oldest first.
     *
     * @return array<int, array{name: string, description: string, snaptime: int|null, parent: string|null, vmstate: bool}>
     */
    public function list(): array
    {
        $snapshots = $this->api->get($this->snapshotPath()) ?? [];

        return collect($snapshots)
            ->filter(fn ($snap) => ($snap['name'] ?? '') !== 'current')
            ->map(fn ($snap) => [
                'name' => $snap['name'],
                'description' => $snap['description'] ?? '',
                'snaptime' => $snap['snaptime'] ?? null,
                'parent' => $snap['parent'] ?? null,
                'vmstate' => (bool) ($snap['vmstate'] ?? false),
            ])
            ->values()
            ->all();
    }

    /**
     * Create a snapshot and wait for completion.
     *
     * @param  int  $quota  product snapshot quota (0 = feature disabled)
     * @param  bool  $vmstate  include the RAM state (live snapshot, slower)
     *
     * @throws Exception when the quota is disabled or exhausted
     */
    public function create(string $name, int $quota, ?string $description = null, bool $vmstate = false): Task
    {
        if ($quota <= 0) {
            throw new Exception('Snapshots are disabled for this product');
        }

        if (count($this->list()) >= $quota) {
            throw new Exception('Snapshot quota reached (' . $quota . ') — delete an old snapshot first');
        }

        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/', $name)) {
            throw new Exception('Invalid snapshot name — start with a letter, use letters, numbers, dashes and underscores only');
        }

        $params = ['snapname' => $name];
        if ($description) {
            $params['description'] = $description;
        }
        if ($vmstate) {
            $params['vmstate'] = 1;
        }

        $upid = $this->api->post($this->snapshotPath(), $params);

        return $this->finishTask($upid, 'snapshot:' . $name, $vmstate ? 300 : 120);
    }

    /**
     * Roll back to a snapshot. The VM must be stopped first (unless the
     * snapshot holds RAM state).
     */
    public function rollback(string $name, bool $startAfter = false): Task
    {
        (new VmService($this->server))->stopIfRunning();

        $upid = $this->api->post($this->snapshotPath() . '/' . rawurlencode($name) . '/rollback', $startAfter ? ['start' => 1] : []);

        return $this->finishTask($upid, 'rollback:' . $name, 300);
    }

    /**
     * Delete a snapshot.
     */
    public function delete(string $name): Task
    {
        $upid = $this->api->delete($this->snapshotPath() . '/' . rawurlencode($name));

        return $this->finishTask($upid, 'snapdelete:' . $name, 120);
    }

    /**
     * Record the task and wait for it, marking the local row finished.
     */
    private function finishTask(mixed $upid, string $type, int $timeout): Task
    {
        $task = $this->server->recordTask(is_string($upid) ? $upid : 'inline:' . $type, $type);

        if (ProxmoxApiClient::isTask($upid)) {
            try {
                $status = $this->api->waitForTask($this->server->node, $upid, $timeout);
                $task->markFinished($status);
            } catch (Exception $e) {
                $task->markFinished(['exitstatus' => $e->getMessage()]);

                throw $e;
            }
        } else {
            $task->markFinished(['exitstatus' => 'OK']);
        }

        return $task;
    }

    private function snapshotPath(): string
    {
        return '/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid . '/snapshot';
    }
}
