<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\VersionComparator;
use Tests\TestCase;

final class VersionComparatorTest extends TestCase
{
    public function test_panel_releases_are_three_part_semver_majors_1_to_9(): void
    {
        $cmp = new VersionComparator;

        $this->assertTrue($cmp->isPanelRelease('4.0.30'));
        $this->assertTrue($cmp->isPanelRelease('v1.9.41'));
        $this->assertFalse($cmp->isPanelRelease('12.12.2'));
        $this->assertFalse($cmp->isPanelRelease('v12.0.0'));
        $this->assertFalse($cmp->isPanelRelease('4.0.0-BETA3'));
        $this->assertFalse($cmp->isPanelRelease('main'));
    }

    public function test_is_newer_ignores_laravel_tags(): void
    {
        $cmp = new VersionComparator;

        $this->assertTrue($cmp->isNewer('4.0.30', '4.0.29'));
        $this->assertFalse($cmp->isNewer('12.12.2', '4.0.30'));
        $this->assertTrue($cmp->isNewer('4.0.30', '12.12.2'));
        $this->assertFalse($cmp->isNewer('4.0.0-BETA3', '1.0.0'));
    }
}
