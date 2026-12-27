<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\Virtualizor\VirtualizorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class VirtualizorClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_os_templates_from_api(): void
    {
        Setting::query()->create([
            'group' => 'virtualizor',
            'key' => 'virtualizor.api_url',
            'value' => ['url' => 'https://vz.example.com:4085'],
            'is_public' => false,
        ]);
        Setting::query()->create([
            'group' => 'virtualizor',
            'key' => 'virtualizor.api_key',
            'value' => ['key' => 'test-key'],
            'is_public' => false,
        ]);

        Http::fake([
            '*' => Http::response([
                'ostemplates' => [
                    '101' => ['osid' => 101, 'name' => 'Ubuntu 22.04'],
                    '202' => ['osid' => 202, 'name' => 'Debian 12'],
                ],
            ], 200),
        ]);

        $list = app(VirtualizorClient::class)->listOsTemplates();

        $this->assertCount(2, $list);
        $this->assertSame('101', $list[0]['osid']);
        $this->assertSame('Ubuntu 22.04', $list[0]['name']);
    }
}
