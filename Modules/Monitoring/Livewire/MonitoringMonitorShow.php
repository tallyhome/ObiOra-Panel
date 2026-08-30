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
        $range = $runner->resolvePreset($this->timePreset);
        $cacheTtl = now()->addSeconds(45);
        $pageKey = 'obiora:monitor_page:'.$this->monitor->id.':'.$this->timePreset;

        $page = Cache::remember($pageKey, $cacheTtl, function () use ($runner, $range): array {
            $chart = $runner->chartSeriesForPeriod(
                $this->monitor,
                $range['from'],
                $range['to'],
                $range['resolution'] ?? null,
            );

            return [
                'stats' => $runner->statsForPeriod($this->monitor, $range['from'], $range['to']),
                'chartSeries' => $chart,
                'statusTimeline' => $runner->statusTimelineFromChart($chart, $range['from']),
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
        ]);
    }
}
