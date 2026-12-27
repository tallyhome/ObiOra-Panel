<?php

declare(strict_types=1);

namespace Modules\PHP\Livewire;

use App\Livewire\Infrastructure\AbstractInfrastructurePage;
use App\Services\Infrastructure\InfrastructureManager;
use Livewire\Attributes\Title;

#[Title('PHP')]
final class PhpIndex extends AbstractInfrastructurePage
{
    protected function fetch(InfrastructureManager $infra): array
    {
        return $infra->phpVersions();
    }

    protected function pageTitle(): string
    {
        return 'PHP';
    }

    protected function infraSlug(): string
    {
        return 'php';
    }

    public function render()
    {
        return view('php::livewire.php-index', [
            'title' => $this->pageTitle(),
            'versions' => $this->data['versions'] ?? [],
            'default' => $this->data['default'] ?? null,
        ]);
    }
}
