<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\DiagnosticReport;
use App\Models\Server;
use App\Services\Diagnostics\DiagnosticsDiskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DiagnosticsDiskServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_keeps_the_latest_doctor_report_per_server(): void
    {
        $server = Server::factory()->master()->create();

        foreach ([10, 20, 30] as $score) {
            DiagnosticReport::query()->create([
                'server_id' => $server->id,
                'score' => $score,
                'status' => 'warning',
                'report_json' => ['score' => $score],
                'generated_at' => now(),
            ]);
        }

        $result = app(DiagnosticsDiskService::class)->purge();

        $this->assertTrue($result['success']);
        $this->assertSame(1, DiagnosticReport::query()->count());
        $this->assertSame(30, (int) DiagnosticReport::query()->value('score'));
    }
}
