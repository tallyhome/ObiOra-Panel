"""Report, bundle, spool and incident retention with a disk quota."""

from __future__ import annotations

import json
import logging
import os
import shutil
import subprocess
import sys
import tarfile
import time
import uuid
from pathlib import Path
from typing import Any

from crashhunter.storage.upload_spool import logical_spool_key

logger = logging.getLogger("crashhunter.retention")

DEFAULT_QUOTA_BYTES = 5 * 1024 * 1024 * 1024
SPOOL_KEEP_PER_KIND = {
    "events": 1,
    "snapshots": 3,
    "report": 30,
    "incident": 30,
}


class RetentionManager:
    """Compress and purge finished archives. Never touches in-flight files."""

    def __init__(
        self,
        reports_dir: Path,
        retention_days: int,
        compress_after_days: int,
        bundles_dir: Path | None = None,
        max_bundles: int = 3,
        *,
        base_dir: Path | None = None,
        quota_bytes: int = DEFAULT_QUOTA_BYTES,
        spool_ttl_hours: int = 24,
        spool_max_attempts: int = 3,
        incident_grace_hours: int = 24,
        min_keep_reports: int = 3,
        inflight_seconds: int = 120,
        dry_run: bool = False,
    ) -> None:
        self.reports_dir = Path(reports_dir)
        self.base_dir = Path(base_dir) if base_dir is not None else self.reports_dir.parent
        self.bundles_dir = Path(bundles_dir) if bundles_dir is not None else self.base_dir / "bundles"
        self.spool_dir = self.base_dir / "data" / "spool"
        self.incidents_dir = self.base_dir / "data" / "incidents"
        self.logs_dir = self.base_dir / "logs"
        self.state_file = self.base_dir / "data" / "state" / "last_cleanup.json"
        self.log_file = self.logs_dir / "retention.log"
        self.retention_days = retention_days
        self.compress_after_days = compress_after_days
        self.max_bundles = max(0, max_bundles)
        self.min_keep_reports = max(0, min_keep_reports)
        self.min_keep_bundles = self.max_bundles
        self.quota_bytes = max(0, int(quota_bytes))
        self.spool_ttl_seconds = max(0, int(spool_ttl_hours)) * 3600
        self.spool_max_attempts = max(1, int(spool_max_attempts))
        self.incident_grace_seconds = max(0, int(incident_grace_hours)) * 3600
        self.inflight_seconds = max(0, int(inflight_seconds))
        self.dry_run = dry_run

    def audit(self) -> dict[str, Any]:
        payload = self._sizes()
        payload.update({
            "ok": True,
            "mode": "audit",
            "path": str(self.base_dir),
            "quota_bytes": self.quota_bytes,
            "dry_run": True,
            "candidates": [],
            "candidate_bytes": 0,
            "deleted": 0,
            "skipped_inflight": 0,
            "last_cleanup": self._read_last_cleanup(),
        })
        payload["usage_percent"] = self._percent(payload["total_bytes"])
        payload["alert_level"] = self._alert_level(payload["usage_percent"])
        return payload

    def plan(self) -> dict[str, Any]:
        now = time.time()
        candidates: list[dict[str, Any]] = []
        skipped = 0

        skipped += self._collect_spool(candidates, now)
        skipped += self._collect_staging(candidates, now)
        skipped += self._collect_bundles(candidates, now)
        skipped += self._collect_reports(candidates, now)
        skipped += self._collect_incidents(candidates, now)

        sizes = self._sizes()
        reclaim = sum(int(item["bytes"]) for item in candidates)
        if sizes["total_bytes"] - reclaim > self.quota_bytes:
            skipped += self._collect_quota_overflow(candidates)

        payload = {
            **sizes,
            "ok": True,
            "mode": "preview" if self.dry_run else "apply",
            "path": str(self.base_dir),
            "quota_bytes": self.quota_bytes,
            "dry_run": self.dry_run,
            "candidates": candidates,
            "candidate_bytes": sum(int(item["bytes"]) for item in candidates),
            "deleted": 0,
            "skipped_inflight": skipped,
            "last_cleanup": self._read_last_cleanup(),
        }
        payload["usage_percent"] = self._percent(payload["total_bytes"])
        payload["alert_level"] = self._alert_level(payload["usage_percent"])
        return payload

    def run(self) -> dict[str, Any]:
        planned = self.plan()
        if self.dry_run:
            for item in planned["candidates"]:
                self._log("DRY", item)
            self._write_state(planned, deleted=0)
            planned["compressed"] = 0
            planned["bundles_deleted"] = 0
            return planned

        deleted = 0
        bundles_deleted = 0
        compressed = 0
        if self.reports_dir.exists():
            compressed = self._compress_old_reports(time.time())

        for item in planned["candidates"]:
            path = Path(str(item["path"]))
            if self._inflight(path):
                self._log("SKIP", item)
                continue
            if self._retire(path):
                deleted += 1
                if item.get("kind") == "bundle":
                    bundles_deleted += 1
                self._log("DELETE", item)
            else:
                self._log("FAIL", item)

        planned["deleted"] = deleted
        planned["bundles_deleted"] = bundles_deleted
        planned["compressed"] = compressed
        planned["dry_run"] = False
        planned["mode"] = "apply"
        sizes = self._sizes()
        planned.update(sizes)
        planned["usage_percent"] = self._percent(sizes["total_bytes"])
        planned["alert_level"] = self._alert_level(planned["usage_percent"])
        self._write_state(planned, deleted=deleted)
        return planned

    def _collect_spool(self, candidates: list[dict[str, Any]], now: float) -> int:
        skipped = 0
        if not self.spool_dir.exists():
            return 0
        files = [path for path in self.spool_dir.glob("*.json") if path.is_file()]
        chosen = {item["path"] for item in candidates}
        by_key: dict[str, list[Path]] = {}
        by_kind: dict[str, list[Path]] = {}
        for path in files:
            by_key.setdefault(logical_spool_key(path.name), []).append(path)
            by_kind.setdefault(path.name.split("_", 1)[0], []).append(path)

        for path in files:
            if self._inflight(path):
                skipped += 1
                continue
            record = self._read_json(path)
            attempts = int(record.get("attempts", 0)) if record else 0
            enqueued = float(record.get("enqueued_at", path.stat().st_mtime)) if record else path.stat().st_mtime
            expired = attempts >= self.spool_max_attempts or (now - enqueued) >= self.spool_ttl_seconds
            if not expired:
                continue
            self._add_spool_candidate(candidates, chosen, path, "tentatives" if attempts >= self.spool_max_attempts else "ttl spool")

        for paths in by_key.values():
            ordered = sorted(paths, key=lambda item: item.stat().st_mtime, reverse=True)
            for path in ordered[1:]:
                if self._inflight(path):
                    continue
                self._add_spool_candidate(candidates, chosen, path, "copie spool")

        for kind, paths in by_kind.items():
            keep = SPOOL_KEEP_PER_KIND.get(kind, 30)
            ordered = sorted(paths, key=lambda item: item.stat().st_mtime, reverse=True)
            for path in ordered[keep:]:
                if self._inflight(path):
                    continue
                self._add_spool_candidate(candidates, chosen, path, "plafond spool")
        return skipped

    def _add_spool_candidate(
        self,
        candidates: list[dict[str, Any]],
        chosen: set[str],
        path: Path,
        reason: str,
    ) -> None:
        key = str(path)
        if key in chosen:
            return
        candidates.append(self._candidate(path, "spool", reason))
        chosen.add(key)

    def _collect_staging(self, candidates: list[dict[str, Any]], now: float) -> int:
        skipped = 0
        if not self.bundles_dir.exists():
            return 0
        for path in self.bundles_dir.iterdir():
            if not path.is_dir() or not path.name.startswith("crashhunter-"):
                continue
            if self._inflight(path):
                skipped += 1
                continue
            candidates.append(self._candidate(path, "bundle", "staging orphelin"))
        return skipped

    def _collect_bundles(self, candidates: list[dict[str, Any]], now: float) -> int:
        skipped = 0
        archives = self._bundle_archives()
        keep = set(archives[: self.min_keep_bundles])
        for path in archives:
            if path in keep:
                continue
            if self._inflight(path):
                skipped += 1
                continue
            age_days = (now - path.stat().st_mtime) / 86400
            reason = "au-delà du quota de bundles" if age_days <= self.retention_days else "bundle ancien"
            candidates.append(self._candidate(path, "bundle", reason))
        return skipped

    def _collect_reports(self, candidates: list[dict[str, Any]], now: float) -> int:
        skipped = 0
        if not self.reports_dir.exists():
            return 0
        reports = sorted(
            [p for p in self.reports_dir.iterdir() if p.is_dir() and p.name.startswith("CrashReport_")],
            key=lambda p: p.stat().st_mtime,
            reverse=True,
        )
        keep = set(reports[: self.min_keep_reports])
        for path in reports:
            if path in keep:
                continue
            if self._inflight(path):
                skipped += 1
                continue
            age_days = (now - path.stat().st_mtime) / 86400
            if age_days <= self.retention_days:
                continue
            candidates.append(self._candidate(path, "report", "rapport ancien"))
            archive = path.with_suffix(".tar.zst")
            if archive.is_file() and not self._inflight(archive):
                candidates.append(self._candidate(archive, "report", "archive rapport ancien"))
        return skipped

    def _collect_incidents(self, candidates: list[dict[str, Any]], now: float) -> int:
        skipped = 0
        if not self.incidents_dir.exists():
            return 0
        for path in self.incidents_dir.iterdir():
            if not path.is_dir() or path.name.startswith("."):
                continue
            if self._inflight(path):
                skipped += 1
                continue
            life = self._read_json(path / "lifecycle.json")
            status = str(life.get("status", "")) if life else ""
            if status != "CLOSED":
                skipped += 1
                continue
            closed_at = float(life.get("closed_at", 0)) if life else 0
            if closed_at <= 0 or (now - closed_at) < self.incident_grace_seconds:
                skipped += 1
                continue
            candidates.append(self._candidate(path, "incident", "incident clos"))
        return skipped

    def _collect_quota_overflow(self, candidates: list[dict[str, Any]]) -> int:
        """Drop oldest finished bundles, then compressed reports, until the quota fits."""
        already = {item["path"] for item in candidates}
        skipped = 0
        extras: list[Path] = []
        archives = self._bundle_archives()
        extras.extend(archives[self.min_keep_bundles :])
        if self.reports_dir.exists():
            extras.extend(
                sorted(
                    [p for p in self.reports_dir.glob("*.tar.zst") if p.is_file()],
                    key=lambda p: p.stat().st_mtime,
                )
            )
        for path in extras:
            key = str(path)
            if key in already:
                continue
            if self._inflight(path):
                skipped += 1
                continue
            kind = "bundle" if "bundles" in path.parts else "report"
            candidates.append(self._candidate(path, kind, "dépassement quota"))
            already.add(key)
        return skipped

    def _bundle_archives(self) -> list[Path]:
        if not self.bundles_dir.exists():
            return []
        files = [
            p for p in self.bundles_dir.iterdir()
            if p.is_file() and (
                p.name.startswith("crashhunter-")
                or p.suffix in {".tar", ".gz", ".zst", ".zip"}
                or p.name.endswith((".tar.gz", ".tar.zst"))
            )
        ]
        return sorted(files, key=lambda p: p.stat().st_mtime, reverse=True)

    def _compress_old_reports(self, now: float) -> int:
        compressed = 0
        if not self.reports_dir.exists():
            return 0
        for entry in self.reports_dir.iterdir():
            if not entry.is_dir() or not entry.name.startswith("CrashReport_"):
                continue
            if self._inflight(entry):
                continue
            age_days = (now - entry.stat().st_mtime) / 86400
            archive = entry.with_suffix(".tar.zst")
            if self.compress_after_days < age_days <= self.retention_days and not archive.exists():
                if self._compress_report(entry):
                    compressed += 1
        return compressed

    def _compress_report(self, report_dir: Path) -> bool:
        tar_path = report_dir.with_suffix(".tar")
        try:
            with tarfile.open(tar_path, "w:gz") as tar:
                tar.add(report_dir, arcname=report_dir.name)
            if shutil.which("zstd"):
                zst = tar_path.with_suffix(".tar.zst")
                subprocess.run(["zstd", "-f", "-15", str(tar_path), "-o", str(zst)], check=False)
                tar_path.unlink(missing_ok=True)
            shutil.rmtree(report_dir, ignore_errors=True)
            return True
        except OSError as exc:
            logger.warning("Compression failed for %s: %s", report_dir, exc)
            return False

    def _retire(self, path: Path) -> bool:
        if not path.exists():
            return False
        trash = path.with_name(path.name + ".trash-" + uuid.uuid4().hex[:8])
        try:
            os.replace(path, trash)
        except OSError as exc:
            logger.warning("Rename failed for %s: %s", path, exc)
            return False
        try:
            if trash.is_dir():
                shutil.rmtree(trash)
            else:
                trash.unlink(missing_ok=True)
            return True
        except OSError as exc:
            logger.warning("Unlink failed for %s: %s", trash, exc)
            return False

    def _inflight(self, path: Path) -> bool:
        name = path.name
        if name.startswith(".") or name.endswith(".tmp") or ".trash-" in name:
            return True
        try:
            if time.time() - path.stat().st_mtime < self.inflight_seconds:
                return True
        except OSError:
            return True
        return False

    def _candidate(self, path: Path, kind: str, reason: str) -> dict[str, Any]:
        return {
            "path": str(path),
            "bytes": self._entry_size(path),
            "kind": kind,
            "reason": reason,
        }

    def _sizes(self) -> dict[str, Any]:
        spool = self._entry_size(self.spool_dir)
        incidents = self._entry_size(self.incidents_dir)
        reports = self._entry_size(self.reports_dir)
        bundles = self._entry_size(self.bundles_dir)
        logs = self._entry_size(self.logs_dir)
        data = self._entry_size(self.base_dir / "data")
        total = self._entry_size(self.base_dir)
        return {
            "total_bytes": total,
            "bundles_bytes": bundles,
            "reports_bytes": reports,
            "logs_bytes": logs,
            "data_bytes": data,
            "spool_bytes": spool,
            "incidents_bytes": incidents,
            "bundle_count": self._count(self.bundles_dir),
            "report_count": self._count(self.reports_dir),
            "spool_count": len(list(self.spool_dir.glob("*.json"))) if self.spool_dir.exists() else 0,
            "incident_count": self._count(self.incidents_dir),
        }

    def _entry_size(self, path: Path) -> int:
        if not path.exists():
            return 0
        if path.is_file():
            return path.stat().st_size
        total = 0
        seen: set[int] = set()
        for file in path.rglob("*"):
            if not file.is_file():
                continue
            try:
                stat = file.stat()
            except OSError:
                continue
            if stat.st_ino in seen:
                continue
            seen.add(stat.st_ino)
            total += stat.st_size
        return total

    def _count(self, path: Path) -> int:
        if not path.is_dir():
            return 0
        return sum(1 for child in path.iterdir() if not child.name.startswith("."))

    def _percent(self, total: int) -> float:
        if self.quota_bytes <= 0:
            return 0.0
        return round((total / self.quota_bytes) * 100, 1)

    @staticmethod
    def _alert_level(percent: float) -> int | None:
        if percent >= 95:
            return 95
        if percent >= 85:
            return 85
        if percent >= 70:
            return 70
        return None

    def _read_json(self, path: Path) -> dict[str, Any] | None:
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError):
            return None
        return data if isinstance(data, dict) else None

    def _read_last_cleanup(self) -> dict[str, Any] | None:
        data = self._read_json(self.state_file)
        return data

    def _write_state(self, planned: dict[str, Any], deleted: int) -> None:
        payload = {
            "at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
            "mode": planned.get("mode"),
            "dry_run": planned.get("dry_run"),
            "deleted": deleted,
            "candidate_bytes": planned.get("candidate_bytes", 0),
            "candidates": len(planned.get("candidates", [])),
        }
        try:
            self.state_file.parent.mkdir(parents=True, exist_ok=True)
            self.state_file.write_text(json.dumps(payload), encoding="utf-8")
        except OSError as exc:
            logger.warning("Cannot write retention state: %s", exc)

    def _log(self, action: str, item: dict[str, Any]) -> None:
        line = f"{time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())} {action} {item.get('kind')} {item.get('bytes')} {item.get('reason')} {item.get('path')}\n"
        logger.info(line.strip())
        try:
            self.logs_dir.mkdir(parents=True, exist_ok=True)
            with self.log_file.open("a", encoding="utf-8") as handle:
                handle.write(line)
        except OSError:
            return


