#!/usr/bin/env bash
set -euo pipefail
DOMAIN="${1:-}"
if ! command -v certbot >/dev/null 2>&1; then
    echo "certbot introuvable" >&2
    exit 1
fi
if [[ -n "${DOMAIN}" ]]; then
    certbot renew --cert-name "${DOMAIN}" --non-interactive --quiet || certbot renew --cert-name "${DOMAIN}" --non-interactive
else
    certbot renew --non-interactive --quiet || certbot renew --non-interactive
fi
systemctl reload nginx 2>/dev/null || true
echo "OK:renouvellement lancé"
