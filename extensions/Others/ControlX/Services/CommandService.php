<?php

namespace Paymenter\Extensions\Others\ControlX\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsCommand;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

/**
 * Restart requests. Only the fixed allow-list below can ever be queued or executed:
 * there is deliberately no way to carry a shell command, arguments or a script.
 */
class CommandService
{
    public const TYPE_REBOOT = 'reboot';

    public const TYPE_PASSWORD = 'set_password';

    public const ALLOWED_TYPES = [self::TYPE_REBOOT, self::TYPE_PASSWORD];

    /** Results an agent may report. */
    public const AGENT_STATUSES = ['running', 'success', 'failed'];

    private const OPEN = [VpsCommand::STATUS_PENDING, VpsCommand::STATUS_DISPATCHED, VpsCommand::STATUS_RUNNING];

    /** @throws \RuntimeException with a message that is safe to show to the admin */
    public function requestReboot(MonitoredVps $vps, $admin, ?string $ip = null): VpsCommand
    {
        if ($vps->status !== MonitoredVps::STATUS_ACTIVE) {
            throw new \RuntimeException('This VPS has no active agent, so it cannot be restarted.');
        }

        $this->expireStale($vps->id);

        if (VpsCommand::where('vps_id', $vps->id)->whereIn('status', self::OPEN)->exists()) {
            throw new \RuntimeException('A restart is already in progress for this VPS.');
        }

        $command = VpsCommand::create([
            'uuid' => (string) Str::uuid(),
            'vps_id' => $vps->id,
            'type' => self::TYPE_REBOOT,
            'status' => VpsCommand::STATUS_PENDING,
            'requested_by' => $admin?->id,
            'requested_by_name' => $admin?->name,
            'requested_ip' => $ip,
            'expires_at' => now()->addMinutes(Settings::commandTimeoutMinutes()),
            'meta' => ['vps_name' => $vps->name, 'hostname' => $vps->hostname],
        ]);

        AuditLog::record('reboot_requested', $vps, ['command' => $command->uuid], $admin, $ip);

        return $command;
    }

    /**
     * Queues a password change. The password is stored encrypted, handed to the agent exactly once
     * and wiped right after; it never appears in the audit log, the history or the metadata.
     *
     * @throws \RuntimeException with a message that is safe to show to the user
     */
    public function requestPassword(MonitoredVps $vps, $actor, string $username, string $password, ?string $ip = null): VpsCommand
    {
        if ($vps->status !== MonitoredVps::STATUS_ACTIVE) {
            throw new \RuntimeException('This VPS has no active agent, so the password cannot be changed.');
        }
        if (! preg_match('/^[a-z_][a-z0-9_-]{0,31}$/', $username)) {
            throw new \RuntimeException('Invalid username (lowercase letters, digits, "_" and "-" only).');
        }
        $len = mb_strlen($password);
        if ($len < 8 || $len > 128 || preg_match('/[\r\n\0]/', $password)) {
            throw new \RuntimeException('The password must be 8-128 characters and must not contain line breaks.');
        }

        $this->expireStale($vps->id);

        if (VpsCommand::where('vps_id', $vps->id)->whereIn('status', self::OPEN)->exists()) {
            throw new \RuntimeException('Another request is still in progress for this VPS. Try again in a moment.');
        }

        $command = VpsCommand::create([
            'uuid' => (string) Str::uuid(),
            'vps_id' => $vps->id,
            'type' => self::TYPE_PASSWORD,
            'status' => VpsCommand::STATUS_PENDING,
            'requested_by' => $actor?->id,
            'requested_by_name' => $actor?->name,
            'requested_ip' => $ip,
            'expires_at' => now()->addMinutes(Settings::commandTimeoutMinutes()),
            'meta' => ['vps_name' => $vps->name, 'username' => $username],
            'secret' => Crypt::encryptString($password),
        ]);

        AuditLog::record('password_change_requested', $vps, ['command' => $command->uuid, 'username' => $username], $actor, $ip);

        return $command;
    }

    /** Decrypts the one-time secret for the agent and wipes it from the database at once. */
    public function takePasswordPayload(VpsCommand $command): ?array
    {
        $encrypted = $command->secret;
        VpsCommand::where('id', $command->id)->update(['secret' => null]);

        $username = $command->meta['username'] ?? null;
        $password = null;
        try {
            $password = $encrypted ? Crypt::decryptString($encrypted) : null;
        } catch (\Throwable $e) {
            $password = null;
        }

        if (! $username || $password === null) {
            VpsCommand::where('id', $command->id)->update([
                'status' => VpsCommand::STATUS_FAILED,
                'result' => 'The password data was no longer available. Please try again.',
                'completed_at' => now(),
            ]);

            return null;
        }

        return ['username' => $username, 'password' => $password];
    }

