<?php

declare(strict_types=1);

namespace Modules\Cluster\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('Cluster')]
final class ClusterIndex extends AbstractInfrastructurePage
{
    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->clusterOverview();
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
