<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Core\UpdateManager;
use App\Support\InstalledVersion;
use App\Support\VersionComparator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

final class UpdateManagerTest extends TestCase
{
    use RefreshDatabase;

    private string $originalVersion = '';

    protected function setUp(): void
    {
        parent::setUp();
        $path = base_path('VERSION');
        $this->originalVersion = is_readable($path) ? (string) file_get_contents($path) : "4.0.23\n";
    }

    protected function tearDown(): void
    {
        file_put_contents(base_path('VERSION'), $this->originalVersion !== '' ? $this->originalVersion : "4.0.23\n");
        parent::tearDown();
    }

    public function test_detects_update_when_github_release_is_newer(): void
    {
        file_put_contents(base_path('VERSION'), "1.8.9\n");

        // Évite que les tags git locaux (ex. v4.0.29) écrasent le fake HTTP.
        Process::fake([
            'git *' => Process::result(''),
        ]);

        Http::fake([
            'api.github.com/repos/*/releases/latest' => Http::response([
                'tag_name' => 'v1.9.2',
                'html_url' => 'https://github.com/tallyhome/ObiOra-Panel/releases/tag/v1.9.2',
            ]),
            'api.github.com/repos/*/tags*' => Http::response([
                ['name' => 'v1.9.2'],
            ]),
        ]);

        $manager = new UpdateManager(new VersionComparator, new InstalledVersion);
        $result = $manager->checkForUpdates(fresh: true);

        $this->assertTrue($result['available']);
        $this->assertSame('1.9.2', $result['latest']);
        $this->assertSame('1.8.9', $result['current']);
    }

    public function test_falls_back_to_releases_list_when_latest_endpoint_fails(): void
    {
        file_put_contents(base_path('VERSION'), "1.8.9\n");

        Process::fake([
            'git *' => Process::result(''),
        ]);

        Http::fake([
            'api.github.com/repos/*/releases/latest' => Http::response([], 404),
            'api.github.com/repos/*/releases*' => Http::response([
                [
                    'tag_name' => 'v1.9.1',
                    'draft' => false,
                    'prerelease' => false,
                    'html_url' => 'https://github.com/tallyhome/ObiOra-Panel/releases/tag/v1.9.1',
                ],
            ]),
            'api.github.com/repos/*/tags*' => Http::response([
                ['name' => 'v1.9.0'],
            ]),
        ]);

        $manager = new UpdateManager(new VersionComparator, new InstalledVersion);
        $result = $manager->checkForUpdates(fresh: true);

        $this->assertTrue($result['available']);
        $this->assertSame('1.9.1', $result['latest']);
    }

    public function test_prefers_newer_git_tag_over_stale_github_latest_release(): void
    {
        file_put_contents(base_path('VERSION'), "4.0.20\n");

        Process::fake([
            'git fetch*' => Process::result(''),
            'git tag*' => Process::result("v4.0.22\nv4.0.21\nv2.1.38\n"),
            'git *' => Process::result(''),
        ]);

        Http::fake([
            'api.github.com/repos/*/releases/latest' => Http::response([
                'tag_name' => 'v2.1.38',
                'html_url' => 'https://github.com/tallyhome/ObiOra-Panel/releases/tag/v2.1.38',
            ]),
            'api.github.com/repos/*/tags*' => Http::response([
                ['name' => 'v4.0.22'],
                ['name' => 'v4.0.21'],
                ['name' => 'v2.1.38'],
            ]),
        ]);

        $manager = new UpdateManager(new VersionComparator, new InstalledVersion);
        $result = $manager->checkForUpdates(fresh: true);

        $this->assertSame('4.0.22', $result['latest']);
        $this->assertTrue($result['available']);
        $this->assertFalse(
            version_compare((string) $result['latest'], (string) $result['current'], '<'),
            'latest ne doit jamais être un downgrade'
        );
    }

    public function test_github_and_git_v12_tags_are_ignored_in_favor_of_panel_release(): void
    {
        file_put_contents(base_path('VERSION'), "4.0.20\n");

        Process::fake([
            'git fetch*' => Process::result(''),
            'git tag*' => Process::result("v12.12.2\nv12.0.0\nv4.0.30\nv4.0.29\n"),
            'git *' => Process::result(''),
        ]);

        Http::fake([
            'api.github.com/repos/*/releases/latest' => Http::response([
                'tag_name' => 'v12.12.2',
                'html_url' => 'https://github.com/Obiora-Dev/obiora-panel/releases/tag/v12.12.2',
            ]),
            'api.github.com/repos/*/releases*' => Http::response([
                [
                    'tag_name' => 'v12.12.2',
                    'draft' => false,
                    'prerelease' => false,
                    'html_url' => 'https://github.com/Obiora-Dev/obiora-panel/releases/tag/v12.12.2',
                ],
                [
                    'tag_name' => 'v4.0.30',
                    'draft' => false,
                    'prerelease' => false,
                    'html_url' => 'https://github.com/Obiora-Dev/obiora-panel/releases/tag/v4.0.30',
                ],
            ]),
            'api.github.com/repos/*/tags*' => Http::response([
                ['name' => 'v12.12.2'],
                ['name' => 'v4.0.30'],
                ['name' => 'v4.0.29'],
            ]),
        ]);

        $manager = new UpdateManager(new VersionComparator, new InstalledVersion);
        $result = $manager->checkForUpdates(fresh: true);

        $this->assertSame('4.0.30', $result['latest']);
        $this->assertTrue($result['available']);
        $this->assertSame('4.0.20', $result['current']);
    }

    public function test_cached_check_does_not_hit_network(): void
    {
        file_put_contents(base_path('VERSION'), "4.0.0\n");

        Cache::put(UpdateManager::STATUS_CACHE_KEY, [
            'current' => '4.0.0',
            'latest' => '4.0.31',
            'available' => true,
            'changelog_url' => 'https://example.test/changelog',
            'commits_behind' => 0,
            'error' => null,
            'checked_at' => '2026-08-20T10:00:00+00:00',
        ], now()->addHours(6));

        Http::fake();
        Process::fake();

        $manager = new UpdateManager(new VersionComparator, new InstalledVersion);
        $result = $manager->checkForUpdates(fresh: false);

        Http::assertNothingSent();
        $this->assertTrue($result['available']);
        $this->assertSame('4.0.31', $result['latest']);
        $this->assertTrue($manager->cachedUpdateAvailable());
    }

    public function test_offline_snapshot_when_cache_empty_does_not_hit_network(): void
    {
        Cache::flush();
        Http::fake();
        Process::fake();

        $manager = new UpdateManager(new VersionComparator, new InstalledVersion);
        $result = $manager->checkForUpdates(fresh: false);

        Http::assertNothingSent();
        $this->assertFalse($result['available']);
        $this->assertNull($result['latest']);
        $this->assertFalse($manager->cachedUpdateAvailable());
    }
}
