<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Games\GameServerManager;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            SettingsSeeder::class,
            ModuleSeeder::class,
        ]);

        app(GameServerManager::class)->seedDefaultEggs();
    }
}
