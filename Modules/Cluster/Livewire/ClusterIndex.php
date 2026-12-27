<?php

declare(strict_types=1);

namespace Modules\Cluster\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Models\Server;
use App\Models\Setting;
use App\Services\Infrastructure\InfrastructureManager;
use App\Support\PanelLocalTarget;
use Livewire\Attributes\Title;

#[Title('Cluster')]
final class ClusterIndex extends AbstractInfrastructurePage
{
    public string $vip = '';

    public string $iface = 'eth0';

    public string $peers = '';

    public string $authPass = '';

    public function mount(InfrastructureManager $infra): void
    {
        parent::mount($infra);
        $row = Setting::query()->where('key', 'cluster.keepalived')->first();
        $val = is_array($row?->value) ? $row->value : [];
        $this->vip = (string) ($val['vip'] ?? '');
        $this->iface = (string) ($val['iface'] ?? 'eth0');
        $this->peers = (string) ($val['peers'] ?? '');
    }

    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->clusterOverview();
    }

    public function installKeepalived(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $result = $infra->keepalivedInstall();
        $this->refreshData($infra);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
    }

    public function saveHa(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate([
            'vip' => 'required|ipv4',
            'iface' => 'required|string|max:32',
            'peers' => 'nullable|string|max:500',
            'authPass' => 'nullable|string|max:8',
        ]);
        Setting::query()->updateOrCreate(
            ['group' => 'cluster', 'key' => 'cluster.keepalived'],
            ['value' => ['vip' => $this->vip, 'iface' => $this->iface, 'peers' => $this->peers], 'is_public' => false],
        );
        $master = Server::query()->where('is_master', true)->first();
        $role = $master !== null && (
            $master->type->value === 'local'
            || in_array((string) $master->ip_address, PanelLocalTarget::localAddresses(), true)
            || PanelLocalTarget::isLocalHost((string) $master->ip_address)
        ) ? 'MASTER' : 'BACKUP';
        $result = $infra->keepalivedConfigure($this->vip, $this->iface, $this->authPass, $this->peers, $role);
        $this->authPass = '';
        $this->refreshData($infra);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
    }

    public function promote(int $id, InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $target = Server::query()->findOrFail($id);
        Server::query()->update(['is_master' => false]);
        $target->update(['is_master' => true]);
        $ha = $infra->keepalivedPromote($target);
        $this->refreshData($infra);
        $msg = "Nœud « {$target->name} » promu maître.";
        if ($ha['success']) {
            $msg .= ' Keepalived : '.$ha['message'];
        } else {
            $msg .= ' Keepalived : '.$ha['message'];
        }
        $this->dispatch('notify', type: $ha['success'] ? 'success' : 'warning', message: $msg);
    }

    protected function pageTitle(): string
    {
        return 'Cluster / flotte';
    }

    protected function infraSlug(): string
    {
        return 'cluster';
    }

    public function render()
    {
        $ka = $this->data['keepalived'] ?? [];

        return view('cluster::livewire.cluster-index', [
            'title' => $this->pageTitle(),
            'nodes' => $this->data['nodes'] ?? [],
            'count' => $this->data['count'] ?? 0,
            'keepalived' => $ka,
        ]);
    }
}
