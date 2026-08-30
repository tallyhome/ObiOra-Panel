<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Services\Monitoring\MonitorRunnerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class MonitorRunnerServicePerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_and_stats_stay_fast_on_3d_with_many_checks(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-16 12:00:00', 'UTC'));

        try {
            $monitor = Monitor::factory()->create();
            // Strictement à l'intérieur de la fenêtre 3d (évite le décalage now() à la création).
            $from = Carbon::now()->subDays(3)->addMinute();

            for ($i = 0; $i < 500; $i++) {
                MonitorCheck::query()->create([
                    'monitor_id' => $monitor->id,
                    'status' => $i % 40 === 0 ? 'down' : 'up',
                    'response_ms' => 80 + ($i % 50),
                    'metrics' => [
                        'dns_ms' => 10,
                        'tcp_connect_ms' => 15,
                        'ttfb_ms' => 40,
                        'error' => $i % 40 === 0 ? 'timeout' : null,
                    ],
                    'checked_at' => $from->copy()->addMinutes($i * 8),
                ]);
            }

            $runner = app(MonitorRunnerService::class);
            $range = $runner->resolvePreset('3d');

            $started = microtime(true);
            $stats = $runner->statsForPeriod($monitor, $range['from'], $range['to']);
            $chart = $runner->chartSeriesForPeriod($monitor, $range['from'], $range['to'], $range['resolution']);
            $timeline = $runner->statusTimelineForPeriod($monitor, $range['from'], $range['to'], '3d');
            $elapsedMs = (microtime(true) - $started) * 1000;

            $this->assertSame(500, $stats['checks_total']);
            $this->assertNotNull($stats['avg_ms']);
            $this->assertSame('30m', $range['resolution']);
            $this->assertLessThanOrEqual(360, count($chart['categories']));
            $this->assertCount(72, $timeline);
            $this->assertLessThan(2000, $elapsedMs, 'Preset 3d moniteur doit rester rapide avec beaucoup de checks');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_chart_uses_resolution_buckets_for_30d(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-16 12:00:00', 'UTC'));

        try {
            $monitor = Monitor::factory()->create();
            $base = Carbon::now()->subDays(30)->addHour();

            for ($i = 0; $i < 120; $i++) {
                MonitorCheck::query()->create([
                    'monitor_id' => $monitor->id,
                    'status' => 'up',
                    'response_ms' => 100,
                    'metrics' => [],
                    'checked_at' => $base->copy()->addHours($i * 6),
                ]);
            }

            $runner = app(MonitorRunnerService::class);
            $range = $runner->resolvePreset('30d');
            $chart = $runner->chartSeriesForPeriod($monitor, $range['from'], $range['to'], $range['resolution']);

            $this->assertSame('2h', $range['resolution']);
            $this->assertLessThanOrEqual(360, count($chart['categories']));
            $this->assertNotEmpty($chart['categories']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
