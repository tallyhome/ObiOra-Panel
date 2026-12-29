#!/usr/bin/env bash
# Purge des fichiers de diagnostic qui ne servent plus au fonctionnement.
# Garde les agents, la configuration et les bases SQLite.
# Usage: diagnostics-disk-purge.sh {audit|purge}
set -euo pipefail

ACTION="${1:-audit}"

if [[ "${EUID}" -ne 0 ]]; then
    exec sudo -n "$(readlink -f "${BASH_SOURCE[0]}")" "${ACTION}"
fi

PATHS=(
    "/opt/crashhunter/bundles"
    "/opt/crashhunter/reports"
    "/opt/crashhunter/data/spool"
    "/opt/crashhunter/data/incidents"
    "/opt/crashhunter/logs"
    "/var/lib/obiora/crash-analyzer/reports"
    "/opt/obiora-doctor/reports"
    "/opt/obiora-doctor/cache"
    "/var/lib/obiora/doctor/reports"
    "/opt/obiora-doctor-agent/reports"
)

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PANEL_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
PATHS+=("${PANEL_ROOT}/ObiOra-Doctor/reports" "${PANEL_ROOT}/ObiOra-Doctor/cache")

dir_size() {
    local path="$1"
    if [[ -d "${path}" ]]; then
        du -sb "${path}" 2>/dev/null | awk '{print $1}'
    else
        echo 0
    fi
}

json_escape() {
    printf '%s' "$1" | sed 's/\\/\\\\/g; s/"/\\"/g'
}

purge_dir() {
    local dir="$1"
    [[ -d "${dir}" ]] || return 0
    local now entry base mtime
    now="$(date +%s)"
    while IFS= read -r -d '' entry; do
        base="$(basename "${entry}")"
        [[ "${base}" == .* || "${base}" == *.tmp || "${base}" == *.trash-* ]] && continue
        mtime="$(stat -c %Y "${entry}" 2>/dev/null || echo 0)"
        if (( now - mtime < 120 )); then
            continue
        fi
        rm -rf "${entry}"
    done < <(find "${dir}" -mindepth 1 -maxdepth 1 -print0 2>/dev/null || true)
}

total=0
items=""
for path in "${PATHS[@]}"; do
    bytes="$(dir_size "${path}")"
    total=$((total + bytes))
    label="$(json_escape "${path}")"
    items+="{\"path\":\"${label}\",\"bytes\":${bytes}},"
done
items="${items%,}"

if [[ "${ACTION}" == "audit" ]]; then
    printf '{"ok":true,"mode":"audit","total_bytes":%s,"items":[%s]}\n' "${total}" "${items}"
    echo "OK:audit"
    exit 0
fi

if [[ "${ACTION}" != "purge" ]]; then
    echo "Usage: $0 {audit|purge}" >&2
    exit 2
fi

before="${total}"
for path in "${PATHS[@]}"; do
    purge_dir "${path}"
done

after=0
for path in "${PATHS[@]}"; do
    after=$((after + $(dir_size "${path}")))
done
freed=$((before - after))
if (( freed < 0 )); then
    freed=0
fi

printf '{"ok":true,"mode":"purge","total_bytes":%s,"freed_bytes":%s,"items":[]}\n' "${after}" "${freed}"
echo "OK:purge:${freed}"
