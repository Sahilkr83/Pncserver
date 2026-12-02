<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Policies;

use App\Models\User;

/**
 * OVH accounts hold spend-capable credentials, so they get their own
 * permission keys instead of sharing the generic admin.proxmoxve.* set.
 * Filament turns the denied viewAny/view into a 404 like every other
 * ProxmoxVE policy.
 */
class OvhAccountPolicy extends ProxmoxVEPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.view');
    }

    public function view(User $user, $model): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.view');
    }

    public function create(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.create');
    }

    public function update(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.update');
    }

    public function updateAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.update');
    }

    public function delete(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.ovhAccounts.delete');
    }
}
