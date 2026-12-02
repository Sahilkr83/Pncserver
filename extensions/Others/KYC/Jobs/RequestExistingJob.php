<?php

namespace Paymenter\Extensions\Others\KYC\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Paymenter\Extensions\Others\KYC\Services\KycService;

class RequestExistingJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public $timeout = 1800;

    public $tries = 1;

    public function __construct(public ?int $actor = null) {}

    public function handle(): void
    {
        KycService::requestFromExisting($this->actor);
    }
}