def _env_int(name: str, default: int) -> int:
    raw = os.environ.get(name)
    if raw is None or raw == "":
        return default
    try:
        return int(raw)
    except ValueError:
        return default


def manager_from_env(base: Path, dry_run: bool) -> RetentionManager:
    return RetentionManager(
        base / "reports",
        retention_days=_env_int("CH_RETENTION_DAYS", 7),
        compress_after_days=_env_int("CH_COMPRESS_AFTER_DAYS", 1),
        bundles_dir=base / "bundles",
        max_bundles=_env_int("CH_MAX_BUNDLES", 3),
        base_dir=base,
        quota_bytes=_env_int("CH_QUOTA_BYTES", DEFAULT_QUOTA_BYTES),
        spool_ttl_hours=_env_int("CH_SPOOL_TTL_HOURS", 24),
        spool_max_attempts=_env_int("CH_SPOOL_MAX_ATTEMPTS", 3),
        incident_grace_hours=_env_int("CH_INCIDENT_GRACE_HOURS", 24),
        min_keep_reports=_env_int("CH_MIN_KEEP_REPORTS", 3),
        inflight_seconds=_env_int("CH_INFLIGHT_SECONDS", 120),
        dry_run=dry_run,
    )


def present(payload: dict[str, Any], limit: int = 40) -> dict[str, Any]:
    items = list(payload.get("candidates", []))
    payload["candidate_count"] = len(items)
    payload["candidate_bytes"] = sum(int(item.get("bytes", 0)) for item in items)
    if len(items) > limit:
        payload["candidates_truncated"] = True
        payload["candidates"] = items[:limit]
    else:
        payload["candidates_truncated"] = False
    return payload


