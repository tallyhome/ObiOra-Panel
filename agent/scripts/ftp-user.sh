#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
USER="${2:-}"
PASSFILE="${3:-}"
HOME_DIR="${4:-/var/www}"
[[ "${ACTION}" =~ ^(list|create|delete)$ ]] || { echo "action invalide" >&2; exit 1; }
if [[ "${HOME_DIR}" != /var/www && "${HOME_DIR}" != /var/www/* ]]; then
    echo "home FTP limité à /var/www" >&2
    exit 1
fi

case "${ACTION}" in
    list)
        python3 - <<'PY'
import json, os
users = []
for path in ("/etc/pure-ftpd/pureftpd.passwd", "/etc/vsftpd/ftpusers"):
    if os.path.isfile(path):
        for line in open(path, encoding="utf-8", errors="ignore"):
            name = line.split(":", 1)[0].strip()
            if name and not name.startswith("#"):
                users.append({"user": name, "backend": os.path.basename(path)})
print("OK:" + json.dumps(users))
PY
        ;;
    create)
        [[ "${USER}" =~ ^[a-zA-Z0-9._-]{2,32}$ ]] || { echo "utilisateur invalide" >&2; exit 1; }
        RAW="changeme"
        if [[ -n "${PASSFILE}" && -f "${PASSFILE}" ]]; then
            case "${PASSFILE}" in
                */storage/app/tmp/ftp-* ) ;;
                *) echo "fichier mot de passe hors jail" >&2; exit 1 ;;
            esac
            RAW="$(cat "${PASSFILE}")"
            shred -u "${PASSFILE}" 2>/dev/null || rm -f "${PASSFILE}"
        fi
        mkdir -p "${HOME_DIR}"
        if command -v pure-pw >/dev/null 2>&1; then
            printf '%s\n%s\n' "${RAW}" "${RAW}" | pure-pw useradd "${USER}" -u ftp -g ftp -d "${HOME_DIR}" || true
            pure-pw mkdb 2>/dev/null || true
        else
            id "${USER}" >/dev/null 2>&1 || useradd -M -d "${HOME_DIR}" -s /usr/sbin/nologin "${USER}"
            echo "${USER}:${RAW}" | chpasswd
        fi
        echo "OK:${USER}"
        ;;
    delete)
        [[ "${USER}" =~ ^[a-zA-Z0-9._-]{2,32}$ ]] || { echo "utilisateur invalide" >&2; exit 1; }
        command -v pure-pw >/dev/null 2>&1 && pure-pw userdel "${USER}" && pure-pw mkdb || true
        echo "OK:deleted"
        ;;
esac
