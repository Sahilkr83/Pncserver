<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Enums;

enum TrialStatus: string
{
    case Provisioning = 'provisioning';
    case ProvisioningFailed = 'provisioning_failed';
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';
    case DeletionPending = 'deletion_pending';
    case Deleting = 'deleting';
    case Deleted = 'deleted';
    case DeletionFailed = 'deletion_failed';
    case Terminated = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::Provisioning => 'Provisioning',
            self::ProvisioningFailed => 'Provisioning Failed',
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Expired => 'Expired',
            self::DeletionPending => 'Deletion Pending',
            self::Deleting => 'Deleting',
            self::Deleted => 'Deleted',
            self::DeletionFailed => 'Deletion Failed',
            self::Terminated => 'Terminated',
        };
    }

    /** Statuses that may still hold a live provider resource. */
    public function holdsResource(): bool
    {
        return !in_array($this, [self::Deleted, self::Terminated], true);
    }
}
