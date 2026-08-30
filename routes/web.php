<?php

declare(strict_types=1);

use App\Livewire\Modules\ModuleStubIndex;
use App\Support\ModuleStubRegistry;
use App\Http\Controllers\Api\DiagnosticReportController;
use App\Http\Controllers\Api\CrashAnalyzerController;
use App\Http\Controllers\Api\CrashHunterController;
use App\Http\Controllers\Api\CrashHunterAgentController;
use App\Http\Controllers\Api\MonitoringV1ApiController;
use App\Http\Controllers\ApplicationIconController;
use App\Http\Controllers\MarketplaceInstallSetupController;
use App\Http\Controllers\MonitorVisitController;
use App\Http\Controllers\PrometheusMetricsController;
use App\Http\Controllers\CrashAnalyzerExportController;
use App\Http\Controllers\DoctorSuiteExportController;
use App\Support\AgentBundlePublisher;
use App\Livewire\Auth\Login;
use App\Livewire\Setup\CreateAdmin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Modules\Dashboard\Livewire\DashboardIndex;
use Modules\Servers\Livewire\ServerCreate;
use Modules\Servers\Livewire\ServerList;
use Modules\Servers\Livewire\ServerShow;

Route::middleware('setup')->group(function () {
    Route::get('/setup', CreateAdmin::class)->name('setup');
    Route::get('/login', Login::class)->name('login')->middleware('guest');
});

Route::get('/locale/{locale}', \App\Http\Controllers\LocaleController::class)->name('locale');

Route::get('/demo/enter/{user}', \App\Http\Controllers\DemoEnterController::class)
    ->middleware('signed')
    ->name('demo.enter');

Route::get('/panel-health', static function () {
    return response()->json(\App\Support\PanelInfrastructure::diagnostics(true));
})->name('panel.health');

Route::get('/debug-6bb796.json', static function () {
    $path = storage_path('logs/debug-6bb796.json');
    if (! is_file($path)) {
        return response()->json(['error' => 'no-log'], 404);
    }

    return response()->file($path, ['Content-Type' => 'application/json']);
});

