<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Website;
use App\Services\Web\SiteFileManager;
use InvalidArgumentException;
use Tests\TestCase;

final class SiteFileManagerJailTest extends TestCase
{
    public function test_rejects_path_traversal(): void
    {
        $manager = app(SiteFileManager::class);
        $website = new Website(['document_root' => '/var/www/example.com']);

        $this->expectException(InvalidArgumentException::class);
        $manager->list($website, '../etc');
    }
}
