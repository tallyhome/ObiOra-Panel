<?php

declare(strict_types=1);

namespace App\Services\Applications;

use App\DTOs\ApplicationPackage;
use App\Support\ManifestParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

final class ApplicationCatalog
{
    /** @var Collection<int, ApplicationPackage>|null */
    private ?Collection $loaded = null;

    public function __construct(
        private readonly ManifestParser $manifestParser,
    ) {}

    /**
     * @return Collection<int, ApplicationPackage>
     */
    public function all(): Collection
    {
        return $this->loaded ??= $this->hydrate($this->cachedRows());
    }

    public function find(string $slug): ?ApplicationPackage
    {
        return $this->all()->first(fn (ApplicationPackage $p) => $p->slug === $slug);
    }

    /**
     * @return array<string, string>
     */
    public function categories(): array
    {
        return (array) config('applications.categories', []);
    }

    /**
     * @return list<array{slug: string, path: string, manifest: array<string, mixed>}>
     */
    private function cachedRows(): array
    {
        /** @var list<array{slug: string, path: string, manifest: array<string, mixed>}> $rows */
        $rows = Cache::remember('obiora:application_catalog', now()->addMinutes(30), fn () => $this->scan());

        return $rows;
    }

    /**
     * @param  list<array{slug: string, path: string, manifest: array<string, mixed>}>  $rows
     * @return Collection<int, ApplicationPackage>
     */
    private function hydrate(array $rows): Collection
    {
        return collect($rows)
            ->map(fn (array $row) => new ApplicationPackage(
                slug: $row['slug'],
                path: $row['path'],
                manifest: $row['manifest'],
            ))
            ->sortBy(fn (ApplicationPackage $p) => $p->name())
            ->values();
    }

    /**
     * @return list<array{slug: string, path: string, manifest: array<string, mixed>}>
     */
    private function scan(): array
    {
        $path = (string) config('applications.path');

        if (! File::isDirectory($path)) {
            return [];
        }

        return collect(File::directories($path))
            ->filter(fn (string $dir) => ! str_starts_with(basename($dir), '_'))
            ->filter(fn (string $dir) => File::exists($dir.DIRECTORY_SEPARATOR.'manifest.json'))
            ->map(function (string $dir) {
                $manifest = $this->manifestParser->parseApplication($dir);

                return [
                    'slug' => (string) ($manifest['slug'] ?? basename($dir)),
                    'path' => $dir,
                    'manifest' => $manifest,
                ];
            })
            ->values()
            ->all();
    }
}
