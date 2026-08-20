<?php

declare(strict_types=1);

namespace App\Support;

final class VersionComparator
{
    public function normalize(string $version): string
    {
        return ltrim(trim($version), 'vV');
    }

    /**
     * Tag de release ObiOra (x.y.z). Ignore Laravel 10–12, betas, et tags hors produit.
     */
    public function isPanelRelease(string $version): bool
    {
        $normalized = $this->normalize($version);

        if (! preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $normalized, $matches)) {
            return false;
        }

        $major = (int) $matches[1];

        return $major >= 1 && $major <= 9;
    }

    public function isNewer(string $remote, string $current): bool
    {
        $remote = $this->normalize($remote);
        $current = $this->normalize($current);

        // Jamais proposer Laravel / betas / tags hors produit.
        if (! $this->isPanelRelease($remote)) {
            return false;
        }

        // VERSION corrompue (ex. checkout v12 Laravel) : toute release panel est une cible valide.
        if (! $this->isPanelRelease($current)) {
            return true;
        }

        return version_compare($remote, $current, '>');
    }

    public function satisfies(string $version, string $constraint): bool
    {
        return version_compare($this->normalize($version), $this->normalize($constraint), '>=');
    }
}
