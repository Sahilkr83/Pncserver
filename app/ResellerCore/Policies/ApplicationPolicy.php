<?php

namespace App\ResellerCore\Policies;

use App\Models\User;
use App\ResellerCore\Application;

class ApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.reseller.applications.view');
    }

    public function view(User $user, Application $record): bool
    {
        return $this->viewAny($user);
    }
}
