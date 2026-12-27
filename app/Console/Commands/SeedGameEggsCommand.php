<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Games\GameServerManager;
use Illuminate\Console\Command;

final class SeedGameEggsCommand extends Command
{
    protected $signature = 'obiora:seed-game-eggs';

    protected $description = 'Installe les eggs de serveurs de jeu par défaut';

    public function handle(GameServerManager $games): int
    {
        $games->seedDefaultEggs();
        $this->info('Eggs de jeu synchronisés.');

        return self::SUCCESS;
    }
}
