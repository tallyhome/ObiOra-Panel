<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class PanelHealthEndpointTest extends TestCase
{
    public function test_localhost_returns_full_diagnostics(): void
    {
        $response = $this->getJson('/panel-health');

        $response
            ->assertOk()
            ->assertJsonStructure(['ready', 'database', 'disk_ok', 'hints']);
    }

    public function test_remote_without_token_is_sanitized(): void
    {
        config(['obiora.health_token' => 'secret-health']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson('/panel-health');

        $response
            ->assertOk()
            ->assertJsonStructure(['ready', 'database', 'disk_ok'])
            ->assertJsonMissingPath('hints');
    }

    public function test_remote_with_token_returns_full_diagnostics(): void
    {
        config(['obiora.health_token' => 'secret-health']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson('/panel-health?token=secret-health');

        $response
            ->assertOk()
            ->assertJsonStructure(['ready', 'database', 'hints']);
    }
}
