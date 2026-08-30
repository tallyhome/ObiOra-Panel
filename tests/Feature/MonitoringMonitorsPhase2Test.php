<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Monitor;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class MonitoringMonitorsPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_monitors_page_lists_monitors(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));
        Monitor::factory()->create(['name' => 'API Health']);

        $this->actingAs($user)
            ->get(route('monitoring.monitors'))
            ->assertOk()
            ->assertSee('API Health')
            ->assertSee('Uptime 24h')
            ->assertSee('Métriques');
    }

    public function test_create_monitor_via_livewire(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));

        Livewire::actingAs($user)
            ->test(\Modules\Monitoring\Livewire\MonitoringMonitorsIndex::class)
            ->call('openAddModal')
            ->set('name', 'Site test')
            ->set('type', 'https')
            ->set('target', 'https://example.org')
            ->set('intervalSeconds', 300)
            ->call('saveMonitor')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('monitors', [
            'name' => 'Site test',
            'target' => 'https://example.org',
        ]);
    }

    public function test_run_monitors_command_executes_due_check(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);

        $monitor = Monitor::factory()->create([
            'target' => 'https://example.com',
            'interval_seconds' => 60,
            'last_checked_at' => null,
        ]);

        $this->artisan('obiora:run-monitors')->assertSuccessful();

        $monitor->refresh();
        $this->assertSame('up', $monitor->last_status);
        $this->assertDatabaseCount('monitor_checks', 1);
    }

    public function test_monitor_show_switches_to_7d_without_error(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));
        $monitor = Monitor::factory()->create(['name' => 'Latency']);

        Livewire::actingAs($user)
            ->test(\Modules\Monitoring\Livewire\MonitoringMonitorShow::class, ['monitor' => $monitor])
            ->call('setPreset', '7d')
            ->assertSet('timePreset', '7d')
            ->assertSee('7 jours');
    }

    public function test_recent_checks_load_independently(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));
        $monitor = Monitor::factory()->create();

        \App\Models\MonitorCheck::query()->create([
            'monitor_id' => $monitor->id,
            'status' => 'up',
            'response_ms' => 42,
            'metrics' => [],
            'checked_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(\Modules\Monitoring\Livewire\MonitoringMonitorRecentChecks::class, ['monitorId' => $monitor->id])
            ->assertSet('open', false)
            ->assertDontSee('42 ms')
            ->call('toggle')
            ->assertSet('open', true)
            ->assertSee('42 ms');
    }
}
