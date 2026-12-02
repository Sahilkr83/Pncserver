<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Policies;

use App\Models\User;

/**
 * OVH accounts hold spend-capable credentials, so they get their own
 * permission keys instead of sharing the generic admin.virtpanel.* set.
 * Filament turns the denied viewAny/view into a 404 like every other
 * VirtPanel policy.
 */
class OvhAccountPolicy extends VirtPanelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.view');
    }

    public function view(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.view');
    }

    public function create(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.create');
    }

    public function update(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.update');
    }

    public function updateAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.update');
    }

    public function delete(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.ovhAccounts.delete');
    }
}
