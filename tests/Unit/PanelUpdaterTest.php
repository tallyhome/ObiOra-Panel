<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Core\PanelUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

final class PanelUpdaterTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_update_refuses_when_integrity_check_fails(): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->markTestSkipped('MAJ panel uniquement sur Linux.');
        }

        // VERSION est critique et n'est pas restauré par restoreFromGit (install/ seulement).
        $versionPath = base_path('VERSION');
        $original = (string) file_get_contents($versionPath);
        unlink($versionPath);

        try {
            $updater = $this->app->make(PanelUpdater::class);
            $result = $updater->queueUpdate();

            $this->assertFalse($result['success']);
            $this->assertStringContainsString('intégrité', strtolower($result['message']));
        } finally {
            file_put_contents($versionPath, $original);
        }
    }

    public function test_queue_update_refuses_when_no_release_available(): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->markTestSkipped('MAJ panel uniquement sur Linux.');
        }

        $versionPath = base_path('VERSION');
        $original = (string) file_get_contents($versionPath);
        file_put_contents($versionPath, "9.9.9\n");

        Http::fake([
            'api.github.com/repos/*/releases/latest' => Http::response([
                'tag_name' => 'v9.9.9',
                'html_url' => 'https://example.com/release',
            ]),
            'api.github.com/repos/*/releases*' => Http::response([
                [
                    'tag_name' => 'v9.9.9',
                    'draft' => false,
                    'prerelease' => false,
                    'html_url' => 'https://example.com/release',
                ],
            ]),
            'api.github.com/repos/*/tags*' => Http::response([
                ['name' => 'v9.9.9'],
            ]),
        ]);

        Process::fake([
            'git *' => Process::result(''),
        ]);

        try {
            $updater = $this->app->make(PanelUpdater::class);
            $result = $updater->queueUpdate();

            $this->assertFalse($result['success']);
        } finally {
            file_put_contents($versionPath, $original);
        }
    }
}
