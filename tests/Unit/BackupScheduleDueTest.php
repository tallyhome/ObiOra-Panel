<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\BackupType;
use App\Models\BackupSchedule;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class BackupScheduleDueTest extends TestCase
{
    public function test_daily_schedule_is_due_on_matching_hour(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 03:10:00'));

        $due = new BackupSchedule([
            'type' => BackupType::Database,
            'frequency' => 'daily',
            'hour' => 3,
            'is_active' => true,
        ]);

        $this->assertTrue($due->isDue());

        $wrongHour = new BackupSchedule([
            'type' => BackupType::Files,
            'frequency' => 'daily',
            'hour' => 4,
            'is_active' => true,
        ]);

        $this->assertFalse($wrongHour->isDue());
    }

    public function test_already_ran_today_is_not_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 03:10:00'));

        $schedule = new BackupSchedule([
            'type' => BackupType::Database,
            'frequency' => 'daily',
            'hour' => 3,
            'is_active' => true,
            'last_run_at' => Carbon::parse('2026-12-27 03:01:00'),
        ]);

        $this->assertFalse($schedule->isDue());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
