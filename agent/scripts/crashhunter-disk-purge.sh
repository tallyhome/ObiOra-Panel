#!/usr/bin/env bash
# Politique disque CrashHunter — audit, preview (dry-run), apply.
# Ne supprime jamais un fichier en cours d'écriture (mtime < 120 s, dotfile, .tmp).
# Usage:
#   crashhunter-disk-purge.sh audit [--quota N ...]
#   crashhunter-disk-purge.sh preview [--quota N --retention-days N --max-bundles N --spool-ttl N --incident-grace N]
#   crashhunter-disk-purge.sh apply  [mêmes options]
#   crashhunter-disk-purge.sh all --confirm [mêmes options]
#   crashhunter-disk-purge.sh keep N
set -euo pipefail

BASE="${CRASHHUNTER_DIR:-${CH_BASE:-/opt/crashhunter}}"
ACTION="${1:-audit}"
shift || true

if [[ "${EUID}" -ne 0 ]]; then
    exec sudo -n env CRASHHUNTER_DIR="${BASE}" "$(readlink -f "${BASH_SOURCE[0]}")" "${ACTION}" "$@"
fi

QUOTA="${CH_QUOTA_BYTES:-5368709120}"
RETENTION_DAYS="${CH_RETENTION_DAYS:-7}"
MAX_BUNDLES="${CH_MAX_BUNDLES:-3}"
SPOOL_TTL_HOURS="${CH_SPOOL_TTL_HOURS:-24}"
INCIDENT_GRACE_HOURS="${CH_INCIDENT_GRACE_HOURS:-24}"
CONFIRM=0
KEEP=""

if [[ "${ACTION}" == "keep" ]]; then
    KEEP="${1:-3}"
    shift || true
fi

while [[ $# -gt 0 ]]; do
    case "$1" in
        --quota) QUOTA="${2:-}"; shift 2 ;;
        --retention-days) RETENTION_DAYS="${2:-}"; shift 2 ;;
        --max-bundles) MAX_BUNDLES="${2:-}"; shift 2 ;;
        --spool-ttl) SPOOL_TTL_HOURS="${2:-}"; shift 2 ;;
        --incident-grace) INCIDENT_GRACE_HOURS="${2:-}"; shift 2 ;;
        --confirm) CONFIRM=1; shift ;;
        *) echo "option inconnue: $1" >&2; exit 2 ;;
    esac
done

if [[ "${ACTION}" == "keep" ]]; then
    MAX_BUNDLES="${KEEP}"
    ACTION="apply"
fi

export CH_BASE="${BASE}"
export CH_QUOTA_BYTES="${QUOTA}"
export CH_RETENTION_DAYS="${RETENTION_DAYS}"
export CH_MAX_BUNDLES="${MAX_BUNDLES}"
export CH_MIN_KEEP_REPORTS="${MAX_BUNDLES}"
export CH_SPOOL_TTL_HOURS="${SPOOL_TTL_HOURS}"
export CH_INCIDENT_GRACE_HOURS="${INCIDENT_GRACE_HOURS}"
export CH_INFLIGHT_SECONDS=120

run_python() {
    local py=""
    if [[ -x "${BASE}/venv/bin/python" ]]; then
        py="${BASE}/venv/bin/python"
    elif command -v python3 >/dev/null 2>&1; then
        py="$(command -v python3)"
    else
        return 1
    fi
    local src="${BASE}/src"
    if [[ ! -d "${src}/crashhunter" ]]; then
        return 1
    fi
    PYTHONPATH="${src}${PYTHONPATH:+:${PYTHONPATH}}" "${py}" -m crashhunter.storage.retention "$@"
}

if [[ "${ACTION}" == "all" && "${CONFIRM}" -ne 1 ]]; then
    echo "ERREUR: all exige --confirm" >&2
    exit 2
fi

PY_ARGS=("${ACTION}")
if [[ "${CONFIRM}" -eq 1 ]]; then
    PY_ARGS+=("--confirm")
