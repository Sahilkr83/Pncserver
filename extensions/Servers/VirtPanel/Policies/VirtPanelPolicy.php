<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Policies;

use App\Models\User;
use App\Policies\BasePolicy;

abstract class VirtPanelPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.view');
    }

    public function view(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.view');
    }

    public function create(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.create');
    }

    public function update(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.update');
    }

    public function updateAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.update');
    }

    public function delete(User $user, $model = null): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->adminPermission($user, 'admin.virtpanel.delete');
    }
}
