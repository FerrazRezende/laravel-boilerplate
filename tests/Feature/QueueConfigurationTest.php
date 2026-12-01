<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class QueueConfigurationTest extends TestCase
{
    public function test_retry_after_exceeds_every_worker_timeout(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');
        $longestTimeout = (int) collect(config('horizon.defaults'))->max('timeout');

        $this->assertGreaterThan($longestTimeout, $retryAfter);

        // A job that runs for 150s is still inside the window, so another
        // worker cannot pick it up while it is running.
        $this->assertGreaterThan(150, $retryAfter);
    }

    public function test_medium_and_low_queues_retry_with_backoff(): void
    {
        foreach (['supervisor-medium', 'supervisor-low'] as $supervisor) {
            $this->assertGreaterThan(1, config("horizon.defaults.{$supervisor}.tries"), $supervisor);
            $this->assertNotEmpty(config("horizon.defaults.{$supervisor}.backoff"), $supervisor);
        }
    }
}
