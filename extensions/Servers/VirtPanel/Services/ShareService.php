<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Exceptions\DisplayException;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Share;

/**
 * Shared access to a VPS.
 *
 * Levels: owner (the service's user) and staff (whoever Paymenter's ServicePolicy
 * lets view the service) keep everything. A shared user only gets the features
 * the owner ticked. Owner-only forever: this Access page, IP rotation, buying /
 * releasing IPs, the admin-console privacy switch, billing and cancelling.
 */
class ShareService
{
    /**
     * key => [label, description, dangerous]
     *
     * @var array<string, array{0: string, 1: string, 2: bool}>
     */
    public const PERMISSIONS = [
        'power' => ['Start, stop & restart', 'Power buttons on the overview', false],
        'console' => ['Web console', 'Open the console of the server', true],
        'graphs' => ['Graphs', 'CPU, memory, disk and network charts', false],
        'network' => ['Network', 'See IP addresses and set reverse DNS', false],
        'firewall' => ['Firewall', 'Add and change firewall rules', true],
        'snapshots' => ['Snapshots', 'Create, roll back and delete snapshots', true],
        'backups' => ['Backups', 'Create, restore and delete backups', true],
        'reinstall' => ['Reinstall', 'Wipe the server and install an operating system again', true],
        'settings' => ['Settings', 'Hostname, auto-start and root password', true],
        'tasks' => ['Task history', 'See what was done on the server', false],
        'traffic' => ['Traffic', 'Monthly traffic usage', false],
        'alerts' => ['Alerts', 'Change alert thresholds and the extra e-mail', false],
    ];

    public const MAX_SHARES_PER_SERVER = 10;

    public const INVITE_DAYS = 7;

    /** @var array<string, array{level: string, permissions: array<int, string>}> */
    private static array $memo = [];

    public static function allKeys(): array
    {
        return array_keys(self::PERMISSIONS);
    }

    /**
     * Keep only known permission keys.
     *
     * @return array<int, string>
     */
    public static function clean(array $permissions): array
    {
        return array_values(array_intersect(self::allKeys(), array_map('strval', $permissions)));
    }

    /**
     * What this user may do with the service.
     *
     * @return array{level: string, permissions: array<int, string>} level: owner | staff | shared | none
     */
    public static function access(Service $service, ?User $user): array
    {
        if (!$user) {
            return ['level' => 'none', 'permissions' => []];
        }

        $key = $service->id . ':' . $user->id;

        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }

        if ((int) $service->user_id === (int) $user->id) {
            $result = ['level' => 'owner', 'permissions' => self::allKeys()];
        } elseif ($user->can('view', $service)) {
            $result = ['level' => 'staff', 'permissions' => self::allKeys()];
        } else {
            $share = Share::query()
                ->where('service_id', $service->id)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->where('owner_user_id', $service->user_id)
                ->first();

            $result = $share
                ? ['level' => 'shared', 'permissions' => self::clean((array) $share->permissions)]
                : ['level' => 'none', 'permissions' => []];
        }

