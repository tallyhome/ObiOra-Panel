#!/usr/bin/env bash
# Keepalived VRRP — VIP flottante pour failover cluster ObiOra.
set -euo pipefail
ACTION="${1:-status}"
VIP="${2:-}"
IFACE="${3:-}"
AUTHFILE="${4:-}"
PEERS="${5:-}"
ROLE="${6:-}"
CONF=/etc/keepalived/keepalived.conf
STATE_DIR=/etc/obiora
STATE="${STATE_DIR}/keepalived.env"

vip_present() {
    local ip="${1:-}"
    [[ -z "${ip}" ]] && return 1
    ip -o addr show 2>/dev/null | grep -qw "${ip}" && return 0
    return 1
}

current_state() {
    if [[ -f "${CONF}" ]] && grep -q 'state MASTER' "${CONF}" 2>/dev/null; then
        echo MASTER
    elif [[ -f "${CONF}" ]]; then
        echo BACKUP
    else
        echo none
    fi
}

case "${ACTION}" in
    status)
        installed=false
        command -v keepalived >/dev/null 2>&1 && installed=true
        active="$(systemctl is-active keepalived 2>/dev/null || echo inactive)"
        vip=""
        iface=""
        [[ -f "${STATE}" ]] && . "${STATE}" || true
        present=false
        vip_present "${KEEPALIVED_VIP:-}" && present=true
        python3 - <<PY
import json
print("OK:" + json.dumps({
    "installed": ${installed},
    "active": "${active}",
    "vip": "${KEEPALIVED_VIP:-}",
    "iface": "${KEEPALIVED_IFACE:-}",
    "state": "$(current_state)",
    "vip_present": ${present},
}))
PY
        ;;
    install)
        export DEBIAN_FRONTEND=noninteractive
        if command -v apt-get >/dev/null 2>&1; then
            apt-get update -qq
            apt-get install -y -qq keepalived iproute2
        elif command -v dnf >/dev/null 2>&1; then
            dnf install -y keepalived iproute
        fi
        systemctl enable keepalived 2>/dev/null || true
        echo "OK:keepalived installé"
        ;;
    configure)
        [[ "${VIP}" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] || { echo "VIP IPv4 invalide" >&2; exit 1; }
        [[ "${IFACE}" =~ ^[a-zA-Z0-9._:-]+$ ]] || { echo "interface invalide" >&2; exit 1; }
        AUTH="obiora01"
        if [[ -n "${AUTHFILE}" && -f "${AUTHFILE}" ]]; then
            case "${AUTHFILE}" in
                */storage/app/tmp/keepalived-*) ;;
                *) echo "fichier auth hors jail" >&2; exit 1 ;;
            esac
            AUTH="$(tr -cd 'A-Za-z0-9' < "${AUTHFILE}" | head -c 8)"
            shred -u "${AUTHFILE}" 2>/dev/null || rm -f "${AUTHFILE}"
        fi
        [[ -n "${AUTH}" ]] || AUTH="obiora01"
        STATE_VRRP="BACKUP"
        PRIO=100
        if [[ "${ROLE}" == "MASTER" ]]; then
            STATE_VRRP="MASTER"
            PRIO=200
        fi
        mkdir -p /etc/keepalived "${STATE_DIR}"
        PEER_BLOCK=""
        if [[ -n "${PEERS}" ]]; then
            PEER_BLOCK="    unicast_peer {"
            for p in ${PEERS//,/ }; do
                [[ "${p}" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] || continue
                PEER_BLOCK+=$'\n'"        ${p}"
            done
            PEER_BLOCK+=$'\n'"    }"
        fi
        cat > "${CONF}" <<EOF
vrrp_instance OBIORA {
    state ${STATE_VRRP}
    interface ${IFACE}
    virtual_router_id 51
    priority ${PRIO}
    advert_int 1
    authentication {
        auth_type PASS
        auth_pass ${AUTH}
    }
    virtual_ipaddress {
        ${VIP}/32
    }
${PEER_BLOCK}
}
EOF
        chmod 600 "${CONF}"
        cat > "${STATE}" <<EOF
KEEPALIVED_VIP=${VIP}
KEEPALIVED_IFACE=${IFACE}
KEEPALIVED_PEERS=${PEERS}
EOF
        chmod 600 "${STATE}"
        systemctl enable --now keepalived
        systemctl reload keepalived 2>/dev/null || systemctl restart keepalived
        echo "OK:keepalived ${STATE_VRRP} vip ${VIP} on ${IFACE}"
        ;;
    promote)
        [[ "${VIP}" == "MASTER" || "${VIP}" == "BACKUP" ]] && ROLE="${VIP}"
        [[ "${ROLE}" == "MASTER" || "${ROLE}" == "BACKUP" ]] || { echo "rôle MASTER|BACKUP requis" >&2; exit 1; }
        [[ -f "${CONF}" ]] || { echo "keepalived non configuré" >&2; exit 1; }
        if [[ "${ROLE}" == "MASTER" ]]; then
            sed -i 's/state BACKUP/state MASTER/; s/priority [0-9]\+/priority 200/' "${CONF}"
        else
            sed -i 's/state MASTER/state BACKUP/; s/priority [0-9]\+/priority 50/' "${CONF}"
        fi
        systemctl reload keepalived 2>/dev/null || systemctl restart keepalived
        echo "OK:${ROLE}"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
