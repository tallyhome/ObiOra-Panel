<?php

declare(strict_types=1);

namespace App\Services\Infrastructure;

use App\Models\Server;
use App\Services\Core\ServerManager;
use App\Services\System\PrivilegedScriptRunner;
use App\Support\AgentSecretFile;
use App\Support\PanelLocalTarget;

final class InfrastructureManager
{
    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
        private readonly ServerManager $servers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function firewallStatus(): array
    {
        return $this->runJsonScript('firewall-status.sh');
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function firewallPort(string $action, int $port): array
    {
        if (! in_array($action, ['open', 'close'], true) || $port < 1 || $port > 65535) {
            return ['success' => false, 'message' => 'Port ou action invalide.'];
        }

        $result = $this->scripts->run(
            base_path('agent/scripts/firewall-port.sh'),
            [$action, (string) $port],
        );

        $output = trim($result->output.$result->errorOutput);
        $success = $result->successful && str_starts_with($output, 'OK:');

        return [
            'success' => $success,
            'message' => $success ? "Port {$port} : {$action}." : ($output ?: 'Échec pare-feu.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sslCertificates(): array
    {
        $data = $this->runJsonScript('ssl-list.sh');

        if (array_is_list($data)) {
            return ['certificates' => $data];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function redisInfo(): array
    {
        return $this->runJsonScript('redis-info.sh');
    }

    /**
     * @return array<string, mixed>
     */
    public function nginxVhosts(): array
    {
        return $this->runJsonScript('nginx-vhosts.sh');
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function nginxReload(): array
    {
        return $this->runOkScript('nginx-reload.sh');
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function sslRenew(?string $domain = null): array
    {
        $args = $domain !== null && $domain !== '' ? [$domain] : [];

        return $this->runOkScript('ssl-renew.sh', $args);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function sslIssue(string $domain, string $email): array
    {
        return $this->runOkScript('ssl-issue.sh', [$domain, $email]);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function ftpUser(string $action, string $user = '', string $passFile = '', string $home = '/var/www'): array
    {
        $args = [$action];
        if ($user !== '') {
            $args[] = $user;
            $args[] = $passFile;
            $args[] = $home;
        }

        if ($action === 'list') {
            return ['success' => true, 'message' => json_encode($this->runJsonScript('ftp-user.sh'))];
        }

        return $this->runOkScript('ftp-user.sh', $args);
    }

    /**
     * @return array<string, mixed>
     */
    public function ftpUsers(): array
    {
        $data = $this->runJsonScript('ftp-user.sh', ['list']);

        return array_is_list($data) ? ['users' => $data] : $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function dnsZones(): array
    {
        $data = $this->runJsonScript('dns-zone.sh', ['list']);

        return array_is_list($data) ? ['zones' => $data] : $data;
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function dnsAction(string $action, string $zone, string $record = ''): array
    {
        return $this->runOkScript('dns-zone.sh', array_values(array_filter([$action, $zone, $record], fn ($v) => $v !== '')));
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function dnsReload(?string $zone = null): array
    {
        $args = ['reload'];
        if ($zone !== null && $zone !== '') {
            $args[] = $zone;
        }

        return $this->runOkScript('dns-zone.sh', $args);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function apacheVhost(string $action, string $domain, string $root = ''): array
    {
        $args = [$action, $domain];
        if ($root !== '') {
            $args[] = $root;
        }

        return $this->runOkScript('apache-vhost.sh', $args);
    }

    public function phpVersions(): array
    {
        return $this->runJsonScript('php-versions.sh');
    }

    /**
     * @param  list<string>  $args
     * @return array{success: bool, message: string}
     */
    private function runOkScript(string $script, array $args = []): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return ['success' => true, 'message' => 'Action simulée (dev).'];
        }

        $result = $this->scripts->run(base_path('agent/scripts/'.$script), $args);
        $output = trim($result->output.$result->errorOutput);
        $success = $result->successful && str_starts_with($output, 'OK:');

        return [
            'success' => $success,
            'message' => $success ? trim(substr($output, 3)) ?: 'OK' : ($output ?: 'Échec.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function apacheStatus(): array
    {
        return $this->runJsonScript('apache-status.sh');
    }

    /**
     * @return array<string, mixed>
     */
    public function dnsStatus(): array
    {
        return $this->runJsonScript('dns-status.sh');
    }

    /**
     * @return array<string, mixed>
     */
    public function ftpStatus(): array
    {
        return $this->runJsonScript('ftp-status.sh');
    }

    /**
     * @return array<string, mixed>
     */
    public function applicationsInventory(): array
    {
        return $this->runJsonScript('apps-inventory.sh');
    }

    /**
     * @return array<string, mixed>
     */
    public function clusterOverview(): array
    {
        $servers = $this->servers->all();

        return [
            'nodes' => $servers->map(fn (Server $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'ip' => $s->ip_address,
                'is_master' => (bool) $s->is_master,
                'status' => $s->status->value ?? (string) $s->status,
            ])->values()->all(),
            'count' => $servers->count(),
            'keepalived' => $this->keepalivedStatus(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function keepalivedStatus(): array
    {
        return $this->runJsonScript('keepalived.sh', ['status']);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function keepalivedInstall(): array
    {
        return $this->runOkScript('keepalived.sh', ['install']);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function keepalivedConfigure(string $vip, string $iface, string $auth, string $peers, string $role = 'BACKUP'): array
    {
        $secret = AgentSecretFile::put('keepalived', $auth !== '' ? $auth : 'obiora01');

        return $this->runOkScript('keepalived.sh', ['configure', $vip, $iface, $secret, $peers, $role]);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function keepalivedPromote(Server $target): array
    {
        $local = PanelLocalTarget::isLocalHost((string) $target->ip_address)
            || $target->type->value === 'local'
            || in_array((string) $target->ip_address, PanelLocalTarget::localAddresses(), true);
        $role = $local ? 'MASTER' : 'BACKUP';

        return $this->runOkScript('keepalived.sh', ['promote', $role]);
    }

    /**
     * @param  list<string>  $args
     * @return array<string, mixed>
     */
    private function runJsonScript(string $script, array $args = []): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return ['offline' => true, 'message' => 'Disponible sur le serveur Linux uniquement.'];
        }

        $result = $this->scripts->run(base_path('agent/scripts/'.$script), $args);
        $output = trim($result->output);

        if (! str_starts_with($output, 'OK:')) {
            return [
                'error' => trim($output.$result->errorOutput) ?: 'Script infrastruture en échec.',
            ];
        }

        $json = substr($output, 3);
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true) ?? [];

        return $decoded;
    }
}
