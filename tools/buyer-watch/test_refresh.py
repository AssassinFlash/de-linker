import json
import tempfile
import unittest
from pathlib import Path

import refresh


class RefreshTests(unittest.TestCase):
    def test_browser_failures_leave_no_success_and_retry_next_cycle(self):
        with tempfile.TemporaryDirectory() as folder:
            location = Path(folder) / "meter.json"
            previous = {"time": 1, "result": {"en": "ok", "de": "ok"}}
            location.write_text(json.dumps(previous))

            def expired():
                raise RuntimeError("do not record details")

            self.assertFalse(refresh.check(location, expired, 3400))
            self.assertEqual(json.loads(location.read_bytes())["result"], {})
            mismatch = {"time": 3500, "result": {"en": "mismatch", "de": "ok"}}
            self.assertTrue(refresh.check(location, lambda: mismatch, 3500))
            self.assertTrue(refresh.check(location, expired, 6700))
            self.assertEqual(json.loads(location.read_bytes()), mismatch)
            self.assertFalse(refresh.check(location, expired, 6800))

    def test_future_meter_cannot_clear_a_failure(self):
        with tempfile.TemporaryDirectory() as folder:
            location = Path(folder) / "meter.json"
            location.write_text(
                json.dumps({"time": 12000, "result": {"en": "ok", "de": "ok"}})
            )

            def offline():
                raise ValueError()

            self.assertFalse(refresh.check(location, offline, 4000))
