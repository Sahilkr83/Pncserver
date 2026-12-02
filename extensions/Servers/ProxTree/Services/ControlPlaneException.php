<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Exception;

class ControlPlaneException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = '',
    ) {
        parent::__construct($message);
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }

    public function isConflict(): bool
    {
        return $this->status === 409;
    }

    public function isInsufficientCapacity(): bool
    {
        return $this->status === 422 && $this->errorCode === 'insufficient_capacity';
    }

    public function isRotationPending(): bool
    {
        return $this->status === 409 && $this->errorCode === 'rotation_pending';
    }
}
