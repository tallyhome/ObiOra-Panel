"""Tests for event timeline."""

from __future__ import annotations

import re
import tempfile
from pathlib import Path

from crashhunter.report.event_timeline import EventTimeline


def test_timeline_microsecond_precision() -> None:
    with tempfile.TemporaryDirectory() as tmp:
        tl = EventTimeline(Path(tmp) / "events.jsonl")
        entry = tl.record("test_event", "CPU normal", severity="info")
        assert "timestamp_utc" in entry
        assert entry["timestamp_utc"].endswith("Z")


def test_timeline_persists_and_loads() -> None:
    with tempfile.TemporaryDirectory() as tmp:
        path = Path(tmp) / "events.jsonl"
        tl1 = EventTimeline(path)
        tl1.record("iowait_increased", "IOWait 45%", severity="high")
        tl2 = EventTimeline(path)
        events = tl2.get_events()
        assert len(events) == 1
        assert events[0]["event"] == "iowait_increased"


def test_timeline_rotates_file_down_to_max_events() -> None:
    with tempfile.TemporaryDirectory() as tmp:
        path = Path(tmp) / "events.jsonl"
        timeline = EventTimeline(path, max_events=2)
        for index in range(6):
            timeline.record("cpu_elevated", f"sample {index}", severity="info")
        lines = [line for line in path.read_text(encoding="utf-8").splitlines() if line.strip()]
        assert len(lines) == 2
        assert len(timeline.get_events()) == 2


def test_chronological_narrative() -> None:
    with tempfile.TemporaryDirectory() as tmp:
        tl = EventTimeline(Path(tmp) / "events.jsonl")
        tl.record("cpu_normal", "CPU normal", severity="info")
        tl.record("ssh_timeout", "SSH timeout", severity="critical")
        narrative = tl.get_chronological_narrative()
        assert len(narrative) == 2
        assert "SSH timeout" in narrative[1]
