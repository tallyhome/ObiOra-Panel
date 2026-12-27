#!/usr/bin/env bash
set -euo pipefail
ACTION="${1:-}"
ROOT="${2:-}"
REL="${3:-}"
PAYLOAD_B64="${4:-}"

if [[ -z "${ACTION}" || -z "${ROOT}" ]]; then
    echo "Usage: site-files.sh list|read|write|mkdir|delete <root> [relative] [b64]" >&2
    exit 1
fi
if [[ "${ROOT}" != /var/www && "${ROOT}" != /var/www/* ]]; then
    echo "Racine hors /var/www" >&2
    exit 1
fi
if [[ "${REL}" == *..* ]]; then
    echo "Chemin invalide" >&2
    exit 1
fi

TARGET="${ROOT}"
if [[ -n "${REL}" ]]; then
    TARGET="${ROOT}/${REL}"
fi

export SITE_ROOT="${ROOT}"
export SITE_REL="${REL}"
export SITE_TARGET="${TARGET}"
export SITE_B64="${PAYLOAD_B64}"

case "${ACTION}" in
    list)
        python3 - <<'PY'
import json, os, time
root = os.environ["SITE_ROOT"]
rel = os.environ.get("SITE_REL", "")
path = os.path.join(root, rel) if rel else root
entries = []
if os.path.isdir(path):
    for name in sorted(os.listdir(path))[:400]:
        full = os.path.join(path, name)
        st = os.stat(full)
        child = "/".join(p for p in [rel, name] if p)
        entries.append({
            "name": name,
            "path": child.replace("\\", "/"),
            "type": "dir" if os.path.isdir(full) else "file",
            "size": st.st_size,
            "modified": time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(st.st_mtime)),
        })
print("OK:" + json.dumps(entries))
PY
        ;;
    read)
        [[ -f "${TARGET}" ]] || { echo "Fichier introuvable" >&2; exit 1; }
        python3 - <<'PY'
import os, sys
p = os.environ["SITE_TARGET"]
with open(p, "rb") as f:
    data = f.read(262144)
sys.stdout.buffer.write(b"OK:" + data)
PY
        ;;
    write)
        python3 - <<'PY'
import base64, os
target = os.environ["SITE_TARGET"]
os.makedirs(os.path.dirname(target) or ".", exist_ok=True)
open(target, "wb").write(base64.b64decode(os.environ.get("SITE_B64", "")))
print("OK:written")
PY
        ;;
    mkdir)
        mkdir -p "${TARGET}"
        echo "OK:mkdir"
        ;;
    delete)
        rm -rf "${TARGET}"
        echo "OK:deleted"
        ;;
    chmod)
        MODE="${PAYLOAD_B64:-644}"
        [[ "${MODE}" =~ ^[0-7]{3,4}$ ]] || { echo "mode invalide" >&2; exit 1; }
        chmod "${MODE}" "${TARGET}"
        echo "OK:chmod"
        ;;
    upload)
        SRC="${PAYLOAD_B64}"
        case "${SRC}" in
            */storage/app/tmp/upload-*|*/storage/app/livewire-tmp/*) ;;
            *) echo "source hors jail" >&2; exit 1 ;;
        esac
        [[ -f "${SRC}" ]] || { echo "fichier source introuvable" >&2; exit 1; }
        mkdir -p "$(dirname "${TARGET}")"
        cp "${SRC}" "${TARGET}"
        rm -f "${SRC}"
        echo "OK:uploaded"
        ;;
    *)
        echo "Action inconnue" >&2
        exit 1
        ;;
esac
