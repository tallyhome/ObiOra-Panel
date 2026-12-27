#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
DOMAIN="${2:-}"
LOCAL="${3:-}"
PASSWORD="${MAILBOX_PASSWORD:-${4:-}}"
QUOTA="${5:-1024}"
[[ "${DOMAIN}" =~ ^[a-z0-9.-]+$ ]] || { echo "domaine invalide" >&2; exit 1; }
[[ "${LOCAL}" =~ ^[a-z0-9._-]+$ ]] || { echo "boite invalide" >&2; exit 1; }
VMAIL="/var/vmail/${DOMAIN}/${LOCAL}"
case "${ACTION}" in
    create)
        mkdir -p "${VMAIL}"/{cur,new,tmp}
        chown -R 5000:5000 "${VMAIL}" 2>/dev/null || true
        echo "OK:mailbox ${LOCAL}@${DOMAIN}"
        ;;
    delete)
        rm -rf "${VMAIL}"
        echo "OK:deleted"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
