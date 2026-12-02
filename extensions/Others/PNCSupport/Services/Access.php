<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;

/**
 * Staff access rules, always enforced server-side.
 *
 *  - needs the matching admin.pncsupport.* permission (Admin > Roles)
 *  - a staff member who is listed in one or more departments only sees those
 *    departments' tickets (plus tickets without a department)
 *  - a staff member listed in no department, and anyone with
 *    "manage settings", sees every department
 */
final class Access
{
    public static function can(?User $user, string $ability): bool
    {
        return $user !== null && $user->hasPermission('admin.pncsupport.' . $ability);
    }

    /** @return list<int>|null null = all departments */
    public static function departmentIds(User $user): ?array
    {
        if ($user->hasPermission('admin.pncsupport.settings.manage')) {
            return null;
        }

        $ids = DB::table('pncsupport_department_staff')->where('user_id', $user->id)->pluck('department_id')->all();

        return $ids === [] ? null : array_map('intval', $ids);
    }

    public static function scope(Builder $query, User $user): Builder
    {
        $ids = self::departmentIds($user);

        return $ids === null
            ? $query
            : $query->where(fn ($q) => $q->whereIn('department_id', $ids)->orWhereNull('department_id'));
    }

    public static function canSee(User $user, TicketMeta $meta): bool
    {
        if (!self::can($user, 'tickets.view')) {
            return false;
        }

        $ids = self::departmentIds($user);

        return $ids === null || $meta->department_id === null || in_array((int) $meta->department_id, $ids, true);
    }

    /**
     * Staff users who can handle tickets, optionally limited to a department's members.
     */
    public static function staff(?int $departmentId = null)
    {
        $query = User::query()->whereNotNull('role_id');

        if ($departmentId) {
            $members = DB::table('pncsupport_department_staff')->where('department_id', $departmentId)->pluck('user_id');
            if ($members->isNotEmpty()) {
                $query->whereIn('id', $members);
            }
        }

        return $query->get()->filter(fn (User $u) => $u->hasPermission('admin.pncsupport.tickets.view'))->values();
    }
}
