#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
DOMAIN="${2:-}"
ROOT="${3:-}"
[[ "${ACTION}" =~ ^(write|enable|disable)$ ]] || { echo "action invalide" >&2; exit 1; }
[[ "${DOMAIN}" =~ ^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$ ]] || { echo "domaine invalide" >&2; exit 1; }
SAFE="${DOMAIN//./-}"
if [[ -d /etc/apache2/sites-available ]]; then
    CONF="/etc/apache2/sites-available/obiora-${SAFE}.conf"
    a2ensite="a2ensite"
    a2dissite="a2dissite"
else
    mkdir -p /etc/httpd/conf.d
    CONF="/etc/httpd/conf.d/obiora-${SAFE}.conf"
    a2ensite=""
fi
DOC="${ROOT:-/var/www/${DOMAIN}/public}"
if [[ "${DOC}" != /var/www && "${DOC}" != /var/www/* ]]; then
    echo "DocumentRoot hors /var/www" >&2
    exit 1
fi

case "${ACTION}" in
    write)
        cat > "${CONF}" <<EOF
<VirtualHost *:80>
    ServerName ${DOMAIN}
    ServerAlias www.${DOMAIN}
    DocumentRoot ${DOC}
    <Directory ${DOC}>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog /var/log/apache2/obiora-${SAFE}-error.log
    CustomLog /var/log/apache2/obiora-${SAFE}-access.log combined
</VirtualHost>
EOF
        echo "OK:written"
        ;;
    enable)
        if [[ -n "${a2ensite}" ]]; then
            a2ensite "obiora-${SAFE}.conf" || true
        fi
        apachectl configtest || apache2ctl configtest
        systemctl reload apache2 2>/dev/null || systemctl reload httpd 2>/dev/null || true
        echo "OK:enabled"
        ;;
    disable)
        if [[ -n "${a2dissite:-}" ]]; then
            a2dissite "obiora-${SAFE}.conf" || true
        else
            rm -f "${CONF}"
        fi
        systemctl reload apache2 2>/dev/null || systemctl reload httpd 2>/dev/null || true
        echo "OK:disabled"
        ;;
esac