    /** Hands the oldest valid pending command to the agent (atomically, exactly once). */
    public function nextFor(MonitoredVps $vps): ?VpsCommand
    {
        $this->expireStale($vps->id);

        $command = VpsCommand::where('vps_id', $vps->id)
            ->where('status', VpsCommand::STATUS_PENDING)
            ->whereIn('type', self::ALLOWED_TYPES)
            ->where('expires_at', '>', now())
            ->orderBy('id')
            ->first();

        if (! $command) {
            return null;
        }

        $claimed = VpsCommand::where('id', $command->id)
            ->where('status', VpsCommand::STATUS_PENDING)
            ->update(['status' => VpsCommand::STATUS_DISPATCHED, 'dispatched_at' => now()]);

        return $claimed ? $command->refresh() : null;
    }

    /**
     * @return VpsCommand|null null when the command does not exist for this VPS or the transition is not allowed
     */
    public function recordResult(MonitoredVps $vps, string $uuid, string $status, ?string $message): ?VpsCommand
    {
        if (! in_array($status, self::AGENT_STATUSES, true)) {
            return null;
        }

        // Always scoped to the authenticated VPS: another agent's command id behaves like "not found".
        $command = VpsCommand::where('uuid', $uuid)->where('vps_id', $vps->id)->first();
        if (! $command) {
            return null;
        }

        $message = $message === null ? null : Str::limit((string) (preg_replace('/[^\P{C}\n]+/u', '', $message) ?? ''), 500, '');

        $allowedFrom = match ($status) {
            'running' => [VpsCommand::STATUS_DISPATCHED],
            // A reboot can finish after the timeout window (slow boot): accept a late success within an hour.
            'success' => [VpsCommand::STATUS_DISPATCHED, VpsCommand::STATUS_RUNNING, VpsCommand::STATUS_TIMED_OUT],
            'failed' => [VpsCommand::STATUS_DISPATCHED, VpsCommand::STATUS_RUNNING],
        };

        if (! in_array($command->status, $allowedFrom, true)) {
            return null;
        }
        if ($command->status === VpsCommand::STATUS_TIMED_OUT
            && ($command->dispatched_at === null || $command->dispatched_at->lt(now()->subHour()))) {
            return null;
        }

        $update = ['status' => $status === 'running' ? VpsCommand::STATUS_RUNNING : $status, 'result' => $message];
        if ($status !== 'running') {
            $update['completed_at'] = now();
        }
        $command->forceFill($update)->save();

        $prefix = $command->type === self::TYPE_PASSWORD ? 'password' : 'reboot';
        AuditLog::record($prefix . '_' . $status, $vps, ['command' => $command->uuid, 'message' => $message], null);

        return $command;
    }

    /**
     * The agent may be offline while the machine reboots. When the VPS reports a new boot id,
     * a reboot that was running is confirmed by the server itself.
     */
    public function confirmRebootObserved(MonitoredVps $vps): void
    {
        $commands = VpsCommand::where('vps_id', $vps->id)
            ->where('type', self::TYPE_REBOOT)
            ->whereIn('status', [VpsCommand::STATUS_RUNNING, VpsCommand::STATUS_DISPATCHED])
            ->get();

        foreach ($commands as $command) {
            $command->forceFill([
                'status' => VpsCommand::STATUS_SUCCESS,
                'result' => 'VPS came back with a new boot id',
                'completed_at' => now(),
            ])->save();
            AuditLog::record('reboot_success', $vps, ['command' => $command->uuid, 'via' => 'boot_id_change'], null);
        }
    }

    /** Marks commands that were never picked up, or never finished, as timed out. */
    public function expireStale(?int $vpsId = null): void
    {
        $timeout = now()->subMinutes(Settings::commandTimeoutMinutes());

        $pending = VpsCommand::where('status', VpsCommand::STATUS_PENDING)->where('expires_at', '<=', now());
        $inFlight = VpsCommand::whereIn('status', [VpsCommand::STATUS_DISPATCHED, VpsCommand::STATUS_RUNNING])
            ->where('dispatched_at', '<=', $timeout);

        if ($vpsId !== null) {
            $pending->where('vps_id', $vpsId);
            $inFlight->where('vps_id', $vpsId);
        }

        $pending->update([
            'status' => VpsCommand::STATUS_TIMED_OUT,
            'result' => 'The agent did not pick up the request in time',
            'completed_at' => now(),
        ]);
        $inFlight->update([
            'status' => VpsCommand::STATUS_TIMED_OUT,
            'result' => 'No confirmation received from the VPS in time',
            'completed_at' => now(),
        ]);

        // A password that was never picked up must not stay in the database.
        VpsCommand::where('type', self::TYPE_PASSWORD)->whereNotNull('secret')
            ->whereIn('status', [VpsCommand::STATUS_TIMED_OUT, VpsCommand::STATUS_FAILED, VpsCommand::STATUS_SUCCESS])
            ->update(['secret' => null]);
    }
}
