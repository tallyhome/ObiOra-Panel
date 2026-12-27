#!/usr/bin/env bash
set -euo pipefail
DOMAIN="${1:-}"
EMAIL="${2:-}"
[[ "${DOMAIN}" =~ ^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$ ]] || { echo "domaine invalide" >&2; exit 1; }
[[ "${EMAIL}" =~ ^[^@]+@[^@]+\.[^@]+$ ]] || { echo "email invalide" >&2; exit 1; }
command -v certbot >/dev/null 2>&1 || { echo "certbot introuvable" >&2; exit 1; }
certbot --nginx -d "${DOMAIN}" -d "www.${DOMAIN}" --non-interactive --agree-tos -m "${EMAIL}" --redirect || \
  certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos -m "${EMAIL}" --redirect
systemctl reload nginx 2>/dev/null || true
echo "OK:${DOMAIN}"
