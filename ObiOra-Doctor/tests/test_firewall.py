"""Firewall detection must not treat an inactive UFW as active."""

from __future__ import annotations

import unittest

from core.models import Severity
from core.runner import CommandRunner
from modules.firewall import FirewallModule, ufw_is_active


class FirewallDetectionTest(unittest.TestCase):
    def test_inactive_status_is_not_active(self) -> None:
        self.assertFalse(ufw_is_active("Status: inactive\n"))
        self.assertTrue(ufw_is_active("Status: active\n"))

    def test_inactive_ufw_without_firewalld_is_a_warning(self) -> None:
        findings = FirewallModule(CommandRunner()).diagnostic(
            {
                "metrics": {
                    "firewalld_active": False,
                    "ufw_active": ufw_is_active("Status: inactive"),
                    "nft_has_rules": False,
                },
                "nft": {"ok": True, "stdout": ""},
            },
            {},
        )
        self.assertEqual(findings[0].level, Severity.WARNING)
        self.assertEqual(findings[0].title, "Aucun pare-feu detecte")

    def test_running_firewalld_is_info(self) -> None:
        findings = FirewallModule(CommandRunner()).diagnostic(
            {
                "metrics": {
                    "firewalld_active": True,
                    "ufw_active": False,
                    "nft_has_rules": False,
                },
                "nft": {"ok": True, "stdout": ""},
            },
            {},
        )
        self.assertEqual(findings[0].level, Severity.INFO)
        self.assertIn("firewalld", findings[0].details)
