<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CrashAnalyzerController;
use App\Http\Controllers\Api\CrashHunterAgentController;
use App\Http\Controllers\Api\CrashHunterController;
use App\Http\Controllers\Api\DiagnosticReportController;
use App\Http\Controllers\Api\MonitoringFleetController;
use App\Http\Controllers\Api\MonitoringV1ApiController;
use App\Http\Controllers\ApplicationIconController;
use App\Http\Controllers\CrashAnalyzerExportController;
use App\Http\Controllers\DemoEnterController;
use App\Http\Controllers\DoctorSuiteExportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MarketplaceInstallSetupController;
use App\Http\Controllers\MonitoringSlaExportController;
use App\Http\Controllers\MonitoringStreamController;
use App\Http\Controllers\MonitorVisitController;
use App\Http\Controllers\PanelHealthController;
use App\Http\Controllers\PrometheusMetricsController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Modules\ModuleStubIndex;
use App\Livewire\Setup\CreateAdmin;
use App\Support\AgentBundlePublisher;
use App\Support\ModuleStubRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Modules\AI\Livewire\AiAssistant;
use Modules\Apache\Livewire\ApacheIndex;
use Modules\Applications\Livewire\ApplicationsIndex;
use Modules\Backup\Livewire\BackupCreate;
use Modules\Backup\Livewire\BackupList;
use Modules\Backup\Livewire\BackupShow;
use Modules\Cluster\Livewire\ClusterIndex;
use Modules\CrashAnalyzer\Livewire\CrashAnalyzerIndex;
use Modules\Dashboard\Livewire\DashboardIndex;
use Modules\DNS\Livewire\DnsIndex;
use Modules\Docker\Livewire\DockerIndex;
use Modules\Firewall\Livewire\FirewallIndex;
use Modules\FTP\Livewire\FtpIndex;
use Modules\Games\Livewire\GamesIndex;
use Modules\Mail\Livewire\MailIndex;
use Modules\Monitoring\Livewire\DoctorSuiteIndex;
use Modules\Monitoring\Livewire\MonitoringAlertsIndex;
use Modules\Monitoring\Livewire\MonitoringHubIndex;
use Modules\Monitoring\Livewire\MonitoringIncidentsIndex;
use Modules\Monitoring\Livewire\MonitoringIndex;
use Modules\Monitoring\Livewire\MonitoringMaintenanceIndex;
use Modules\Monitoring\Livewire\MonitoringMonitorShow;
use Modules\Monitoring\Livewire\MonitoringMonitorsIndex;
use Modules\Monitoring\Livewire\MonitoringPreferencesIndex;
use Modules\Monitoring\Livewire\MonitoringServerMetricsIndex;
use Modules\Monitoring\Livewire\MonitoringServerShow;
use Modules\Monitoring\Livewire\MonitoringServersIndex;
use Modules\Monitoring\Livewire\MonitoringStatusPageSettings;
use Modules\Monitoring\Livewire\PublicStatusPage;
use Modules\MySQL\Livewire\DatabaseCreate;
use Modules\MySQL\Livewire\DatabaseList;
use Modules\MySQL\Livewire\DatabaseShow;
use Modules\Nginx\Livewire\NginxIndex;
use Modules\PHP\Livewire\PhpIndex;
use Modules\Plugins\Livewire\PluginMarketplace;
use Modules\Redis\Livewire\RedisIndex;
use Modules\Security\Livewire\SecurityIndex;
use Modules\Servers\Livewire\ServerCreate;
use Modules\Servers\Livewire\ServerList;
use Modules\Servers\Livewire\ServerShow;
use Modules\Services\Livewire\ServiceList;
use Modules\SSL\Livewire\SslIndex;
use Modules\Updates\Livewire\SettingsIndex;
use Modules\Users\Livewire\ProfileIndex;
use Modules\Users\Livewire\UserIndex;
use Modules\Virtualizor\Livewire\VirtualizorIndex;
use Modules\Websites\Livewire\WebsiteCreate;
use Modules\Websites\Livewire\WebsiteFiles;
use Modules\Websites\Livewire\WebsiteList;
use Modules\Websites\Livewire\WebsiteShow;

