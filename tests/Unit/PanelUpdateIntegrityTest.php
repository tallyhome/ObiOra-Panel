<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PanelUpdateIntegrity;
use Tests\TestCase;

final class PanelUpdateIntegrityTest extends TestCase
{
    public function test_all_critical_update_files_exist_in_repository(): void
    {
        $integrity = new PanelUpdateIntegrity;
        $result = $integrity->verify(base_path());

        $this->assertTrue(
            $result['ok'],
            'Fichiers MAJ manquants : '.implode(', ', $result['missing']),
        );
    }

    public function test_update_scripts_are_executable_on_linux(): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->markTestSkipped('Vérification +x uniquement sur Linux.');
        }

        $integrity = new PanelUpdateIntegrity;
        $result = $integrity->verify(base_path());

        $nonExecutable = array_filter(
            $result['warnings'],
            static fn (string $w): bool => str_contains($w, 'n\'est pas exécutable'),
        );

        $this->assertSame([], array_values($nonExecutable));
    }

    public function test_restore_paths_only_include_install_scripts(): void
    {
        $paths = array_filter(
            PanelUpdateIntegrity::CRITICAL_RELATIVE_PATHS,
            static fn (string $path): bool => str_starts_with($path, 'install/'),
        );

        $this->assertContains('install/update-panel.sh', $paths);
        $this->assertContains('install/lib/update-recover.sh', $paths);
    }

    public function test_update_panel_script_applies_migrations_after_composer(): void
    {
        $script = file_get_contents(base_path('install/update-panel.sh'));
        $this->assertNotFalse($script);

        $composerPos = strpos($script, 'composer install --no-dev --optimize-autoloader --no-interaction');
        $migratePos = strpos($script, 'php artisan migrate --force');

        $this->assertNotFalse($composerPos, 'composer install doit être présent dans update-panel.sh');
        $this->assertNotFalse($migratePos, 'migrate --force doit être présent dans update-panel.sh');
        $this->assertGreaterThan($composerPos, $migratePos, 'Les migrations doivent s\'exécuter après composer install');
    }

    public function test_update_panel_uses_atomic_vite_build_and_exit_recover(): void
    {
        $script = file_get_contents(base_path('install/update-panel.sh'));
        $this->assertNotFalse($script);

        $this->assertStringContainsString('build-next', $script);
        $this->assertStringContainsString('vite build --outDir', $script);
        $this->assertStringContainsString('on_update_exit', $script);
        $this->assertStringContainsString('UPDATE_COMPLETED', $script);
        $this->assertStringContainsString('refus downgrade', $script);
        $this->assertStringContainsString("grep -E '^v[1-9]\\.[0-9]+\\.[0-9]+$'", $script);
        $this->assertStringContainsString("n'est pas une release ObiOra", $script);
        $this->assertStringContainsString('.composer-install-version', $script);
        $this->assertStringContainsString('OBIORA_RECOVER_LIGHT=1', $script);
        $this->assertStringNotContainsString('prepare_frontend_build_dir', $script);

        $recover = file_get_contents(base_path('install/lib/update-recover.sh'));
        $this->assertNotFalse($recover);
        $this->assertStringContainsString('disable_broadcast_if_reverb_down', $recover);
        $this->assertStringContainsString('OBIORA_RECOVER_LIGHT', $recover);
        $this->assertStringContainsString('vite build --outDir', $recover);
    }

    public function test_update_recover_script_applies_pending_migrations(): void
    {
        $script = file_get_contents(base_path('install/lib/update-recover.sh'));
        $this->assertNotFalse($script);
        $this->assertStringContainsString('migrate --force', $script);
        $this->assertStringContainsString('obiora:post-deploy', $script);
        $this->assertStringContainsString('optimize:clear', $script);
        $this->assertStringContainsString('ensure_agent_executables', $script);
    }

    public function test_post_deploy_command_clears_caches_and_agent_scripts(): void
    {
        $command = file_get_contents(base_path('app/Console/Commands/PostDeployCommand.php'));
        $this->assertNotFalse($command);
        $this->assertStringContainsString('optimize:clear', $command);
        $this->assertStringContainsString('AgentScripts::ensureExecutable', $command);
    }

    public function test_monitor_agent_scripts_listed_in_update_integrity(): void
    {
        $this->assertContains(
            'agent/scripts/monitor-agent-install.sh',
            PanelUpdateIntegrity::EXECUTABLE_SCRIPTS,
        );
    }

    public function test_panel_recover_ssh_forces_git_sync_and_waits_for_mysql(): void
    {
        $script = file_get_contents(base_path('agent/scripts/panel-recover-ssh.sh'));
        $this->assertNotFalse($script);

        $this->assertStringContainsString('git reset --hard origin/main', $script);
        $this->assertStringContainsString('wait_for_mysql', $script);
        $this->assertStringContainsString('fix_storage_permissions', $script);
        $this->assertStringContainsString('disable_broadcast_if_reverb_down', $script);
        $this->assertStringContainsString('SKIP_GIT', $script);
        $this->assertStringContainsString('ensure_panel_watchdog', $script);
        // Ne pas restart MariaDB en fin de recover (Connection refused / 500).
        $this->assertDoesNotMatchRegularExpression(
            '/log "8\/9"[^\n]*\n(?:.*\n){0,6}.*systemctl restart mariadb/',
            $script,
        );
        $this->assertContains(
            'agent/scripts/panel-recover-ssh.sh',
            PanelUpdateIntegrity::CRITICAL_RELATIVE_PATHS,
        );
    }

    public function test_panel_watchdog_auto_heals_health_and_login(): void
    {
        $script = file_get_contents(base_path('agent/scripts/panel-watchdog.sh'));
        $this->assertNotFalse($script);

        $this->assertStringContainsString('panel-health', $script);
        $this->assertStringContainsString('/login', $script);
        $this->assertStringContainsString('heal_light', $script);
        $this->assertStringContainsString('SKIP_GIT=1', $script);
        $this->assertStringContainsString('flock', $script);

        $systemd = file_get_contents(base_path('install/lib/systemd.sh'));
        $this->assertNotFalse($systemd);
        $this->assertStringContainsString('ensure_panel_watchdog', $systemd);
        $this->assertStringContainsString('obiora-panel-watchdog.timer', $systemd);
        $this->assertStringContainsString('OOMScoreAdjust=-800', $systemd);

        $this->assertContains(
            'agent/scripts/panel-watchdog.sh',
            PanelUpdateIntegrity::CRITICAL_RELATIVE_PATHS,
        );
    }

    public function test_fresh_install_defaults_disable_reverb_and_enable_watchdog(): void
    {
        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertNotFalse($envExample);
        $this->assertMatchesRegularExpression('/^BROADCAST_CONNECTION=null/m', $envExample);
        $this->assertMatchesRegularExpression('/^OBIORA_REALTIME_ENABLED=false/m', $envExample);

        $install = file_get_contents(base_path('install/install.sh'));
        $this->assertNotFalse($install);
        $this->assertStringContainsString('setup_systemd', $install);
        $this->assertStringContainsString('ensure_panel_watchdog', $install);
        $this->assertStringContainsString('ensure_mariadb_oom_protection', $install);

        $reverb = file_get_contents(base_path('install/lib/reverb.sh'));
        $this->assertNotFalse($reverb);
        $this->assertStringContainsString('OBIORA_REALTIME_ENABLED=false', $reverb);
    }
}
