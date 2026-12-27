#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
ZONE="${2:-}"
RECORD="${3:-}"
ZDIR=/var/lib/obiora/dns
mkdir -p "${ZDIR}"

case "${ACTION}" in
    list)
        python3 - "${ZDIR}" <<'PY'
import json, os, sys
d = sys.argv[1]
zones = []
for name in sorted(os.listdir(d)) if os.path.isdir(d) else []:
    path = os.path.join(d, name)
    if os.path.isfile(path):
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
        echo "OK:${ZONE}"
        ;;
    add-record)
        [[ "${ZONE}" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "zone invalide" >&2; exit 1; }
        [[ "${RECORD}" =~ ^[A-Za-z0-9._@-]+[[:space:]]+(IN[[:space:]]+)?(A|AAAA|CNAME|MX|TXT|NS)[[:space:]].+ ]] || { echo "record invalide" >&2; exit 1; }
        echo "${RECORD}" >> "${ZDIR}/${ZONE}"
        echo "OK:record"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
