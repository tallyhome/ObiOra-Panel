<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\Server;
use App\Services\Core\ServerManager;
use App\Services\System\PrivilegedScriptRunner;
use Illuminate\Support\Str;
use Throwable;

/**
 * Déclenche un scan sécurité Doctor sur le serveur panel ou distant.
 */
final class SecurityScanTriggerService
{
    private const SCRIPT_TIMEOUT_SECONDS = 720;

    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
        private readonly ServerManager $servers,
        private readonly SecurityScanProgressService $progress,
    ) {}

    /**
     * @return array{success: bool, message: string, output: string}
     */
    public function trigger(Server $server): array
    {
        $this->progress->start($server->id);
        $this->progress->update($server->id, 15, 'Connexion au serveur et vérification de l\'agent Doctor…');

        try {
            $result = $server->is_master || $server->type->value === 'local'
                ? $this->triggerLocal($server)
                : $this->triggerRemote($server);
        } catch (Throwable $e) {
            $result = [
                'success' => false,
                'message' => 'Scan interrompu : '.$e->getMessage(),
                'output' => '',
            ];
        }

        $this->progress->finish($server->id, $result);

        return $result;
    }

    /**
     * @return array{success: bool, message: string, output: string}
     */
    private function triggerLocal(Server $server): array
    {
        $scanScript = base_path('agent/scripts/run-security-scan.sh');

        if (! is_file($scanScript)) {
            $this->progress->update($server->id, 40, 'Lancement du service obiora-doctor-agent…');
            $result = $this->scripts->runCommand('systemctl start obiora-doctor-agent.service', 180);
            $output = trim($result->output.$result->errorOutput);

            return [
                'success' => $result->successful,
                'message' => $result->successful ? 'Scan Doctor lancé.' : 'Échec lancement scan.',
                'output' => $output,
            ];
        }

        $panelUrl = rtrim((string) config('app.url'), '/');
        $token = (string) ($server->agent_token ?? '');

        if ($panelUrl === '' || $token === '') {
            return [
                'success' => false,
                'message' => 'Configuration incomplète (APP_URL ou token agent manquant sur le serveur).',
                'output' => 'Vérifiez Paramètres panel et la fiche serveur (token agent).',
            ];
        }

        $this->progress->update($server->id, 35, 'Exécution du scan Doctor (SSH, pare-feu, rootkits)…');

        $lastLine = '';
        $result = $this->scripts->run($scanScript, [
            '__obiora_env',
            '3',
            'OBIORA_PANEL_URL='.base64_encode($panelUrl),
            'OBIORA_SERVER_ID='.base64_encode((string) $server->id),
            'OBIORA_AGENT_TOKEN='.base64_encode($token),
        ], self::SCRIPT_TIMEOUT_SECONDS, [], function (float $elapsed, string $stdout, string $stderr) use ($server, &$lastLine): void {
            if (preg_match('/PROGRESS:\s*(.+)/', $stderr.$stdout, $matches) === 1) {
                $lastLine = trim($matches[1]);
            }
            $seconds = max(0, (int) $elapsed);
            $detail = $lastLine !== '' ? Str::limit($lastLine, 120) : 'SSH, pare-feu, rootkits';
            $this->progress->heartbeat(
                $server->id,
                min(82, 36 + intdiv($seconds, 8)),
                'Analyse en cours ('.$seconds.'s) — '.$detail,
            );
        });

        $this->progress->update($server->id, 85, 'Analyse des résultats et envoi du rapport Doctor…');
        $output = trim($result->output.$result->errorOutput);
        $success = $result->successful && str_contains($output, 'OK:');

        return [
            'success' => $success,
            'message' => $success
                ? 'Scan sécurité terminé et envoyé.'
                : (Str::limit($output, 500) ?: 'Échec scan sécurité.'),
            'output' => $output,
        ];
    }

    /**
     * @return array{success: bool, message: string, output: string}
     */
    private function triggerRemote(Server $server): array
    {
        $this->progress->update(
            $server->id,
            40,
            'Scan sécurité distant via l\'agent… cela peut prendre plusieurs minutes.',
        );
        $executor = $this->servers->executorFor($server);
        $result = $executor->run(
            'systemctl start obiora-doctor-agent.service 2>/dev/null || /opt/obiora-doctor-agent/run-security-scan.sh 2>/dev/null || /opt/obiora-doctor-agent/run-scan.sh',
            ['timeout' => self::SCRIPT_TIMEOUT_SECONDS],
        );
        $output = trim($result->output.$result->errorOutput);
        $success = $result->successful || str_contains($output, 'OK:');

        return [
            'success' => $success,
            'message' => $success
                ? 'Scan sécurité lancé sur le serveur distant.'
                : (Str::limit($output, 500) ?: 'Échec lancement scan distant.'),
            'output' => $output,
        ];
    }
}
