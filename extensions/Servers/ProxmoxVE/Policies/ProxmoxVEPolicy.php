<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Policies;

use App\Models\User;
use App\Policies\BasePolicy;

abstract class ProxmoxVEPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.view');
    }

    public function view(User $user, $model): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.view');
    }

    public function create(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.create');
    }

    public function update(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.update');
    }

    public function updateAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.update');
    }

    public function delete(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.proxmoxve.delete');
    }
}