        return self::$memo[$key] = $result;
    }

    /**
     * Does this user hold the permission? Null permission = just needs access.
     */
    public static function can(Service $service, ?User $user, ?string $permission = null): bool
    {
        $access = self::access($service, $user);

        if ($access['level'] === 'none') {
            return false;
        }

        return $permission === null || in_array($permission, $access['permissions'], true);
    }

    public static function isOwnerOrStaff(Service $service, ?User $user): bool
    {
        return in_array(self::access($service, $user)['level'], ['owner', 'staff'], true);
    }

    public static function forget(): void
    {
        self::$memo = [];
    }

    /**
     * Active shares of one server (for the owner's Access page).
     *
     * @return Collection<int, Share>
     */
    public static function forServer(Server $server): Collection
    {
        return Share::query()->where('server_id', $server->id)->with('user')->orderBy('id')->get();
    }

    /**
     * Servers other people shared with this user.
     *
     * @return Collection<int, Share>
     */
    public static function sharedWith(User $user): Collection
    {
        return Share::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->with(['server', 'owner'])
            ->get()
            ->filter(function (Share $share) {
                $service = Service::find($share->service_id);

                // Owner changed (transfer) → the share is dead
                return $service && (int) $service->user_id === (int) $share->owner_user_id;
            })
            ->values();
    }

    /**
     * Create (or refresh) an invitation and e-mail it.
     *
     * @param  array<int, string>  $permissions
     *
     * @throws DisplayException
     */
    public function invite(Server $server, User $owner, string $email, array $permissions): Share
    {
        $email = Str::lower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DisplayException(__('virtpanel::manage.share_invalid_email'));
        }

        if (strcasecmp($email, (string) $owner->email) === 0) {
            throw new DisplayException(__('virtpanel::manage.share_self'));
        }

        $permissions = self::clean($permissions);

        if ($permissions === []) {
            throw new DisplayException(__('virtpanel::manage.share_pick_permission'));
        }

        $existing = Share::query()->where('server_id', $server->id)->where('email', $email)->first();

        if (!$existing && Share::query()->where('server_id', $server->id)->count() >= self::MAX_SHARES_PER_SERVER) {
            throw new DisplayException(__('virtpanel::manage.share_limit', ['max' => self::MAX_SHARES_PER_SERVER]));
        }

        if ($existing && $existing->isActive()) {
            throw new DisplayException(__('virtpanel::manage.share_already'));
        }

        $token = Str::random(48);

        $share = Share::updateOrCreate(
            ['server_id' => $server->id, 'email' => $email],
            [
                'service_id' => $server->service_id,
                'owner_user_id' => $owner->id,
                'permissions' => $permissions,
                'status' => 'pending',
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::INVITE_DAYS),
            ],
        );

        $this->sendInvite($share, $server, $owner, $token);

        return $share;
    }

    /**
     * New link for a pending invitation.
     */
    public function resend(Share $share, User $owner): void
    {
        if ($share->isActive()) {
            return;
        }

        $token = Str::random(48);

        $share->update([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::INVITE_DAYS),
        ]);

        $this->sendInvite($share, $share->server, $owner, $token);
    }

    private function sendInvite(Share $share, Server $server, User $owner, string $token): void
    {
        $labels = collect($share->permissions)->map(fn ($key) => self::PERMISSIONS[$key][0] ?? $key)->implode(', ');

        (new CustomerMailService)->sendToAddresses(
            [$share->email],
            ($owner->name ?: 'Someone') . ' shared a server with you',
            'You were invited to manage a server',
            ($owner->name ?: 'A customer') . ' invited you to access their server ' . $server->hostname . '. Accept the invitation while logged in to your account with this e-mail address.',
            [
                'Server' => $server->hostname,
                'Invited by' => trim(($owner->name ?: '') . ' <' . $owner->email . '>'),
                'You can' => $labels,
                'Valid until' => $share->expires_at?->toDayDateTimeString() ?? '',
            ],
            'info',
            false,
            ['url' => route('virtpanel.invite', $token), 'label' => 'Accept invitation'],
            'If you did not expect this invitation, simply ignore this e-mail — nothing happens until you accept.',
        );
    }

    /**
     * Accept an invitation through the link in the e-mail (logged in as the invited address).
     *
     * @throws DisplayException
     */
    public function accept(string $token, User $user): Share
    {
        $share = Share::query()->where('token_hash', hash('sha256', $token))->where('status', 'pending')->first();

        if (!$share || $share->isExpired()) {
            throw new DisplayException(__('virtpanel::manage.share_invite_invalid'));
        }

        return $this->activate($share, $user);
    }

    /**
     * Accept an invitation from the "Shared with me" page. Only for accounts whose e-mail
     * address is verified — otherwise the e-mail link is the only proof of the inbox.
     *
     * @throws DisplayException
     */
    public function acceptPending(int $shareId, User $user): Share
    {
        $share = Share::query()->where('id', $shareId)->where('status', 'pending')->first();

        if (!$share || $share->isExpired()) {
            throw new DisplayException(__('virtpanel::manage.share_invite_invalid'));
        }

        if (!self::emailVerified($user)) {
            throw new DisplayException(__('virtpanel::manage.share_verify_required'));
        }

        return $this->activate($share, $user);
    }

    private function activate(Share $share, User $user): Share
    {
        if (strcasecmp($share->email, (string) $user->email) !== 0) {
            throw new DisplayException(__('virtpanel::manage.share_invite_wrong_user', ['email' => $share->email]));
        }

        $service = Service::find($share->service_id);

        if (!$service || (int) $service->user_id !== (int) $share->owner_user_id || (int) $service->user_id === (int) $user->id) {
            throw new DisplayException(__('virtpanel::manage.share_invite_invalid'));
        }

        $share->update([
            'user_id' => $user->id,
            'status' => 'active',
            'token_hash' => null,
            'expires_at' => null,
            'accepted_at' => now(),
        ]);

        self::forget();

        if ($share->server) {
            (new AlertService)->dispatch(
                $share->server,
                'access',
                'info',
                'Someone accepted access to your server',
                ($user->name ?: $user->email) . ' now has access to ' . $share->server->hostname . ' with the permissions you chose.',
                ['User' => trim(($user->name ?: '') . ' <' . $user->email . '>')],
            );
        }

        return $share;
    }

    public static function emailVerified(User $user): bool
    {
        return !empty($user->email_verified_at);
    }

    /**
     * Invitations waiting for this user (sent to their e-mail address, not expired).
     *
     * @return Collection<int, Share>
     */
    public static function pendingFor(User $user): Collection
    {
        if (empty($user->email)) {
            return collect();
        }

        return Share::query()
            ->where('status', 'pending')
            ->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $user->email)])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with(['server', 'owner'])
            ->get();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function updatePermissions(Share $share, array $permissions): void
    {
        $permissions = self::clean($permissions);

        if ($permissions === []) {
            throw new DisplayException(__('virtpanel::manage.share_pick_permission'));
        }

        $share->update(['permissions' => $permissions]);
        self::forget();
    }

    public function revoke(Share $share): void
    {
        $share->delete();
        self::forget();
    }

    /**
     * Tell the owner that a shared user did something sensitive.
     */
    public function notifyOwnerOfAction(Server $server, User $actor, string $what): void
    {
        $service = $server->service;

        if (!$service || (int) $service->user_id === (int) $actor->id || self::access($service, $actor)['level'] !== 'shared') {
            return;
        }

        (new AlertService)->dispatch(
            $server,
            'access',
            'warning',
            'A shared user ' . $what,
            ($actor->name ?: $actor->email) . ' (shared access) ' . $what . ' on ' . $server->hostname . '.',
            ['User' => trim(($actor->name ?: '') . ' <' . $actor->email . '>')],
        );
    }
}
