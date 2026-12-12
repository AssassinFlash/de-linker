"""No network or real mail. These checks exercise missing records and quiet failures."""

import datetime as dt
import hashlib
import sqlite3
import tempfile
import unittest
from pathlib import Path

import watch


class BuyerTests(unittest.TestCase):
    def test_empty_or_wrong_language_search_fails_even_when_http_ok(self):
        item = {"sku": "DLK-SAJ-HS25KT2X", "url": "/de/produkt/saj-hs2-5k-t2-x/"}
        self.assertTrue(watch.matches_catalog([item], "de"))
        self.assertFalse(watch.matches_catalog([item], "en"))
        self.assertFalse(watch.matches_catalog([], "de"))
        self.assertFalse(watch.matches_catalog([{**item, "sku": "wrong"}], "de"))

    def test_admin_review_is_distinct_from_a_delayed_inbox(self):
        self.assertEqual(
            watch.compare(
                {
                    "orders": [
                        {"id": 7, "team": "", "status": "held"},
                        {"id": 8, "team": "", "status": "other"},
                    ],
                    "landing": [],
                },
                set(),
                set(),
            ),
            {"woo_review": [7], "woo_not_started": [8]},
        )
        with self.assertRaises(ValueError):
            watch.receive(b'{"catalog_en":[1]}')

    def test_message_witness_requires_an_inbox_match(self):
        key = hashlib.sha256(b"order@local").hexdigest()
        orders = [
            {"id": 1, "team": key, "status": "normal"},
            {"id": 2, "team": "", "status": "invalidated"},
        ]
        data = {
            "orders": orders,
            "landing": [{"id": 3, "reference": "DLK-LP-20261212-MLN8"}],
        }
        self.assertEqual(
            watch.compare(data, set(), set()),
            {"woo_missing": [1], "woo_invalidated": [2], "landing_missing": [3]},
        )
        self.assertEqual(
            watch.compare(data, {key}, {"DLK-LP-20261212-MLN8"}),
            {"woo_invalidated": [2]},
        )
        self.assertEqual(
            watch.compare({"orders": [orders[0]], "landing": []}, {key}, set()), {}
        )
        with self.assertRaises(ValueError):
            watch.compare({}, set(), set())

    def test_completed_fallback_does_not_count_as_a_success(self):
        with tempfile.TemporaryDirectory() as tmp:
            db = Path(tmp) / "test.sqlite"
            with sqlite3.connect(db) as c:
                c.execute(
                    "create table turns(id integer,created_at text,failures text,fallback integer,grounded integer)"
                )
                c.executemany(
                    "insert into turns values(?,?,?,?,?)",
                    [
                        (1, "2026-12-12 08:10:00", "[embedding HTTP 403]", 1, 0),
                        (2, "2026-12-12 08:11:00", "[]", 0, 1),
                        (3, "2026-12-12 05:30:00", "[HTTP 403]", 1, 0),
                    ],
                )
            result = watch.turns(db, dt.datetime(2026, 12, 12, 8, 15, tzinfo=dt.UTC))
            self.assertEqual(result, {"genie_retrieval": [1]})

    def test_idle_time_after_failure_is_not_recovery(self):
        prior = {"genie_retrieval": [35], "woo_missing": [20]}
        self.assertEqual(
            watch.transition(prior, {"inbox_unavailable": [1]}, set()),
            {"inbox_unavailable": [1], "woo_missing": [20], "genie_retrieval": [35]},
        )
        self.assertEqual(
            watch.transition(prior, {}, {"woo_missing"}), {"genie_retrieval": [35]}
        )
        self.assertEqual(watch.transition(prior, {}, set(prior)), {})

    def test_observation_must_be_recent_and_redacted(self):
        for bad in [
            {"woo_missing": ["email"]},
            {"untrusted": [123]},
            {"woo_missing": [False]},
        ]:
            with self.assertRaises(ValueError):
                watch.validate(bad)
        self.assertEqual(
            watch.validate({"woo_missing": [4, 4, 3]}), {"woo_missing": [3, 4]}
        )

    def test_only_a_relevant_later_good_turn_can_close_the_gap(self):
        with tempfile.TemporaryDirectory() as tmp:
            db = Path(tmp) / "sample.sqlite"
            with sqlite3.connect(db) as c:
                c.execute(
                    "create table turns(id integer,created_at text,failures text,fallback integer,grounded integer,understanding text)"
                )
                c.executemany(
                    "insert into turns values(?,?,?,?,?,?)",
                    [
                        (9, "2026-12-12 08:10:00", "[]", 0, 1, '{"route":"products"}'),
                        (
                            10,
                            "2026-12-12 08:11:00",
                            "[]",
                            0,
                            1,
                            '{"route":"documents"}',
                        ),
                    ],
                )
            self.assertFalse(watch.retrieval_ok(db, 10))
            self.assertTrue(watch.retrieval_ok(db, 9))

    def test_alert_delivery_is_deduplicated_and_retained_on_failure(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "state.json"
            sent = []

            def fail(_title, _body):
                raise OSError("offline")

            state = {"woo_missing": [5]}
            with self.assertRaises(OSError):
                watch.publish(path, state, fail)
            self.assertTrue(path.exists())

            def send(t, b):
                sent.append((t, b))

            watch.publish(path, {}, send)
            watch.publish(path, {}, send)
            self.assertEqual(len(sent), 2)
            self.assertIn("woo_missing", sent[0][1])
            self.assertIn("cleared", sent[1][0])


if __name__ == "__main__":
    unittest.main()
