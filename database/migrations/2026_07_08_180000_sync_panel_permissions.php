<?php

declare(strict_types=1);

use App\Support\PanelPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $this->withoutPermissionCache(function (): void {
            foreach (PanelPermissions::ALL as $permission) {
                Permission::findOrCreate($permission);
            }

            foreach (PanelPermissions::roleNames() as $roleName) {
                $role = Role::findOrCreate($roleName);
                $role->syncPermissions(PanelPermissions::forRole($roleName));
            }
        });
    }

    public function down(): void
    {
        // Permissions conservées — pas de rollback destructif.
    }

    private function withoutPermissionCache(callable $callback): void
    {
        $previousCache = config('cache.default');
        config([
            'cache.default' => 'array',
            'permission.cache.store' => 'array',
        ]);

        app()->forgetInstance('cache');
        app()->forgetInstance('cache.store');
        app()->forgetInstance(PermissionRegistrar::class);

        try {
            $callback();
        } finally {
            config([
                'cache.default' => $previousCache,
                'permission.cache.store' => 'default',
            ]);
            app()->forgetInstance('cache');
            app()->forgetInstance('cache.store');
            app()->forgetInstance(PermissionRegistrar::class);
        }
    }
};
