#!/usr/bin/env bash
# Postfix + Dovecot + OpenDKIM + maps virtuelles + webmail (127.0.0.1:8090) + vhost Nginx.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
VMAIL_UID=5000
VMAIL_DIR=/var/vmail
MAPS=/etc/obiora/mail
HOSTNAME_FQDN="$(hostname -f 2>/dev/null || hostname)"

if command -v apt-get >/dev/null 2>&1; then
    apt-get update -qq
    apt-get install -y -qq postfix dovecot-core dovecot-imapd dovecot-lmtpd opendkim opendkim-tools \
        spamassassin spamc postgrey
elif command -v dnf >/dev/null 2>&1; then
    dnf install -y postfix dovecot opendkim spamassassin postgrey
fi

id vmail >/dev/null 2>&1 || useradd -r -u "${VMAIL_UID}" -d "${VMAIL_DIR}" -s /usr/sbin/nologin vmail
mkdir -p "${VMAIL_DIR}" "${MAPS}" /etc/opendkim/keys
chown -R vmail:vmail "${VMAIL_DIR}"
touch "${MAPS}/virtual_domains" "${MAPS}/virtual_mailboxes" "${MAPS}/virtual_aliases" "${MAPS}/passwd"
chmod 640 "${MAPS}/passwd"
chown root:dovecot "${MAPS}/passwd" 2>/dev/null || chown root:root "${MAPS}/passwd"

postconf -e "myhostname = ${HOSTNAME_FQDN}"
postconf -e "virtual_mailbox_domains = hash:${MAPS}/virtual_domains"
postconf -e "virtual_mailbox_maps = hash:${MAPS}/virtual_mailboxes"
postconf -e "virtual_alias_maps = hash:${MAPS}/virtual_aliases"
postconf -e "virtual_mailbox_base = ${VMAIL_DIR}"
postconf -e "virtual_uid_maps = static:${VMAIL_UID}"
postconf -e "virtual_gid_maps = static:${VMAIL_UID}"
postconf -e "virtual_minimum_uid = ${VMAIL_UID}"
postconf -e "smtpd_recipient_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination, check_policy_service inet:127.0.0.1:10023"
postconf -e "smtpd_relay_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination"
postconf -e "smtpd_milters = unix:/run/opendkim/opendkim.sock"
postconf -e "non_smtpd_milters = unix:/run/opendkim/opendkim.sock"
postconf -e "mynetworks = 127.0.0.0/8 [::1]/128"
postmap "${MAPS}/virtual_domains" "${MAPS}/virtual_mailboxes" "${MAPS}/virtual_aliases" || true

cat > /etc/dovecot/conf.d/99-obiora.conf <<EOF
mail_location = maildir:${VMAIL_DIR}/%d/%n
mail_uid = ${VMAIL_UID}
mail_gid = ${VMAIL_UID}
passdb {
  driver = passwd-file
  args = scheme=SHA512-CRYPT username_format=%u ${MAPS}/passwd
}
userdb {
  driver = static
  args = uid=${VMAIL_UID} gid=${VMAIL_UID} home=${VMAIL_DIR}/%d/%n
}
protocol lmtp {
  mail_plugins = \$mail_plugins quota
}
plugin {
  quota = maildir:User quota
}
EOF

if command -v docker >/dev/null 2>&1; then
    docker rm -f obiora-webmail 2>/dev/null || true
    docker run -d --name obiora-webmail --restart unless-stopped --network bridge \
        --security-opt no-new-privileges:true --cap-drop ALL --pids-limit 256 \
        -p 127.0.0.1:8090:8888 djmaze/snappymail:latest || true
fi

# Reverse-proxy webmail (localhost only unless a server_name is added later)
WEBMAIL_CONF=""
if [[ -d /etc/nginx/sites-available ]]; then
    WEBMAIL_CONF="/etc/nginx/sites-available/obiora-webmail"
elif [[ -d /etc/nginx/conf.d ]]; then
    WEBMAIL_CONF="/etc/nginx/conf.d/obiora-webmail.conf"
fi
if [[ -n "${WEBMAIL_CONF}" ]]; then
    cat > "${WEBMAIL_CONF}" <<'NGINX'
server {
    listen 127.0.0.1:8091;
    server_name webmail.localhost;
    location / {
        proxy_pass http://127.0.0.1:8090;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
    }
}
NGINX
    [[ -d /etc/nginx/sites-enabled ]] && ln -sf "${WEBMAIL_CONF}" /etc/nginx/sites-enabled/obiora-webmail
    nginx -t && systemctl reload nginx || true
fi

# SpamAssassin content filter (master.cf)
if [[ -f /etc/postfix/master.cf ]] && ! grep -q '^spamassassin' /etc/postfix/master.cf; then
    cat >> /etc/postfix/master.cf <<'MASTER'

spamassassin unix - n n - - pipe
  user=spamd argv=/usr/bin/spamc -f -e /usr/sbin/sendmail -oi -f ${sender} ${recipient}
MASTER
    postconf -e "content_filter = spamassassin"
fi
if [[ -f /etc/default/spamassassin ]]; then
    sed -i 's/^CRON=.*/CRON=1/' /etc/default/spamassassin || true
    sed -i 's/^ENABLED=.*/ENABLED=1/' /etc/default/spamassassin || true
fi

systemctl enable --now postfix dovecot 2>/dev/null || true
systemctl enable --now opendkim 2>/dev/null || true
systemctl enable --now spamassassin 2>/dev/null || systemctl enable --now spamd 2>/dev/null || true
systemctl enable --now postgrey 2>/dev/null || true
systemctl reload postfix dovecot 2>/dev/null || true
echo "OK:stack mail (maps ${MAPS}, webmail 127.0.0.1:8090, spamassassin+postgrey)"
