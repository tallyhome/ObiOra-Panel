<?php

declare(strict_types=1);

namespace Modules\DNS\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('DNS')]
final class DnsIndex extends AbstractInfrastructurePage
{
    public string $zone = '';

    public string $record = '';

    protected function fetch(InfrastructureManager $infra): array
    {
        $status = $infra->dnsStatus();
        $managed = $infra->dnsZones();
        $status['managed'] = $managed['zones'] ?? [];

        return $status;
    }

    public function addZone(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate(['zone' => 'required|string|max:255']);
        $result = $infra->dnsAction('add-zone', $this->zone);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    public function addRecord(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate(['zone' => 'required|string', 'record' => 'required|string|max:255']);
        $result = $infra->dnsAction('add-record', $this->zone, $this->record);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    public function reloadBind(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $result = $infra->dnsReload($this->zone !== '' ? $this->zone : null);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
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
            'managedZones' => $this->data['managed'] ?? [],
        ]);
    }
}
