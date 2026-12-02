<?php

namespace App\ResellerCore\Policies;

use App\Models\User;
use App\ResellerCore\Account;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.reseller.accounts.manage');
    }

    public function view(User $user, Account $record): bool
    {
        return $this->viewAny($user);
    }
}
