#!/usr/bin/env bash
# Daemon type Wings : supervise les conteneurs obiora-game-* (restart, isolation).
set -euo pipefail
ACTION="${1:-status}"
UNIT=/etc/systemd/system/obiora-wings.service
SELF="$(readlink -f "$0" 2>/dev/null || echo "$0")"

case "${ACTION}" in
    status)
        installed=false
        [[ -f "${UNIT}" ]] && installed=true
        active="$(systemctl is-active obiora-wings 2>/dev/null || echo inactive)"
        running="$(docker ps --filter name=obiora-game- --format '{{.Names}}' 2>/dev/null | wc -l | tr -d ' ')"
        python3 - <<PY
import json
print("OK:" + json.dumps({
    "installed": ${installed},
    "active": "${active}",
    "containers": int("${running:-0}" or 0),
}))
PY
        ;;
    install)
        command -v docker >/dev/null 2>&1 || { echo "Docker requis" >&2; exit 1; }
        cat > "${UNIT}" <<EOF
[Unit]
Description=ObiOra Wings — superviseur serveurs de jeu
After=docker.service
Requires=docker.service

[Service]
Type=simple
ExecStart=${SELF} run
Restart=always
RestartSec=8
User=root

[Install]
WantedBy=multi-user.target
EOF
        chmod 644 "${UNIT}"
        systemctl daemon-reload
        systemctl enable --now obiora-wings
        echo "OK:wings installé"
        ;;
    uninstall)
        systemctl disable --now obiora-wings 2>/dev/null || true
        rm -f "${UNIT}"
        systemctl daemon-reload || true
        echo "OK:wings retiré"
        ;;
    run)
        docker network inspect obiora-games >/dev/null 2>&1 || docker network create --driver bridge obiora-games
        while true; do
            while IFS=$'\t' read -r name state; do
                [[ -z "${name}" ]] && continue
                if [[ "${state}" == "exited" || "${state}" == "dead" ]]; then
                    docker start "${name}" >/dev/null 2>&1 || true
                fi
            done < <(docker ps -a --filter name=obiora-game- --format '{{.Names}}\t{{.State}}' 2>/dev/null || true)
            sleep 15
        done
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
