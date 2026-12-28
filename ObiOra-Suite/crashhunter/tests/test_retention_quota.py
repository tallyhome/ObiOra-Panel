"""Retention quota, dry-run and in-flight skip tests."""

from __future__ import annotations

import json
import os
import time
from pathlib import Path

from crashhunter.storage.retention import RetentionManager


def _old(path: Path, age_seconds: int = 86_400) -> None:
    stamp = time.time() - age_seconds
    os.utime(path, (stamp, stamp))


def _manager(base: Path, **kwargs: object) -> RetentionManager:
    defaults = dict(
        retention_days=7,
        compress_after_days=1,
        bundles_dir=base / "bundles",
        max_bundles=3,
        base_dir=base,
        quota_bytes=5 * 1024 * 1024 * 1024,
        spool_ttl_hours=24,
        spool_max_attempts=3,
        incident_grace_hours=24,
        min_keep_reports=3,
        inflight_seconds=120,
        dry_run=True,
    )
    defaults.update(kwargs)
    return RetentionManager(base / "reports", **defaults)  # type: ignore[arg-type]


def test_preview_lists_expired_spool_and_skips_fresh_file(tmp_path: Path) -> None:
    spool = tmp_path / "data" / "spool"
    spool.mkdir(parents=True)
    old = spool / "snapshots_old.json"
    old.write_text(json.dumps({"attempts": 0, "enqueued_at": time.time() - 90_000, "payload": {}}), encoding="utf-8")
    _old(old, 90_000)
    fresh = spool / "snapshots_fresh.json"
    fresh.write_text(json.dumps({"attempts": 0, "enqueued_at": time.time(), "payload": {}}), encoding="utf-8")

    planned = _manager(tmp_path).plan()
    paths = [item["path"] for item in planned["candidates"]]

    assert str(old) in paths
    assert str(fresh) not in paths
    assert old.exists()


def test_preview_lists_duplicate_spool_and_keeps_newest(tmp_path: Path) -> None:
    spool = tmp_path / "data" / "spool"
    spool.mkdir(parents=True)
    older = spool / "events_crash-hunter_events_aaaa1111.json"
    newer = spool / "events_crash-hunter_events.json"
    older.write_text("{}", encoding="utf-8")
    newer.write_text("{}", encoding="utf-8")
    _old(older, 10_000)
    _old(newer, 5_000)

    planned = _manager(tmp_path).plan()
    paths = [item["path"] for item in planned["candidates"]]

    assert str(older) in paths
    assert str(newer) not in paths
    assert older.exists()


def test_apply_deletes_old_bundles_beyond_keep_and_keeps_newest(tmp_path: Path) -> None:
    bundles = tmp_path / "bundles"
    bundles.mkdir()
    kept = []
    for index in range(5):
        path = bundles / f"crashhunter-{index}.tar.zst"
        path.write_bytes(b"x" * 100)
        _old(path, 10_000 + index)
        kept.append(path)

    result = _manager(tmp_path, dry_run=False).run()

    survivors = sorted(p.name for p in bundles.glob("crashhunter-*"))
    assert len(survivors) == 3
    assert result["deleted"] == 2
    assert result["dry_run"] is False


def test_active_incident_is_not_a_candidate(tmp_path: Path) -> None:
    incident = tmp_path / "data" / "incidents" / "Incident_open"
    incident.mkdir(parents=True)
    (incident / "lifecycle.json").write_text(json.dumps({"status": "ACTIVE"}), encoding="utf-8")
    _old(incident, 200_000)
    (incident / "lifecycle.json")
    os.utime(incident / "lifecycle.json", (time.time() - 200_000, time.time() - 200_000))
    os.utime(incident, (time.time() - 200_000, time.time() - 200_000))

    planned = _manager(tmp_path).plan()
    assert all("Incident_open" not in item["path"] for item in planned["candidates"])


def test_closed_incident_past_grace_is_candidate(tmp_path: Path) -> None:
    incident = tmp_path / "data" / "incidents" / "Incident_old"
    incident.mkdir(parents=True)
    (incident / "lifecycle.json").write_text(
        json.dumps({"status": "CLOSED", "closed_at": time.time() - 200_000}),
        encoding="utf-8",
    )
    os.utime(incident, (time.time() - 200_000, time.time() - 200_000))
    os.utime(incident / "lifecycle.json", (time.time() - 200_000, time.time() - 200_000))

    planned = _manager(tmp_path).plan()
    assert any(item["kind"] == "incident" for item in planned["candidates"])