Route::post('/logout', function () {
    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::get('/install/slave-agent.sh', function () {
    $path = base_path('Slave/install.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.slave-agent');

Route::get('/install/monitor-agent.sh', function () {
    $path = base_path('agent/scripts/monitor-agent-install.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.monitor-agent');

Route::get('/install/obiora-metrics-push.sh', function () {
    $path = base_path('agent/monitor/obiora-metrics-push.sh');
    abort_unless(is_readable($path), 404);

    return response((string) file_get_contents($path), 200, [
        'Content-Type' => 'text/x-shellscript; charset=utf-8',
    ]);
})->name('install.obiora-metrics-push');

Route::get('/install/obiora-metrics-install.sh', function () {
    $path = base_path('agent/monitor/obiora-metrics-install.sh');
    abort_unless(is_readable($path), 404);

    return response((string) file_get_contents($path), 200, [
        'Content-Type' => 'text/x-shellscript; charset=utf-8',
    ]);
})->name('install.obiora-metrics-install');

Route::get('/install/obiora-metrics-uninstall.sh', function () {
    $path = base_path('agent/monitor/obiora-metrics-uninstall.sh');
    abort_unless(is_readable($path), 404);

    return response((string) file_get_contents($path), 200, [
        'Content-Type' => 'text/x-shellscript; charset=utf-8',
    ]);
})->name('install.obiora-metrics-uninstall');

Route::get('/status', \Modules\Monitoring\Livewire\PublicStatusPage::class)
    ->middleware('throttle:'.config('monitoring.status_page.rate_limit_per_minute', 120))
    ->name('status.index');

Route::get('/metrics', PrometheusMetricsController::class)
    ->middleware('prometheus.token')
    ->name('prometheus.metrics');

Route::get('/track/{token}.gif', [MonitorVisitController::class, 'pixel'])
    ->middleware('throttle:240,1')
    ->name('monitoring.track.pixel');

Route::get('/track/{token}.js', [MonitorVisitController::class, 'script'])
    ->middleware('throttle:240,1')
    ->name('monitoring.track.script');

Route::get('/install/doctor-agent.sh', function () {
    $path = base_path('agent/scripts/bootstrap-doctor-agent.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.doctor-agent');

Route::get('/install/crash-analyzer.sh', function () {
    $path = base_path('agent/scripts/install-crash-analyzer.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.crash-analyzer');

Route::get('/install/crash-analyzer.tar.gz', function () {
    return AgentBundlePublisher::streamTarGz(
        base_path('agent/crash-analyzer'),
        'obiora-crash-analyzer.tar.gz',
    );
})->name('install.crash-analyzer.bundle');

Route::get('/install/crash-hunter.sh', function () {
    $path = base_path('agent/scripts/install-crash-hunter.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.crash-hunter');

Route::get('/install/crash-hunter.tar.gz', function () {
    return AgentBundlePublisher::streamTarGz(
        base_path('ObiOra-Suite/crashhunter'),
        'obiora-crash-hunter.tar.gz',
    );
})->name('install.crash-hunter.bundle');

Route::get('/install/doctor-suite.sh', function () {
    $path = base_path('agent/scripts/install-doctor-suite.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.doctor-suite');

Route::get('/install/uninstall-doctor-suite.sh', function () {
    $path = base_path('agent/scripts/uninstall-doctor-suite.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.uninstall-doctor-suite');

Route::get('/install/update-doctor-agents.sh', function () {
    $path = base_path('agent/scripts/update-doctor-agents.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.update-doctor-agents');

Route::get('/install/server-timezone.sh', function () {
    $path = base_path('agent/scripts/server-timezone.sh');

    abort_unless(is_readable($path), 404);

    return response(
        (string) file_get_contents($path),
        200,
        ['Content-Type' => 'text/x-shellscript; charset=utf-8'],
    );
})->name('install.server-timezone');

Route::middleware(['setup', 'auth', 'demo.active', 'server'])->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/profile', \Modules\Users\Livewire\ProfileIndex::class)->name('profile.index');

    Route::middleware('permission:dashboard.view')->get('/dashboard', DashboardIndex::class)->name('dashboard');

    Route::get('/servers/create', ServerCreate::class)->middleware('permission:servers.manage')->name('servers.create');

    Route::middleware('permission:servers.view')->prefix('servers')->name('servers.')->group(function () {
        Route::get('/', ServerList::class)->name('index');
        Route::get('/{server}', ServerShow::class)->name('show');
    });

    Route::middleware('permission:services.view')->get('/services', \Modules\Services\Livewire\ServiceList::class)->name('services.index');

    Route::get('/websites/create', \Modules\Websites\Livewire\WebsiteCreate::class)
        ->middleware('permission:websites.manage')
        ->name('websites.create');

    Route::middleware('permission:websites.view')->prefix('websites')->name('websites.')->group(function () {
        Route::get('/', \Modules\Websites\Livewire\WebsiteList::class)->name('index');
        Route::get('/{website}', \Modules\Websites\Livewire\WebsiteShow::class)->name('show');
    });

    Route::get('/databases/create', \Modules\MySQL\Livewire\DatabaseCreate::class)
        ->middleware('permission:databases.manage')
        ->name('databases.create');

    Route::middleware('permission:databases.view')->prefix('databases')->name('databases.')->group(function () {
        Route::get('/', \Modules\MySQL\Livewire\DatabaseList::class)->name('index');
        Route::get('/{database}', \Modules\MySQL\Livewire\DatabaseShow::class)->name('show');
    });

    Route::middleware('permission:docker.view')->get('/docker', \Modules\Docker\Livewire\DockerIndex::class)->name('docker.index');

    Route::get('/backups/create', \Modules\Backup\Livewire\BackupCreate::class)
        ->middleware('permission:backups.manage')
        ->name('backups.create');

    Route::middleware('permission:backups.view')->prefix('backups')->name('backups.')->group(function () {
        Route::get('/', \Modules\Backup\Livewire\BackupList::class)->name('index');
        Route::get('/{backup}', \Modules\Backup\Livewire\BackupShow::class)->name('show');
    });

    Route::middleware('permission:plugins.view')->group(function () {
        Route::get('/plugins', \Modules\Plugins\Livewire\PluginMarketplace::class)->name('plugins.index');
        Route::get('/plugins/icons/{slug}', ApplicationIconController::class)->name('plugins.icon');
    });
    Route::post('/plugins/install-setup', [MarketplaceInstallSetupController::class, 'store'])
        ->middleware('permission:plugins.manage')
        ->name('plugins.install-setup');

    Route::middleware('permission:monitoring.view')->group(function () {
        Route::get('/monitoring', \Modules\Monitoring\Livewire\MonitoringHubIndex::class)->name('monitoring.index');
        Route::get('/monitoring/fleet', \Modules\Monitoring\Livewire\MonitoringIndex::class)->name('monitoring.fleet');
        Route::get('/monitoring/servers', \Modules\Monitoring\Livewire\MonitoringServersIndex::class)->name('monitoring.servers');
        Route::get('/monitoring/servers/{server}', \Modules\Monitoring\Livewire\MonitoringServerShow::class)->name('monitoring.servers.show');
        Route::get('/monitoring/servers/{server}/metrics', \Modules\Monitoring\Livewire\MonitoringServerMetricsIndex::class)->name('monitoring.servers.metrics');
        Route::get('/monitoring/servers/{server}/sla-report', \App\Http\Controllers\MonitoringSlaExportController::class)->name('monitoring.servers.sla-report');
        Route::get('/monitoring/monitors', \Modules\Monitoring\Livewire\MonitoringMonitorsIndex::class)->name('monitoring.monitors');
        Route::get('/monitoring/monitors/{monitor}', \Modules\Monitoring\Livewire\MonitoringMonitorShow::class)->name('monitoring.monitors.show');
        Route::get('/monitoring/incidents', \Modules\Monitoring\Livewire\MonitoringIncidentsIndex::class)->name('monitoring.incidents');
        Route::get('/monitoring/incidents/logs', \Modules\Monitoring\Livewire\MonitoringIncidentsIndex::class)->name('monitoring.incidents.logs');
        Route::get('/monitoring/alerts', \Modules\Monitoring\Livewire\MonitoringAlertsIndex::class)->name('monitoring.alerts');
        Route::get('/monitoring/alerts/contacts', \Modules\Monitoring\Livewire\MonitoringAlertsIndex::class)->name('monitoring.alerts.contacts');
        Route::get('/monitoring/alerts/notifications', \Modules\Monitoring\Livewire\MonitoringAlertsIndex::class)->name('monitoring.alerts.notifications');
        Route::get('/monitoring/maintenance', \Modules\Monitoring\Livewire\MonitoringMaintenanceIndex::class)->name('monitoring.maintenance');
        Route::get('/monitoring/preferences', \Modules\Monitoring\Livewire\MonitoringPreferencesIndex::class)->name('monitoring.preferences');
        Route::get('/monitoring/settings/retention', \Modules\Monitoring\Livewire\MonitoringPreferencesIndex::class)->name('monitoring.settings.retention');
        Route::get('/monitoring/settings/status-page', \Modules\Monitoring\Livewire\MonitoringStatusPageSettings::class)->name('monitoring.settings.status-page');

        Route::prefix('api/monitoring')->name('monitoring.api.')->group(function () {
            Route::get('/summary', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'summary'])->name('summary');
            Route::get('/fleet', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'fleet'])->name('fleet');
            Route::get('/stream', [\App\Http\Controllers\MonitoringStreamController::class, 'stream'])->name('stream');
            Route::get('/servers/{server}/ping-history', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'pingHistory'])->name('ping-history');
            Route::get('/servers/{server}/score-history', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'scoreHistory'])->name('score-history');
            Route::get('/servers/{server}/compare', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'compare'])->name('compare');
            Route::post('/alerts/{alert}/read', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'markAlertRead'])->name('alerts.read');
            Route::post('/alerts/read-all', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'markAllAlertsRead'])->name('alerts.read-all');
            Route::get('/servers/{server}/metrics', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'serverMetrics'])->name('server-metrics');
            Route::get('/servers/{server}/install-command', [\App\Http\Controllers\Api\MonitoringFleetController::class, 'installCommand'])->name('install-command');
            Route::get('/servers/{server}/diagnostics/latest', [DiagnosticReportController::class, 'latest'])->name('diagnostics.latest');
            Route::get('/servers/{server}/diagnostics', [DiagnosticReportController::class, 'index'])->name('diagnostics.index');
        });

        Route::prefix('api/v1/monitoring')->name('monitoring.v1.')->group(function () {
            Route::get('/servers', [MonitoringV1ApiController::class, 'servers'])->name('servers');
            Route::get('/servers/{server}/metrics', [MonitoringV1ApiController::class, 'serverMetrics'])->name('server-metrics');
            Route::get('/monitors', [MonitoringV1ApiController::class, 'monitors'])->name('monitors');
            Route::post('/monitors', [MonitoringV1ApiController::class, 'storeMonitor'])->middleware('permission:monitoring.manage')->name('monitors.store');
            Route::get('/monitors/{monitor}/checks', [MonitoringV1ApiController::class, 'monitorChecks'])->name('monitor-checks');
            Route::get('/incidents', [MonitoringV1ApiController::class, 'incidents'])->name('incidents');
            Route::get('/alert-policies', [MonitoringV1ApiController::class, 'alertPolicies'])->name('alert-policies');
            Route::get('/monitors/export/json', [MonitoringV1ApiController::class, 'exportMonitors'])->middleware('permission:monitoring.manage')->name('monitors.export');
            Route::post('/monitors/import/json', [MonitoringV1ApiController::class, 'importMonitors'])->middleware('permission:monitoring.manage')->name('monitors.import');
            Route::get('/maintenance', [MonitoringV1ApiController::class, 'maintenanceWindows'])->name('maintenance.index');
            Route::post('/maintenance', [MonitoringV1ApiController::class, 'storeMaintenance'])->middleware('permission:monitoring.manage')->name('maintenance.store');
        });

        Route::prefix('api/crash-analyzer')->name('crash-analyzer.api.')->group(function () {
            Route::get('/servers/{server}/dashboard', [CrashAnalyzerController::class, 'dashboard'])->name('dashboard');
        });

        Route::prefix('api/crash-hunter')->name('crash-hunter.api.')->group(function () {
            Route::get('/servers/{server}/dashboard', [CrashHunterController::class, 'dashboard'])->name('dashboard');
            Route::post('/servers/{server}/agents', [CrashHunterAgentController::class, 'listAgents'])->name('agents.list');
            Route::post('/servers/{server}/agents/stop-all', [CrashHunterAgentController::class, 'stopAll'])->name('agents.stop-all');
        });
    });

    Route::middleware('permission:ai.view')->get('/ai', \Modules\AI\Livewire\AiAssistant::class)->name('ai.index');
    Route::redirect('/modules/ai', '/ai');

    Route::middleware('permission:modules.view')->group(function () {
        Route::get('/ssl', \Modules\SSL\Livewire\SslIndex::class)->name('ssl.index');
        Route::get('/nginx', \Modules\Nginx\Livewire\NginxIndex::class)->name('nginx.index');
        Route::get('/redis', \Modules\Redis\Livewire\RedisIndex::class)->name('redis.index');
        Route::get('/apache', \Modules\Apache\Livewire\ApacheIndex::class)->name('apache.index');
        Route::get('/ftp', \Modules\FTP\Livewire\FtpIndex::class)->name('ftp.index');
        Route::get('/dns', \Modules\DNS\Livewire\DnsIndex::class)->name('dns.index');
        Route::get('/applications', \Modules\Applications\Livewire\ApplicationsIndex::class)->name('applications.index');
        Route::get('/virtualizor', \Modules\Virtualizor\Livewire\VirtualizorIndex::class)->name('virtualizor.index');
        Route::get('/cluster', \Modules\Cluster\Livewire\ClusterIndex::class)->name('cluster.index');
        Route::get('/doctor', \Modules\Monitoring\Livewire\DoctorSuiteIndex::class)->name('doctor.index');
        Route::get('/security', \Modules\Security\Livewire\SecurityIndex::class)->name('security.index');
        Route::get('/crash-analyzer', \Modules\CrashAnalyzer\Livewire\CrashAnalyzerIndex::class)->name('crash-analyzer.index');

        $stubSlugs = array_keys(ModuleStubRegistry::infrastructure());
        if ($stubSlugs !== []) {
            Route::get('/modules/{slug}', ModuleStubIndex::class)
                ->where('slug', implode('|', $stubSlugs))
                ->name('modules.stub');
        }
    });

    Route::get('/firewall', \Modules\Firewall\Livewire\FirewallIndex::class)
        ->middleware('permission:modules.view')
        ->name('firewall.index');

    Route::get('/users', \Modules\Users\Livewire\UserIndex::class)
        ->middleware('permission:users.view')
        ->name('users.index');

    Route::prefix('crash-analyzer')->name('crash-analyzer.')->group(function () {
        Route::middleware('permission:monitoring.view')->group(function () {
            Route::get('/servers/{server}/export/json', [CrashAnalyzerExportController::class, 'json'])
                ->name('export.json');
            Route::get('/servers/{server}/export/csv', [CrashAnalyzerExportController::class, 'csv'])
                ->name('export.csv');
            Route::get('/servers/{server}/reports/{report}/export', [CrashAnalyzerExportController::class, 'pdf'])
                ->name('export.pdf');
            Route::get('/servers/{server}/reports/{report}/view', [CrashAnalyzerExportController::class, 'view'])
                ->name('report.view');
        });
    });

    Route::prefix('doctor')->name('doctor.')->group(function () {
        Route::middleware('permission:modules.view')->group(function () {
            Route::get('/servers/{server}/export/json', [DoctorSuiteExportController::class, 'json'])
                ->name('export.json');
            Route::get('/servers/{server}/export/csv', [DoctorSuiteExportController::class, 'csv'])
                ->name('export.csv');
            Route::get('/servers/{server}/export/html', [DoctorSuiteExportController::class, 'html'])
                ->name('export.html');
        });
    });

    Route::redirect('/modules/ssl', '/ssl');
    Route::redirect('/modules/firewall', '/firewall');
    Route::redirect('/modules/security', '/security');
    Route::redirect('/modules/users', '/users');

    Route::middleware('permission:updates.view')->get('/settings', \Modules\Updates\Livewire\SettingsIndex::class)->name('settings.index');
});
