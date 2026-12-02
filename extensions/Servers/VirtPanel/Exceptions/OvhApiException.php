<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Exceptions;

use Exception;

class OvhApiException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $errorClass = null,
        public readonly ?int $statusCode = null,
        public readonly ?string $queryId = null,
        public readonly ?string $endpoint = null,
    ) {
        parent::__construct($message);
    }

    public static function forEndpoint(string $endpoint, ?int $statusCode, ?string $errorClass = null, string $detail = '', ?string $queryId = null): self
    {
        $message = 'OVH API error'
            . ($statusCode ? ' (HTTP ' . $statusCode . ')' : '')
            . ' on ' . $endpoint
            . ($errorClass ? ' [' . $errorClass . ']' : '')
            . ($detail !== '' ? ': ' . $detail : '')
            . ($queryId ? ' (query ' . $queryId . ')' : '');

        return new self($message, $errorClass, $statusCode, $queryId, $endpoint);
    }

    /**
     * Client-side fault (4xx, OVH error class prefix "Client::").
     */
    public function isClientError(): bool
    {
        return ($this->statusCode !== null && $this->statusCode >= 400 && $this->statusCode < 500)
            || str_starts_with((string) $this->errorClass, 'Client::');
    }

    /**
     * Target resource does not exist (safe to treat deletes as already-done).
     */
    public function isNotFound(): bool
    {
        return $this->statusCode === 404 || str_contains((string) $this->errorClass, 'NotFound');
    }
}
