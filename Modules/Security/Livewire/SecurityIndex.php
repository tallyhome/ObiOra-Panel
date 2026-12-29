<?php

declare(strict_types=1);

namespace Modules\Security\Livewire;

use App\Jobs\Security\TriggerSecurityScanJob;
use App\Models\Server;
use App\Services\Core\ServerManager;
use App\Services\Diagnostics\DiagnosticsDiskService;
use App\Services\Security\SecurityAuditService;
use App\Services\Security\SecurityRemediationService;
use App\Services\Security\SecurityScanProgressService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Sécurité serveur')]
final class SecurityIndex extends Component
{
    #[Url(as: 'server')]
    public ?int $serverId = null;

    /** @var array<string, mixed> */
    public array $audit = [];

    /** @var list<array<string, mixed>> */
    public array $fleet = [];

    public bool $scanning = false;

    /** @var array<string, mixed>|null */
    public ?array $scanProgress = null;

    public ?string $actionMessage = null;

    public bool $actionOk = false;

    /** @var array<string, mixed> */
    public array $diagnosticsDisk = [];

    public function mount(
        ServerManager $servers,
        SecurityAuditService $auditService,
        SecurityScanProgressService $progress,
        DiagnosticsDiskService $diagnosticsDisk,
    ): void {
        abort_unless(auth()->user()?->can('modules.view'), 403);

        $eligible = $servers->all()->filter(fn (Server $s) => $auditService->isEligible($s));

        if ($eligible->isEmpty()) {
            $this->fleet = [];
            $this->diagnosticsDisk = $diagnosticsDisk->audit();

            return;
        }

        if ($this->serverId === null || ! $eligible->contains('id', $this->serverId)) {
            $master = $eligible->firstWhere('is_master', true);
            $this->serverId = ($master ?? $eligible->first())?->id;
        }

        $this->refreshAudit($auditService, $servers);
        $this->syncScanProgress($progress);
        $this->diagnosticsDisk = $diagnosticsDisk->audit();
    }

    public function updatedServerId(ServerManager $servers, SecurityAuditService $auditService, SecurityScanProgressService $progress): void
    {
        $this->scanning = false;
        $this->scanProgress = null;
        $this->refreshAudit($auditService, $servers);
        $this->syncScanProgress($progress);
    }

    public function refreshAudit(SecurityAuditService $auditService, ServerManager $servers): void
    {
        if (! $this->scanning) {
            $this->actionMessage = null;
        }

        $eligible = $servers->all()->filter(fn (Server $s) => $auditService->isEligible($s));
        $this->fleet = $auditService->fleetOverview($eligible);

        $server = $eligible->firstWhere('id', $this->serverId);
        $this->audit = $server ? $auditService->serverAudit($server) : [];
    }

    public function runScan(ServerManager $servers, SecurityAuditService $auditService, SecurityScanProgressService $progress): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $server = $this->currentServer($servers, $auditService);
        if ($server === null) {
            $this->dispatch('notify', type: 'danger', message: 'Serveur non éligible.');

            return;
        }

        $existing = $progress->get($server->id);
        if (is_array($existing) && in_array($existing['status'] ?? '', ['queued', 'running'], true)) {
            $this->scanning = true;
            $this->scanProgress = $existing;
            $this->dispatch('notify', type: 'warning', message: 'Un scan est déjà en cours sur ce serveur.');

            return;
        }

        $this->actionMessage = null;
        $progress->queue($server->id);
        $this->scanning = true;
        $this->scanProgress = $progress->get($server->id);

