<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $table = 'ext_proxmoxve_tasks';

    protected $fillable = [
        'server_id',
        'upid',
        'type',
        'status',
        'started_at',
        'finished_at',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    /**
     * Mark the task finished from a PVE task-status payload.
     */
    public function markFinished(array $status): void
    {
        $exitStatus = $status['exitstatus'] ?? null;

        $this->update([
            'status' => $exitStatus === 'OK' ? 'success' : 'failed',
            'finished_at' => now(),
            'error' => $exitStatus === 'OK' ? null : ($exitStatus ?? 'Unknown task error'),
        ]);
    }
}
