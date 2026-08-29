<?php

declare(strict_types=1);

namespace Modules\Monitoring\Livewire;

use App\Models\Server;
use App\Services\Monitoring\MonitoringSlaService;
use App\Services\Monitoring\ServerUnifiedProfileService;
use App\Support\UserTimezone;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
#[Title('Monitoring — Fiche serveur')]
final class MonitoringServerShow extends Component
{
    public Server $server;

    #[Url(as: 'tab')]
    public string $activeTab = 'overview';

    public function mount(Server $server): void
    {
        abort_unless(auth()->user()?->can('monitoring.view'), 403);
        $this->server = $server;
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function render(ServerUnifiedProfileService $profile, MonitoringSlaService $sla)
    {
        try {
            $data = $profile->profile($this->server);
        } catch (Throwable $e) {
            Log::error('Fiche serveur monitoring — profil dégradé', [
                'server_id' => $this->server->id,
                'message' => $e->getMessage(),
            ]);
            $data = $this->fallbackProfile();
        }

        try {
            $slaPayload = $sla->serverUptimeSummary($this->server);
        } catch (Throwable $e) {
            Log::warning('Fiche serveur monitoring — SLA dégradé', [
                'server_id' => $this->server->id,
                'message' => $e->getMessage(),
            ]);
            $slaPayload = ['uptime' => ['30d' => 0.0, '60d' => 0.0, '90d' => 0.0]];
        }

        return view('monitoring::livewire.monitoring-server-show', [
            'profile' => $data,
            'sla' => $slaPayload,
            'timezoneFooter' => UserTimezone::label(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackProfile(): array
    {
        return [
            'server' => [
                'id' => $this->server->id,
                'name' => $this->server->name,
                'status' => $this->server->status->value ?? 'unknown',
                'ip' => $this->server->ip_address,
                'type' => $this->server->type->value ?? '',
                'host_profile' => '',
                'os_label' => trim(($this->server->os_name ?? '').' '.($this->server->os_version ?? '')),
                'last_seen' => UserTimezone::format($this->server->last_seen_at, 'd/m/Y H:i:s'),
                'is_master' => $this->server->is_master,
            ],
            'doctor' => ['score' => null, 'status' => null, 'generated_at' => null, 'critical' => 0],
            'crash' => ['last_event' => null],
            'crash_hunter' => ['open_incidents' => 0],
            'monitoring' => ['open_incidents' => 0, 'open_incident_rows' => []],
            'correlations' => [],
            'links' => [],
        ];
    }
}
