<?php

declare(strict_types=1);

namespace Modules\Backup\Livewire;

use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Services\Backup\BackupManager;
use App\Services\Core\ServerManager;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Sauvegardes')]
final class BackupList extends Component
{
    /** @var Collection<int, Backup> */
    public $backups;

    public string $serverName = '';

    public string $scheduleName = 'nightly';

    public string $scheduleType = 'database';

    public string $scheduleFrequency = 'daily';

    public string $scheduleHour = '3';

    public function mount(BackupManager $backupManager, ServerManager $serverManager): void
    {
        $this->loadBackups($backupManager, $serverManager);
    }

    #[On('server-changed')]
    public function onServerChanged(BackupManager $backupManager, ServerManager $serverManager): void
    {
        $this->loadBackups($backupManager, $serverManager);
    }

    public function delete(int $backupId, BackupManager $backupManager): void
    {
        $backup = Backup::query()->findOrFail($backupId);

        try {
            $backupManager->delete($backup);
            session()->flash('success', "Sauvegarde « {$backup->name} » supprimée.");
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('notify', type: 'danger', message: $e->getMessage());
        }

        $this->loadBackups($backupManager, app(ServerManager::class));
    }

    public function saveSchedule(ServerManager $serverManager): void
    {
        abort_unless(auth()->user()?->can('backups.manage'), 403);
        $server = $serverManager->getCurrentServer();
        abort_if($server === null, 422);

        $this->validate([
            'scheduleName' => 'required|string|max:64|regex:/^[a-zA-Z0-9_-]+$/',
            'scheduleType' => 'required|in:database,files,full',
            'scheduleFrequency' => 'required|in:daily,weekly',
            'scheduleHour' => 'required|integer|min:0|max:23',
        ]);

        BackupSchedule::query()->create([
            'server_id' => $server->id,
            'name' => $this->scheduleName,
            'type' => $this->scheduleType,
            'frequency' => $this->scheduleFrequency,
            'hour' => (int) $this->scheduleHour,
            'is_active' => true,
        ]);

        $this->dispatch('notify', type: 'success', message: 'Planification enregistrée.');
    }

    public function deleteSchedule(int $id): void
    {
        abort_unless(auth()->user()?->can('backups.manage'), 403);
        BackupSchedule::query()->whereKey($id)->delete();
    }

    private function loadBackups(BackupManager $backupManager, ServerManager $serverManager): void
    {
        $server = $serverManager->getCurrentServer();
        $this->serverName = $server?->name ?? 'Aucun';
        $this->backups = $backupManager->forServer($server);
    }

    public function render()
    {
        $server = app(ServerManager::class)->getCurrentServer();

        return view('backup::livewire.backup-list', [
            'schedules' => $server
                ? BackupSchedule::query()->where('server_id', $server->id)->orderBy('hour')->get()
                : collect(),
        ]);
    }
}
