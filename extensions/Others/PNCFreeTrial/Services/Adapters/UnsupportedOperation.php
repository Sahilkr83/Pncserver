<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters;

use RuntimeException;

/**
 * Thrown when an adapter does not support an operation. The lifecycle treats
 * this as "needs an administrator" (warning + manual workflow), never as success.
 */
class UnsupportedOperation extends RuntimeException
{
    public static function for(string $adapter, string $operation): self
    {
        return new self("The '{$adapter}' adapter does not support '{$operation}'. An administrator must complete this step manually.");
    }
}
