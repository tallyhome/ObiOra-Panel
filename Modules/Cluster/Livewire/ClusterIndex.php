<?php

declare(strict_types=1);

namespace Modules\Cluster\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Models\Server;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('Cluster')]
final class ClusterIndex extends AbstractInfrastructurePage
{
    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->clusterOverview();
    }

    public function promote(int $id, InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $target = Server::query()->findOrFail($id);
        Server::query()->update(['is_master' => false]);
        $target->update(['is_master' => true]);
        $this->refreshData($infra);
        $this->dispatch('notify', type: 'success', message: "Nœud « {$target->name} » promu maître (mettez à jour DNS/IP si besoin).");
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
        return view('cluster::livewire.cluster-index', [
            'title' => $this->pageTitle(),
            'nodes' => $this->data['nodes'] ?? [],
            'count' => $this->data['count'] ?? 0,
        ]);
    }
}
