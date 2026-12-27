#!/usr/bin/env bash
# Isolation type Wings allégée : réseau dédié, cap-drop, no-new-privileges, limites, volume jail, pas de --privileged.
set -euo pipefail
ACTION="${1:-}"
NAME="${2:-}"
IMAGE="${3:-}"
PORT="${4:-25565}"
MEMORY="${5:-2048}"
ENV_B64="${6:-}"
[[ "${NAME}" =~ ^[a-zA-Z0-9._-]+$ ]] || { echo "nom conteneur invalide" >&2; exit 1; }
[[ "${PORT}" =~ ^[0-9]+$ ]] || { echo "port invalide" >&2; exit 1; }
command -v docker >/dev/null 2>&1 || { echo "Docker requis" >&2; exit 1; }

NET=obiora-games
VOL="/var/lib/obiora/games/${NAME}"
docker network inspect "${NET}" >/dev/null 2>&1 || docker network create --internal=false --driver bridge "${NET}"
mkdir -p "${VOL}"
chown 1000:1000 "${VOL}" 2>/dev/null || true
chmod 750 "${VOL}"

run_isolated() {
    local extra_env=()
    if [[ -n "${ENV_B64}" ]]; then
        while IFS= read -r line; do
            [[ "${line}" =~ ^[A-Z0-9_]+= ]] || continue
            extra_env+=(-e "${line}")
        done < <(python3 -c 'import base64,sys; print(base64.b64decode(sys.argv[1]).decode())' "${ENV_B64}" 2>/dev/null || true)
    fi
    docker run -d --name "${NAME}" --restart unless-stopped \
        --network "${NET}" \
        -p "${PORT}:${PORT}" \
        -m "${MEMORY}m" --memory-swap "${MEMORY}m" \
        --cpus="2" --pids-limit 256 \
        --security-opt no-new-privileges:true \
        --cap-drop ALL --cap-add CHOWN --cap-add SETUID --cap-add SETGID --cap-add NET_BIND_SERVICE \
        --read-only=false \
        -v "${VOL}:/data" \
        -e EULA=TRUE \
        "${extra_env[@]}" \
        "${IMAGE}"
}

case "${ACTION}" in
    create|start)
        if docker inspect "${NAME}" >/dev/null 2>&1; then
            docker start "${NAME}"
        else
            run_isolated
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
    logs)
        docker logs --tail 200 "${NAME}" 2>&1 | tail -c 32000
        echo
        echo "OK:logs"
        ;;
    backup)
        TAR="/var/backups/obiora/game-${NAME}-$(date +%Y%m%d%H%M).tar.gz"
        mkdir -p /var/backups/obiora
        tar -czf "${TAR}" -C "${VOL}" .
        echo "OK:${TAR}"
        ;;
    reinstall)
        docker rm -f "${NAME}" 2>/dev/null || true
        run_isolated
        echo "OK:reinstalled"
        ;;
    sftp)
        USERNAME="gs-${NAME:0:12}"
        USERNAME="${USERNAME//[^a-z0-9-]/}"
        PASS="$(openssl rand -base64 12)"
        id "${USERNAME}" >/dev/null 2>&1 || useradd -M -d "${VOL}" -s /usr/sbin/nologin "${USERNAME}"
        echo "${USERNAME}:${PASS}" | chpasswd
        echo "OK:${USERNAME}:${PASS}:${VOL}"
        ;;
    exec)
        CMDFILE="${7:-}"
        case "${CMDFILE}" in
            */storage/app/tmp/game-cmd-*) ;;
            *) echo "commande hors jail" >&2; exit 1 ;;
        esac
        [[ -f "${CMDFILE}" ]] || { echo "fichier commande introuvable" >&2; exit 1; }
        CMD="$(tr -d '\0' < "${CMDFILE}" | head -c 400)"
        shred -u "${CMDFILE}" 2>/dev/null || rm -f "${CMDFILE}"
        [[ -n "${CMD}" ]] || { echo "commande vide" >&2; exit 1; }
        if docker exec "${NAME}" sh -c 'command -v rcon-cli >/dev/null 2>&1'; then
            docker exec "${NAME}" rcon-cli "${CMD}" 2>&1 | tail -c 8000 || true
        else
            printf '%s\n' "${CMD}" | docker exec -i "${NAME}" sh -c 'cat > /proc/1/fd/0' 2>&1 | tail -c 4000 || true
        fi
        echo
        echo "OK:exec"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
