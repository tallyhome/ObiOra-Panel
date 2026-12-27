<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class InfrastructureModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_infrastructure_routes_require_auth(): void
    {
        $routes = [
            'ssl.index',
            'firewall.index',
            'users.index',
            'profile.index',
            'doctor.index',
        ];

        foreach ($routes as $route) {
            $response = $this->get(route($route));
            $response->assertRedirect();
            $this->assertContains(
                $response->headers->get('Location'),
                [route('login'), route('setup')],
            );
        }
    }

    public function test_authenticated_user_can_open_infrastructure_modules(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('super-admin'));

        $this->actingAs($user)
            ->get(route('ssl.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('users.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('profile.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('doctor.index'))
            ->assertOk();

        $this->actingAs($user)->get(route('php.index'))->assertOk()->assertSee('PHP', false);
        $this->actingAs($user)->get(route('nginx.index'))->assertOk()->assertSee('Nginx', false);
        $this->actingAs($user)->get(route('firewall.index'))->assertOk()->assertSee('Firewall', false);
        $this->actingAs($user)->get(route('mail.index'))->assertOk()->assertSee('Mail', false);
        $this->actingAs($user)->get(route('games.index'))->assertOk()->assertSee('Serveurs de jeu', false);
        $this->actingAs($user)->get(route('cluster.index'))->assertOk()->assertSee('Keepalived', false);
        $this->actingAs($user)->get(route('virtualizor.index'))->assertOk()->assertSee('template OS', false);
        $this->actingAs($user)->get(route('games.index'))->assertOk()->assertSee('Wings', false);
        $this->actingAs($user)->get(route('mail.index'))->assertOk()->assertSee('SpamAssassin', false);
        $this->actingAs($user)->get(route('dns.index'))->assertOk()->assertSee('Recharger Bind', false);
        $this->actingAs($user)->get(route('ftp.index'))->assertOk();
        $this->actingAs($user)->get(route('dns.index'))->assertOk();
        $this->actingAs($user)->get(route('apache.index'))->assertOk();
        $this->actingAs($user)->get(route('ssl.index'))->assertOk()->assertSee('Émettre', false);
    }
}
