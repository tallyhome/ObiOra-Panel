#!/usr/bin/env bash
set -euo pipefail
versions=()
default="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
for bin in /usr/bin/php /usr/bin/php8.* /usr/bin/php7.*; do
    [[ -x "${bin}" ]] || continue
    ver="$("${bin}" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
    [[ -n "${ver}" ]] || continue
    fpm="inactive"
    systemctl is-active "php${ver}-fpm" >/dev/null 2>&1 && fpm="active" || true
    versions+=("{\"version\":\"${ver}\",\"binary\":\"${bin}\",\"fpm\":\"${fpm}\"}")
done
json="[]"
if ((${#versions[@]} > 0)); then
    json="[$(IFS=,; echo "${versions[*]}")]"
fi
echo "OK:{\"default\":\"${default}\",\"versions\":${json}}"