        TriggerSecurityScanJob::dispatch($server->id);
        $this->syncScanProgress($progress);
        $this->settleScan($progress, $servers, $auditService);
    }

    public function pollScanProgress(SecurityScanProgressService $progress, ServerManager $servers, SecurityAuditService $auditService): void
    {
        if ($this->serverId === null) {
            return;
        }

        $this->syncScanProgress($progress);

        if (! $this->scanning) {
            return;
        }

        $this->failIfStalled($progress);
        $this->decorateRunningProgress();
        $this->settleScan($progress, $servers, $auditService);
    }

    public function applyHardening(
        string $action,
        SecurityRemediationService $remediation,
        ServerManager $servers,
        SecurityAuditService $auditService,
        SecurityScanProgressService $progress,
    ): void {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $server = $this->currentServer($servers, $auditService);
        if ($server === null) {
            $this->dispatch('notify', type: 'danger', message: 'Serveur non éligible.');

            return;
        }

        $result = $remediation->apply($server, $action);
        $this->refreshAudit($auditService, $servers);
        $this->actionOk = $result['success'];
        $message = $result['message'];

        if ($result['success']) {
            $existing = $progress->get($server->id);
            $busy = is_array($existing) && in_array($existing['status'] ?? '', ['queued', 'running'], true);
            if (! $busy) {
                $progress->queue($server->id);
                $this->scanning = true;
                $this->scanProgress = $progress->get($server->id);
                TriggerSecurityScanJob::dispatch($server->id);
            }
            $message .= ' Un nouveau scan vérifie que le point a disparu.';
        }

        $this->actionMessage = $message;
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $message);
    }

    public function refreshDiagnosticsDisk(DiagnosticsDiskService $diagnosticsDisk): void
    {
        \Illuminate\Support\Facades\Cache::forget('diagnostics-disk-audit');
        $this->diagnosticsDisk = $diagnosticsDisk->audit();
    }

    public function purgeDiagnosticsDisk(DiagnosticsDiskService $diagnosticsDisk): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $result = $diagnosticsDisk->purge();
        $this->diagnosticsDisk = $result['audit'];
        $this->actionOk = $result['success'];
        $this->actionMessage = $result['message'];
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
    }

    public function render(SecurityRemediationService $remediation, ServerManager $servers, SecurityAuditService $auditService)
    {
        $eligible = $servers->all()->filter(fn (Server $s) => $auditService->isEligible($s));
        $server = $eligible->firstWhere('id', $this->serverId);

        return view('security::livewire.security-index', [
            'server' => $server,
            'eligibleServers' => $eligible,
            'hardenActions' => $remediation->availableActions(),
            'canManage' => auth()->user()?->can('modules.manage') ?? false,
        ]);
    }

    private function currentServer(ServerManager $servers, SecurityAuditService $auditService): ?Server
    {
        return $servers->all()
            ->filter(fn (Server $s) => $auditService->isEligible($s))
            ->firstWhere('id', $this->serverId);
    }

    private function syncScanProgress(SecurityScanProgressService $progress): void
    {
        if ($this->serverId === null) {
            $this->scanProgress = null;

            return;
        }

        $state = $progress->get($this->serverId);
        if ($state === null) {
            if (! $this->scanning) {
                $this->scanProgress = null;
            }

            return;
        }

        $this->scanProgress = $state;
        $status = (string) ($state['status'] ?? '');
        if (in_array($status, ['queued', 'running'], true)) {
            $this->scanning = true;
        }
    }

    private function failIfStalled(SecurityScanProgressService $progress): void
    {
        if ($this->serverId === null || ! is_array($this->scanProgress)) {
            return;
        }

        $status = (string) ($this->scanProgress['status'] ?? '');
        if (! in_array($status, ['queued', 'running'], true)) {
            return;
        }

        $elapsed = $this->elapsedSeconds(isset($this->scanProgress['started_at']) ? (string) $this->scanProgress['started_at'] : null);
        $silentFor = $this->elapsedSeconds(isset($this->scanProgress['updated_at']) ? (string) $this->scanProgress['updated_at'] : null);
        $expectsHeartbeat = (bool) ($this->scanProgress['expects_heartbeat'] ?? false);

        if ($status === 'queued' && $elapsed >= 45 && $elapsed < 180) {
            $this->scanProgress['message'] = 'En attente du worker queue (obiora-queue)… Vérifiez : sudo systemctl status obiora-queue';

            return;
        }

        $message = null;
        if ($status === 'queued' && $elapsed >= 180) {
            $message = 'Le scan n\'a pas démarré : le worker obiora-queue ne répond pas. Lancez : sudo systemctl enable --now obiora-queue';
        } elseif ($status === 'running' && $expectsHeartbeat && $silentFor >= 45) {
            $message = 'Le scan s\'est arrêté (plus de signal du worker depuis '.$silentFor.'s). Relancez-le, ou vérifiez : sudo systemctl status obiora-queue';
        } elseif ($status === 'running' && ! $expectsHeartbeat && $elapsed >= 800) {
            $message = 'Délai dépassé : le scan n\'a pas répondu à temps.';
        }

        if ($message === null) {
            return;
        }

        $progress->finish($this->serverId, [
            'success' => false,
            'message' => $message,
            'output' => (string) ($this->scanProgress['output'] ?? ''),
        ]);
        $this->syncScanProgress($progress);
    }

    private function decorateRunningProgress(): void
    {
        if (! is_array($this->scanProgress)) {
            return;
        }

        $status = (string) ($this->scanProgress['status'] ?? '');
        if ($status !== 'running' || (bool) ($this->scanProgress['expects_heartbeat'] ?? false)) {
            return;
        }

        $elapsed = $this->elapsedSeconds(isset($this->scanProgress['started_at']) ? (string) $this->scanProgress['started_at'] : null);
        $base = (int) ($this->scanProgress['progress'] ?? 0);
        if ($elapsed < 3 || $base < 15 || $base >= 90) {
            return;
        }

        $this->scanProgress['progress'] = min(82, $base + intdiv($elapsed, 8));
        $message = (string) ($this->scanProgress['message'] ?? 'Scan en cours…');
        if (! preg_match('/\(\d+s\)/', $message)) {
            $this->scanProgress['message'] = $message.' ('.$elapsed.'s)';
        }
    }

    private function settleScan(SecurityScanProgressService $progress, ServerManager $servers, SecurityAuditService $auditService): void
    {
        if (! is_array($this->scanProgress)) {
            return;
        }

        $status = (string) ($this->scanProgress['status'] ?? '');
        if ($status === 'completed') {
            $message = (string) ($this->scanProgress['message'] ?? 'Scan terminé.');
            $this->scanning = false;
            $this->refreshAudit($auditService, $servers);
            $this->actionOk = true;
            $this->actionMessage = $message;
            $this->dispatch('notify', type: 'success', message: $message);
            $progress->clear((int) $this->serverId);
        } elseif ($status === 'failed') {
            $message = (string) ($this->scanProgress['message'] ?? 'Scan échoué.');
            $this->scanning = false;
            $this->actionOk = false;
            $this->actionMessage = $message;
            $this->dispatch('notify', type: 'danger', message: $message);
            $progress->clear((int) $this->serverId);
        }
    }

    private function elapsedSeconds(?string $iso): int
    {
        if ($iso === null || $iso === '') {
            return 0;
        }

        try {
            return (int) abs(\Illuminate\Support\Carbon::parse($iso)->diffInSeconds(now()));
        } catch (\Throwable) {
            return 0;
        }
    }
}
