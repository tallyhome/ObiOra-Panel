<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

final class InstalledVersion
{
    public function current(): string
    {
        $fromFile = $this->fromVersionFile();

        if ($fromFile !== null) {
            return $fromFile;
        }

        $fromGit = $this->fromGitTag();

        if ($fromGit !== null) {
            return $fromGit;
        }

        return ltrim((string) config('obiora.version', '0.0.0'), 'v');
    }

    /**
     * Nombre de commits sur origin/main non présents en local (0 = à jour).
     */
    public function commitsBehindMain(bool $fetchRemote = true): ?int
    {
        if (! is_dir(base_path('.git'))) {
            return null;
        }

        if (! $fetchRemote) {
            $cached = Cache::get('obiora:commits_behind_main');

            return is_int($cached) ? $cached : null;
        }

        return Cache::remember('obiora:commits_behind_main', now()->addHours(6), function (): ?int {
            $root = base_path();

            Process::path($root)->timeout(15)->run('git fetch origin main --quiet 2>/dev/null');

            $result = Process::path($root)->timeout(10)->run('git rev-list --count HEAD..origin/main 2>/dev/null');

            if (! $result->successful()) {
                return null;
            }

            $count = (int) trim($result->output());

            return $count >= 0 ? $count : null;
        });
    }

    /**
     * Dernier tag semver connu depuis le dépôt git local.
     * $fetchRemote = true uniquement depuis le check MAJ (page Licence / cron).
     */
    public function latestGitTag(bool $fetchRemote = true): ?string
    {
        if (! is_dir(base_path('.git'))) {
            return null;
        }

        if (! $fetchRemote) {
            $cached = Cache::get('obiora:latest_git_tag');

            return is_string($cached) && $cached !== '' ? $cached : $this->readLocalPanelTags();
        }

        return Cache::remember('obiora:latest_git_tag', now()->addHours(6), function (): ?string {
            $root = base_path();

            Process::path($root)->timeout(20)->run('git fetch origin --tags --quiet 2>/dev/null');

            return $this->readLocalPanelTags();
        });
    }

    public function forgetRemoteCaches(): void
    {
        Cache::forget('obiora:commits_behind_main');
        Cache::forget('obiora:latest_git_tag');
    }

    private function readLocalPanelTags(): ?string
    {
        $result = Process::path(base_path())->timeout(10)->run("git tag -l 'v[1-9].*.*' --sort=-v:refname 2>/dev/null");

        if (! $result->successful()) {
            return null;
        }

        $versions = new VersionComparator;

        foreach (preg_split('/\r?\n/', trim($result->output())) ?: [] as $line) {
            $tag = $versions->normalize($line);

            if ($versions->isPanelRelease($tag)) {
                return $tag;
            }
        }

        return null;
    }

    private function fromGitTag(): ?string
    {
        if (! is_dir(base_path('.git'))) {
            return null;
        }

        $result = Process::path(base_path())->run('git describe --tags --abbrev=0 2>/dev/null');

        if (! $result->successful()) {
            return null;
        }

        $versions = new VersionComparator;
        $tag = $versions->normalize($result->output());

        return $versions->isPanelRelease($tag) ? $tag : null;
    }

    private function fromVersionFile(): ?string
    {
        $path = base_path('VERSION');

        if (! is_readable($path)) {
            return null;
        }

        $version = ltrim(trim((string) file_get_contents($path)), 'v');

        return $version !== '' ? $version : null;
    }
}
