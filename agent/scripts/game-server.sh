#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
NAME="${2:-}"
IMAGE="${3:-}"
PORT="${4:-25565}"
MEMORY="${5:-2048}"
[[ "${NAME}" =~ ^[a-zA-Z0-9._-]+$ ]] || { echo "nom conteneur invalide" >&2; exit 1; }
command -v docker >/dev/null 2>&1 || { echo "Docker requis" >&2; exit 1; }
case "${ACTION}" in
    create|start)
        if docker inspect "${NAME}" >/dev/null 2>&1; then
            docker start "${NAME}"
        else
            docker run -d --name "${NAME}" --restart unless-stopped \
                -p "${PORT}:${PORT}" \
                -m "${MEMORY}m" \
                -e EULA=TRUE \
                "${IMAGE}"
        fi
        echo "OK:${NAME}"
        ;;
    stop)
        docker stop "${NAME}" 2>/dev/null || true
        echo "OK:stopped"
        ;;
    delete)
        docker rm -f "${NAME}" 2>/dev/null || true
        echo "OK:deleted"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