Route::middleware('setup')->group(function () {
    Route::get('/setup', CreateAdmin::class)->name('setup');
    Route::get('/login', Login::class)->name('login')->middleware('guest');
    Route::get('/login/2fa', TwoFactorChallenge::class)->name('two-factor.challenge')->middleware('guest');
});

Route::get('/locale/{locale}', LocaleController::class)->name('locale');

Route::get('/demo/enter/{user}', DemoEnterController::class)
    ->middleware('signed')
    ->name('demo.enter');

Route::get('/panel-health', PanelHealthController::class)->name('panel.health');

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

Route::get('/status', PublicStatusPage::class)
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
    Route::get('/profile', ProfileIndex::class)->name('profile.index');

    Route::middleware('permission:dashboard.view')->get('/dashboard', DashboardIndex::class)->name('dashboard');

    Route::get('/servers/create', ServerCreate::class)->middleware('permission:servers.manage')->name('servers.create');

    Route::middleware('permission:servers.view')->prefix('servers')->name('servers.')->group(function () {
        Route::get('/', ServerList::class)->name('index');
        Route::get('/{server}', ServerShow::class)->name('show');
    });

    Route::middleware('permission:services.view')->get('/services', ServiceList::class)->name('services.index');

    Route::get('/websites/create', WebsiteCreate::class)
        ->middleware('permission:websites.manage')
        ->name('websites.create');

    Route::middleware('permission:websites.view')->prefix('websites')->name('websites.')->group(function () {
        Route::get('/', WebsiteList::class)->name('index');
        Route::get('/{website}', WebsiteShow::class)->name('show');
        Route::get('/{website}/files', WebsiteFiles::class)->name('files');
    });

    Route::get('/databases/create', DatabaseCreate::class)
        ->middleware('permission:databases.manage')
        ->name('databases.create');

    Route::middleware('permission:databases.view')->prefix('databases')->name('databases.')->group(function () {
        Route::get('/', DatabaseList::class)->name('index');
        Route::get('/{database}', DatabaseShow::class)->name('show');
    });

    Route::middleware('permission:docker.view')->get('/docker', DockerIndex::class)->name('docker.index');

    Route::get('/backups/create', BackupCreate::class)
        ->middleware('permission:backups.manage')
        ->name('backups.create');

    Route::middleware('permission:backups.view')->prefix('backups')->name('backups.')->group(function () {
        Route::get('/', BackupList::class)->name('index');
        Route::get('/{backup}', BackupShow::class)->name('show');
    });

    Route::middleware('permission:plugins.view')->group(function () {
        Route::get('/plugins', PluginMarketplace::class)->name('plugins.index');
        Route::get('/plugins/icons/{slug}', ApplicationIconController::class)->name('plugins.icon');
    });
    Route::post('/plugins/install-setup', [MarketplaceInstallSetupController::class, 'store'])
        ->middleware('permission:plugins.manage')
        ->name('plugins.install-setup');

    Route::middleware('permission:monitoring.view')->group(function () {
        Route::get('/monitoring', MonitoringHubIndex::class)->name('monitoring.index');
        Route::get('/monitoring/fleet', MonitoringIndex::class)->name('monitoring.fleet');
        Route::get('/monitoring/servers', MonitoringServersIndex::class)->name('monitoring.servers');
        Route::get('/monitoring/servers/{server}', MonitoringServerShow::class)->name('monitoring.servers.show');
        Route::get('/monitoring/servers/{server}/metrics', MonitoringServerMetricsIndex::class)->name('monitoring.servers.metrics');
        Route::get('/monitoring/servers/{server}/sla-report', MonitoringSlaExportController::class)->name('monitoring.servers.sla-report');
        Route::get('/monitoring/monitors', MonitoringMonitorsIndex::class)->name('monitoring.monitors');
        Route::get('/monitoring/monitors/{monitor}', MonitoringMonitorShow::class)->name('monitoring.monitors.show');
        Route::get('/monitoring/incidents', MonitoringIncidentsIndex::class)->name('monitoring.incidents');
        Route::get('/monitoring/incidents/logs', MonitoringIncidentsIndex::class)->name('monitoring.incidents.logs');
        Route::get('/monitoring/alerts', MonitoringAlertsIndex::class)->name('monitoring.alerts');
        Route::get('/monitoring/alerts/contacts', MonitoringAlertsIndex::class)->name('monitoring.alerts.contacts');
        Route::get('/monitoring/alerts/notifications', MonitoringAlertsIndex::class)->name('monitoring.alerts.notifications');
        Route::get('/monitoring/maintenance', MonitoringMaintenanceIndex::class)->name('monitoring.maintenance');
        Route::get('/monitoring/preferences', MonitoringPreferencesIndex::class)->name('monitoring.preferences');
        Route::get('/monitoring/settings/retention', MonitoringPreferencesIndex::class)->name('monitoring.settings.retention');
        Route::get('/monitoring/settings/status-page', MonitoringStatusPageSettings::class)->name('monitoring.settings.status-page');

        Route::prefix('api/monitoring')->name('monitoring.api.')->group(function () {
            Route::get('/summary', [MonitoringFleetController::class, 'summary'])->name('summary');
            Route::get('/fleet', [MonitoringFleetController::class, 'fleet'])->name('fleet');
            Route::get('/stream', [MonitoringStreamController::class, 'stream'])->name('stream');
            Route::get('/servers/{server}/ping-history', [MonitoringFleetController::class, 'pingHistory'])->name('ping-history');
            Route::get('/servers/{server}/score-history', [MonitoringFleetController::class, 'scoreHistory'])->name('score-history');
            Route::get('/servers/{server}/compare', [MonitoringFleetController::class, 'compare'])->name('compare');
            Route::post('/alerts/{alert}/read', [MonitoringFleetController::class, 'markAlertRead'])->name('alerts.read');
            Route::post('/alerts/read-all', [MonitoringFleetController::class, 'markAllAlertsRead'])->name('alerts.read-all');
            Route::get('/servers/{server}/metrics', [MonitoringFleetController::class, 'serverMetrics'])->name('server-metrics');
            Route::get('/servers/{server}/install-command', [MonitoringFleetController::class, 'installCommand'])->name('install-command');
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

    Route::middleware('permission:mail.view')->get('/mail', MailIndex::class)->name('mail.index');
    Route::middleware('permission:games.view')->get('/games', GamesIndex::class)->name('games.index');

    Route::middleware('permission:ai.view')->get('/ai', AiAssistant::class)->name('ai.index');
    Route::redirect('/modules/ai', '/ai');

    Route::middleware('permission:modules.view')->group(function () {
        Route::get('/ssl', SslIndex::class)->name('ssl.index');
        Route::get('/php', PhpIndex::class)->name('php.index');
        Route::get('/nginx', NginxIndex::class)->name('nginx.index');
        Route::get('/redis', RedisIndex::class)->name('redis.index');
        Route::get('/apache', ApacheIndex::class)->name('apache.index');
        Route::get('/ftp', FtpIndex::class)->name('ftp.index');
        Route::get('/dns', DnsIndex::class)->name('dns.index');
        Route::get('/applications', ApplicationsIndex::class)->name('applications.index');
        Route::get('/virtualizor', VirtualizorIndex::class)->name('virtualizor.index');
        Route::get('/cluster', ClusterIndex::class)->name('cluster.index');
        Route::get('/doctor', DoctorSuiteIndex::class)->name('doctor.index');
        Route::get('/security', SecurityIndex::class)->name('security.index');
        Route::get('/crash-analyzer', CrashAnalyzerIndex::class)->name('crash-analyzer.index');

        $stubSlugs = array_keys(ModuleStubRegistry::infrastructure());
        if ($stubSlugs !== []) {
            Route::get('/modules/{slug}', ModuleStubIndex::class)
                ->where('slug', implode('|', $stubSlugs))
                ->name('modules.stub');
        }
    });

    Route::get('/firewall', FirewallIndex::class)
        ->middleware('permission:modules.view')
        ->name('firewall.index');

    Route::get('/users', UserIndex::class)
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

    Route::middleware('permission:updates.view')->get('/settings', SettingsIndex::class)->name('settings.index');
});
