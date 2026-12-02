<?php

namespace Paymenter\Extensions\Servers\HostPanel\Services;

use Exception;

/**
 * The message is written by the agent for customers (or generated here for
 * connectivity problems) and is safe to show as-is.
 */
class AgentException extends Exception
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
