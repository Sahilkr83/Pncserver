<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Support;

use RuntimeException;

/**
 * A business-rule or validation failure whose message is safe to show to the user.
 */
class TrialRuleException extends RuntimeException
{
    /** @param string[] $reasons */
    public function __construct(public readonly array $reasons)
    {
        parent::__construct(implode(' ', $reasons));
    }

    public static function because(string $reason): self
    {
        return new self([$reason]);
    }
}
