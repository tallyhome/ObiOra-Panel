<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Liste blanche des scripts agent exécutables via sudo.
 * Un fichier déposé dans agent/scripts/ n'est pas root tant qu'il n'est pas ici.
 */
final class PrivilegedScripts
{
    /** @var list<string> */
    public const ALLOWED = [
        'apache-status.sh',
        'apache-vhost.sh',
        'apps-inventory.sh',
        'backup-common.sh',
        'backup-create.sh',
        'backup-delete.sh',
        'backup-list.sh',
        'backup-restore.sh',
        'bootstrap-doctor-agent.sh',
        'crashhunter-disk-purge.sh',
        'diagnostics-disk-purge.sh',
        'dns-status.sh',
        'dns-zone.sh',
        'docker-action.sh',
        'docker-available.sh',
        'docker-common.sh',
        'docker-containers.sh',
        'docker-images.sh',
        'docker-info.sh',
        'docker-install.sh',
        'docker-logs.sh',
        'docker-rmi.sh',
        'docker-run.sh',
        'docker-status.sh',
        'docker-uninstall.sh',
        'doctor-suite-local.sh',
        'firewall-port.sh',
        'firewall-status.sh',
        'ftp-status.sh',
        'ftp-user.sh',
        'game-server.sh',
        'install-crash-analyzer.sh',
        'install-crash-hunter.sh',
        'install-doctor-agent.sh',
        'install-doctor-suite.sh',
        'install-obiora-doctor-python.sh',
        'keepalived.sh',
        'mail-dkim.sh',
        'mail-install.sh',
        'mail-mailbox.sh',
        'mail-status.sh',
        'mariadb-tune-panel.sh',
        'marketplace-exec.sh',
        'monitor-agent-install.sh',
        'mysql-common.sh',
        'mysql-create.sh',
        'mysql-delete.sh',
        'mysql-docker-enable.sh',
        'mysql-docker-grant.sh',
        'mysql-docker-recover.sh',
        'mysql-ensure-admin-cnf.sh',
        'mysql-grant-docker.sh',
        'mysql-list.sh',
        'nginx-reload.sh',
        'nginx-security-headers.sh',
        'nginx-vhosts.sh',
        'obiora-monitor-uninstall.sh',
        'obiora-wings.sh',
        'panel-recover-ssh.sh',
        'panel-watchdog.sh',
        'php-versions.sh',
        'phpmyadmin-ensure.sh',
        'phpmyadmin-status.sh',
        'redis-info.sh',
        'repair-sudoers.sh',
        'run-security-scan.sh',
        'security-harden.sh',
        'server-timezone.sh',
        'site-files.sh',
        'ssh-authorize-panel-key.sh',
        'ssl-issue.sh',
        'ssl-list.sh',
        'ssl-renew.sh',
        'system-package-update.sh',
        'system-reboot.sh',
        'systemctl-action.sh',
        'systemctl-baseline.sh',
        'systemctl-list.sh',
        'systemctl-logs.sh',
        'uninstall-doctor-suite.sh',
        'update-doctor-agents.sh',
        'website-create.sh',
        'website-delete.sh',
        'website-ssl.sh',
    ];

    public static function isAllowed(string $scriptPath): bool
    {
        $base = basename($scriptPath);

        if (! preg_match('/^[a-z0-9._-]+\.sh$/', $base)) {
            return false;
        }

        if (! in_array($base, self::ALLOWED, true)) {
            return false;
        }

        $scriptsDir = realpath(base_path('agent/scripts'));
        $real = realpath($scriptPath);

        if ($scriptsDir === false || $real === false) {
            return false;
        }

        $dir = str_replace('\\', '/', $scriptsDir);
        $file = str_replace('\\', '/', $real);

        return str_starts_with($file, $dir.'/');
    }
}
