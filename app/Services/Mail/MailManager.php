<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\MailAlias;
use App\Models\MailDomain;
use App\Models\MailMailbox;
use App\Models\Server;
use App\Services\System\PrivilegedScriptRunner;
use App\Support\AgentSecretFile;
use InvalidArgumentException;

final class MailManager
{
    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
    ) {}

    /**
     * @return array{installed: bool, postfix: string, dovecot: string, opendkim: string, webmail: string}
     */
    public function status(): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return [
                'installed' => true,
                'postfix' => 'active (dev)',
                'dovecot' => 'active (dev)',
                'opendkim' => 'active (dev)',
                'webmail' => 'http://127.0.0.1:8090',
            ];
        }

        $output = $this->runScript('mail-status.sh');
        $decoded = json_decode($output, true);

        return is_array($decoded) ? $decoded : [
            'installed' => false,
            'postfix' => 'unknown',
            'dovecot' => 'unknown',
            'opendkim' => 'unknown',
            'webmail' => '',
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function installStack(): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return ['success' => true, 'message' => 'Stack mail simulée (dev Windows).'];
        }

        try {
            $output = $this->runScript('mail-install.sh');

            return ['success' => true, 'message' => $output !== '' ? $output : 'Stack mail installée.'];
        } catch (InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function addDomain(Server $server, string $domain): MailDomain
    {
        $domain = strtolower(trim($domain));

        if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain)) {
            throw new InvalidArgumentException('Nom de domaine invalide.');
        }

        $row = MailDomain::query()->create([
            'server_id' => $server->id,
            'domain' => $domain,
            'status' => 'active',
            'dkim_selector' => 'obiora',
        ]);

        $dkim = $this->enableDkim($row);
        $row->update([
            'dkim_enabled' => $dkim['success'],
            'dkim_public_key' => $dkim['public_key'] ?? null,
        ]);

        return $row->fresh() ?? $row;
    }

    /**
     * @return array{success: bool, public_key: ?string, message: string}
     */
    public function enableDkim(MailDomain $domain): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $pub = 'v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEADEVONLY';

            return ['success' => true, 'public_key' => $pub, 'message' => 'DKIM (dev).'];
        }

        try {
            $output = $this->runScript('mail-dkim.sh', [$domain->domain, 'obiora']);
            $decoded = json_decode($output, true);
            $key = is_array($decoded) ? (string) ($decoded['public_key'] ?? $output) : $output;

            return ['success' => true, 'public_key' => $key, 'message' => 'DKIM activé.'];
        } catch (InvalidArgumentException $e) {
            return ['success' => false, 'public_key' => null, 'message' => $e->getMessage()];
        }
    }

    public function addMailbox(MailDomain $domain, string $localPart, string $password, int $quotaMb = 1024): MailMailbox
    {
        $localPart = strtolower(trim($localPart));

        if (! preg_match('/^[a-z0-9._-]{1,64}$/', $localPart)) {
            throw new InvalidArgumentException('Boîte invalide.');
        }

        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Mot de passe trop court (8 caractères min).');
        }

        if (PHP_OS_FAMILY === 'Linux') {
            $secret = AgentSecretFile::put('mailbox', $password);
            try {
                $this->runScript('mail-mailbox.sh', [
                    'create',
                    $domain->domain,
                    $localPart,
                    $secret,
                    (string) $quotaMb,
                ]);
            } finally {
                if (is_file($secret)) {
                    @unlink($secret);
                }
            }
        }

        return MailMailbox::query()->create([
            'mail_domain_id' => $domain->id,
            'local_part' => $localPart,
            'quota_mb' => $quotaMb,
            'is_active' => true,
        ]);
    }

    public function addAlias(MailDomain $domain, string $source, string $destination): MailAlias
    {
        $source = strtolower(trim($source));
        $destination = strtolower(trim($destination));

        if (! filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Destination alias invalide.');
        }

        if (PHP_OS_FAMILY === 'Linux') {
            $this->runScript('mail-mailbox.sh', ['alias', $domain->domain, $source, $destination]);
        }

        return MailAlias::query()->create([
            'mail_domain_id' => $domain->id,
            'source' => $source,
            'destination' => $destination,
        ]);
    }

    public function deleteMailbox(MailMailbox $mailbox): void
    {
        if (PHP_OS_FAMILY === 'Linux') {
            $this->runScript('mail-mailbox.sh', [
                'delete',
                $mailbox->domain?->domain ?? '',
                $mailbox->local_part,
            ]);
        }

        $mailbox->delete();
    }

    /**
     * @param  list<string>  $args
     */
    private function runScript(string $script, array $args = []): string
    {
        $result = $this->scripts->run(base_path('agent/scripts/'.$script), $args, 300);
        $output = trim($result->output.$result->errorOutput);

        if (! str_starts_with($output, 'OK:')) {
            throw new InvalidArgumentException($output !== '' ? $output : "Échec {$script}.");
        }

        return substr($output, 3);
    }
}
