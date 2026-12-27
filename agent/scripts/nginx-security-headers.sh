#!/usr/bin/env bash
# Ajoute HSTS (si SSL) + CSP sur le vhost panel.
set -euo pipefail
CONF=""
for f in /etc/nginx/sites-available/obiora-panel /etc/nginx/conf.d/obiora-panel.conf; do
    [[ -f "${f}" ]] && CONF="${f}" && break
done
[[ -n "${CONF}" ]] || { echo "vhost panel introuvable" >&2; exit 1; }

python3 - "${CONF}" <<'PY'
import sys
path = sys.argv[1]
text = open(path, encoding="utf-8").read()
headers = [
    '    add_header Referrer-Policy "strict-origin-when-cross-origin" always;',
    '    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;',
    "    add_header Content-Security-Policy \"default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' ws: wss: http: https:;\" always;",
]
if "Referrer-Policy" not in text:
    text = text.replace("add_header X-Content-Type-Options", headers[0] + "\n" + headers[1] + "\n" + headers[2] + "\n    add_header X-Content-Type-Options", 1)
if "ssl_certificate" in text and "Strict-Transport-Security" not in text:
    text = text.replace("server {", 'server {\n    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;', 1)
open(path, "w", encoding="utf-8").write(text)
print("OK:headers")
PY
nginx -t
systemctl reload nginx
echo "OK:nginx security headers"
