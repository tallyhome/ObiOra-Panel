<?php

declare(strict_types=1);

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;

final class SecurityScanProgressService
{
    private const TTL_SECONDS = 900;

    public function queue(int $serverId): void
    {
        $this->store($serverId, [
            'status' => 'queued',
            'progress' => 5,
            'message' => 'Mise en file du scan sécurité…',
            'output' => '',
            'started_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'finished_at' => null,
            'expects_heartbeat' => false,
        ]);
    }

    public function start(int $serverId): void
    {
        $current = $this->get($serverId) ?? [];
        $this->store($serverId, [
            'status' => 'running',
            'progress' => 5,
            'message' => 'Préparation du scan sécurité…',
            'output' => '',
            'started_at' => $current['started_at'] ?? now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'finished_at' => null,
            'expects_heartbeat' => false,
        ]);
    }

    public function update(int $serverId, int $progress, string $message, ?string $output = null): void
    {
        $current = $this->get($serverId) ?? [];
        if (in_array($current['status'] ?? '', ['completed', 'failed'], true)) {
            return;
        }

        $this->store($serverId, [
            'status' => 'running',
            'progress' => min(99, max((int) ($current['progress'] ?? 0), $progress)),
            'message' => $message,
            'output' => $output ?? ($current['output'] ?? ''),
            'started_at' => $current['started_at'] ?? now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'finished_at' => null,
            'expects_heartbeat' => (bool) ($current['expects_heartbeat'] ?? false),
        ]);
    }

    public function heartbeat(int $serverId, int $progress, string $message): void
    {
        $current = $this->get($serverId) ?? [];
        if (in_array($current['status'] ?? '', ['completed', 'failed'], true)) {
            return;
        }

        $this->store($serverId, [
            'status' => 'running',
            'progress' => min(99, max((int) ($current['progress'] ?? 0), $progress)),
            'message' => $message,
            'output' => $current['output'] ?? '',
            'started_at' => $current['started_at'] ?? now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'finished_at' => null,
            'expects_heartbeat' => true,
        ]);
    }

    /**
     * @param  array{success: bool, message: string, output: string}  $result
     */
    public function finish(int $serverId, array $result): void
    {
        $current = $this->get($serverId) ?? [];
        $this->store($serverId, [
            'status' => $result['success'] ? 'completed' : 'failed',
            'progress' => 100,
            'message' => $result['message'],
            'output' => $result['output'] ?? '',
            'started_at' => $current['started_at'] ?? now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'finished_at' => now()->toIso8601String(),
            'expects_heartbeat' => false,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $serverId): ?array
    {
        $state = Cache::get($this->key($serverId));

        return is_array($state) ? $state : null;
    }

    public function clear(int $serverId): void
    {
        Cache::forget($this->key($serverId));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function store(int $serverId, array $state): void
    {
        Cache::put($this->key($serverId), $state, self::TTL_SECONDS);
    }

    private function key(int $serverId): string
    {
        return 'security_scan_progress:'.$serverId;
    }
}
