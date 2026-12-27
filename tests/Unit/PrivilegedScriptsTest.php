<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\SystemExecutorInterface;
use App\DTOs\ProcessResult;
use App\Services\System\PrivilegedScriptRunner;
use App\Support\PrivilegedScripts;
use Tests\TestCase;

final class PrivilegedScriptsTest extends TestCase
{
    public function test_known_agent_script_is_allowed(): void
    {
        $this->assertTrue(PrivilegedScripts::isAllowed(base_path('agent/scripts/marketplace-exec.sh')));
        $this->assertTrue(PrivilegedScripts::isAllowed(base_path('agent/scripts/keepalived.sh')));
        $this->assertTrue(PrivilegedScripts::isAllowed(base_path('agent/scripts/obiora-wings.sh')));
    }

    public function test_unknown_script_is_rejected_by_runner(): void
    {
        $tmp = storage_path('app/tmp-evil.sh');
        file_put_contents($tmp, "#!/bin/sh\necho pwned\n");

        $executor = new class implements SystemExecutorInterface
        {
            public bool $called = false;

            public function run(string $command, array $options = []): ProcessResult
            {
                $this->called = true;

                return ProcessResult::success();
            }

            public function runScript(string $path, array $args = []): ProcessResult
            {
                return ProcessResult::success();
            }

            public function runAsUser(string $user, string $command, array $options = []): ProcessResult
            {
                return ProcessResult::success();
            }
        };

        $result = (new PrivilegedScriptRunner($executor))->run($tmp);
        @unlink($tmp);

        $this->assertFalse($executor->called);
        $this->assertFalse($result->successful);
        $this->assertStringContainsString('non autorisé', $result->output.$result->errorOutput);
    }
}
