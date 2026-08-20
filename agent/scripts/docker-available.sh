#!/usr/bin/env bash
# Vérifie si le démon Docker répond — sans lister images/conteneurs.
set -euo pipefail

if ! command -v docker &>/dev/null; then
    echo "NO"
    exit 0
fi

if docker version --format '{{.Server.Version}}' >/dev/null 2>&1; then
    echo "YES"
    exit 0
fi

echo "NO"
