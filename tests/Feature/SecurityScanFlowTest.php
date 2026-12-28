<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\SystemExecutorInterface;
use App\DTOs\ProcessResult;
use App\Jobs\Security\TriggerSecurityScanJob;
use App\Models\Server;
use App\Models\User;
use App\Services\Security\SecurityScanProgressService;
use App\Services\Security\SecurityScanTriggerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Security\Livewire\SecurityIndex;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class SecurityScanFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        Cache::flush();
        config(['app.url' => 'https://panel.test']);
    }

    public function test_run_scan_queues_progress_and_poll_completes(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));
        $server = Server::factory()->master()->create();

        $component = Livewire::actingAs($user)->test(SecurityIndex::class);
        $component->call('runScan')
            ->assertSet('scanning', true)
            ->assertSet('scanProgress.status', 'queued');

        Queue::assertPushed(TriggerSecurityScanJob::class, fn (TriggerSecurityScanJob $job): bool => $job->serverId === $server->id);

        app(SecurityScanProgressService::class)->finish($server->id, [
            'success' => true,
            'message' => 'Scan sécurité terminé et envoyé.',
            'output' => 'OK: scan',
        ]);

        $component->call('pollScanProgress')
            ->assertSet('scanning', false)
            ->assertSet('actionOk', true)
            ->assertSet('actionMessage', 'Scan sécurité terminé et envoyé.');
    }

    public function test_poll_fails_scan_when_heartbeat_goes_silent(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));
        $server = Server::factory()->master()->create();

        Cache::put('security_scan_progress:'.$server->id, [
            'status' => 'running',
            'progress' => 42,
            'message' => 'Analyse en cours (20s) — rootkits',
            'output' => '',
            'started_at' => now()->subMinutes(3)->toIso8601String(),
            'updated_at' => now()->subSeconds(90)->toIso8601String(),
            'finished_at' => null,
            'expects_heartbeat' => true,
        ], 900);

        Livewire::actingAs($user)->test(SecurityIndex::class)
            ->assertSet('scanning', true)
            ->call('pollScanProgress')
            ->assertSet('scanning', false)
            ->assertSet('actionOk', false);
    }

    public function test_trigger_keeps_json_success_and_ticks_progress(): void
    {
        $probe = new \stdClass();
        $probe->ticked = false;
        $probe->timeout = null;

        $this->app->instance(SystemExecutorInterface::class, new class($probe) implements SystemExecutorInterface
        {
            public function __construct(private object $probe) {}

            public function run(string $command, array $options = []): ProcessResult
            {
                $this->probe->timeout = $options['timeout'] ?? null;
                $tick = $options['on_tick'] ?? null;
                if (is_callable($tick)) {
                    $tick(16.0, '', "PROGRESS: collecte des modules Doctor\n");
                    $this->probe->ticked = true;
                }

                return ProcessResult::success("OK: scan securite envoye (score 42%)\n");
            }

            public function runScript(string $path, array $args = []): ProcessResult
            {
                return ProcessResult::success();
            }

            public function runAsUser(string $user, string $command, array $options = []): ProcessResult
            {
                return ProcessResult::success();
            }
        });

        $server = Server::factory()->master()->create();
        $result = app(SecurityScanTriggerService::class)->trigger($server);

        $this->assertTrue($probe->ticked);
        $this->assertSame(720, $probe->timeout);
        $this->assertTrue($result['success']);
        $this->assertSame('completed', app(SecurityScanProgressService::class)->get($server->id)['status']);
    }

    public function test_trigger_reports_failure_when_the_script_throws(): void
    {
        $this->app->instance(SystemExecutorInterface::class, new class implements SystemExecutorInterface
        {
            public function run(string $command, array $options = []): ProcessResult
            {
                throw new \RuntimeException('sudo refusé');
            }

            public function runScript(string $path, array $args = []): ProcessResult
            {
                return ProcessResult::success();
            }

            public function runAsUser(string $user, string $command, array $options = []): ProcessResult
            {
                return ProcessResult::success();
            }
        });

        $server = Server::factory()->master()->create();
        $result = app(SecurityScanTriggerService::class)->trigger($server);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('sudo refusé', $result['message']);
        $this->assertSame('failed', app(SecurityScanProgressService::class)->get($server->id)['status']);
    }
}
