<?php

declare(strict_types=1);

namespace Modules\Monitoring\Livewire;

use App\Support\UserTimezone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

final class MonitoringMonitorRecentChecks extends Component
{
    public int $monitorId;

    public bool $open = false;

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function render()
    {
        $limit = max(1, min(80, (int) config('monitoring.recent_checks_display_limit', 50)));

        return view('monitoring::livewire.monitoring-monitor-recent-checks', [
            'rows' => $this->open ? $this->loadRows($limit) : collect(),
            'limit' => $limit,
        ]);
    }

    /**
     * @return Collection<int, array{status: string, response_ms: mixed, checked_at: string}>
     */
    private function loadRows(int $limit): Collection
    {
        return DB::table('monitor_checks')
            ->select('status', 'response_ms', 'checked_at')
            ->where('monitor_id', $this->monitorId)
            ->orderByDesc('checked_at')
            ->limit($limit)
            ->get()
            ->map(fn (object $check): array => [
                'status' => (string) $check->status,
                'response_ms' => $check->response_ms,
                'checked_at' => UserTimezone::format(
                    $check->checked_at ? Carbon::parse((string) $check->checked_at) : null,
                    'd/m/Y H:i:s',
                ),
            ]);
    }
}
