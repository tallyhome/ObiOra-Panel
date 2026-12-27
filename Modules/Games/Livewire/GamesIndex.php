<?php

declare(strict_types=1);

namespace Modules\Games\Livewire;

use App\Models\GameAllocation;
use App\Models\GameEgg;
use App\Models\GameServer;
use App\Services\Core\ServerManager;
use App\Services\Games\GameServerManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Serveurs de jeu')]
final class GamesIndex extends Component
{
    public string $allocIp = '0.0.0.0';

    public string $allocPort = '25565';

    public string $serverName = '';

    public string $eggId = '';

    public string $allocationId = '';

    public string $memoryMb = '2048';

    public function mount(GameServerManager $games): void
    {
        abort_unless(auth()->user()?->can('games.view'), 403);
        $games->seedDefaultEggs();
    }

    public function addAllocation(GameServerManager $games, ServerManager $servers): void
    {
        abort_unless(auth()->user()?->can('games.manage'), 403);
        $server = $servers->getCurrentServer();
        abort_if($server === null, 422);
        $this->validate([
            'allocIp' => 'required|string|max:45',
            'allocPort' => 'required|integer|min:1|max:65535',
        ]);
        $games->createAllocation($server, $this->allocIp, (int) $this->allocPort);
        $this->dispatch('notify', type: 'success', message: 'Allocation ajoutée.');
    }

    public function createServer(GameServerManager $games, ServerManager $servers): void
    {
        abort_unless(auth()->user()?->can('games.manage'), 403);
        $server = $servers->getCurrentServer();
        abort_if($server === null, 422);
        $this->validate([
            'serverName' => 'required|string|max:64',
            'eggId' => 'required|integer',
            'allocationId' => 'required|integer',
            'memoryMb' => 'required|integer|min:256|max:65536',
        ]);
        $games->createServer($server, [
            'name' => $this->serverName,
            'egg_id' => (int) $this->eggId,
            'allocation_id' => (int) $this->allocationId,
            'memory_mb' => (int) $this->memoryMb,
        ]);
        $this->serverName = '';
        $this->dispatch('notify', type: 'success', message: 'Serveur de jeu créé.');
    }

    public function start(int $id, GameServerManager $games): void
    {
        abort_unless(auth()->user()?->can('games.manage'), 403);
        $games->start(GameServer::query()->findOrFail($id));
        $this->dispatch('notify', type: 'success', message: 'Démarrage demandé.');
    }

    public function stop(int $id, GameServerManager $games): void
    {
        abort_unless(auth()->user()?->can('games.manage'), 403);
        $games->stop(GameServer::query()->findOrFail($id));
        $this->dispatch('notify', type: 'info', message: 'Arrêt demandé.');
    }

    public function deleteServer(int $id, GameServerManager $games): void
    {
        abort_unless(auth()->user()?->can('games.manage'), 403);
        $games->delete(GameServer::query()->findOrFail($id));
        $this->dispatch('notify', type: 'success', message: 'Serveur supprimé.');
    }

    public function render(ServerManager $servers)
    {
        $server = $servers->getCurrentServer();

        return view('games::livewire.games-index', [
            'eggs' => GameEgg::query()->where('is_active', true)->orderBy('name')->get(),
            'allocations' => $server
                ? GameAllocation::query()->where('server_id', $server->id)->orderBy('port')->get()
                : collect(),
            'gameServers' => $server
                ? GameServer::query()->where('server_id', $server->id)->with(['egg', 'allocation'])->latest()->get()
                : collect(),
        ]);
    }
}
