<?php

declare(strict_types=1);

namespace App\Services\Virtualizor;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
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

    /**
     * @return array{success: bool, message: string}
     */
    /**
     * @return list<array{osid: string, name: string}>
     */
    public function listOsTemplates(): array
    {
        $url = $this->setting('virtualizor.api_url');
        $key = $this->setting('virtualizor.api_key');
        if ($url === '' || $key === '') {
            return [];
        }

        try {
            $response = Http::timeout(15)->acceptJson()->get(rtrim($url, '/').'/index.php', [
                'act' => 'ostemplates',
                'api' => 'json',
                'apikey' => $key,
            ]);
            if (! $response->successful()) {
                return [];
            }
            $json = $response->json();
            $raw = is_array($json) ? ($json['ostemplates'] ?? $json['oslist'] ?? $json['os'] ?? []) : [];
            $list = [];
            if (is_array($raw)) {
                foreach ($raw as $id => $row) {
                    if (is_string($row)) {
                        $list[] = ['osid' => (string) $id, 'name' => $row];

                        continue;
                    }
                    if (! is_array($row)) {
                        continue;
                    }
                    $osid = (string) ($row['osid'] ?? $id);
                    $name = (string) ($row['name'] ?? $row['os'] ?? $row['filename'] ?? $osid);
                    if ($osid !== '') {
                        $list[] = ['osid' => $osid, 'name' => $name];
                    }
                }
            }

            return $list;
        } catch (\Throwable) {
            return [];
        }
    }

    public function createVps(string $hostname, int $ramMb, int $diskGb, string $password, string $osid = ''): array
    {
        $params = [
            'hostname' => $hostname,
            'ram' => $ramMb,
            'disk' => $diskGb,
            'passwd' => $password,
        ];
        if ($osid !== '') {
            $params['osid'] = $osid;
        }

        return $this->mutate('addvs', $params);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function rebuildVps(string $vpsId, string $osid = ''): array
    {
        $params = ['vpsid' => $vpsId];
        if ($osid !== '') {
            $params['osid'] = $osid;
        }

        return $this->mutate('rebuild', $params);
    }

    public function storeApiKey(string $url, string $key): void
    {
        Setting::query()->updateOrCreate(
            ['group' => 'virtualizor', 'key' => 'virtualizor.api_url'],
            ['value' => ['url' => $url], 'is_public' => false],
        );

        if ($key !== '') {
            Setting::query()->updateOrCreate(
                ['group' => 'virtualizor', 'key' => 'virtualizor.api_key'],
                ['value' => ['key' => 'enc:'.Crypt::encryptString($key)], 'is_public' => false],
            );
        }
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array{success: bool, message: string}
     */
    private function mutate(string $act, array $params): array
    {
        $url = $this->setting('virtualizor.api_url');
        $key = $this->setting('virtualizor.api_key');
        if ($url === '' || $key === '') {
            return ['success' => false, 'message' => 'API Virtualizor non configurée.'];
        }

        try {
            $response = Http::timeout(30)->asForm()->post(rtrim($url, '/').'/index.php', array_merge([
                'act' => $act,
                'api' => 'json',
                'apikey' => $key,
            ], $params));

            if (! $response->successful()) {
                return ['success' => false, 'message' => 'HTTP '.$response->status()];
            }

            return ['success' => true, 'message' => 'Requête Virtualizor envoyée.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function setting(string $key): string
    {
        $row = Setting::query()->where('key', $key)->first();
        $value = $row?->value;
        $raw = is_array($value) ? (string) ($value['url'] ?? $value['key'] ?? '') : (string) ($value ?? '');

        if ($key === 'virtualizor.api_key' && str_starts_with($raw, 'enc:')) {
            try {
                return Crypt::decryptString(substr($raw, 4));
            } catch (\Throwable) {
                return '';
            }
        }

        return $raw;
    }
}
