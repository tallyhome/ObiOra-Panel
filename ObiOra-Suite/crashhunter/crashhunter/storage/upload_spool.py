"""Persistent upload spool — local-first delivery to ObiOra Panel."""

from __future__ import annotations

import json
import logging
import os
import tempfile
import time
from pathlib import Path
from typing import Any

logger = logging.getLogger("crashhunter.upload_spool")

MAX_PAYLOAD_BYTES = 2_000_000


def logical_spool_key(filename: str) -> str:
    """Group stable names and legacy ``kind_key_uuid8`` copies of the same upload."""
    stem = filename[:-5] if filename.endswith(".json") else filename
    head, sep, tail = stem.rpartition("_")
    if sep and len(tail) == 8 and all(char in "0123456789abcdef" for char in tail):
        return head
    return stem


class UploadSpool:
    """Queue failed panel uploads for retry after reboot."""

    def __init__(self, spool_dir: Path) -> None:
        self.spool_dir = spool_dir
        self.spool_dir.mkdir(parents=True, exist_ok=True)

    def enqueue(self, kind: str, payload: dict[str, Any], idempotency_key: str) -> Path:
        safe_key = idempotency_key.replace("/", "_").replace("\\", "_")[:120]
        path = self.spool_dir / f"{kind}_{safe_key}.json"
        existing = self.load(path) if path.exists() else None
        encoded = json.dumps(payload, ensure_ascii=False, default=str)
        stored: dict[str, Any] | dict[str, str] = payload
        if len(encoded.encode("utf-8")) > MAX_PAYLOAD_BYTES:
            stored = {
                "truncated": True,
                "kind": kind,
                "original_bytes": len(encoded.encode("utf-8")),
                "path": str(payload.get("path", "")),
            }
            logger.warning("Spool payload truncated (%s bytes) for %s", len(encoded), kind)
        record = {
            "kind": kind,
            "idempotency_key": idempotency_key,
            "enqueued_at": float(existing.get("enqueued_at", time.time())) if existing else time.time(),
            "attempts": int(existing.get("attempts", 0)) if existing else 0,
            "payload": stored,
        }
        if existing and existing.get("last_attempt_at") is not None:
            record["last_attempt_at"] = existing["last_attempt_at"]
        self._atomic_write(path, record)
        removed = self.discard_key_copies(logical_spool_key(path.name), path)
        if removed:
            logger.info("Removed %d stale spool copies for %s", removed, logical_spool_key(path.name))
        logger.info("Spooled %s upload: %s", kind, path.name)
        return path

    def pending(self) -> list[Path]:
        if not self.spool_dir.exists():
            return []
        return sorted(self.spool_dir.glob("*.json"))

    def load(self, path: Path) -> dict[str, Any] | None:
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
            return data if isinstance(data, dict) else None
        except (OSError, json.JSONDecodeError):
            return None

    def mark_attempt(self, path: Path) -> None:
        data = self.load(path)
        if data is None:
            return
        data["attempts"] = int(data.get("attempts", 0)) + 1
        data["last_attempt_at"] = time.time()
        self._atomic_write(path, data)

    def ack(self, path: Path) -> None:
        try:
            path.unlink(missing_ok=True)
        except OSError as exc:
            logger.warning("Spool ack failed: %s", exc)

    def pending_count(self) -> int:
        return len(self.pending())

    def pending_fair(self, max_items: int) -> list[Path]:
        """Interleave kinds so a stuck events backlog cannot block reports."""
        buckets: dict[str, list[Path]] = {}
        for path in self.pending():
            kind = path.name.split("_", 1)[0]
            buckets.setdefault(kind, []).append(path)
        selected: list[Path] = []
        while len(selected) < max_items and any(buckets.values()):
            for kind in sorted(buckets):
                if not buckets[kind]:
                    continue
                selected.append(buckets[kind].pop(0))
                if len(selected) >= max_items:
                    break
        return selected

    def discard_key_copies(self, key: str, keeper: Path) -> int:
        removed = 0
        for path in self.pending():
            if path == keeper or logical_spool_key(path.name) != key:
                continue
            try:
                path.unlink()
                removed += 1
            except OSError as exc:
                logger.warning("Spool copy remove failed: %s", exc)
        return removed

    def compact(self) -> int:
        """Keep the newest file of each logical upload and delete older copies."""
        groups: dict[str, list[Path]] = {}
        for path in self.pending():
            groups.setdefault(logical_spool_key(path.name), []).append(path)
        removed = 0
        for paths in groups.values():
            if len(paths) < 2:
                continue
            ordered = sorted(paths, key=lambda item: item.stat().st_mtime, reverse=True)
            removed += self.discard_key_copies(logical_spool_key(ordered[0].name), ordered[0])
        return removed

    @staticmethod
    def _atomic_write(path: Path, payload: dict[str, Any]) -> None:
        path.parent.mkdir(parents=True, exist_ok=True)
        text = json.dumps(payload, ensure_ascii=False)
        fd, tmp = tempfile.mkstemp(prefix=f".{path.name}.", dir=str(path.parent))
        tmp_path = Path(tmp)
        try:
            with os.fdopen(fd, "w", encoding="utf-8") as fh:
                fh.write(text)
                fh.flush()
                os.fsync(fh.fileno())
            os.replace(tmp_path, path)
        finally:
            if tmp_path.exists():
                tmp_path.unlink(missing_ok=True)
