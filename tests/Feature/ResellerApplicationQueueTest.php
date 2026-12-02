<?php

namespace Tests\Feature;

use App\ResellerCore\ApplicationQueue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ResellerApplicationQueueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Redis::connection('cache')->del(ApplicationQueue::STATE_KEY);
        $this->beforeApplicationDestroyed(fn () => Redis::connection('cache')->del(ApplicationQueue::STATE_KEY));
    }

    public function test_ten_active_sessions_duplicates_and_fifo_release(): void
    {
        $queue = new ApplicationQueue;
        foreach (range(1, 10) as $customer) {
            $session = $queue->join($customer);
            $this->assertNotNull($session['token']);
            $this->assertSame($session['token'], $queue->join($customer)['token']);
        }
        $this->assertSame(1, $queue->join(11)['position']);
        $this->assertSame(1, $queue->join(11)['position']);
        $this->assertSame(2, $queue->join(12)['position']);
        $queue->leave(1, $queue->status(1)['token']);

        $newInstance = new ApplicationQueue;
        $this->assertSame(10, $newInstance->stats()['active']);
        $this->assertNotNull($newInstance->status(11)['token']);
        $this->assertSame(1, $newInstance->status(12)['position']);
    }

    public function test_waiting_queue_is_bounded_and_pause_retains_fifo_order(): void
    {
        config(['reseller.queue.max_waiting' => 2]);
        $queue = new ApplicationQueue;
        $queue->pause(true);

        $this->assertSame(1, $queue->join(1)['position']);
        $this->assertSame(2, $queue->join(2)['position']);
        $this->assertQueueError('full', fn () => $queue->join(3));
        $this->assertSame(0, $queue->stats()['active']);
        $queue->pause(false);
        $this->assertNotNull($queue->status(1)['token']);
        $this->assertNotNull($queue->status(2)['token']);
    }

    public function test_polling_does_not_extend_inactivity_and_activity_does_not_extend_maximum_duration(): void
    {
        config(['reseller.queue.max_active' => 1]);
        $queue = new ApplicationQueue;
        $token = $queue->join(1)['token'];
        $queue->join(2);
        $this->travel(9)->minutes();
        $this->assertSame($token, $queue->status(1)['token']);
        $this->travel(2)->minutes();
        $this->assertQueueError('expired', fn () => $queue->requireSession(1, $token));

        $second = $queue->status(2)['token'];
        $this->assertNotNull($second);
        foreach (range(1, 3) as $attempt) {
            $this->travel(8)->minutes();
            $queue->requireSession(2, $second, activity: true);
        }
        $this->travel(6)->minutes();
        $this->assertQueueError('expired', fn () => $queue->requireSession(2, $second));
        $this->assertNotSame($second, $queue->join(2)['token']);
    }

    private function assertQueueError(string $error, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected a queue validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame(__('reseller.queue.' . $error), $exception->errors()['queue'][0]);
        }
    }
}
