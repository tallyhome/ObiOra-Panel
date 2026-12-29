<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Security\SecurityRemediationService;
use PHPUnit\Framework\TestCase;

final class SecurityRemediationDescribeTest extends TestCase
{
    public function test_firewalld_success_is_a_french_sentence(): void
    {
        $message = SecurityRemediationService::describe(
            'enable-firewall',
            'OK:enable-firewall:firewalld active',
            true,
        );

        $this->assertSame(
            'Pare-feu firewalld actif. SSH, HTTP et HTTPS sont autorisés.',
            $message,
        );
    }

    public function test_firewall_failure_does_not_claim_success(): void
    {
        $message = SecurityRemediationService::describe(
            'enable-firewall',
            "ERREUR: firewalld n'est pas actif après le démarrage",
            false,
        );

        $this->assertStringContainsString('ERREUR', $message);
        $this->assertStringNotContainsString('autorisés', $message);
    }
}
