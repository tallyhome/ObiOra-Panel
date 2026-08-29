<?php

declare(strict_types=1);

namespace Modules\Monitoring\Livewire;

use App\Models\Monitor;
use App\Services\Monitoring\MonitorRunnerService;
use App\Services\Monitoring\MonitorVisitService;
use App\Support\UserTimezone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    public bool $recentChecksOpen = false;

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

    /**
     * @return \Illuminate\Support\Collection<int, array{status: string, response_ms: mixed, checked_at: string, error: mixed, http_code: mixed}>
     */
    private function loadRecentChecks(int $limit): \Illuminate\Support\Collection
    {
        $driver = DB::connection()->getDriverName();
        $query = DB::table('monitor_checks')
            ->where('monitor_id', $this->monitor->id)
            ->orderByDesc('checked_at')
            ->limit($limit);

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $query
                ->select('status', 'response_ms', 'checked_at')
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(metrics, '$.http_code')) as http_code")
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(metrics, '$.error')) as error");
        } else {
            $query->select('status', 'response_ms', 'checked_at', 'metrics');
        }

        return $query->get()->map(function (object $check): array {
            $metrics = [];
            if (isset($check->metrics) && is_string($check->metrics)) {
                $decoded = json_decode($check->metrics, true);
                $metrics = is_array($decoded) ? $decoded : [];
            }

            $http = $check->http_code ?? ($metrics['http_code'] ?? null);
            $error = $check->error ?? ($metrics['error'] ?? null);
            $status = (string) $check->status;

            return [
                'status' => $status,
                'response_ms' => $check->response_ms,
                'checked_at' => UserTimezone::format(
                    $check->checked_at ? \Illuminate\Support\Carbon::parse((string) $check->checked_at) : null,
                    'd/m/Y H:i:s',
                ),
                'error' => $error ?: ($status === 'down' ? ($http ?? '—') : null),
                'http_code' => $http,
            ];
        });
    }

    public function render(MonitorRunnerService $runner, MonitorVisitService $visits)
    {
        $range = $runner->resolvePreset($this->timePreset);
        $cacheTtl = now()->addSeconds(45);
        $pageKey = 'obiora:monitor_page:'.$this->monitor->id.':'.$this->timePreset;

        $page = Cache::remember($pageKey, $cacheTtl, function () use ($runner, $range): array {
            return [
                'stats' => $runner->statsForPeriod($this->monitor, $range['from'], $range['to']),
                'chartSeries' => $runner->chartSeriesForPeriod(
                    $this->monitor,
                    $range['from'],
                    $range['to'],
                    $range['resolution'] ?? null,
                ),
                'statusTimeline' => $runner->statusTimelineForPeriod($this->monitor, $range['from'], $range['to'], $range['preset'] ?? $this->timePreset),
                'statusTimelineAxis' => $runner->statusTimelineAxis($range['from'], $range['to'], $range['preset'] ?? $this->timePreset),
                'rangeLabel' => $range['label'],
            ];
        });

        $range24h = $runner->resolvePreset('24h');
        $stats24h = Cache::remember(
            'obiora:monitor_page:'.$this->monitor->id.':stats24h',
            $cacheTtl,
            fn () => $runner->statsForPeriod($this->monitor, $range24h['from'], $range24h['to']),
        );
        $visitStats = $visits->statsForMonitor($this->monitor);

        if ($this->monitor->track_token === null) {
            $visits->ensureTrackToken($this->monitor);
        }

        $recentChecksLimit = max(1, (int) config('monitoring.recent_checks_display_limit', 200));
        $recentChecks = $this->recentChecksOpen
            ? $this->loadRecentChecks($recentChecksLimit)
            : collect();

        return view('monitoring::livewire.monitoring-monitor-show', [
            'stats' => $page['stats'],
            'stats24h' => $stats24h,
            'visitStats' => $visitStats,
            'embedSnippet' => $visits->embedSnippet($this->monitor),
            'chartSeries' => $page['chartSeries'],
            'statusTimeline' => $page['statusTimeline'],
            'statusTimelineAxis' => $page['statusTimelineAxis'],
            'recentChecks' => $recentChecks,
            'recentChecksLimit' => $recentChecksLimit,
            'timePreset' => $this->timePreset,
            'presets' => ['1h', '6h', '24h', '3d', '7d', '30d', '3M', '6M', '1Y'],
            'rangeLabel' => $page['rangeLabel'],
            'timezoneFooter' => UserTimezone::label(),
            'nowLabel' => UserTimezone::now()->format('d/m/Y H:i:s'),
        ]);
    }
}
