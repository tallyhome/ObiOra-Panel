<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Support\InstalledVersion;
use App\Support\VersionComparator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class UpdateManager
{
    public const STATUS_CACHE_KEY = 'obiora:update_status';

    public const STATUS_CACHE_HOURS = 6;

    public function __construct(
        private readonly VersionComparator $versionComparator,
        private readonly InstalledVersion $installedVersion,
    ) {}

    /**
     * Badge sidebar : lecture cache uniquement (pas de git fetch / GitHub).
     */
    public function cachedUpdateAvailable(): bool
    {
        $cached = Cache::get(self::STATUS_CACHE_KEY);

        if (! is_array($cached)) {
            return false;
        }

        return $this->reconcileCachedStatus($cached)['available'] ?? false;
    }

    /**
     * @return array{
     *     current: string,
     *     latest: ?string,
     *     available: bool,
     *     changelog_url: ?string,
     *     commits_behind: ?int,
     *     error: ?string,
     *     checked_at: ?string
     * }
     */
    public function checkForUpdates(bool $fresh = false): array
    {
        if (! $fresh) {
            $cached = Cache::get(self::STATUS_CACHE_KEY);
            if (is_array($cached)) {
                return $this->reconcileCachedStatus($cached);
            }

            return $this->offlineSnapshot();
        }

        try {
            $status = $this->performRemoteCheck();
            Cache::put(self::STATUS_CACHE_KEY, $status, now()->addHours(self::STATUS_CACHE_HOURS));

            return $status;
        } catch (\Throwable $e) {
            Log::warning('Check MAJ — exception, fallback cache/offline', [
                'message' => $e->getMessage(),
            ]);

            $cached = Cache::get(self::STATUS_CACHE_KEY);
            if (is_array($cached)) {
                $status = $this->reconcileCachedStatus($cached);
                $status['error'] = $status['error'] ?? 'Vérification MAJ interrompue : '.$e->getMessage();

                return $status;
            }

            $offline = $this->offlineSnapshot();
            $offline['error'] = 'Vérification MAJ indisponible : '.$e->getMessage();

            return $offline;
        }
    }

    /**
     * @param  array<string, mixed>  $cached
     * @return array{
     *     current: string,
     *     latest: ?string,
     *     available: bool,
     *     changelog_url: ?string,
     *     commits_behind: ?int,
     *     error: ?string,
     *     checked_at: ?string
     * }
     */
    private function reconcileCachedStatus(array $cached): array
    {
        $current = $this->installedVersion->current();
        $latest = is_string($cached['latest'] ?? null)
            ? $this->versionComparator->normalize((string) $cached['latest'])
            : null;
        if ($latest !== null && ! $this->versionComparator->isPanelRelease($latest)) {
            $latest = null;
        }

        $commitsBehind = (int) ($cached['commits_behind'] ?? 0);
        $availableByVersion = $latest !== null && $this->versionComparator->isNewer($latest, $current);
        $availableByGit = $commitsBehind > 0
            && ($latest === null || ! $this->versionComparator->isNewer($current, $latest));

        return [
            'current' => $current,
            'latest' => $latest,
            'available' => $availableByVersion || $availableByGit,
            'changelog_url' => is_string($cached['changelog_url'] ?? null) ? $cached['changelog_url'] : null,
            'commits_behind' => $commitsBehind,
            'error' => is_string($cached['error'] ?? null) ? $cached['error'] : null,
            'checked_at' => is_string($cached['checked_at'] ?? null) ? $cached['checked_at'] : null,
        ];
    }

    /**
     * @return array{
     *     current: string,
     *     latest: ?string,
     *     available: bool,
     *     changelog_url: ?string,
     *     commits_behind: ?int,
     *     error: ?string,
     *     checked_at: ?string
     * }
     */
    private function offlineSnapshot(): array
    {
        $current = $this->installedVersion->current();

        return [
            'current' => $current,
            'latest' => null,
            'available' => false,
            'changelog_url' => null,
            'commits_behind' => 0,
            'error' => null,
            'checked_at' => null,
        ];
    }

    /**
     * @return array{
     *     current: string,
     *     latest: ?string,
     *     available: bool,
     *     changelog_url: ?string,
     *     commits_behind: ?int,
     *     error: ?string,
     *     checked_at: ?string
     * }
     */
    private function performRemoteCheck(): array
    {
        $current = $this->installedVersion->current();
        $this->installedVersion->forgetRemoteCaches();
        $commitsBehind = $this->installedVersion->commitsBehindMain(fetchRemote: true);

        $githubKey = 'obiora:update_check:'.md5((string) config('obiora.github.repository'));
        Cache::forget($githubKey);

        /** @var array{latest: ?string, changelog_url: ?string, error: ?string} $remote */
        $remote = $this->fetchLatestRelease();

        $latest = is_string($remote['latest'] ?? null) ? $this->versionComparator->normalize((string) $remote['latest']) : null;
        if ($latest !== null && ! $this->versionComparator->isPanelRelease($latest)) {
            $latest = null;
        }

        $gitTag = $this->installedVersion->latestGitTag(fetchRemote: true);

        if ($gitTag !== null && $this->versionComparator->isPanelRelease($gitTag)
            && ($latest === null || $this->versionComparator->isNewer($gitTag, $latest))) {
            $latest = $gitTag;
            $remote['changelog_url'] ??= 'https://github.com/'.config('obiora.github.repository').'/releases/tag/v'.$gitTag;
        }

        $commitsBehind = $commitsBehind ?? 0;
        $availableByVersion = $latest !== null && $this->versionComparator->isNewer($latest, $current);
        $availableByGit = $commitsBehind > 0
            && ($latest === null || ! $this->versionComparator->isNewer($current, $latest));

        return [
            'current' => $current,
            'latest' => $latest,
            'available' => $availableByVersion || $availableByGit,
            'changelog_url' => $remote['changelog_url'],
            'commits_behind' => $commitsBehind,
            'error' => $remote['error'],
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{latest: ?string, changelog_url: ?string, error: ?string}
     */
    private function fetchLatestRelease(): array
    {
        $repository = (string) config('obiora.github.repository');
        $current = $this->installedVersion->current();
        $baseUrl = rtrim((string) config('obiora.github.api_url'), '/');

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'ObiOra-Panel/'.$current,
                    'X-GitHub-Api-Version' => '2022-11-28',
                ])
                ->get("{$baseUrl}/repos/{$repository}/releases/latest");

            if ($response->successful()) {
                $latest = $this->versionComparator->normalize((string) $response->json('tag_name', ''));

                if ($this->versionComparator->isPanelRelease($latest)) {
                    $release = [
                        'latest' => $latest,
                        'changelog_url' => $response->json('html_url'),
                        'error' => null,
                    ];

                    return $this->mergeWithTags($repository, $baseUrl, $release);
                }
            }

            $fallback = $this->fetchLatestFromReleasesList($repository, $baseUrl, $response->status());

            return $this->mergeWithTags($repository, $baseUrl, $fallback);
        } catch (\Throwable $exception) {
            Log::warning('Update check failed', ['message' => $exception->getMessage()]);

            $gitFallback = $this->gitFallbackRelease($repository, $exception->getMessage());
            if ($gitFallback !== null) {
                return $gitFallback;
            }

            return [
                'latest' => null,
                'changelog_url' => null,
                'error' => 'Impossible de contacter GitHub : '.$exception->getMessage(),
            ];
        }
    }

    /**
     * Dernier recours quand l'API REST GitHub est indisponible ou rate-limitée
     * (ex. HTTP 403) : on lit directement les tags git déjà présents/récupérés
     * localement, puisque c'est de toute façon le mécanisme réel utilisé pour
     * appliquer la mise à jour (`git reset --hard origin/main`).
     *
     * @return ?array{latest: ?string, changelog_url: ?string, error: ?string}
     */
    private function gitFallbackRelease(string $repository, string $reason): ?array
    {
        $tag = $this->installedVersion->latestGitTag();

        if ($tag === null || ! $this->versionComparator->isPanelRelease($tag)) {
            return null;
        }

        Log::info('Update check: fallback sur les tags git locaux (API GitHub indisponible)', [
            'reason' => $reason,
            'tag' => $tag,
        ]);

        return [
            'latest' => $tag,
            'changelog_url' => 'https://github.com/'.$repository.'/releases/tag/v'.$tag,
            'error' => null,
        ];
    }

    /**
     * @return array{latest: ?string, changelog_url: ?string, error: ?string}
     */
    private function fetchLatestFromReleasesList(string $repository, string $baseUrl, int $previousStatus): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'ObiOra-Panel/'.$this->installedVersion->current(),
                    'X-GitHub-Api-Version' => '2022-11-28',
                ])
                ->get("{$baseUrl}/repos/{$repository}/releases", [
                    'per_page' => 20,
                ]);

            if (! $response->successful()) {
                $gitFallback = $this->gitFallbackRelease($repository, "HTTP {$previousStatus}");
                if ($gitFallback !== null) {
                    return $gitFallback;
                }

                return [
                    'latest' => null,
                    'changelog_url' => null,
                    'error' => "GitHub API indisponible (HTTP {$previousStatus}).",
                ];
            }

            /** @var list<array<string, mixed>> $releases */
            $releases = $response->json() ?? [];
            $best = null;

            foreach ($releases as $release) {
                if (($release['draft'] ?? false) || ($release['prerelease'] ?? false)) {
                    continue;
                }

                $tag = $this->versionComparator->normalize((string) ($release['tag_name'] ?? ''));

                if (! $this->versionComparator->isPanelRelease($tag)) {
                    continue;
                }

                if ($best === null || $this->versionComparator->isNewer($tag, $best['version'])) {
                    $best = [
                        'version' => $tag,
                        'url' => $release['html_url'] ?? null,
                    ];
                }
            }

            if ($best === null) {
                return [
                    'latest' => null,
                    'changelog_url' => null,
                    'error' => 'Aucune release GitHub trouvée.',
                ];
            }

            return [
                'latest' => $best['version'],
                'changelog_url' => is_string($best['url']) ? $best['url'] : null,
                'error' => null,
            ];
        } catch (\Throwable $exception) {
            $gitFallback = $this->gitFallbackRelease($repository, $exception->getMessage());
            if ($gitFallback !== null) {
                return $gitFallback;
            }

            return [
                'latest' => null,
                'changelog_url' => null,
                'error' => 'Impossible de lister les releases GitHub.',
            ];
        }
    }

    /**
     * @param  array{latest: ?string, changelog_url: ?string, error: ?string}  $release
     * @return array{latest: ?string, changelog_url: ?string, error: ?string}
     */
    private function mergeWithTags(string $repository, string $baseUrl, array $release): array
    {
        $tagLatest = $this->fetchLatestTag($repository, $baseUrl);

        if ($tagLatest === null || ! $this->versionComparator->isPanelRelease($tagLatest)) {
            return $release;
        }

        $currentLatest = is_string($release['latest'] ?? null)
            ? $this->versionComparator->normalize((string) $release['latest'])
            : null;
        if ($currentLatest !== null && ! $this->versionComparator->isPanelRelease($currentLatest)) {
            $currentLatest = null;
            $release['latest'] = null;
        }

        if ($currentLatest === null || $this->versionComparator->isNewer($tagLatest, $currentLatest)) {
            $release['latest'] = $tagLatest;

            if ($release['changelog_url'] === null) {
                $release['changelog_url'] = 'https://github.com/'.$repository.'/releases/tag/v'.$tagLatest;
            }
        }

        if ($release['error'] !== null && $release['latest'] !== null) {
            $release['error'] = null;
        }

        return $release;
    }

    private function fetchLatestTag(string $repository, string $baseUrl): ?string
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'ObiOra-Panel/'.$this->installedVersion->current(),
                    'X-GitHub-Api-Version' => '2022-11-28',
                ])
                ->get("{$baseUrl}/repos/{$repository}/tags", [
                    'per_page' => 100,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $best = null;

            /** @var list<array<string, mixed>> $tags */
            $tags = $response->json() ?? [];

            foreach ($tags as $tag) {
                $name = $this->versionComparator->normalize((string) ($tag['name'] ?? ''));

                if (! $this->versionComparator->isPanelRelease($name)) {
                    continue;
                }

                if ($best === null || $this->versionComparator->isNewer($name, $best)) {
                    $best = $name;
                }
            }

            return $best;
        } catch (\Throwable) {
            return null;
        }
    }
}
