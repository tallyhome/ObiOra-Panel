<?php

declare(strict_types=1);

namespace App\Services\Virtualizor;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;

final class VirtualizorClient
{
    /**
     * @return array{configured: bool, url: string, vps: list<array<string, mixed>>, error: ?string}
     */
    public function listVps(): array
    {
        $url = $this->setting('virtualizor.api_url');
        $key = $this->setting('virtualizor.api_key');

        if ($url === '' || $key === '') {
            return ['configured' => false, 'url' => '', 'vps' => [], 'error' => null];
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->get(rtrim($url, '/').'/index.php', [
                    'act' => 'vs',
                    'api' => 'json',
                    'apikey' => $key,
                ]);

            if (! $response->successful()) {
                return [
                    'configured' => true,
                    'url' => $url,
                    'vps' => [],
                    'error' => 'API Virtualizor HTTP '.$response->status(),
                ];
            }

            $json = $response->json();
            $vs = is_array($json) ? ($json['vs'] ?? $json['vps'] ?? []) : [];
            $list = [];

            if (is_array($vs)) {
                foreach ($vs as $id => $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $list[] = [
                        'id' => $row['vpsid'] ?? $id,
                        'hostname' => $row['hostname'] ?? $row['vps_name'] ?? '—',
                        'ip' => $row['ips'][0] ?? ($row['ip'] ?? '—'),
                        'status' => $row['status'] ?? $row['state'] ?? 'unknown',
                    ];
                }
            }

            return ['configured' => true, 'url' => $url, 'vps' => $list, 'error' => null];
        } catch (\Throwable $e) {
            return [
                'configured' => true,
                'url' => $url,
                'vps' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    private function setting(string $key): string
    {
        $row = Setting::query()->where('key', $key)->first();
        $value = $row?->value;

        if (is_array($value)) {
            return (string) ($value['url'] ?? $value['key'] ?? '');
        }

        return (string) ($value ?? '');
    }
}
