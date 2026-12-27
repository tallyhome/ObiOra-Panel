#!/usr/bin/env bash
# Installe Postfix + Dovecot + OpenDKIM + webmail SnappyMail (Docker).
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
if command -v apt-get >/dev/null 2>&1; then
    apt-get update -qq
    apt-get install -y -qq postfix dovecot-core dovecot-imapd opendkim opendkim-tools
elif command -v dnf >/dev/null 2>&1; then
    dnf install -y postfix dovecot opendkim
fi
systemctl enable --now postfix dovecot 2>/dev/null || true
systemctl enable --now opendkim 2>/dev/null || true
if command -v docker >/dev/null 2>&1; then
    docker rm -f obiora-webmail 2>/dev/null || true
    docker run -d --name obiora-webmail --restart unless-stopped -p 127.0.0.1:8090:8888 djmaze/snappymail:latest || true
fi
echo "OK:stack mail installée (webmail :8090 si Docker présent)"
