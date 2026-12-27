<?php

declare(strict_types=1);

namespace Modules\FTP\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use App\Support\AgentSecretFile;
use Livewire\Attributes\Title;

#[Title('FTP')]
final class FtpIndex extends AbstractInfrastructurePage
{
    public string $ftpUser = '';

    public string $ftpPassword = '';

    public string $ftpHome = '/var/www';

    protected function fetch(InfrastructureManager $infra): array
    {
        return array_merge($infra->ftpStatus(), $infra->ftpUsers());
    }

    public function createUser(InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate([
            'ftpUser' => 'required|string|min:2|max:32',
            'ftpPassword' => 'required|string|min:8',
            'ftpHome' => 'required|string|starts_with:/var/www',
        ]);
        $secret = AgentSecretFile::put('ftp', $this->ftpPassword);
        $result = $infra->ftpUser('create', $this->ftpUser, $secret, $this->ftpHome);
        $this->ftpPassword = '';
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    public function deleteUser(string $user, InfrastructureManager $infra): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $result = $infra->ftpUser('delete', $user);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
        $this->refreshData($infra);
    }

    protected function pageTitle(): string
    {
        return 'FTP';
    }

    protected function infraSlug(): string
    {
        return 'ftp';
    }

    public function render()
    {
        return view('ftp::livewire.ftp-index', [
            'title' => $this->pageTitle(),
            'services' => $this->data['services'] ?? [],
            'users' => $this->data['users'] ?? [],
        ]);
    }
}
