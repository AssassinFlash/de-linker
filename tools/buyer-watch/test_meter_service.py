import json
import unittest
from types import SimpleNamespace
from unittest.mock import patch

import run_meter


class MeterTests(unittest.TestCase):
    def test_network_must_be_public_and_isolated(self):
        with (
            patch(
                "socket.getaddrinfo", return_value=[(0, 0, 0, 0, ("127.0.0.1", 443))]
            ),
            self.assertRaises(RuntimeError),
        ):
            run_meter._unit()
        with patch("socket.getaddrinfo", return_value=[(0, 0, 0, 0, ("1.1.1.1", 443))]):
            args = run_meter._unit()
        for rule in [
            "DynamicUser=yes",
            "ProtectHome=yes",
            "NoNewPrivileges=yes",
            "IPAddressDeny=any",
            "IPAddressAllow=127.0.0.53/32 1.1.1.1/32",
        ]:
            self.assertIn("--property=" + rule, args)

    def test_mismatch_and_staleness_are_separate(self):
        view = {"time": 1500, "result": {"en": "ok", "de": "mismatch"}}
        proc = SimpleNamespace(returncode=1, stdout=json.dumps(view))
        with (
            patch.object(run_meter, "_unit", return_value=[]),
            patch("subprocess.run", return_value=proc),
            patch("time.time", return_value=1500),
        ):
            self.assertEqual(run_meter.run_meter(), view)
            proc.returncode = 0
            with self.assertRaises(ValueError):
                run_meter.run_meter()
            proc.returncode = 1
            proc.stdout = json.dumps({**view, "time": 1400})
            with self.assertRaises(ValueError):
                run_meter.run_meter()
