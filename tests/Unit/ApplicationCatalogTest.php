<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Applications\ApplicationCatalog;
use App\Support\ManifestParser;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class ApplicationCatalogTest extends TestCase
{
    public function test_all_is_stable_within_the_same_instance(): void
    {
        $catalog = new ApplicationCatalog(new ManifestParser);

        $first = $catalog->all();
        $second = $catalog->all();

        $this->assertGreaterThan(10, $first->count());
        $this->assertSame($first->count(), $second->count());
        $this->assertNotNull($catalog->find((string) $first->first()?->slug));
    }

    public function test_catalog_is_stored_in_cache(): void
    {
        Cache::flush();

        $catalog = new ApplicationCatalog(new ManifestParser);
        $catalog->all();

        $this->assertTrue(Cache::has('obiora:application_catalog'));
    }
}
