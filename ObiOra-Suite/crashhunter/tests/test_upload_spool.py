"""Upload spool tests."""

from __future__ import annotations

from pathlib import Path

from crashhunter.export.panel_bridge import PanelBridge
from crashhunter.storage.upload_spool import UploadSpool


def test_spool_enqueue_and_pending(tmp_path: Path) -> None:
    spool = UploadSpool(tmp_path / "spool")
    spool.enqueue("incident", {"incident_id": "Incident_1"}, "Incident_1")
    assert spool.pending_count() == 1
    spool.ack(spool.pending()[0])
    assert spool.pending_count() == 0


def test_enqueue_keeps_one_file_per_key_and_drops_legacy_copy(tmp_path: Path) -> None:
    spool_dir = tmp_path / "spool"
    spool_dir.mkdir()
    legacy = spool_dir / "incident_Incident_1_abcd1234.json"
    legacy.write_text("{}", encoding="utf-8")
    spool = UploadSpool(spool_dir)
    spool.enqueue("incident", {"incident_id": "Incident_1"}, "Incident_1")
    first = spool.pending()[0]
    spool.mark_attempt(first)
    spool.enqueue("incident", {"incident_id": "Incident_1", "status": "ended"}, "Incident_1")
    names = sorted(path.name for path in spool.pending())
    assert names == ["incident_Incident_1.json"]
    saved = spool.load(spool.pending()[0])
    assert saved is not None
    assert saved["attempts"] == 1


def test_panel_bridge_spools_on_failure(tmp_path: Path) -> None:
    bridge = PanelBridge(
        panel_url="http://127.0.0.1:1",
        server_id=1,
        agent_token="token",
        enabled=True,
        timeout_seconds=0.1,
        spool_dir=tmp_path / "spool",
    )
    ok = bridge.push_incident({"incident_id": "Incident_x", "status": "ended"})
    assert ok is False
    bridge.push_incident({"incident_id": "Incident_x", "status": "ended"})
    assert bridge.pending_upload_count == 1
