<?php

declare(strict_types=1);

namespace App\Services\CrashHunter;

use App\Models\Server;
use App\Models\Setting;
use App\Services\System\PrivilegedScriptRunner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Audit et purge de l'espace disque CrashHunter (/opt/crashhunter/bundles…).
 */
final class CrashHunterDiskService
{
    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
    ) {}

    /**
     * @return array{
     *     available: bool,
     *     path: string,
     *     total_bytes: int,
     *     bundles_bytes: int,
     *     reports_bytes: int,
     *     logs_bytes: int,
     *     data_bytes: int,
     *     bundle_count: int,
     *     report_count: int,
     *     warning: bool,
     *     message: string
     * }
     */
    public function auditLocal(): array
    {
        $fallback = [
            'available' => is_dir('/opt/crashhunter'),
            'path' => '/opt/crashhunter',
            'total_bytes' => 0,
            'bundles_bytes' => 0,
            'reports_bytes' => 0,
            'logs_bytes' => 0,
            'data_bytes' => 0,
            'bundle_count' => 0,
            'report_count' => 0,
            'warning' => false,
            'message' => '',
        ];

        if (PHP_OS_FAMILY !== 'Linux' || ! is_dir('/opt/crashhunter')) {
            $fallback['message'] = 'CrashHunter non installé sur ce serveur panel.';

            return $fallback;
        }

        $script = base_path('agent/scripts/crashhunter-disk-purge.sh');
        if (! is_file($script)) {
            return $this->auditViaPhpFallback();
        }

        $result = $this->scripts->run($script, $this->policyArgs('audit'), 60);
        $output = trim($result->output.$result->errorOutput);
        $json = $this->extractJson($output);

        if ($json === null) {
            Log::warning('CrashHunter disk audit failed', ['output' => $output]);

            return $this->auditViaPhpFallback();
        }

        return $this->normalizeAudit($json);
    }

    /**
     * @return array{success: bool, message: string, audit: array<string, mixed>}
     */
    public function purgeLocal(string $mode = 'keep', int $keep = 3): array
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! is_dir('/opt/crashhunter')) {
            return ['success' => false, 'message' => 'CrashHunter introuvable sur /opt/crashhunter.', 'audit' => $this->auditLocal()];
        }

        $script = base_path('agent/scripts/crashhunter-disk-purge.sh');
        if (! is_file($script)) {
            return ['success' => false, 'message' => 'Script crashhunter-disk-purge.sh manquant.', 'audit' => $this->auditLocal()];
        }

        $args = $mode === 'all'
            ? $this->policyArgs('all', confirm: true)
            : array_merge(['keep', (string) max(0, $keep)], array_slice($this->policyArgs('apply'), 1));
        $result = $this->scripts->run($script, $args, 300);
        $output = trim($result->output.$result->errorOutput);
        $success = $result->successful && str_contains($output, 'OK:');
        $audit = $this->extractJson($output);
        $normalized = $audit !== null ? $this->normalizeAudit($audit) : $this->auditLocal();

        if (! $success) {
            return [
                'success' => false,
                'message' => $output !== '' ? $output : 'Échec purge CrashHunter (sudoers / permissions).',
                'audit' => $normalized,
            ];
        }

        $freedLabel = $this->formatBytes($normalized['total_bytes']);

        return [
            'success' => true,
            'message' => $mode === 'all'
                ? "Bundles et rapports CrashHunter vidés. Espace restant : {$freedLabel}."
                : "Purge OK (gardé {$keep} derniers). CrashHunter utilise maintenant {$freedLabel}.",
            'audit' => $normalized,
        ];
    }

    /**
     * @return array{success: bool, message: string, audit: array<string, mixed>}
     */
    public function preview(): array
    {
        return $this->invoke('preview');
    }

    /**
     * @return array{success: bool, message: string, audit: array<string, mixed>}
     */
    public function apply(): array
    {
        return $this->invoke('apply');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function savePolicy(array $input): void
    {
        $policy = [
            'quota_gb' => max(1, (int) ($input['quota_gb'] ?? 5)),
            'retention_days' => max(1, (int) ($input['retention_days'] ?? 7)),
            'max_bundles' => max(1, (int) ($input['max_bundles'] ?? 3)),
            'spool_ttl_hours' => max(1, (int) ($input['spool_ttl_hours'] ?? 24)),
            'incident_grace_hours' => max(1, (int) ($input['incident_grace_hours'] ?? 24)),
            'auto_apply' => (bool) ($input['auto_apply'] ?? false),
        ];

        Setting::query()->updateOrCreate(
            ['group' => 'crashhunter', 'key' => 'crashhunter.storage'],
            ['value' => $policy, 'is_public' => false],
        );
    }

    /**
     * @return array{quota_gb: int, retention_days: int, max_bundles: int, spool_ttl_hours: int, incident_grace_hours: int, auto_apply: bool}
     */
    public function policy(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config('crash_hunter.storage', []);
        $row = Setting::query()->where('key', 'crashhunter.storage')->first();
        $stored = is_array($row?->value) ? $row->value : [];

        return [
            'quota_gb' => max(1, (int) ($stored['quota_gb'] ?? $defaults['quota_gb'] ?? 5)),
            'retention_days' => max(1, (int) ($stored['retention_days'] ?? $defaults['retention_days'] ?? 7)),
            'max_bundles' => max(1, (int) ($stored['max_bundles'] ?? $defaults['max_bundles'] ?? 3)),
            'spool_ttl_hours' => max(1, (int) ($stored['spool_ttl_hours'] ?? $defaults['spool_ttl_hours'] ?? 24)),
            'incident_grace_hours' => max(1, (int) ($stored['incident_grace_hours'] ?? $defaults['incident_grace_hours'] ?? 24)),
            'auto_apply' => (bool) ($stored['auto_apply'] ?? $defaults['auto_apply'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $audit
     */
    public function rememberAlert(array $audit): void
    {
        $level = $audit['alert_level'] ?? null;
        $previous = Cache::get('crashhunter.storage.alert_level');
        if ($level === null) {
            Cache::forget('crashhunter.storage.alert_level');

            return;
        }
        if ((int) $previous === (int) $level) {
            return;
        }
        Cache::put('crashhunter.storage.alert_level', (int) $level, now()->addDay());
        Log::warning('CrashHunter stockage', [
            'alert_level' => (int) $level,
            'usage_percent' => $audit['usage_percent'] ?? null,
            'total_bytes' => $audit['total_bytes'] ?? null,
            'quota_bytes' => $audit['quota_bytes'] ?? null,
        ]);
    }

    /**
     * Uniquement pour serveur panel local / master.
     */
    public function isLocalHunterServer(Server $server): bool
    {
        return (bool) $server->is_master || $server->type->value === 'local';
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function normalizeAudit(array $json): array
    {
        $total = (int) ($json['total_bytes'] ?? 0);
        $bundles = (int) ($json['bundles_bytes'] ?? 0);
        $reports = (int) ($json['reports_bytes'] ?? 0);
        $spool = (int) ($json['spool_bytes'] ?? 0);
        $incidents = (int) ($json['incidents_bytes'] ?? 0);
        $quota = (int) ($json['quota_bytes'] ?? 0);
        if ($quota <= 0) {
            $quota = max(1, (int) config('crash_hunter.storage.quota_gb', 5)) * 1073741824;
        }
        $percent = (float) ($json['usage_percent'] ?? ($quota > 0 ? round(($total / $quota) * 100, 1) : 0));
        $alert = $json['alert_level'] ?? $this->alertLevel($percent);
        $warning = $alert !== null;

        return [
            'available' => true,
            'path' => (string) ($json['path'] ?? '/opt/crashhunter'),
            'total_bytes' => $total,
            'bundles_bytes' => $bundles,
            'reports_bytes' => $reports,
            'logs_bytes' => (int) ($json['logs_bytes'] ?? 0),
            'data_bytes' => (int) ($json['data_bytes'] ?? 0),
            'spool_bytes' => $spool,
            'incidents_bytes' => $incidents,
            'bundle_count' => (int) ($json['bundle_count'] ?? 0),
            'report_count' => (int) ($json['report_count'] ?? 0),
            'spool_count' => (int) ($json['spool_count'] ?? 0),
            'incident_count' => (int) ($json['incident_count'] ?? 0),
            'quota_bytes' => $quota,
            'usage_percent' => $percent,
            'alert_level' => $alert,
            'candidates' => is_array($json['candidates'] ?? null) ? $json['candidates'] : [],
            'candidate_count' => (int) ($json['candidate_count'] ?? 0),
            'candidate_bytes' => (int) ($json['candidate_bytes'] ?? 0),
            'candidates_truncated' => (bool) ($json['candidates_truncated'] ?? false),
            'last_cleanup' => is_array($json['last_cleanup'] ?? null) ? $json['last_cleanup'] : null,
            'dry_run' => (bool) ($json['dry_run'] ?? false),
            'warning' => $warning,
            'message' => $warning
                ? 'CrashHunter utilise '.$percent.' % du quota (seuil '.$alert.' %).'
                : '',
            'total_human' => $this->formatBytes($total),
            'bundles_human' => $this->formatBytes($bundles),
            'reports_human' => $this->formatBytes($reports),
            'spool_human' => $this->formatBytes($spool),
            'incidents_human' => $this->formatBytes($incidents),
            'quota_human' => $this->formatBytes($quota),
            'candidate_human' => $this->formatBytes((int) ($json['candidate_bytes'] ?? 0)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditViaPhpFallback(): array
    {
        $base = '/opt/crashhunter';
        $paths = [
            'bundles' => $base.'/bundles',
            'reports' => $base.'/reports',
            'logs' => $base.'/logs',
            'data' => $base.'/data',
        ];
        $sizes = [];
        foreach ($paths as $key => $path) {
            $sizes[$key] = is_dir($path) ? $this->directorySize($path) : 0;
        }
        $total = is_dir($base) ? $this->directorySize($base) : 0;
        $bundleCount = is_dir($paths['bundles']) ? max(0, count(glob($paths['bundles'].'/*', GLOB_ONLYDIR) ?: [])) : 0;
        $reportCount = is_dir($paths['reports']) ? max(0, count(glob($paths['reports'].'/*', GLOB_ONLYDIR) ?: [])) : 0;

        return $this->normalizeAudit([
            'path' => $base,
            'total_bytes' => $total,
            'bundles_bytes' => $sizes['bundles'],
            'reports_bytes' => $sizes['reports'],
            'logs_bytes' => $sizes['logs'],
            'data_bytes' => $sizes['data'],
            'bundle_count' => $bundleCount,
            'report_count' => $reportCount,
        ]);
    }

    private function directorySize(string $path): int
    {
        $bytes = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $bytes += $file->getSize();
                }
            }
        } catch (\Throwable) {
            return 0;
        }

        return $bytes;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractJson(string $output): ?array
    {
        foreach (array_reverse(preg_split('/\r\n|\r|\n/', $output) ?: []) as $line) {
            $line = trim($line);
            if ($line !== '' && str_starts_with($line, '{')) {
                try {
                    /** @var array<string, mixed> $decoded */
                    $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

                    return $decoded;
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }

    public function alertLevel(float $percent): ?int
    {
        if ($percent >= 95) {
            return 95;
        }
        if ($percent >= 85) {
            return 85;
        }
        if ($percent >= 70) {
            return 70;
        }

        return null;
    }

    /**
     * @return array{success: bool, message: string, audit: array<string, mixed>}
     */
    private function invoke(string $action): array
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! is_dir('/opt/crashhunter')) {
            return ['success' => false, 'message' => 'CrashHunter introuvable sur /opt/crashhunter.', 'audit' => $this->auditLocal()];
        }

        $script = base_path('agent/scripts/crashhunter-disk-purge.sh');
        $result = $this->scripts->run($script, $this->policyArgs($action), 300);
        $output = trim($result->output.$result->errorOutput);
        $success = $result->successful && str_contains($output, 'OK:');
        $json = $this->extractJson($output);
        $audit = $json !== null ? $this->normalizeAudit($json) : $this->auditLocal();

        return [
            'success' => $success,
            'message' => $success
                ? ($action === 'preview'
                    ? 'Simulation : '.$audit['candidate_count'].' élément(s), '.$audit['candidate_human'].' libérables.'
                    : 'Nettoyage appliqué. CrashHunter utilise '.$audit['total_human'].'.')
                : ($output !== '' ? $output : 'Échec de la commande stockage CrashHunter.'),
            'audit' => $audit,
        ];
    }

    /**
     * @return list<string>
     */
    private function policyArgs(string $action, bool $confirm = false): array
    {
        $policy = $this->policy();
        $args = [
            $action,
            '--quota', (string) ($policy['quota_gb'] * 1073741824),
            '--retention-days', (string) $policy['retention_days'],
            '--max-bundles', (string) $policy['max_bundles'],
            '--spool-ttl', (string) $policy['spool_ttl_hours'],
            '--incident-grace', (string) $policy['incident_grace_hours'],
        ];
        if ($confirm || $action === 'all') {
            $args[] = '--confirm';
        }

        return $args;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 1).' Go';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 0).' Mo';
        }

        return number_format(max(0, $bytes) / 1024, 0).' Ko';
    }
}