def main(argv: list[str] | None = None) -> int:
    args = list(sys.argv[1:] if argv is None else argv)
    command = args[0] if args else "preview"
    if command in {"-h", "--help"}:
        print("usage: retention.py audit|preview|apply|all --confirm", file=sys.stderr)
        return 0
    base = Path(os.environ.get("CH_BASE", os.environ.get("CRASHHUNTER_BASE", "/opt/crashhunter")))
    if command == "all" and "--confirm" not in args:
        print("ERREUR: all exige --confirm", file=sys.stderr)
        return 2
    dry_run = command in {"audit", "preview"}
    manager = manager_from_env(base, dry_run=dry_run)
    if command == "all":
        manager.min_keep_bundles = 0
        manager.min_keep_reports = 0
        manager.max_bundles = 0
        manager.retention_days = 0
        manager.spool_ttl_seconds = 0
        manager.incident_grace_seconds = 0
        manager.dry_run = False
    if command == "audit":
        payload = manager.audit()
    elif command == "preview":
        payload = manager.plan()
    elif command in {"apply", "all"}:
        payload = manager.run()
    else:
        print(f"ERREUR: commande inconnue {command}", file=sys.stderr)
        return 2
    print(json.dumps(present(payload), ensure_ascii=False))
    print("OK:" + command)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
