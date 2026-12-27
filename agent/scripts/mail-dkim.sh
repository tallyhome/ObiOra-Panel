#!/usr/bin/env bash
set -euo pipefail
DOMAIN="${1:-}"
SELECTOR="${2:-obiora}"
[[ -n "${DOMAIN}" ]] || { echo "domaine requis" >&2; exit 1; }
DIR="/etc/opendkim/keys/${DOMAIN}"
mkdir -p "${DIR}"
if [[ ! -f "${DIR}/${SELECTOR}.private" ]] && command -v opendkim-genkey >/dev/null 2>&1; then
    opendkim-genkey -D "${DIR}" -d "${DOMAIN}" -s "${SELECTOR}"
    chown -R opendkim:opendkim "${DIR}" 2>/dev/null || true
fi
TXT="${DIR}/${SELECTOR}.txt"
python3 - "${TXT}" <<'PY'
import json, sys
path = sys.argv[1]
pub = ""
try:
    pub = open(path, encoding="utf-8").read().replace("\n", " ").strip()
except OSError:
    pass
print("OK:" + json.dumps({"public_key": pub}))
PY
