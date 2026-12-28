<?php

declare(strict_types=1);

namespace App\Jobs\CrashHunter;

use App\Services\CrashHunter\CrashHunterDiskService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Dry-run horaire. N'applique la rétention que si l'admin a activé auto_apply.
 */
final class EnforceCrashHunterStorageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(CrashHunterDiskService $disk): void
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! is_dir('/opt/crashhunter')) {
            return;
        }

        $preview = $disk->preview();
        $disk->rememberAlert($preview['audit']);

        if ($disk->policy()['auto_apply']) {
            $applied = $disk->apply();
            $disk->rememberAlert($applied['audit']);
        }
    }
}
