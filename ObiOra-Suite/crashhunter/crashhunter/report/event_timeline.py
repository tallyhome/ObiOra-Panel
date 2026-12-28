"""Microsecond-precision event timeline."""

from __future__ import annotations

import json
import logging
from collections import deque
from pathlib import Path
from typing import Any

from crashhunter.utils.timestamp import make_timeline_entry, normalize_timeline_entry, sort_timeline_utc

logger = logging.getLogger("crashhunter.timeline")


class EventTimeline:
    """
    Chronological event log with microsecond precision.
    Persisted as JSONL for crash survival and report generation.
    All events carry timestamp_utc (ISO UTC).
    """

    def __init__(self, timeline_file: Path, max_events: int = 10000) -> None:
        self.timeline_file = timeline_file
        self.max_events = max_events
        self._events: list[dict[str, Any]] = []
        self._writes_since_rotate = 0
        self._load()

    def record(
        self,
        event: str,
        detail: str,
        severity: str = "info",
        extra: dict[str, Any] | None = None,
    ) -> dict[str, Any]:
        entry = {
            **make_timeline_entry("crashhunter_daemon"),
            "event": event,
            "detail": detail,
            "severity": severity,
        }
        if extra:
            entry.update(extra)
        self._events.append(entry)
        if len(self._events) > self.max_events:
            self._events = self._events[-self.max_events:]
        self._append_file(entry)
        return entry

    def record_snapshot_observation(self, snapshot: dict[str, Any]) -> None:
        """Record notable observations from a normal-mode snapshot."""
        cpu = snapshot.get("cpu", {}).get("total_percent", 0)
        if cpu < 80:
            return
        self.record("cpu_elevated", f"CPU at {cpu}%", severity="medium")

    def get_events(self) -> list[dict[str, Any]]:
        sorted_events, _ = sort_timeline_utc([normalize_timeline_entry(e) for e in self._events])
        return list(sorted_events)

    def get_chronological_narrative(self) -> list[str]:
        """Human-readable chronological sequence."""
        lines: list[str] = []
        for entry in self.get_events():
            ts = entry.get("timestamp_utc") or entry.get("timestamp", "")
            lines.append(f"{ts}  {entry['detail']}")
        return lines

    def clear(self) -> None:
        self._events.clear()

    def _append_file(self, entry: dict[str, Any]) -> None:
        try:
            self.timeline_file.parent.mkdir(parents=True, exist_ok=True)
            if (
                len(self._events) >= self.max_events
                and self._writes_since_rotate >= self.max_events
            ):
                self._rewrite_file()
                self._writes_since_rotate = 0
                return
            with self.timeline_file.open("a", encoding="utf-8") as fh:
                fh.write(json.dumps(entry, ensure_ascii=False) + "\n")
                fh.flush()
            self._writes_since_rotate += 1
        except OSError as exc:
            logger.warning("Timeline persist failed: %s", exc)

    def _rewrite_file(self) -> None:
        self.timeline_file.parent.mkdir(parents=True, exist_ok=True)
        payload = "".join(json.dumps(entry, ensure_ascii=False) + "\n" for entry in self._events)
        temp = self.timeline_file.with_suffix(".jsonl.tmp")
        temp.write_text(payload, encoding="utf-8")
        temp.replace(self.timeline_file)

    def _load(self) -> None:
        if not self.timeline_file.exists():
            return
        try:
            size = self.timeline_file.stat().st_size
            kept: deque[dict[str, Any]] = deque(maxlen=self.max_events)
            with self.timeline_file.open(encoding="utf-8") as handle:
                if size > 32 * 1024 * 1024:
                    handle.seek(max(0, size - 32 * 1024 * 1024))
                    handle.readline()
                for line in handle:
                    if not line.strip():
                        continue
                    kept.append(normalize_timeline_entry(json.loads(line)))
            self._events = list(kept)
            if size > 32 * 1024 * 1024:
                self._rewrite_file()
        except (OSError, json.JSONDecodeError) as exc:
            logger.warning("Timeline load failed: %s", exc)
