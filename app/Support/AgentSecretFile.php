<?php

declare(strict_types=1);

namespace App\Support;

final class AgentSecretFile
{
    public static function put(string $prefix, string $contents): string
    {
        $dir = storage_path('app/tmp');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $path = $dir.'/'.$prefix.'-'.bin2hex(random_bytes(8));
        file_put_contents($path, $contents);
        chmod($path, 0600);

        return $path;
    }
}
