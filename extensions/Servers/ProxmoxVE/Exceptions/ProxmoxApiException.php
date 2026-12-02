<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Exceptions;

use Exception;

class ProxmoxApiException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $endpoint = null,
        public readonly ?int $statusCode = null,
    ) {
        parent::__construct($message);
    }

    public static function forEndpoint(string $endpoint, ?int $statusCode, string $detail = ''): self
    {
        $message = 'Proxmox API error'
            . ($statusCode ? ' (HTTP ' . $statusCode . ')' : '')
            . ' on ' . $endpoint
            . ($detail !== '' ? ': ' . $detail : '');

        return new self($message, $endpoint, $statusCode);
    }
}
