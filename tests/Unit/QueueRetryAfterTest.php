<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Jobs\ApplyPanelUpdateJob;
use Tests\TestCase;

final class QueueRetryAfterTest extends TestCase
{
    public function test_database_and_redis_retry_after_exceed_update_job_timeout(): void
    {
        $timeout = (new ApplyPanelUpdateJob(1))->timeout;

        $this->assertGreaterThan($timeout, (int) config('queue.connections.database.retry_after'));
        $this->assertGreaterThan($timeout, (int) config('queue.connections.redis.retry_after'));
    }
}
