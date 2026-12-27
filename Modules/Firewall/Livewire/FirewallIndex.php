<?php

declare(strict_types=1);

namespace Modules\Firewall\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('Firewall')]
final class FirewallIndex extends AbstractInfrastructurePage
{
    public string $portAction = 'open';

    public string $portNumber = '10000';

    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->firewallStatus();
    }

    public function applyPort(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $this->validate([
            'portAction' => 'in:open,close',
            'portNumber' => 'required|integer|min:1|max:65535',
        ]);

        $result = $infra->firewallPort($this->portAction, (int) $this->portNumber);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    protected function pageTitle(): string
    {
        return 'Firewall';
    }

    protected function infraSlug(): string
    {
        return 'firewall';
    }

    public function render()
    {
        return view('firewall::livewire.firewall-index', [
            'title' => $this->pageTitle(),
            'backend' => $this->data['backend'] ?? 'none',
            'enabled' => (bool) ($this->data['enabled'] ?? false),
            'rules' => $this->data['rules'] ?? [],
        ]);
    }
}
