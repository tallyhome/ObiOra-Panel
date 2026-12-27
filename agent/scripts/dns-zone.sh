#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
ZONE="${2:-}"
RECORD="${3:-}"
ZDIR=/var/lib/obiora/dns
mkdir -p "${ZDIR}"

bind_sync() {
    local z="${1:-}"
    local named_inc="${ZDIR}/named.conf"
    {
        echo '// ObiOra managed zones'
        for f in "${ZDIR}"/*; do
            [[ -f "${f}" ]] || continue
            local bn
            bn="$(basename "${f}")"
            [[ "${bn}" == "named.conf" ]] && continue
            [[ "${bn}" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || continue
            echo "zone \"${bn}\" { type master; file \"${f}\"; allow-query { any; }; };"
        done
    } > "${named_inc}"

    local inc_line="include \"${named_inc}\";"
    local conf=""
    for candidate in /etc/bind/named.conf.local /etc/bind/named.conf /etc/named.conf; do
        if [[ -f "${candidate}" ]]; then
            conf="${candidate}"
            break
        fi
    done

    if [[ -z "${conf}" ]]; then
        export DEBIAN_FRONTEND=noninteractive
        if command -v apt-get >/dev/null 2>&1; then
            apt-get update -qq
            apt-get install -y -qq bind9 bind9utils
            conf=/etc/bind/named.conf.local
            touch "${conf}"
        elif command -v dnf >/dev/null 2>&1; then
            dnf install -y bind bind-utils
            conf=/etc/named.conf
        fi
    fi

    if [[ -n "${conf}" ]] && ! grep -qF "${named_inc}" "${conf}" 2>/dev/null; then
        echo "${inc_line}" >> "${conf}"
    fi

    if [[ -n "${z}" && -f "${ZDIR}/${z}" ]] && command -v named-checkzone >/dev/null 2>&1; then
        named-checkzone "${z}" "${ZDIR}/${z}" >/dev/null 2>&1 || true
    fi

    if command -v rndc >/dev/null 2>&1; then
        if [[ -n "${z}" ]]; then
            rndc reload "${z}" 2>/dev/null || rndc reload 2>/dev/null || true
        else
            rndc reload 2>/dev/null || true
        fi
    fi
    systemctl enable --now bind9 2>/dev/null || systemctl enable --now named 2>/dev/null || true
    systemctl reload bind9 2>/dev/null || systemctl reload named 2>/dev/null || systemctl restart bind9 2>/dev/null || systemctl restart named 2>/dev/null || true
}

case "${ACTION}" in
    list)
        python3 - "${ZDIR}" <<'PY'
import json, os, sys
d = sys.argv[1]
zones = []
for name in sorted(os.listdir(d)) if os.path.isdir(d) else []:
    path = os.path.join(d, name)
    if os.path.isfile(path) and name != "named.conf":
        zones.append({"zone": name, "records": open(path, encoding="utf-8", errors="ignore").read().splitlines()[:80]})
print("OK:" + json.dumps(zones))
PY
        ;;
    add-zone)
        [[ "${ZONE}" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "zone invalide" >&2; exit 1; }
        FILE="${ZDIR}/${ZONE}"
        if [[ ! -f "${FILE}" ]]; then
            cat > "${FILE}" <<EOF
\$TTL 3600
@ IN SOA ns1.${ZONE}. admin.${ZONE}. (1 7200 3600 1209600 3600)
@ IN NS ns1.${ZONE}.
@ IN A 127.0.0.1
EOF
        fi
        bind_sync "${ZONE}"
        echo "OK:${ZONE}"
        ;;
    add-record)
        [[ "${ZONE}" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "zone invalide" >&2; exit 1; }
        [[ "${RECORD}" =~ ^[A-Za-z0-9._@-]+[[:space:]]+(IN[[:space:]]+)?(A|AAAA|CNAME|MX|TXT|NS)[[:space:]].+ ]] || { echo "record invalide" >&2; exit 1; }
        echo "${RECORD}" >> "${ZDIR}/${ZONE}"
        bind_sync "${ZONE}"
        echo "OK:record"
        ;;
    reload)
        bind_sync "${ZONE}"
        echo "OK:reloaded"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
