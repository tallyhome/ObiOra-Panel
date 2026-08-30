<?php

declare(strict_types=1);

namespace Modules\Monitoring\Livewire;

use App\Models\Monitor;
use App\Services\Monitoring\MonitorRunnerService;
use App\Services\Monitoring\MonitorVisitService;
use App\Support\UserTimezone;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Monitoring — Métriques moniteur')]
final class MonitoringMonitorShow extends Component
{
    public Monitor $monitor;

    #[Url]
    public string $timePreset = '24h';

    public function mount(Monitor $monitor): void
    {
        abort_unless(auth()->user()?->can('monitoring.view'), 403);
        $this->monitor = $monitor;
        $this->setPreset($this->timePreset);
    }

    public function setPreset(string $preset): void
    {
        $allowed = ['1h', '6h', '24h', '3d', '7d', '30d', '3M', '6M', '1Y'];
        $this->timePreset = in_array(strtolower($preset), array_map('strtolower', $allowed), true) ? strtolower($preset) : '24h';
    }

    public function render(MonitorRunnerService $runner, MonitorVisitService $visits)
    {
        $t0 = microtime(true);
        $range = $runner->resolvePreset($this->timePreset);
        $cacheTtl = now()->addSeconds(45);
        $pageKey = 'obiora:monitor_page:'.$this->monitor->id.':'.$this->timePreset;
        $cacheHit = Cache::has($pageKey);
        $computeMs = 0.0;

        $page = Cache::remember($pageKey, $cacheTtl, function () use ($runner, $range, &$computeMs): array {
            $tCompute = microtime(true);
            $tChart = microtime(true);
            $chart = $runner->chartSeriesForPeriod(
                $this->monitor,
                $range['from'],
                $range['to'],
                $range['resolution'] ?? null,
            );
            $chartMs = (microtime(true) - $tChart) * 1000;

            $tStats = microtime(true);
            $stats = $runner->statsForPeriod($this->monitor, $range['from'], $range['to']);
            $statsMs = (microtime(true) - $tStats) * 1000;

            $computeMs = (microtime(true) - $tCompute) * 1000;

            // #region agent log
            $this->debugMonitorLog('A', 'MonitoringMonitorShow.php:render.compute', 'preset cache miss compute', [
                'preset' => $this->timePreset,
                'resolution' => $range['resolution'] ?? null,
                'hours' => round(abs((float) $range['from']->diffInHours($range['to'])), 2),
                'chartMs' => round($chartMs, 1),
                'statsMs' => round($statsMs, 1),
                'computeMs' => round($computeMs, 1),
                'chartPoints' => count($chart['categories'] ?? []),
                'checksTotal' => $stats['checks_total'] ?? 0,
            ]);
            // #endregion

            return [
                'stats' => $stats,
                'chartSeries' => $chart,
                'statusTimeline' => $runner->statusTimelineFromChart($chart, $range['from']),
                'statusTimelineAxis' => $runner->statusTimelineAxis($range['from'], $range['to'], $range['preset'] ?? $this->timePreset),
                'rangeLabel' => $range['label'],
            ];
        });

        $t24 = microtime(true);
        $range24h = $runner->resolvePreset('24h');
        $stats24hHit = Cache::has('obiora:monitor_page:'.$this->monitor->id.':stats24h');
        $stats24h = Cache::remember(
            'obiora:monitor_page:'.$this->monitor->id.':stats24h',
            $cacheTtl,
            fn () => $runner->statsForPeriod($this->monitor, $range24h['from'], $range24h['to']),
        );
        $stats24hMs = (microtime(true) - $t24) * 1000;

        $tVisits = microtime(true);
        $visitStats = $visits->statsForMonitor($this->monitor);
        $visitsMs = (microtime(true) - $tVisits) * 1000;

        if ($this->monitor->track_token === null) {
            $visits->ensureTrackToken($this->monitor);
        }

        $dbgTimings = [
            'preset' => $this->timePreset,
            'cacheHit' => $cacheHit,
            'stats24hHit' => $stats24hHit,
            'computeMs' => round($computeMs, 1),
            'stats24hMs' => round($stats24hMs, 1),
            'visitsMs' => round($visitsMs, 1),
            'renderMs' => round((microtime(true) - $t0) * 1000, 1),
            'requestMs' => defined('LARAVEL_START') ? round((microtime(true) - LARAVEL_START) * 1000, 1) : null,
            'chartPoints' => count($page['chartSeries']['categories'] ?? []),
            'timelineSegments' => count($page['statusTimeline'] ?? []),
            'sql' => $runner->lastSqlDebug,
        ];

        // #region agent log
        $this->debugMonitorLog('C', 'MonitoringMonitorShow.php:render.end', 'monitor show render total', $dbgTimings);
        // #endregion

        return view('monitoring::livewire.monitoring-monitor-show', [
            'stats' => $page['stats'],
            'stats24h' => $stats24h,
            'visitStats' => $visitStats,
            'embedSnippet' => $visits->embedSnippet($this->monitor),
            'chartSeries' => $page['chartSeries'],
            'statusTimeline' => $page['statusTimeline'],
            'statusTimelineAxis' => $page['statusTimelineAxis'],
            'timePreset' => $this->timePreset,
            'presets' => ['1h', '6h', '24h', '3d', '7d', '30d', '3M', '6M', '1Y'],
            'rangeLabel' => $page['rangeLabel'],
            'timezoneFooter' => UserTimezone::label(),
            'nowLabel' => UserTimezone::now()->format('d/m/Y H:i:s'),
            'dbgTimings' => $dbgTimings,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function debugMonitorLog(string $hypothesisId, string $location, string $message, array $data): void
    {
        // #region agent log
        $line = json_encode([
            'sessionId' => '6bb796',
            'hypothesisId' => $hypothesisId,
            'location' => $location,
            'message' => $message,
            'data' => $data,
            'timestamp' => (int) round(microtime(true) * 1000),
        ], JSON_UNESCAPED_UNICODE);
        @file_put_contents('I:/Adev/Obiora Panel/debug-6bb796.log', $line."\n", FILE_APPEND | LOCK_EX);
        @file_put_contents(storage_path('logs/debug-6bb796.ndjson'), $line."\n", FILE_APPEND | LOCK_EX);
        @file_put_contents(storage_path('logs/debug-6bb796.json'), $line);
        @file_put_contents(public_path('debug-6bb796.ndjson'), $line."\n", FILE_APPEND | LOCK_EX);
        @file_put_contents(public_path('debug-6bb796.json'), $line);
        // #endregion
    }
}
