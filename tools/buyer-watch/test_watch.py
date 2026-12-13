"""No network or real mail. These checks exercise missing records and quiet failures."""

import datetime as dt
import hashlib
import json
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


class GenieTests(unittest.TestCase):
    now = dt.datetime(2026, 12, 12, 8, 15, tzinfo=dt.UTC)
    product = {"name": "linker/search-products", "ok": True}
    hit = {
        "name": "linker/search-knowledge",
        "ok": True,
        "result": {"ranking": "rrf", "hits": [{"chunk_id": "manual-1", "page": 3}]},
    }
    outage = {
        "name": "linker/search-knowledge",
        "ok": False,
        "result": {"error": "index_unavailable"},
    }

    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.db = Path(tmp.name) / "turns.sqlite"
        self.log = sqlite3.connect(self.db)
        self.addCleanup(self.log.close)
        self.log.execute(
            """CREATE TABLE turns(
                id INTEGER PRIMARY KEY, created_at TEXT, failures TEXT,
                fallback INTEGER, grounded INTEGER, understanding TEXT, tool_calls TEXT
            )"""
        )

    def record(self, calls, *, route=None, fallback=False, failures=()):
        with self.log:
            self.log.execute(
                "INSERT INTO turns VALUES (NULL, ?, ?, ?, ?, ?, ?)",
                (
                    "2026-12-12 08:10:00",
                    json.dumps(failures),
                    fallback,
                    bool(calls) or route is not None,
                    json.dumps({"route": route} if route else {}),
                    json.dumps(calls),
                ),
            )

    def test_failed_document_tool_with_successful_product_search_is_reported(self):
        self.record([self.product])
        self.record([self.product, self.outage])
        self.assertEqual(watch.turns(self.db, self.now), {"genie_retrieval": [2]})

    def test_keywords_are_degraded_even_with_hits_or_success_in_the_same_turn(self):
        reduced = {**self.hit, "result": {**self.hit["result"], "ranking": "keywords"}}
        self.record([self.outage])
        self.record([reduced])
        self.record([self.hit, reduced])
        self.assertEqual(watch.turns(self.db, self.now), {"genie_retrieval": [1, 2, 3]})
        self.assertFalse(watch.retrieval_ok(self.db, 1))
        self.record([self.hit])
        self.assertTrue(watch.retrieval_ok(self.db, 3))

    def test_only_a_later_document_hit_recovers_a_chat_retrieval_failure(self):
        self.record([self.hit])
        self.record([self.outage])
        self.record([self.product])
        self.record([])
        self.record([{**self.hit, "result": {"hits": []}}])
        self.assertFalse(watch.retrieval_ok(self.db, 2))
        self.record([self.product, self.hit])
        self.assertTrue(watch.retrieval_ok(self.db, 2))
        self.assertFalse(watch.retrieval_ok(self.db, 6))

    def test_grounded_model_chat_and_catalog_turns_do_not_show_retrieval(self):
        self.record([], route="model")
        self.record([self.product], route="model")
        self.record([self.product], route="documents")
        self.assertFalse(watch.retrieval_ok(self.db, 0))

    def test_index_failure_overrides_a_hit_in_either_order(self):
        self.record([self.hit, self.outage])
        self.record([self.outage, self.hit])
        self.assertEqual(watch.turns(self.db, self.now), {"genie_retrieval": [1, 2]})
        self.assertFalse(watch.retrieval_ok(self.db, 0))

    def test_unrelated_tool_errors_and_failed_answers_cannot_clear_retrieval(self):
        self.record([{**self.outage, "name": "linker/get-product"}])
        self.record([{**self.hit, "ok": "true"}])
        self.record([{**self.hit, "result": {"hits": [{}]}}])
        self.record([self.hit], fallback=True)
        self.record([self.hit], failures=["upstream"])
        self.record([], failures=["embedding HTTP 403"], fallback=True)
        self.record([], failures=["HTTP 503"], fallback=True)
        self.assertEqual(
            watch.turns(self.db, self.now),
            {"genie_retrieval": [6], "genie_answer": [7]},
        )
        self.assertFalse(watch.retrieval_ok(self.db, 0))


class RecoveryTests(unittest.TestCase):
    def test_unavailable_wordpress_cannot_clear_unchecked_mailbox(self):
        old = {"inbox_unavailable": [1], "wrong_mailbox": [1], "woo_invalidated": [13]}
        now = {"wp_unavailable": [1]}
        self.assertEqual(
            watch.transition(old, now, watch.checked_delivery(now)), old | now
        )
        self.assertEqual(watch.transition(old, {}, watch.checked_delivery({})), {})

    def test_flapping_during_mail_outage_preserves_every_affected_record(self):
        with tempfile.TemporaryDirectory() as tmp:
            p = Path(tmp) / "state"

            def fail(_t, _b):
                raise OSError()

            rows = {"woo_invalidated": list(range(4871, 4895))}
            for i in range(18):
                with self.assertRaises(OSError):
                    watch.publish(
                        p, rows | ({"catalog_de": [1]} if i % 2 else {}), fail
                    )
            sent = []
            watch.publish(p, rows, lambda t, b: sent.append(b))
            for n in rows["woo_invalidated"]:
                self.assertIn(str(n), "\n".join(sent))
            self.assertLessEqual(len(sent), 4)

    def test_only_same_endpoint_restores_a_planner_incident(self):
        hits = b'POST /planning/products/current HTTP/1.1" 503\nPOST /planning/projects/list HTTP/1.1" 200'
        failed, ok = watch.planner_paths(hits)
        self.assertTrue(failed)
        self.assertTrue(failed.isdisjoint(ok))
        self.assertEqual(
            watch.planner_paths(b'POST /planning/products/current HTTP/1.1" 200')[1],
            failed,
        )

    def test_failed_selection_cannot_be_cleared_by_unrelated_data(self):
        prior = {"step_products": [42]}
        bad = {"products": {"failed": {"at": 42}, "ok": {"at": 30}}}
        obs, done = watch.stages(bad)
        self.assertEqual(watch.transition(prior, obs, done), prior)
        obs, done = watch.stages({"selection": {"ok": {"at": 60}}})
        self.assertEqual(watch.transition(prior, obs, done), prior)
        bad["products"]["recovered"] = {"at": 99}
        obs, done = watch.stages(bad)
        self.assertEqual(watch.transition(prior, obs, done), {})


if __name__ == "__main__":
    unittest.main()
