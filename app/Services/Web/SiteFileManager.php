<?php

declare(strict_types=1);

namespace App\Services\Web;

use App\Models\Website;
use App\Services\System\PrivilegedScriptRunner;
use InvalidArgumentException;

final class SiteFileManager
{
    public const MAX_BYTES = 8388608;

    public function __construct(
        private readonly PrivilegedScriptRunner $scripts,
    ) {}

    /**
     * @return list<array{name: string, path: string, type: string, size: int, modified: string}>
     */
    public function list(Website $website, string $relative = ''): array
    {
        $relative = $this->sanitizeRelative($relative);

        if (PHP_OS_FAMILY !== 'Linux') {
            return [
                ['name' => 'index.php', 'path' => 'index.php', 'type' => 'file', 'size' => 32, 'modified' => now()->toDateTimeString()],
                ['name' => 'public', 'path' => 'public', 'type' => 'dir', 'size' => 0, 'modified' => now()->toDateTimeString()],
            ];
        }

        $result = $this->run('list', $website, $relative);
        $decoded = json_decode($result, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function read(Website $website, string $relative): string
    {
        $relative = $this->sanitizeRelative($relative);

        if (PHP_OS_FAMILY !== 'Linux') {
            return "<?php\necho 'ObiOra';\n";
        }

        $content = $this->run('read', $website, $relative);

        return mb_substr($content, 0, self::MAX_BYTES);
    }

    public function write(Website $website, string $relative, string $contents): void
    {
        $relative = $this->sanitizeRelative($relative);

        if (strlen($contents) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Fichier trop volumineux (8 Mo max).');
        }

        if (PHP_OS_FAMILY !== 'Linux') {
            return;
        }

        $this->run('write', $website, $relative, $contents);
    }

    public function mkdir(Website $website, string $relative): void
    {
        $relative = $this->sanitizeRelative($relative);

        if (PHP_OS_FAMILY !== 'Linux') {
            return;
        }

        $this->run('mkdir', $website, $relative);
    }

    public function delete(Website $website, string $relative): void
    {
        $relative = $this->sanitizeRelative($relative);

        if ($relative === '' || $relative === '.') {
            throw new InvalidArgumentException('Impossible de supprimer la racine du site.');
        }

        if (PHP_OS_FAMILY !== 'Linux') {
            return;
        }

        $this->run('delete', $website, $relative);
    }

    public function chmod(Website $website, string $relative, string $mode): void
    {
        $relative = $this->sanitizeRelative($relative);
        if (! preg_match('/^[0-7]{3,4}$/', $mode)) {
            throw new InvalidArgumentException('Mode chmod invalide.');
        }
        if (PHP_OS_FAMILY !== 'Linux') {
            return;
        }
        $this->run('chmod', $website, $relative, $mode);
    }

    public function upload(Website $website, string $relative, string $absoluteSource): void
    {
        $relative = $this->sanitizeRelative($relative);
        $source = str_replace('\\', '/', $absoluteSource);
        $tmp = str_replace('\\', '/', storage_path('app'));
        if (! str_starts_with($source, $tmp.'/')) {
            throw new InvalidArgumentException('Upload hors zone temporaire.');
        }
        if (PHP_OS_FAMILY !== 'Linux') {
            return;
        }
        $this->run('upload', $website, $relative, $source);
    }

    public function documentRoot(Website $website): string
    {
        $root = rtrim(str_replace('\\', '/', (string) $website->document_root), '/');

        if ($root === '') {
            throw new InvalidArgumentException('Document root inconnu pour ce site.');
        }

        if (PHP_OS_FAMILY === 'Linux' && $root !== '/var/www' && ! str_starts_with($root, '/var/www/')) {
            throw new InvalidArgumentException('Document root hors /var/www.');
        }

        return $root;
    }

    private function sanitizeRelative(string $relative): string
    {
        $relative = str_replace('\\', '/', trim($relative));
        $relative = ltrim($relative, '/');

        if (str_contains($relative, '..') || str_contains($relative, "\0")) {
            throw new InvalidArgumentException('Chemin invalide.');
        }

        return $relative;
    }

    private function run(string $action, Website $website, string $relative, ?string $contents = null): string
    {
        $root = $this->documentRoot($website);
        $args = [$action, $root, $relative];

        if ($contents !== null) {
            $args[] = in_array($action, ['chmod', 'upload'], true) ? $contents : base64_encode($contents);
        }

        $result = $this->scripts->run(base_path('agent/scripts/site-files.sh'), $args);
        $output = trim($result->output.$result->errorOutput);

        if (! str_starts_with($output, 'OK:')) {
            throw new InvalidArgumentException($output !== '' ? $output : 'Échec file manager.');
        }

        return substr($output, 3);
    }
}
