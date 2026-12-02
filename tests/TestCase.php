<?php

namespace Tests;

use App\Jobs\Server\CreateJob;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Jobs\Server\UnsuspendJob;
use App\Jobs\Server\UpgradeJob;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake([CreateJob::class, SuspendJob::class, TerminateJob::class, UnsuspendJob::class, UpgradeJob::class]);

        if (!self::$migrated) {
            $connection = DB::connection();
            if (!app()->environment('testing')
                || $connection->getName() !== 'mariadb'
                || $connection->getConfig('host') !== 'test-database'
                || $connection->getDatabaseName() !== 'paymenter_phase2a_test'
                || $connection->selectOne('SELECT @@hostname AS hostname')->hostname !== 'paymenter-phase2a-test-db'
            ) {
                throw new RuntimeException('Refusing to migrate an unexpected database.');
            }

            $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
            $this->seed(DatabaseSeeder::class);
            self::$migrated = true;
        }
    }
}
