<?php

declare(strict_types=1);

namespace Modules\Virtualizor\Livewire;

use App\Models\Setting;
use App\Services\Virtualizor\VirtualizorClient;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Virtualizor')]
final class VirtualizorIndex extends Component
{
    public string $apiUrl = '';

    public string $apiKey = '';

    public string $message = '';

    public string $newHostname = '';

    public string $newRam = '1024';

    public string $newDisk = '20';

    public string $newPassword = '';

    public string $osid = '';

    public string $rebuildOsid = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('modules.view'), 403);

        $row = Setting::query()->where('key', 'virtualizor.api_url')->first();
        $this->apiUrl = is_array($row?->value) ? (string) ($row->value['url'] ?? '') : (string) ($row?->value ?? '');
        $this->apiKey = '';
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);

        $this->validate([
            'apiUrl' => 'nullable|url|max:500',
            'apiKey' => 'nullable|string|max:500',
        ]);

        app(VirtualizorClient::class)->storeApiKey($this->apiUrl, $this->apiKey);
        $this->apiKey = '';

        $this->message = 'Configuration Virtualizor enregistrée.';
        $this->dispatch('notify', type: 'success', message: $this->message);
    }

    public function createVps(VirtualizorClient $client): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $this->validate([
            'newHostname' => 'required|string|max:64',
            'newRam' => 'required|integer|min:256|max:262144',
            'newDisk' => 'required|integer|min:5|max:4096',
            'newPassword' => 'required|string|min:8',
        ]);
        $result = $client->createVps($this->newHostname, (int) $this->newRam, (int) $this->newDisk, $this->newPassword, $this->osid);
        $this->newPassword = '';
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
    }

    public function rebuild(string $vpsId, VirtualizorClient $client): void
    {
        abort_unless(auth()->user()?->can('modules.manage'), 403);
        $result = $client->rebuildVps($vpsId, $this->rebuildOsid);
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
    }

    public function render()
    {
        $client = app(VirtualizorClient::class);

        return view('virtualizor::livewire.virtualizor-index', [
            'vpsList' => $client->listVps(),
            'osTemplates' => $client->listOsTemplates(),
        ]);
    }
}
