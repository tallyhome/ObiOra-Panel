<?php

declare(strict_types=1);

namespace Modules\SSL\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('SSL / TLS')]
final class SslIndex extends AbstractInfrastructurePage
{
    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->sslCertificates();
    }

    public string $issueDomain = '';

    public string $issueEmail = '';

    public function issue(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate([
            'issueDomain' => 'required|string|max:255',
            'issueEmail' => 'required|email',
        ]);
        $result = $infra->sslIssue($this->issueDomain, $this->issueEmail);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    public function renew(?string $domain, InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $result = $infra->sslRenew($domain ?: null);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    protected function pageTitle(): string
    {
        return 'SSL / TLS';
    }

    protected function infraSlug(): string
    {
        return 'ssl';
    }

    public function render()
    {
        $certs = $this->data['certificates'] ?? [];

        if (! is_array($certs) || $certs === []) {
            $certs = array_is_list($this->data) ? $this->data : [];
        }

        return view('ssl::livewire.ssl-index', [
            'title' => $this->pageTitle(),
            'certificates' => $certs,
        ]);
    }
}