fi

case "${ACTION}" in
    audit|preview|apply|all)
        if run_python "${PY_ARGS[@]}"; then
            exit 0
        fi
        ;;
    *)
        echo "Usage: $0 {audit|preview|apply|all --confirm|keep N}" >&2
        exit 2
        ;;
esac

# Repli bash si le module Python n'est pas installé. Même règles de sécurité.
inflight() {
    local path="$1"
    local base
    base="$(basename "${path}")"
    [[ "${base}" == .* || "${base}" == *.tmp || "${base}" == *.trash-* ]] && return 0
    local now mtime
    now="$(date +%s)"
    mtime="$(stat -c %Y "${path}" 2>/dev/null || echo 0)"
    (( now - mtime < 120 )) && return 0
    return 1
}

dir_size_bytes() {
    local path="$1"
    if [[ -d "${path}" ]]; then
        du -sb "${path}" 2>/dev/null | awk '{print $1}'
    else
        echo 0
    fi
}

count_entries() {
    local path="$1"
    if [[ -d "${path}" ]]; then
        find "${path}" -mindepth 1 -maxdepth 1 ! -name '.*' 2>/dev/null | wc -l | tr -d ' '
    else
        echo 0
    fi
}

retire() {
    local path="$1"
    inflight "${path}" && return 1
    local trash="${path}.trash-$$"
    mv "${path}" "${trash}"
    rm -rf "${trash}"
}

audit_json() {
    local bundles reports logs data spool incidents total
    bundles="$(dir_size_bytes "${BASE}/bundles")"
    reports="$(dir_size_bytes "${BASE}/reports")"
    logs="$(dir_size_bytes "${BASE}/logs")"
    data="$(dir_size_bytes "${BASE}/data")"
    spool="$(dir_size_bytes "${BASE}/data/spool")"
    incidents="$(dir_size_bytes "${BASE}/data/incidents")"
    total="$(dir_size_bytes "${BASE}")"
    local bundle_count report_count spool_count incident_count percent alert
    bundle_count="$(count_entries "${BASE}/bundles")"
    report_count="$(count_entries "${BASE}/reports")"
    spool_count="$(count_entries "${BASE}/data/spool")"
    incident_count="$(count_entries "${BASE}/data/incidents")"
    percent=0
    if [[ "${QUOTA}" -gt 0 ]]; then
        percent="$(awk -v t="${total}" -v q="${QUOTA}" 'BEGIN { printf "%.1f", (t / q) * 100 }')"
    fi
    alert="null"
    awk -v p="${percent}" 'BEGIN { exit !(p >= 95) }' && alert=95
    [[ "${alert}" == "null" ]] && awk -v p="${percent}" 'BEGIN { exit !(p >= 85) }' && alert=85
    [[ "${alert}" == "null" ]] && awk -v p="${percent}" 'BEGIN { exit !(p >= 70) }' && alert=70
    printf '{"ok":true,"mode":"audit","path":"%s","total_bytes":%s,"bundles_bytes":%s,"reports_bytes":%s,"logs_bytes":%s,"data_bytes":%s,"spool_bytes":%s,"incidents_bytes":%s,"bundle_count":%s,"report_count":%s,"spool_count":%s,"incident_count":%s,"quota_bytes":%s,"usage_percent":%s,"alert_level":%s,"candidates":[],"candidate_bytes":0,"deleted":0,"dry_run":true,"skipped_inflight":0}\n' \
        "${BASE}" "${total}" "${bundles}" "${reports}" "${logs}" "${data}" "${spool}" "${incidents}" \
        "${bundle_count}" "${report_count}" "${spool_count}" "${incident_count}" "${QUOTA}" "${percent}" "${alert}"
}

if [[ "${ACTION}" == "audit" ]]; then
    audit_json
    echo "OK:audit"
    exit 0
fi

echo "ERREUR: module Python CrashHunter indisponible pour ${ACTION}" >&2
exit 1
