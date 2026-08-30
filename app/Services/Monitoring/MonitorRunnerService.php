<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Jobs\MonitorCheckJob;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Support\UserTimezone;
use App\Services\Monitoring\Probes\MonitorProbeFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class MonitorRunnerService
{
    /** Plafond de points graphiques (réactivité Livewire / ApexCharts). */
    private const MAX_CHART_POINTS = 360;

    /** @var array<string, mixed> */
    public array $lastSqlDebug = [];

    public function __construct(
        private readonly MonitorProbeFactory $probes,
        private readonly MonitoringPeriodResolver $periods,
    ) {}

    public function dispatchDueChecks(): int
    {
        $count = 0;

        Monitor::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(50, function ($monitors) use (&$count): void {
                foreach ($monitors as $monitor) {
                    if (! $monitor->isDue()) {
                        continue;
                    }

                    MonitorCheckJob::dispatch($monitor->id);
                    $count++;
                }
            });

        return $count;
    }

    public function runCheck(int $monitorId): MonitorCheck
    {
        $monitor = Monitor::query()->findOrFail($monitorId);

        $probe = $this->probes->for($monitor);
        $result = $probe->check($monitor);
        $checkedAt = now();

        $metrics = $result->metrics;

        if ($result->error !== null) {
            $metrics['error'] = $result->error;
        }

        $check = MonitorCheck::query()->create([
            'monitor_id' => $monitor->id,
            'status' => $result->status,
            'response_ms' => $result->responseMs,
            'metrics' => $metrics,
            'checked_at' => $checkedAt,
        ]);

        $monitor->forceFill([
            'last_status' => $result->status,
            'last_checked_at' => $checkedAt,
            'last_response_ms' => $result->responseMs,
        ])->save();

        if (! $result->isUp() && $result->error !== null) {
            Log::info('Monitor check down', [
                'monitor_id' => $monitor->id,
                'error' => $result->error,
            ]);
        }

        return $check;
    }

    /**
     * @return array{from: Carbon, to: Carbon, label: string, preset: string, resolution: string}
     */
    public function resolvePreset(string $preset): array
    {
        $range = $this->periods->resolve($preset);

        return [
            'from' => $range['from'],
            'to' => $range['to'],
            'label' => $range['label'],
            'preset' => $range['preset'],
            'resolution' => $range['resolution'],
        ];
    }

    /**
     * @return array{categories: list<string>, values: list<int|null>, status_segments: list<array{at: string, status: string}>}
     */
    public function chartSeriesForMonitor(Monitor $monitor, int $days = 30): array
    {
        $since = now()->subDays($days);

        return $this->chartSeriesForPeriod($monitor, $since, now());
    }

    /**
     * @return array{categories: list<string>, values: list<int|null>, status_segments: list<array{at: string, status: string}>}
     */
    public function chartSeriesForPeriod(Monitor $monitor, Carbon $from, Carbon $to, ?string $resolution = null): array
    {
        $resolution ??= $this->autoResolution($from, $to);
        $bucketSeconds = $this->bucketSeconds($resolution);
        $rows = $this->loadAggregatedLatencySeries($monitor, $from, $to, $bucketSeconds);

        $categories = [];
        $values = [];
        $segments = [];

        foreach ($rows as $row) {
            $at = Carbon::parse((string) $row->bucket_at);
            $label = UserTimezone::format($at, 'd/m H:i');
            $categories[] = $label;
            $values[] = $row->avg_ms !== null ? (int) round((float) $row->avg_ms) : null;
            $segments[] = [
                'at' => $label,
                'status' => ((int) ($row->down_count ?? 0) > 0) ? 'down' : 'up',
            ];
        }

        return [
            'categories' => $categories,
            'values' => $values,
            'status_segments' => $segments,
        ];
    }

    /**
     * Timeline Up/Down dérivée du graphique (évite un 2e scan de monitor_checks).
     *
     * @param  array{status_segments?: list<array{at: string, status: string}>}  $chart
     * @return list<array{status: string, color: string, title: string}>
     */
    public function statusTimelineFromChart(array $chart, Carbon $from): array
    {
        $segments = $chart['status_segments'] ?? [];

        if ($segments === []) {
            return [$this->timelineSegment('nodata', $from, $from)];
        }

        return array_map(function (array $seg) use ($from): array {
            $at = (string) ($seg['at'] ?? '');

            return match ($seg['status'] ?? 'nodata') {
                'up' => ['status' => 'up', 'color' => '#22c55e', 'title' => 'Up · '.$at],
                'down' => ['status' => 'down', 'color' => '#ef4444', 'title' => 'Down · '.$at],
                default => $this->timelineSegment('nodata', $from, $from),
            };
        }, $segments);
    }

    /**
     * @return list<array{status: string, color: string, title: string}>
     */
    public function statusTimelineForPeriod(Monitor $monitor, Carbon $from, Carbon $to, ?string $preset = null): array
    {
        $presetKey = strtolower($preset ?? '24h');
        $slots = $this->periods->timelineSlots($presetKey);

        $fromTs = $from->timestamp;
        $toTs = $to->timestamp;
        $duration = max(60, $toTs - $fromTs);
        $bucketSeconds = max(1.0, $duration / $slots);

        /** @var array<int, array{up: int, down: int}|null> $buckets */
        $buckets = array_fill(0, $slots, null);

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::table('monitor_checks')
                ->selectRaw(
                    'LEAST(?, GREATEST(0, FLOOR((UNIX_TIMESTAMP(checked_at) - ?) / ?))) as slot_index',
                    [$slots - 1, $fromTs, $bucketSeconds]
                )
                ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as up_count")
                ->selectRaw("SUM(CASE WHEN status != 'up' THEN 1 ELSE 0 END) as down_count")
                ->where('monitor_id', $monitor->id)
                ->where('checked_at', '>=', $from)
                ->where('checked_at', '<=', $to)
                ->groupBy('slot_index')
                ->get();

            if ($rows->isEmpty()) {
                return array_fill(0, $slots, $this->timelineSegment('nodata', $from, $from));
            }

            foreach ($rows as $row) {
                $index = (int) $row->slot_index;
                if ($index < 0 || $index >= $slots) {
                    continue;
                }
                $buckets[$index] = [
                    'up' => (int) $row->up_count,
                    'down' => (int) $row->down_count,
                ];
            }
        } else {
            $checks = MonitorCheck::query()
                ->where('monitor_id', $monitor->id)
                ->where('checked_at', '>=', $from)
                ->where('checked_at', '<=', $to)
                ->orderBy('checked_at')
                ->get(['checked_at', 'status']);

            if ($checks->isEmpty()) {
                return array_fill(0, $slots, $this->timelineSegment('nodata', $from, $from));
            }

            foreach ($checks as $check) {
                if ($check->checked_at === null) {
                    continue;
                }

                $offset = max(0, $check->checked_at->timestamp - $fromTs);
                $index = (int) min($slots - 1, floor($offset / $bucketSeconds));

                $buckets[$index] ??= ['up' => 0, 'down' => 0];
                if ($check->status === 'up') {
                    $buckets[$index]['up']++;
                } else {
                    $buckets[$index]['down']++;
                }
            }
        }

        $lastKnown = 'nodata';
        $segments = [];
        $lastDataIndex = null;

        for ($i = 0; $i < $slots; $i++) {
            $bucket = $buckets[$i];
            $segmentStart = $from->copy()->addSeconds((int) round($i * $bucketSeconds));
            $segmentEnd = $from->copy()->addSeconds((int) round(($i + 1) * $bucketSeconds));

            if ($bucket === null) {
                $segments[] = $this->timelineSegment('nodata', $segmentStart, $segmentEnd);
            } elseif ($bucket['down'] > 0) {
                $lastKnown = 'down';
                $lastDataIndex = $i;
                $segments[] = $this->timelineSegment('down', $segmentStart, $segmentEnd);
            } else {
                $lastKnown = 'up';
                $lastDataIndex = $i;
                $segments[] = $this->timelineSegment('up', $segmentStart, $segmentEnd);
            }
        }

        if ($lastDataIndex !== null && $lastKnown !== 'nodata') {
            for ($i = $lastDataIndex + 1; $i < $slots; $i++) {
                if (($buckets[$i] ?? null) === null) {
                    $segmentStart = $from->copy()->addSeconds((int) round($i * $bucketSeconds));
                    $segmentEnd = $from->copy()->addSeconds((int) round(($i + 1) * $bucketSeconds));
                    $segments[$i] = $this->timelineSegment($lastKnown, $segmentStart, $segmentEnd);
                }
            }
        }

        return $segments;
    }

    /**
     * @return list<array{label: string, percent: float}>
     */
    public function statusTimelineAxis(Carbon $from, Carbon $to, string $preset): array
    {
        return $this->periods->timelineAxisLabels($from, $to, $preset);
    }

    /**
     * @return array{status: string, color: string, title: string}
     */
    private function timelineSegment(string $status, Carbon $start, Carbon $end): array
    {
        $range = UserTimezone::format($start, 'H:i').' – '.UserTimezone::format($end, 'H:i');

        return match ($status) {
            'up' => ['status' => 'up', 'color' => '#22c55e', 'title' => "Up · {$range}"],
            'down' => ['status' => 'down', 'color' => '#ef4444', 'title' => "Down · {$range}"],
            default => ['status' => 'nodata', 'color' => '#6b7280', 'title' => "Pas de données · {$range}"],
        };
    }

    /**
     * @return array{uptime_percent: float, avg_ms: ?int, min_ms: ?int, max_ms: ?int, checks_total: int, avg_dns_ms: ?int, avg_tcp_ms: ?int, avg_ttfb_ms: ?int}
     */
    public function statsForMonitor(Monitor $monitor, int $days = 30): array
    {
        return $this->statsForPeriod($monitor, now()->subDays($days), now());
    }

    /**
     * @return array{uptime_percent: float, avg_ms: ?int, min_ms: ?int, max_ms: ?int, checks_total: int, avg_dns_ms: ?int, avg_tcp_ms: ?int, avg_ttfb_ms: ?int}
     */
    public function statsForPeriod(Monitor $monitor, Carbon $from, Carbon $to): array
    {
        $empty = [
            'uptime_percent' => 0.0,
            'avg_ms' => null,
            'min_ms' => null,
            'max_ms' => null,
            'checks_total' => 0,
            'avg_dns_ms' => null,
            'avg_tcp_ms' => null,
            'avg_ttfb_ms' => null,
        ];

        $driver = DB::connection()->getDriverName();
        $includeTimings = abs((float) $from->diffInHours($to)) <= 7;

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $query = DB::table('monitor_checks')
                ->where('monitor_id', $monitor->id)
                ->where('checked_at', '>=', $from)
                ->where('checked_at', '<=', $to)
                ->selectRaw('COUNT(*) as checks_total')
                ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as up_count")
                ->selectRaw('AVG(response_ms) as avg_ms')
                ->selectRaw('MIN(response_ms) as min_ms')
                ->selectRaw('MAX(response_ms) as max_ms');

            if ($includeTimings) {
                $query
                    ->selectRaw("AVG(CAST(JSON_UNQUOTE(JSON_EXTRACT(metrics, '$.dns_ms')) AS DECIMAL(12,2))) as avg_dns_ms")
                    ->selectRaw("AVG(CAST(JSON_UNQUOTE(JSON_EXTRACT(metrics, '$.tcp_connect_ms')) AS DECIMAL(12,2))) as avg_tcp_ms")
                    ->selectRaw("AVG(CAST(JSON_UNQUOTE(JSON_EXTRACT(metrics, '$.ttfb_ms')) AS DECIMAL(12,2))) as avg_ttfb_ms");
            } else {
                $query
                    ->selectRaw('NULL as avg_dns_ms')
                    ->selectRaw('NULL as avg_tcp_ms')
                    ->selectRaw('NULL as avg_ttfb_ms');
            }

            $tSql = microtime(true);
            $row = $query->first();
            // #region agent log
            $this->lastSqlDebug['stats'] = [
                'monitorId' => $monitor->id,
                'includeTimings' => $includeTimings,
                'sqlMs' => round((microtime(true) - $tSql) * 1000, 1),
                'checksTotal' => (int) ($row->checks_total ?? 0),
                'hours' => round(abs((float) $from->diffInHours($to)), 2),
            ];
            $this->debugMonitorLog('B', 'MonitorRunnerService.php:statsForPeriod', 'stats SQL', $this->lastSqlDebug['stats']);
            // #endregion

            $total = (int) ($row->checks_total ?? 0);

            if ($total === 0) {
                return $empty;
            }

            $up = (int) ($row->up_count ?? 0);

            return [
                'uptime_percent' => round(($up / $total) * 100, 2),
                'avg_ms' => $row->avg_ms !== null ? (int) round((float) $row->avg_ms) : null,
                'min_ms' => $row->min_ms !== null ? (int) $row->min_ms : null,
                'max_ms' => $row->max_ms !== null ? (int) $row->max_ms : null,
                'checks_total' => $total,
                'avg_dns_ms' => $row->avg_dns_ms !== null ? (int) round((float) $row->avg_dns_ms) : null,
                'avg_tcp_ms' => $row->avg_tcp_ms !== null ? (int) round((float) $row->avg_tcp_ms) : null,
                'avg_ttfb_ms' => $row->avg_ttfb_ms !== null ? (int) round((float) $row->avg_ttfb_ms) : null,
            ];
        }

        // SQLite / tests : agrégation légère sans hydrater metrics sauf pour DNS/TCP/TTFB.
        $base = DB::table('monitor_checks')
            ->where('monitor_id', $monitor->id)
            ->where('checked_at', '>=', $from)
            ->where('checked_at', '<=', $to)
            ->selectRaw('COUNT(*) as checks_total')
            ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as up_count")
            ->selectRaw('AVG(response_ms) as avg_ms')
            ->selectRaw('MIN(response_ms) as min_ms')
            ->selectRaw('MAX(response_ms) as max_ms')
            ->first();

        $total = (int) ($base->checks_total ?? 0);

        if ($total === 0) {
            return $empty;
        }

        $up = (int) ($base->up_count ?? 0);
        $metricAvgs = $includeTimings
            ? $this->averageMetricFieldsSqlite($monitor, $from, $to)
            : ['dns' => null, 'tcp' => null, 'ttfb' => null];

        return [
            'uptime_percent' => round(($up / $total) * 100, 2),
            'avg_ms' => $base->avg_ms !== null ? (int) round((float) $base->avg_ms) : null,
            'min_ms' => $base->min_ms !== null ? (int) $base->min_ms : null,
            'max_ms' => $base->max_ms !== null ? (int) $base->max_ms : null,
            'checks_total' => $total,
            'avg_dns_ms' => $metricAvgs['dns'],
            'avg_tcp_ms' => $metricAvgs['tcp'],
            'avg_ttfb_ms' => $metricAvgs['ttfb'],
        ];
    }

    /**
     * @return array{dns: ?int, tcp: ?int, ttfb: ?int}
     */
    private function averageMetricFieldsSqlite(Monitor $monitor, Carbon $from, Carbon $to): array
    {
        // Échantillon borné pour éviter de scanner 40k JSON en tests/SQLite.
        $rows = MonitorCheck::query()
            ->where('monitor_id', $monitor->id)
            ->where('checked_at', '>=', $from)
            ->where('checked_at', '<=', $to)
            ->orderByDesc('checked_at')
            ->limit(500)
            ->get(['metrics']);

        $dns = [];
        $tcp = [];
        $ttfb = [];

        foreach ($rows as $row) {
            $metrics = $row->metrics ?? [];
            if (is_numeric($metrics['dns_ms'] ?? null)) {
                $dns[] = (float) $metrics['dns_ms'];
            }
            if (is_numeric($metrics['tcp_connect_ms'] ?? null)) {
                $tcp[] = (float) $metrics['tcp_connect_ms'];
            }
            if (is_numeric($metrics['ttfb_ms'] ?? null)) {
                $ttfb[] = (float) $metrics['ttfb_ms'];
            }
        }

        return [
            'dns' => $dns === [] ? null : (int) round(array_sum($dns) / count($dns)),
            'tcp' => $tcp === [] ? null : (int) round(array_sum($tcp) / count($tcp)),
            'ttfb' => $ttfb === [] ? null : (int) round(array_sum($ttfb) / count($ttfb)),
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function loadAggregatedLatencySeries(Monitor $monitor, Carbon $from, Carbon $to, int $bucketSeconds): Collection
    {
        $bucketSeconds = max(60, $bucketSeconds);
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $tSql = microtime(true);
            $rows = DB::table('monitor_checks')
                ->selectRaw('FLOOR(UNIX_TIMESTAMP(checked_at) / ?) * ? as bucket_ts', [$bucketSeconds, $bucketSeconds])
                ->selectRaw('AVG(response_ms) as avg_ms')
                ->selectRaw("SUM(CASE WHEN status != 'up' THEN 1 ELSE 0 END) as down_count")
                ->where('monitor_id', $monitor->id)
                ->where('checked_at', '>=', $from)
                ->where('checked_at', '<=', $to)
                ->groupBy('bucket_ts')
                ->orderBy('bucket_ts')
                ->limit(self::MAX_CHART_POINTS)
                ->get();
            // #region agent log
            $this->lastSqlDebug['chart'] = [
                'monitorId' => $monitor->id,
                'bucketSeconds' => $bucketSeconds,
                'sqlMs' => round((microtime(true) - $tSql) * 1000, 1),
                'rowCount' => $rows->count(),
                'hours' => round(abs((float) $from->diffInHours($to)), 2),
            ];
            $this->debugMonitorLog('A', 'MonitorRunnerService.php:loadAggregatedLatencySeries', 'chart SQL', $this->lastSqlDebug['chart']);
            // #endregion

            return $rows->map(function (object $row) {
                $row->bucket_at = Carbon::createFromTimestamp((int) $row->bucket_ts)->toDateTimeString();

                return $row;
            });
        }

        return $this->aggregateLatencyInPhp(
            MonitorCheck::query()
                ->where('monitor_id', $monitor->id)
                ->where('checked_at', '>=', $from)
                ->where('checked_at', '<=', $to)
                ->orderBy('checked_at')
                ->limit(5000)
                ->get(['checked_at', 'response_ms', 'status']),
            $bucketSeconds
        );
    }

    /**
     * @param  Collection<int, MonitorCheck>  $checks
     * @return Collection<int, object>
     */
    private function aggregateLatencyInPhp(Collection $checks, int $bucketSeconds): Collection
    {
        $buckets = [];

        foreach ($checks as $check) {
            $ts = $check->checked_at?->timestamp ?? 0;
            $key = (int) floor($ts / $bucketSeconds);

            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'at' => $ts,
                    'n' => 0,
                    'sum_ms' => 0.0,
                    'down' => 0,
                ];
            }

            $buckets[$key]['n']++;
            if ($check->response_ms !== null) {
                $buckets[$key]['sum_ms'] += (float) $check->response_ms;
            }
            if ($check->status !== 'up') {
                $buckets[$key]['down']++;
            }
        }

        ksort($buckets);
        $buckets = array_slice($buckets, 0, self::MAX_CHART_POINTS, true);

        return collect($buckets)->map(function (array $b) {
            $n = max(1, $b['n']);

            return (object) [
                'bucket_at' => Carbon::createFromTimestamp($b['at'])->toDateTimeString(),
                'avg_ms' => $b['sum_ms'] > 0 ? $b['sum_ms'] / $n : null,
                'down_count' => $b['down'],
            ];
        })->values();
    }

    private function autoResolution(Carbon $from, Carbon $to): string
    {
        $hours = max(1, $from->diffInHours($to));

        return match (true) {
            $hours <= 6 => '1m',
            $hours <= 24 => '5m',
            $hours <= 72 => '30m',
            $hours <= 168 => '1h',
            $hours <= 720 => '2h',
            $hours <= 2160 => '6h',
            default => '1d',
        };
    }

    private function bucketSeconds(string $resolution): int
    {
        return match ($resolution) {
            '5m' => 300,
            '15m' => 900,
            '30m' => 1800,
            '1h' => 3600,
            '2h' => 7200,
            '6h' => 21600,
            '1d' => 86400,
            default => 60,
        };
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
