<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BackupSchedule;
use App\Services\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class RunScheduledBackupsCommand extends Command
{
    protected $signature = 'obiora:run-backup-schedules';

    protected $description = 'Exécute les sauvegardes planifiées dues';

    public function handle(BackupManager $backups): int
    {
        $due = BackupSchedule::query()->where('is_active', true)->get();
        $ran = 0;

        foreach ($due as $schedule) {
            if (! $schedule->isDue()) {
                continue;
            }

            try {
                $backups->create([
                    'name' => $schedule->name.'-auto',
                    'type' => $schedule->type->value,
                    'target' => $schedule->target,
                ], $schedule->server);

                $schedule->update(['last_run_at' => now()]);
                $ran++;
            } catch (\Throwable $e) {
                Log::warning('Sauvegarde planifiée en échec', [
                    'schedule_id' => $schedule->id,
                    'message' => $e->getMessage(),
                ]);
                $this->error($e->getMessage());
            }
        }

        $this->info("Sauvegardes planifiées exécutées : {$ran}");

        return self::SUCCESS;
    }
}
