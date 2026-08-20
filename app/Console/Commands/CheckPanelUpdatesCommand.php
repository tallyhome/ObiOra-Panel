<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Core\UpdateManager;
use Illuminate\Console\Command;

final class CheckPanelUpdatesCommand extends Command
{
    protected $signature = 'obiora:check-updates';

    protected $description = 'Vérifie les mises à jour panel en arrière-plan (GitHub + git tags) et met le cache à jour';

    public function handle(UpdateManager $updateManager): int
    {
        $status = $updateManager->checkForUpdates(fresh: true);

        $current = (string) ($status['current'] ?? '?');
        $latest = $status['latest'] ?? null;

        if (! empty($status['error'])) {
            $this->warn('Check MAJ : '.(string) $status['error']);

            return self::SUCCESS;
        }

        if ($status['available'] ?? false) {
            $this->info("MAJ disponible : v{$current} → v{$latest}");

            return self::SUCCESS;
        }

        $this->info("Panel à jour (v{$current}).");

        return self::SUCCESS;
    }
}
