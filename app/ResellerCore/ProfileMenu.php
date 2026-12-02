<?php

namespace App\ResellerCore;

use Illuminate\Support\Facades\Schema;

final class ProfileMenu
{
    public static function label(int $user): string
    {
        return once(function () use ($user) {
            if (!Schema::hasTable('resellers') || !Schema::hasTable('reseller_applications')) {
                return __('reseller.menu.become');
            }

            $account = Account::where('user_id', $user)->value('status');
            if ($account) {
                return __('reseller.menu.' . $account);
            }

            $application = Application::where('user_id', $user)->latest('id')->value('status');

            return __('reseller.menu.' . match ($application) {
                'needs_information' => 'complete',
                'pending', 'under_review', 'rejected' => 'application',
                'approved' => 'pending_activation',
                default => 'become',
            });
        });
    }
}
