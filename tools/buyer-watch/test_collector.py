"""Site and service exchange only buyer check outcomes, never mailbox content."""

import json
import tempfile
import time
import unittest
from pathlib import Path
from unittest.mock import patch

import hosted
import watch


class CollectorTests(unittest.TestCase):
    def test_site_uses_only_owner_mailbox_for_read_only_header_checks(self):
        with tempfile.TemporaryDirectory() as folder:
            profile = Path(folder).resolve() / "customer-smtp.env"
            profile.write_text(
                "LINKER_SMTP_HOST=smtp.exmail.qq.com\n"
                "LINKER_SMTP_USER=chester@de-linker.com\nLINKER_SMTP_PASS=fixture\n"
            )
            profile.chmod(0o600)
            with patch("collect.imaplib.IMAP4_SSL") as client:
                box = client.return_value.__enter__.return_value
                box.select.return_value = ("OK", [])
                box.uid.side_effect = [
                    ("OK", [b"12"]),
                    ("OK", [(b"", b"Message-ID: <site@fixture.test>\r\n")]),
                ]
                digest, refs = hosted.site_headers(profile)
                self.assertEqual(len(digest), 1)
                self.assertFalse(refs)
                box.select.assert_called_once_with("INBOX", readonly=True)
                self.assertEqual(
                    box.uid.call_args.args[-1],
                    "(BODY.PEEK[HEADER.FIELDS (MESSAGE-ID SUBJECT)])",
                )
                profile.write_text(profile.read_text().replace("chester@", "other@"))
                with self.assertRaises(ValueError):
                    hosted.site_headers(profile)
                profile.chmod(0o644)
                with self.assertRaises(ValueError):
                    hosted.site_headers(profile)
                client.assert_called_once()

    def test_only_issue_ids_and_verified_stages_leave_site(self):
        record = {
            "orders": [{"id": 37, "team": "message-hash", "status": "normal"}],
            "landing": [{"id": 29, "reference": "secret-reference"}],
            "signals": {"run": {"ok": {"at": 52}}},
        }
        with (
            patch("hosted.site_records", return_value=record),
            patch("hosted.site_headers", return_value=(set(), {"secret-reference"})),
        ):
            self.assertEqual(
                hosted.site_result(),
                {"verified": ["step_run"], "issues": {"woo_missing": [37]}},
            )

    def test_stale_meter_and_unavailable_mail_do_not_clear_existing_incident(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "meter.json"
            path.write_text(
                json.dumps(
                    {"time": time.time() - 5500, "result": {"en": "ok", "de": "ok"}}
                )
            )
            with patch("hosted.fetch", side_effect=ValueError("bad")):
                out = hosted.service_result(path)
            self.assertEqual(
                out["issues"], {"meter_check_unavailable": [1], "wp_unavailable": [1]}
            )
            self.assertEqual(out["verified"], [])
            self.assertIn(
                "woo_missing",
                watch.transition(
                    {"woo_missing": [5]},
                    out["issues"],
                    watch.checked_delivery(out["issues"]),
                ),
            )

    def test_site_may_not_clear_meter_or_add_extra_payload(self):
        for data in [
            {"issues": {}, "verified": ["meter_en"]},
            {"issues": {"meter_de": [1]}, "verified": []},
            {"issues": {}, "verified": [], "body": "sensitive"},
            {"issues": {"woo_missing": ["body"]}, "verified": []},
            {"issues": {"step_run": [1]}, "verified": ["step_run"]},
            {"issues": {}, "verified": "step_run"},
        ]:
            with self.subTest(data=data), self.assertRaises(ValueError):
                hosted.decode(json.dumps(data).encode())

    def test_service_refreshes_both_layers(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "meter.json"
            path.write_text(
                json.dumps(
                    {"time": time.time(), "result": {"de": "ok", "en": "mismatch"}}
                )
            )
            with patch(
                "hosted.fetch", return_value=({"inbox_unavailable": [1]}, {"step_run"})
            ):
                out = hosted.service_result(path)
            self.assertEqual(out["issues"], {"inbox_unavailable": [1], "meter_en": [1]})
            self.assertEqual(
                out["verified"], ["meter_check_unavailable", "meter_de", "step_run"]
            )

    def test_site_entry_rejects_client_arguments(self):
        for requested in ["", "run", "status --verbose", "buyer-status-v1 extra"]:
            with (
                self.subTest(requested=requested),
                patch("hosted.site_result") as run,
                self.assertRaises(ValueError),
            ):
                hosted.serve(requested)
            run.assert_not_called()
