#!/usr/bin/env bash
set -euo pipefail
svc() { systemctl is-active "$1" 2>/dev/null || echo inactive; }
installed=false
if command -v postfix >/dev/null 2>&1 && command -v doveconf >/dev/null 2>&1; then
    installed=true
fi
webmail=""
if docker ps --format '{{.Names}}' 2>/dev/null | grep -qx obiora-webmail; then
    webmail="http://127.0.0.1:8090"
fi
python3 - <<PY
import json
print("OK:" + json.dumps({
    "installed": ${installed},
    "postfix": "$(svc postfix)",
    "dovecot": "$(svc dovecot)",
    "opendkim": "$(svc opendkim)",
    "spamassassin": "$(svc spamassassin 2>/dev/null || svc spamd)",
    "postgrey": "$(svc postgrey)",
    "webmail": "${webmail}",
}))
PY
