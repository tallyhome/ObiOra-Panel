<?php

declare(strict_types=1);

namespace Modules\Nginx\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('Nginx')]
final class NginxIndex extends AbstractInfrastructurePage
{
    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->nginxVhosts();
    }

    public function reload(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $result = $infra->nginxReload();
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    protected function pageTitle(): string
    {
        return 'Nginx';
    }

    protected function infraSlug(): string
    {
        return 'nginx';
    }

    public function render()
    {
        return view('nginx::livewire.nginx-index', [
            'title' => $this->pageTitle(),
            'active' => $this->data['active'] ?? 'unknown',
            'vhosts' => $this->data['vhosts'] ?? [],
        ]);
    }
}
