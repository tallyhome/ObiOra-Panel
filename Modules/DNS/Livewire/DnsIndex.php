<?php

declare(strict_types=1);

namespace Modules\DNS\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('DNS')]
final class DnsIndex extends AbstractInfrastructurePage
{
    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->dnsStatus();
    }

    protected function pageTitle(): string
    {
        return 'DNS';
    }

    protected function infraSlug(): string
    {
        return 'dns';
    }

    public function render()
    {
        return view('dns::livewire.dns-index', [
            'title' => $this->pageTitle(),
            'backend' => $this->data['backend'] ?? 'none',
            'running' => (bool) ($this->data['running'] ?? false),
            'zones' => $this->data['zones'] ?? [],
        ]);
    }
}
