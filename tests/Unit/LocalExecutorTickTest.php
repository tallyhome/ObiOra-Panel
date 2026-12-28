<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\System\LocalExecutor;
use Tests\TestCase;

final class LocalExecutorTickTest extends TestCase
{
    public function test_on_tick_runs_while_the_process_is_alive(): void
    {
        $ticks = 0;
        $result = (new LocalExecutor())->run('', [
            'timeout' => 10,
            'argv' => [PHP_BINARY, '-r', 'fwrite(STDERR, "PROGRESS: demo\n"); sleep(2); echo "done";'],
            'on_tick' => function () use (&$ticks): void {
                $ticks++;
            },
        ]);

        $this->assertTrue($result->successful);
        $this->assertSame('done', trim($result->output));
        $this->assertGreaterThan(0, $ticks);
    }

    public function test_ticking_process_returns_failure_on_timeout(): void
    {
        $result = (new LocalExecutor())->run('', [
            'timeout' => 1,
            'argv' => [PHP_BINARY, '-r', 'sleep(30);'],
            'on_tick' => static function (): void {},
        ]);

        $this->assertFalse($result->successful);
        $this->assertSame(124, $result->exitCode);
        $this->assertStringContainsString('Délai dépassé', $result->errorOutput);
    }
}
