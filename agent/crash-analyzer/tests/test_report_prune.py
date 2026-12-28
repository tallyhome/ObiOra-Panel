"""Rétention des dossiers de rapports Crash Analyzer."""

from __future__ import annotations

import os
import tempfile
import time
import unittest
from pathlib import Path

from crash_analyzer.reporters import prune_report_directories


class TestReportPrune(unittest.TestCase):
    def test_removes_old_directory_and_keeps_fresh_one(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            old = root / "2026-01-01_00-00-00"
            fresh = root / "2026-12-28_12-00-00"
            old.mkdir()
            fresh.mkdir()
            (old / "report.json").write_text("{}", encoding="utf-8")
            (fresh / "report.json").write_text("{}", encoding="utf-8")
            stamp = time.time() - 20 * 86400
            os.utime(old, (stamp, stamp))

            removed = prune_report_directories(str(root), 7 * 86400, now=time.time())

            self.assertEqual(removed, 1)
            self.assertFalse(old.exists())
            self.assertTrue(fresh.exists())


if __name__ == "__main__":
    unittest.main()
