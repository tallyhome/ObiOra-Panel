<?php

declare(strict_types=1);

namespace App\Services\Diagnostics;

use App\Services\System\PrivilegedScriptRunner;
use App\Support\PanelStorageAudit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mesure et supprime les rapports de diagnostic qui ne servent plus.
 * Les agents, leur configuration et le dernier rapport Doctor restent.
 */
final class DiagnosticsDiskService
{
    private const CACHE_KEY = 'diagnostics-disk-audit';

    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
        private readonly PanelStorageAudit $storage,
    ) {}

    /**
     * @return array{available: bool, total_bytes: int, total_human: string, items: list<array{path: string, bytes: int, human: string}>, message: string}
     */
    public function audit(): array
    {
        return Cache::remember(self::CACHE_KEY, 120, fn (): array => $this->readAudit());
    }

    /**
     * @return array{success: bool, message: string, audit: array<string, mixed>}
     */
    public function purge(): array
    {
        $before = $this->readAudit();
        $files = $this->purgeFiles();
        $exports = $this->storage->clearCrashAnalyzerExports();
        $reports = $this->purgeStoredReports();
        Cache::forget(self::CACHE_KEY);
        $after = $this->readAudit();

        $freed = max(0, (int) $before['total_bytes'] - (int) $after['total_bytes']);
        $parts = [];
        if ($files['success']) {
            $parts[] = $this->formatBytes(max($freed, (int) ($files['freed_bytes'] ?? 0))).' de fichiers libérés';
        } else {
            $parts[] = $files['message'];
        }
        if ($exports > 0) {
            $parts[] = $exports.' export(s) Crash Analyzer du panel retirés';
        }
        if ($reports > 0) {
            $parts[] = $reports.' ancien(s) rapport(s) en base retirés';
        }
        if ($parts === []) {
            $parts[] = 'Rien à purger';
        }

        return [
            'success' => $files['success'] || $reports > 0 || $exports > 0,
            'message' => implode('. ', $parts).'. Le dernier rapport Doctor de chaque serveur est conservé.',
            'audit' => $after,
        ];
    }

    /**
     * @return array{available: bool, total_bytes: int, total_human: string, items: list<array{path: string, bytes: int, human: string}>, message: string}
     */
    private function readAudit(): array
    {
        $empty = [
            'available' => false,
            'total_bytes' => 0,
            'total_human' => '0 o',
            'items' => [],
            'message' => PHP_OS_FAMILY === 'Linux'
                ? 'Impossible de mesurer les dossiers de diagnostic.'
                : 'Mesure disque disponible sur le serveur Linux du panel.',
        ];

        if (PHP_OS_FAMILY !== 'Linux') {
            return $empty;
        }

        $script = base_path('agent/scripts/diagnostics-disk-purge.sh');
        if (! is_file($script)) {
            return $empty;
        }

        $result = $this->scripts->run($script, ['audit'], 120);
        $json = $this->extractJson($result->output.$result->errorOutput);
        if ($json === null) {
            $empty['message'] = trim($result->output.$result->errorOutput) ?: $empty['message'];

            return $empty;
        }

        $items = [];
        foreach ($json['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $bytes = (int) ($item['bytes'] ?? 0);
            if ($bytes <= 0) {
                continue;
            }
            $items[] = [
                'path' => (string) ($item['path'] ?? ''),
                'bytes' => $bytes,
                'human' => $this->formatBytes($bytes),
            ];
        }
        usort($items, fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        $total = (int) ($json['total_bytes'] ?? 0);

        return [
            'available' => true,
            'total_bytes' => $total,
            'total_human' => $this->formatBytes($total),
            'items' => $items,
            'message' => '',
        ];
    }

    /**
     * @return array{success: bool, message: string, freed_bytes: int}
     */
    private function purgeFiles(): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return ['success' => true, 'message' => 'Purge des fichiers ignorée hors Linux.', 'freed_bytes' => 0];
        }

        $script = base_path('agent/scripts/diagnostics-disk-purge.sh');
        if (! is_file($script)) {
            return ['success' => false, 'message' => 'Script de purge introuvable.', 'freed_bytes' => 0];
        }

        $result = $this->scripts->run($script, ['purge'], 300);
        $output = trim($result->output.$result->errorOutput);
        $json = $this->extractJson($output);
        $success = $result->successful && str_contains($output, 'OK:purge:');

        return [
            'success' => $success,
            'message' => $success ? 'Fichiers purgés.' : ($output !== '' ? $output : 'Échec de la purge des fichiers.'),
            'freed_bytes' => (int) ($json['freed_bytes'] ?? 0),
        ];
    }

    private function purgeStoredReports(): int
    {
        $deleted = 0;
        $deleted += $this->deleteExceptLatest('diagnostic_reports', 1);
        $deleted += $this->deleteExceptLatest('crash_analyzer_reports', 3);
        $deleted += $this->deleteExceptLatest('crash_hunter_reports', 3);
        $deleted += $this->deleteAll('crash_hunter_snapshots');

        return $deleted;
    }

    private function deleteExceptLatest(string $table, int $keep): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $rows = DB::table($table)->orderByDesc('id')->get(['id', 'server_id']);
        $seen = [];
        $drop = [];
        foreach ($rows as $row) {
            $serverId = (int) $row->server_id;
            $seen[$serverId] = ($seen[$serverId] ?? 0) + 1;
            if ($seen[$serverId] > $keep) {
                $drop[] = (int) $row->id;
            }
        }

        return $this->deleteIds($table, $drop);
    }

    private function deleteAll(string $table): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)->delete();
    }

    /**
     * @param  list<int>  $ids
     */
    private function deleteIds(string $table, array $ids): int
    {
        $deleted = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            $deleted += DB::table($table)->whereIn('id', $chunk)->delete();
        }

        return $deleted;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractJson(string $output): ?array
    {
        if (preg_match('/\{.*\}/s', $output, $matches) !== 1) {
            return null;
        }

        $decoded = json_decode($matches[0], true);

        return is_array($decoded) ? $decoded : null;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' o';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' Ko';
        }
        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 1).' Mo';
        }

        return round($bytes / 1073741824, 2).' Go';
    }
}
