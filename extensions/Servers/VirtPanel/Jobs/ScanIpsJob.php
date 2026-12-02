<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Services\ClusterIpScanService;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService;
use Throwable;

/**
 * The automatic IP scan (VirtPanel -> Settings -> IP addresses -> "Scan the IPs automatically"): the same read-only
 * scan as the "Scan all IPs" button, run on the queue so the once-a-minute monitor is never held up by it.
 * When it is done the IP problem check runs and new problems are e-mailed to the admin.
 */
class ScanIpsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public $tries = 1;

    public $timeout = 1700;

    public function handle(): void
    {
        try {
            (new ClusterIpScanService)->refresh(IpAddress::query()->get());
        } catch (Throwable $e) {
            report($e);
        }

        try {
            (new IpHealthService)->alertNew();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
