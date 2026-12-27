#!/usr/bin/env bash
set -euo pipefail
nginx -t
systemctl reload nginx
echo "OK:nginx rechargé"
