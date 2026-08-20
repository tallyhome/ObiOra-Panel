<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\InstalledVersion;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

final class InstalledVersionTest extends TestCase
{
    public function test_prefers_version_file_over_git_tag(): void
    {
        $path = base_path('VERSION');
        $backup = is_readable($path) ? file_get_contents($path) : null;

        file_put_contents($path, "9.9.9\n");

        try {
            $version = (new InstalledVersion)->current();

            $this->assertSame('9.9.9', $version);
        } finally {
            if ($backup !== null) {
                file_put_contents($path, $backup);
            } else {
                @unlink($path);
            }
        }
    }

    public function test_latest_git_tag_ignores_laravel_v12_tags(): void
    {
        Process::fake([
            'git fetch*' => Process::result(''),
            'git tag*' => Process::result("v12.12.2\nv12.0.0\nv4.0.30\nv4.0.29\n"),
            'git *' => Process::result(''),
        ]);

        $latest = (new InstalledVersion)->latestGitTag();

        $this->assertSame('4.0.30', $latest);
    }
}
