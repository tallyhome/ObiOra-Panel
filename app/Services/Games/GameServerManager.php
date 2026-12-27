<?php

declare(strict_types=1);

namespace App\Services\Games;

use App\Models\GameAllocation;
use App\Models\GameEgg;
use App\Models\GameServer;
use App\Models\Server;
use App\Services\System\PrivilegedScriptRunner;
use App\Support\AgentSecretFile;
use InvalidArgumentException;

final class GameServerManager
{
    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
    ) {}

    public function seedDefaultEggs(): void
    {
        foreach ($this->defaultEggs() as $egg) {
            GameEgg::query()->updateOrCreate(
                ['slug' => $egg['slug']],
                $egg,
            );
        }
    }

    public function createAllocation(Server $server, string $ip, int $port): GameAllocation
    {
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Port invalide.');
        }

        return GameAllocation::query()->create([
            'server_id' => $server->id,
            'ip' => $ip !== '' ? $ip : '0.0.0.0',
            'port' => $port,
        ]);
    }

    /**
     * @param  array{name: string, egg_id: int, allocation_id: int, memory_mb?: int}  $data
     */
    public function createServer(Server $host, array $data): GameServer
    {
        $egg = GameEgg::query()->findOrFail((int) $data['egg_id']);
        $allocation = GameAllocation::query()->findOrFail((int) $data['allocation_id']);

        if ($allocation->assigned_game_server_id) {
            throw new InvalidArgumentException('Allocation déjà utilisée.');
        }

        $memory = max(256, (int) ($data['memory_mb'] ?? 2048));
        $container = 'obiora-game-'.preg_replace('/[^a-z0-9-]/', '', strtolower((string) $data['name'])).'-'.substr(bin2hex(random_bytes(3)), 0, 6);

        $game = GameServer::query()->create([
            'server_id' => $host->id,
            'game_egg_id' => $egg->id,
            'game_allocation_id' => $allocation->id,
            'name' => trim((string) $data['name']),
            'container_name' => $container,
            'status' => 'stopped',
            'memory_mb' => $memory,
            'env' => is_array($data['env'] ?? null) ? $data['env'] : ($egg->env ?? []),
        ]);

        $allocation->update(['assigned_game_server_id' => $game->id]);

        $this->runAction($game, 'create');

        return $game->fresh() ?? $game;
    }

    public function start(GameServer $game): void
    {
        $this->runAction($game, 'start');
        $game->update(['status' => 'running']);
    }

    public function stop(GameServer $game): void
    {
        $this->runAction($game, 'stop');
        $game->update(['status' => 'stopped']);
    }

    public function delete(GameServer $game): void
    {
        $this->runAction($game, 'delete');
        $game->allocation?->update(['assigned_game_server_id' => null]);
        $game->delete();
    }

    public function logs(GameServer $game): string
    {
        return $this->runAction($game, 'logs');
    }

    public function backup(GameServer $game): string
    {
        return $this->runAction($game, 'backup');
    }

    public function reinstall(GameServer $game): string
    {
        $out = $this->runAction($game, 'reinstall');
        $game->update(['status' => 'running']);

        return $out;
    }

    public function provisionSftp(GameServer $game): string
    {
        return $this->runAction($game, 'sftp');
    }

    public function sendCommand(GameServer $game, string $command): string
    {
        $command = trim($command);
        if ($command === '' || strlen($command) > 400) {
            throw new InvalidArgumentException('Commande invalide.');
        }
        $file = AgentSecretFile::put('game-cmd', $command);

        return $this->runAction($game, 'exec', $file);
    }

    /**
     * @return array<string, mixed>
     */
    public function wingsStatus(): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return ['installed' => false, 'active' => 'dev', 'containers' => 0];
        }
        $result = $this->scripts->run(base_path('agent/scripts/obiora-wings.sh'), ['status']);
        $output = trim($result->output);
        if (! str_starts_with($output, 'OK:')) {
            return ['installed' => false, 'active' => 'unknown', 'containers' => 0];
        }
        $decoded = json_decode(substr($output, 3), true);

        return is_array($decoded) ? $decoded : ['installed' => false, 'active' => 'unknown', 'containers' => 0];
    }

    public function wingsInstall(): string
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return 'OK:dev';
        }
        $result = $this->scripts->run(base_path('agent/scripts/obiora-wings.sh'), ['install']);
        $output = trim($result->output.$result->errorOutput);
        if (! str_starts_with($output, 'OK:')) {
            throw new InvalidArgumentException($output !== '' ? $output : 'Échec installation Wings.');
        }

        return $output;
    }

    /**
     * @param  array<string, string>  $env
     */
    public function updateEnv(GameServer $game, array $env): void
    {
        $clean = [];
        foreach ($env as $key => $value) {
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', (string) $key)) {
                $clean[(string) $key] = (string) $value;
            }
        }
        $game->update(['env' => $clean]);
    }

    private function runAction(GameServer $game, string $action, ?string $extra = null): string
    {
        $game->loadMissing(['egg', 'allocation']);

        if (PHP_OS_FAMILY !== 'Linux') {
            return 'OK:dev';
        }

        $envLines = '';
        foreach ($game->env ?? [] as $key => $value) {
            $envLines .= $key.'='.$value."\n";
        }

        $args = [
            $action,
            (string) $game->container_name,
            (string) ($game->egg?->docker_image ?? ''),
            (string) ($game->allocation?->port ?? $game->egg?->default_port ?? 25565),
            (string) $game->memory_mb,
            base64_encode($envLines),
        ];
        if ($extra !== null) {
            $args[] = $extra;
        }

        $result = $this->scripts->run(base_path('agent/scripts/game-server.sh'), $args, 180);
        $output = trim($result->output.$result->errorOutput);

        if (! str_starts_with($output, 'OK:') && ! in_array($action, ['delete', 'logs', 'exec'], true)) {
            throw new InvalidArgumentException($output !== '' ? $output : "Échec {$action} serveur de jeu.");
        }

        return $output;
    }

    /**
     * @return list<array{slug: string, name: string, docker_image: string, default_port: int, env: array<string, string>, description: string, is_active: bool}>
     */
    public function defaultEggs(): array
    {
        return [
            [
                'slug' => 'minecraft-paper',
                'name' => 'Minecraft Paper',
                'docker_image' => 'itzg/minecraft-server:java21',
                'default_port' => 25565,
                'env' => ['EULA' => 'TRUE', 'TYPE' => 'PAPER'],
                'description' => 'Minecraft Java (Paper) — allocation TCP 25565',
                'is_active' => true,
            ],
            [
                'slug' => 'minecraft-vanilla',
                'name' => 'Minecraft Vanilla',
                'docker_image' => 'itzg/minecraft-server:java21',
                'default_port' => 25565,
                'env' => ['EULA' => 'TRUE', 'TYPE' => 'VANILLA'],
                'description' => 'Minecraft Java vanilla',
                'is_active' => true,
            ],
            [
                'slug' => 'rust',
                'name' => 'Rust',
                'docker_image' => 'didstopia/rust-server:latest',
                'default_port' => 28015,
                'env' => [],
                'description' => 'Serveur Rust dédié',
                'is_active' => true,
            ],
            [
                'slug' => 'valheim',
                'name' => 'Valheim',
                'docker_image' => 'lloesche/valheim-server:latest',
                'default_port' => 2456,
                'env' => ['SERVER_NAME' => 'ObiOra'],
                'description' => 'Valheim dédié',
                'is_active' => true,
            ],
            [
                'slug' => 'palworld',
                'name' => 'Palworld',
                'docker_image' => 'thijsvanloef/palworld-server-docker:latest',
                'default_port' => 8211,
                'env' => [],
                'description' => 'Palworld dédié',
                'is_active' => true,
            ],
            [
                'slug' => 'terraria',
                'name' => 'Terraria',
                'docker_image' => 'ryshe/terraria:latest',
                'default_port' => 7777,
                'env' => [],
                'description' => 'Terraria dédié',
                'is_active' => true,
            ],
        ];
    }
}
