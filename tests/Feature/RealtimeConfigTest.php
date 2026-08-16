<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Realtime;
use ReflectionClass;
use Tests\TestCase;

final class RealtimeConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        Realtime::resetReachableCache();
        parent::tearDown();
    }

    public function test_realtime_disabled_by_default(): void
    {
        config(['obiora.realtime.enabled' => false]);
        config(['broadcasting.default' => 'null']);
        Realtime::resetReachableCache();

        $this->assertFalse(Realtime::enabled());
    }

    public function test_realtime_requires_reverb_connection(): void
    {
        config(['obiora.realtime.enabled' => true]);
        config(['broadcasting.default' => 'null']);
        Realtime::resetReachableCache();

        $this->assertFalse(Realtime::enabled());

        config(['broadcasting.default' => 'reverb']);
        $this->forceRealtimeReachable(false);
        $this->assertFalse(Realtime::enabled());

        $this->forceRealtimeReachable(true);
        $this->assertTrue(Realtime::enabled());
    }

    private function forceRealtimeReachable(bool $reachable): void
    {
        $ref = new ReflectionClass(Realtime::class);
        $reachableProp = $ref->getProperty('reachable');
        $checkedProp = $ref->getProperty('reachableCheckedAt');
        $reachableProp->setValue(null, $reachable);
        $checkedProp->setValue(null, time());
    }
}
