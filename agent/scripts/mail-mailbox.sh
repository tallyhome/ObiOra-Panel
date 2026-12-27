#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
DOMAIN="${2:-}"
LOCAL="${3:-}"
PASSFILE="${4:-}"
QUOTA="${5:-1024}"
MAPS=/etc/obiora/mail
VMAIL=/var/vmail
[[ "${DOMAIN}" =~ ^[a-z0-9.-]+$ ]] || { echo "domaine invalide" >&2; exit 1; }
[[ "${LOCAL}" =~ ^[a-z0-9._-]+$ ]] || { echo "boite invalide" >&2; exit 1; }
EMAIL="${LOCAL}@${DOMAIN}"
mkdir -p "${MAPS}" "${VMAIL}/${DOMAIN}/${LOCAL}"/{cur,new,tmp}
chown -R vmail:vmail "${VMAIL}/${DOMAIN}" 2>/dev/null || chown -R 5000:5000 "${VMAIL}/${DOMAIN}" 2>/dev/null || true

case "${ACTION}" in
    create)
        HASH="x"
        if [[ -n "${PASSFILE}" && -f "${PASSFILE}" ]]; then
            case "${PASSFILE}" in
                */storage/app/tmp/mailbox-*|/opt/obiora-panel/storage/app/tmp/mailbox-*) ;;
                *) echo "fichier mot de passe hors jail" >&2; exit 1 ;;
            esac
            RAW="$(cat "${PASSFILE}")"
            shred -u "${PASSFILE}" 2>/dev/null || rm -f "${PASSFILE}"
            if command -v doveadm >/dev/null 2>&1; then
                HASH="$(printf '%s' "${RAW}" | doveadm pw -s SHA512-CRYPT)"
            else
                HASH="$(printf '%s' "${RAW}" | openssl passwd -6 -stdin)"
            fi
        fi
        grep -v "^${EMAIL}:" "${MAPS}/passwd" > "${MAPS}/passwd.tmp" 2>/dev/null || true
        echo "${EMAIL}:${HASH}:5000:5000::${VMAIL}/${DOMAIN}/${LOCAL}::userdb_quota_rule=*:storage=${QUOTA}M" >> "${MAPS}/passwd.tmp"
        mv "${MAPS}/passwd.tmp" "${MAPS}/passwd"
        chmod 640 "${MAPS}/passwd"
        grep -qx "${DOMAIN}" "${MAPS}/virtual_domains" 2>/dev/null || echo "${DOMAIN} OK" >> "${MAPS}/virtual_domains"
        echo "${EMAIL} ${DOMAIN}/${LOCAL}/" >> "${MAPS}/virtual_mailboxes"
        sort -u -o "${MAPS}/virtual_mailboxes" "${MAPS}/virtual_mailboxes"
        sort -u -o "${MAPS}/virtual_domains" "${MAPS}/virtual_domains"
        postmap "${MAPS}/virtual_domains" "${MAPS}/virtual_mailboxes" 2>/dev/null || true
        systemctl reload postfix dovecot 2>/dev/null || true
        echo "OK:mailbox ${EMAIL}"
        ;;
    alias)
        DEST="${PASSFILE:-}"
        [[ "${DEST}" =~ ^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "destination invalide" >&2; exit 1; }
        echo "${LOCAL}@${DOMAIN} ${DEST}" >> "${MAPS}/virtual_aliases"
        sort -u -o "${MAPS}/virtual_aliases" "${MAPS}/virtual_aliases"
        postmap "${MAPS}/virtual_aliases" 2>/dev/null || true
        systemctl reload postfix 2>/dev/null || true
        echo "OK:alias"
        ;;
    delete)
        grep -v "^${EMAIL}:" "${MAPS}/passwd" > "${MAPS}/passwd.tmp" 2>/dev/null || true
        mv "${MAPS}/passwd.tmp" "${MAPS}/passwd" 2>/dev/null || true
        grep -v "^${EMAIL} " "${MAPS}/virtual_mailboxes" > "${MAPS}/virtual_mailboxes.tmp" 2>/dev/null || true
        mv "${MAPS}/virtual_mailboxes.tmp" "${MAPS}/virtual_mailboxes" 2>/dev/null || true
        rm -rf "${VMAIL}/${DOMAIN}/${LOCAL}"
        postmap "${MAPS}/virtual_mailboxes" 2>/dev/null || true
        echo "OK:deleted"
        ;;
    *)
        echo "action inconnue" >&2
        exit 1
        ;;
esac
