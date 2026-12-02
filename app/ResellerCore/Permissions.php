<?php

namespace App\ResellerCore;

final class Permissions
{
    public const DEFINITIONS = [
        'admin.reseller.applications.view' => 'View reseller applications',
        'admin.reseller.applications.review' => 'Review reseller applications',
        'admin.reseller.applications.decide' => 'Approve or reject reseller applications',
        'admin.reseller.accounts.manage' => 'Manage reseller accounts',
        'admin.reseller.forms.manage' => 'Manage reseller application drafts',
        'admin.reseller.forms.publish' => 'Publish reseller application forms',
        'admin.reseller.settings.manage' => 'Manage reseller settings',
        'admin.reseller.audit.view' => 'View reseller activity history',
    ];
}
