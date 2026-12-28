<?php

declare(strict_types=1);

namespace App\Jobs\Security;

use App\Models\Server;
use App\Services\Security\SecurityScanProgressService;
use App\Services\Security\SecurityScanTriggerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TriggerSecurityScanJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Doit rester sous queue.retry_after (1900s). */
    public int $timeout = 780;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $serverId,
    ) {}

    public function handle(SecurityScanTriggerService $trigger): void
    {
        $server = Server::query()->find($this->serverId);

        if ($server === null) {
            return;
        }

        $result = $trigger->trigger($server);

        if (! $result['success']) {
            Log::warning('Security scan job failed', [
                'server_id' => $this->serverId,
                'message' => $result['message'],
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $progress = app(SecurityScanProgressService::class);
        $current = $progress->get($this->serverId);
        if (($current['status'] ?? '') === 'completed') {
            return;
        }

        $progress->finish($this->serverId, [
            'success' => false,
            'message' => 'Scan interrompu : '.($exception?->getMessage() ?: 'le worker a expiré.'),
            'output' => (string) ($current['output'] ?? ''),
        ]);
    }
}
