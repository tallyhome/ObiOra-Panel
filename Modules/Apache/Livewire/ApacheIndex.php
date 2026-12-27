<?php

declare(strict_types=1);

namespace Modules\Apache\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('Apache')]
final class ApacheIndex extends AbstractInfrastructurePage
{
    public string $vhostDomain = '';

    public string $vhostRoot = '';

    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->apacheStatus();
    }

    public function saveVhost(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate([
            'vhostDomain' => 'required|string|max:255',
            'vhostRoot' => 'nullable|string|starts_with:/var/www',
        ]);
        $write = $infra->apacheVhost('write', $this->vhostDomain, $this->vhostRoot);
        $enable = $infra->apacheVhost('enable', $this->vhostDomain);
        $ok = $write['success'] && $enable['success'];
        $this->dispatch('notify', type: $ok ? 'success' : 'danger', message: $ok ? 'Vhost Apache enregistré.' : $write['message']);
        $this->refreshData($infra);
    }

    protected function pageTitle(): string
    {
        return 'Apache';
    }

    protected function infraSlug(): string
    {
        return 'apache';
    }

    public function render()
    {
        return view('apache::livewire.apache-index', [
            'title' => $this->pageTitle(),
            'active' => $this->data['active'] ?? 'unknown',
            'vhosts' => $this->data['vhosts'] ?? [],
        ]);
    }
}
