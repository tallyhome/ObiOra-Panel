<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\Server;
use App\Services\Core\ServerManager;
use App\Services\System\PrivilegedScriptRunner;

/**
 * Applique le durcissement sécurité sur le serveur panel ou via agent distant.
 * Aucune action modifiant l'accès SSH root ou mot de passe.
 */
final class SecurityRemediationService
{
    /** @var list<string> */
    private const ALLOWED_ACTIONS = [
        'enable-fail2ban',
        'secure-env-perms',
        'enable-firewall',
        'install-rkhunter',
        'all',
    ];

    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
        private readonly ServerManager $servers,
    ) {}

    /**
     * @return array{success: bool, message: string, output: string}
     */
    public function apply(Server $server, string $action): array
    {
        if (! in_array($action, self::ALLOWED_ACTIONS, true)) {
            return ['success' => false, 'message' => 'Action de durcissement inconnue.', 'output' => ''];
        }

        $script = base_path('agent/scripts/security-harden.sh');
        $isLocal = $server->is_master || $server->type->value === 'local';

        if ($isLocal) {
            $result = $this->scripts->run($script, [$action], 300);
            $output = trim($result->output.$result->errorOutput);
            $success = $result->successful && str_contains($output, 'OK:') && ! str_contains($output, 'ERREUR:');

            return [
                'success' => $success,
                'message' => self::describe($action, $output, $success),
                'output' => $output,
            ];
        }

        $executor = $this->servers->executorFor($server);
        $remoteScript = '/opt/obiora-doctor-agent/security-harden.sh';
        $result = $executor->run("bash {$remoteScript} ".escapeshellarg($action), ['timeout' => 300]);
        $output = trim($result->output.$result->errorOutput);
        $success = ($result->successful || str_contains($output, 'OK:')) && ! str_contains($output, 'ERREUR:');

        return [
            'success' => $success,
            'message' => self::describe($action, $output, $success),
            'output' => $output,
        ];
    }

    public static function describe(string $action, string $output, bool $success): string
    {
        if (! $success) {
            $clean = trim(preg_replace('/^OK:.*$/m', '', $output) ?? $output);

            return $clean !== '' ? $clean : 'Le durcissement n\'a pas abouti.';
        }

        if ($action === 'all') {
            return 'Durcissement appliqué (Fail2ban, pare-feu, permissions, rkhunter).';
        }

        $detail = match (true) {
            str_contains($output, 'enable-firewall:firewalld') => 'Pare-feu firewalld actif. SSH, HTTP et HTTPS sont autorisés.',
            str_contains($output, 'enable-firewall:ufw') => 'Pare-feu UFW actif. SSH, HTTP et HTTPS sont autorisés.',
            str_contains($output, 'enable-fail2ban') => 'Fail2ban est actif.',
            str_contains($output, 'secure-env-perms') => 'Permissions des fichiers sensibles resserrées.',
            str_contains($output, 'install-rkhunter') => 'rkhunter est installé.',
            str_contains($output, 'OK:all') => 'Durcissement appliqué (Fail2ban, pare-feu, permissions, rkhunter).',
            default => 'Durcissement appliqué.',
        };

        return $detail;
    }

    /**
     * @return list<array{id: string, label: string, description: string}>
     */
    public function availableActions(): array
    {
        return [
            ['id' => 'enable-fail2ban', 'label' => 'Activer Fail2ban', 'description' => 'Installation et démarrage fail2ban'],
            ['id' => 'enable-firewall', 'label' => 'Activer pare-feu', 'description' => 'UFW ou firewalld (SSH, 80, 443)'],
            ['id' => 'secure-env-perms', 'label' => 'Sécuriser permissions fichiers', 'description' => 'chmod 600 sur .env, tokens agent'],
            ['id' => 'install-rkhunter', 'label' => 'Installer rkhunter', 'description' => 'Scanner rootkit + mise à jour signatures'],
            ['id' => 'all', 'label' => 'Durcissement sûr', 'description' => 'Fail2ban + pare-feu + permissions + rkhunter'],
        ];
    }
}
