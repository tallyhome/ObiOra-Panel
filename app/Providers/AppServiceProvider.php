<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\LicenseValidatorInterface;
use App\Contracts\SystemExecutorInterface;
use App\Events\CrashAnalyzer\CrashDetected;
use App\Events\CrashAnalyzer\UnexpectedRebootDetected;
use App\Listeners\CrashAnalyzer\DispatchCrashNotifications;
use App\Services\Core\LicenseManager;
use App\Services\Core\ServerManager;
use App\Services\Core\ModuleManager;
use App\Services\Core\UpdateManager;
use App\Support\InstalledVersion;
use App\Services\System\LocalExecutor;
use App\Livewire\Modules\ModuleStubIndex;
use App\Support\InfrastructureModuleRegistry;
use App\Support\ModuleStubRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (config('cache.default') === 'redis' && ! extension_loaded('redis')) {
            config(['cache.default' => 'database']);
        }

        $this->app->singleton(SystemExecutorInterface::class, LocalExecutor::class);
        $this->app->singleton(LicenseValidatorInterface::class, LicenseManager::class);
        $this->app->singleton(ServerManager::class);
        $this->app->singleton(\App\Services\Applications\ApplicationCatalog::class);
    }

    public function boot(): void
    {
        $this->app->booted(function (): void {
            \App\Support\PanelInfrastructure::fallbackCacheOffRedis();
        });

        Gate::before(function ($user, string $ability) {
            if ($user !== null && method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
                return true;
            }

            return null;
        });

        Livewire::component('modules.stub-index', ModuleStubIndex::class);

        Event::listen(CrashDetected::class, [DispatchCrashNotifications::class, 'handleCrash']);
        Event::listen(UnexpectedRebootDetected::class, [DispatchCrashNotifications::class, 'handleReboot']);

        View::composer('partials.sidebar', function ($view): void {
            $t0 = microtime(true);
            $updateAvailable = false;
            $panelVersion = ltrim((string) config('obiora.version', '0.0.0'), 'v');

            if (auth()->check()) {
                try {
                    $updateAvailable = $this->app->make(UpdateManager::class)->cachedUpdateAvailable();
                    $panelVersion = $this->app->make(InstalledVersion::class)->current();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Sidebar composer dégradé', [
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $view->with('updateAvailable', $updateAvailable);
            $view->with('panelVersion', $panelVersion);
            $view->with(
                'monitoringEnabled',
                auth()->check() && $this->app->make(ModuleManager::class)->isEnabled('monitoring'),
            );
            $view->with('stubModules', ModuleStubRegistry::infrastructure());
            $view->with('infraModules', InfrastructureModuleRegistry::implemented());
            $view->with('realtimeEnabled', \App\Support\Realtime::enabled());
            // #region agent log
            $line = json_encode([
                'sessionId' => '6bb796',
                'hypothesisId' => 'E',
                'location' => 'AppServiceProvider.php:sidebar',
                'message' => 'sidebar composer',
                'data' => ['ms' => round((microtime(true) - $t0) * 1000, 1), 'route' => request()->route()?->getName()],
                'timestamp' => (int) round(microtime(true) * 1000),
            ], JSON_UNESCAPED_UNICODE);
            @file_put_contents('I:/Adev/Obiora Panel/debug-6bb796.log', $line."\n", FILE_APPEND | LOCK_EX);
            @file_put_contents(storage_path('logs/debug-6bb796.ndjson'), $line."\n", FILE_APPEND | LOCK_EX);
            @file_put_contents(storage_path('logs/debug-6bb796.json'), $line);
            @file_put_contents(public_path('debug-6bb796.ndjson'), $line."\n", FILE_APPEND | LOCK_EX);
            @file_put_contents(public_path('debug-6bb796.json'), $line);
            // #endregion
        });
    }
}
