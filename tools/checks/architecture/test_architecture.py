"""Exercise the merge CLI against real Git snapshots; never run fixture code."""

import hashlib
import json
import subprocess
import sys
import unittest
from datetime import UTC, datetime, timedelta
from pathlib import Path
from tempfile import TemporaryDirectory

CHECK = Path(__file__).with_name("check.py").resolve()
GENIE = "services/genie/src/linker_genie/"
PLANNER = "apps/planner/src/"
COMMERCE = "plugins/linker-commerce/includes/"


class ArchitectureTest(unittest.TestCase):
    def setUp(self):
        temp = TemporaryDirectory(prefix="linker-architecture-")
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.git("init", "-q")
        self.git("config", "user.name", "Fixture")
        self.git("config", "user.email", "fixture@example.org")

    def git(self, *args):
        return subprocess.check_output(["git", *args], cwd=self.root, text=True).strip()

    def write(self, name, content):
        path = self.root / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)

    def commit(self):
        self.git("add", "-A")
        self.git("commit", "--allow-empty", "-qm", "fixture")
        return self.git("rev-parse", "HEAD")

    def check(self, expected, *args, base="HEAD"):
        result = subprocess.run(
            [sys.executable, "-B", CHECK, "--base", base, *args],
            cwd=self.root,
            text=True,
            capture_output=True,
            check=False,
            timeout=30,
        )
        self.assertEqual(result.returncode, expected, result.stdout + result.stderr)
        return result.stdout + result.stderr

    def test_existing_debt_follows_rename_but_must_not_grow(self):
        self.write(GENIE + "old.py", "x = 1\n" * 1001)
        base = self.commit()
        new = GENIE + "renamed.py"
        self.git("mv", GENIE + "old.py", new)
        self.check(0)
        self.write(new, "x = 1\n" * 1002)
        report = self.check(1)
        self.assertIn("oversize", report)
        self.assertIn(new, report)
        self.assertIn("1001 -> 1002", report)
        head = self.commit()
        self.write(new, "x = 1\n")
        self.assertIn("oversize", self.check(1, "--head", head, base=base))
        self.check(0, base=base)

    def test_only_handwritten_sources_count_and_large_new_files_need_review(self):
        self.commit()
        for name in (
            "apps/planner/tests/old.tsx",
            PLANNER + "spec.test.ts",
            "plugins/linker-commerce/assets/solution-lp/app.js",
            "plugins/linker-tools/build/planner/assets/app.js",
            "tools/local/tests/test_publish.py",
            GENIE + "test_me.py",
            "services/genie/vendor/library.py",
            "docs/archive/v1/helper.py",
            "apps/planner/node_modules/library/index.js",
        ):
            self.write(name, "\n" * 1500)
        self.write(
            PLANNER + "domain/price.ts", "export const price = 1;\n" + "\n" * 500
        )
        self.assertIn("review-size", self.check(0))
        for name in (
            COMMERCE + "Mail/Foo.php",
            "apps/solution-lp/src/Banner.tsx",
            "tools/local/ship.py",
        ):
            self.write(name, "\n" * 1001)
            self.assertIn(name, self.check(1))
            (self.root / name).unlink()

    def test_handwritten_styles_use_the_same_baseline_in_git_and_locally(self):
        sheet = "plugins/linker-commerce/content/windpress/storefront.css"
        rule = ".tile { display: block; }\n"
        self.write(sheet, rule * 1210)
        base = self.commit()
        self.write(sheet, rule * 1100)
        self.assertNotIn("oversize", self.check(0))
        smaller = self.commit()
        self.write(sheet, rule * 1101)
        self.assertIn(f"oversize {sheet} 1100 -> 1101", self.check(1))
        head = self.commit()
        self.write(sheet, rule)
        self.assertIn(sheet, self.check(1, "--head", head, base=smaller))
        self.check(0, "--head", head, base=base)
        report = json.loads(self.check(0, "--inventory", head))
        self.assertEqual(report["oversize"], {sheet: 1101})
        self.assertEqual(report["edges"], 0)

    def test_styles_distinguish_sources_from_compiled_files_and_fixtures(self):
        base = self.commit()
        for name in (
            "plugins/linker-commerce/assets/solution-lp/landing.css",
            "plugins/linker-tools/build/app.css",
            "plugins/linker-commerce/assets/vendor/library.css",
            "apps/planner/dist/index.css",
            "apps/planner/tests/style.css",
            "themes/example/style.min.css",
        ):
            self.write(name, "\n" * 1400)
        self.write("themes/example/style.css", "\n" * 501)
        self.assertIn("review-size themes/example/style.css", self.check(0))
        for ext in ("css", "scss", "sass", "less"):
            self.write(PLANNER + "panel." + ext, "\n" * 1001)
        head = self.commit()
        report = self.check(1, "--head", head, base=base)
        for ext in ("css", "scss", "sass", "less"):
            self.assertIn("oversize " + PLANNER + "panel." + ext, report)

    def test_new_reverse_imports_and_cycles_use_runtime_python_edges(self):
        self.write(GENIE + "route.py", "from . import rules\n")
        self.write(
            GENIE + "rules.py",
            "from typing import TYPE_CHECKING\nif TYPE_CHECKING:\n    from .route import A\n",
        )
        self.write(GENIE + "chat.py", "from linker_genie.route import helper\n")
        self.commit()
        self.write(GENIE + "chat.py", "from linker_genie.route import helper\nx = 2\n")
        self.check(0)
        self.write(GENIE + "rules.py", "from .route import A\n")
        report = self.check(1)
        self.assertIn("reverse-import", report)
        self.assertIn("cycle", report)
        self.assertIn(GENIE + "rules.py", report)
        self.write(GENIE + "rules.py", "from . import second\n")
        self.write(GENIE + "second.py", "import linker_genie.rules as r\n")
        self.assertIn("cycle", self.check(1))

    def test_index_release_and_evaluation_imports_share_the_service_graph(self):
        root = "services/genie/"
        build = root + "index/build.py"
        worker = root + "ops/publish_index.py"
        score = root + "eval/baseline/score.py"
        self.write(root + "index/__init__.py", "")
        self.write(build, "from . import corpus\n")
        self.write(root + "index/corpus.py", "from linker_genie import product\n")
        self.write(GENIE + "product.py", "sku = 1\n")
        self.write(worker, "from index.build import read\n")
        self.write(score, "import publish_index\n")
        self.commit()
        self.write(GENIE + "product.py", "from baseline.score import result\n")
        report = self.check(1)
        for member in (build, worker, score, GENIE + "product.py"):
            self.assertIn(member, report)
        self.assertIn("cycle", report)

    def test_offline_test_imports_and_separate_script_search_paths(self):
        self.write("services/genie/tests/helper.py", "value = 1\n")
        self.write("services/genie/ops/worker.py", "from linker_genie import chat\n")
        self.write(
            GENIE + "chat.py",
            "import typing\nif typing.TYPE_CHECKING:\n    import worker\n",
        )
        self.write("tools/other/src/task.py", "import worker\n")
        self.commit()
        self.write(
            "services/genie/ops/worker.py",
            "from linker_genie import chat\nfrom tests.helper import value\n",
        )
        self.assertIn("reverse-import", self.check(1))
        self.write(
            "services/genie/ops/worker.py",
            "from linker_genie import chat\nimport task\n",
        )
        self.check(0)

    def test_engine_maintenance_and_exports_cannot_hide_cycles_or_cross_services(self):
        engine = "services/engine/"
        self.write(engine + "ops/run.py", "import maintain\n")
        self.write(engine + "ops/maintain.py", "import linker_engine.planning\n")
        self.write(engine + "src/linker_engine/planning.py", "")
        self.write(GENIE + "product.py", "")
        self.write("services/genie/ops/maintain.py", "import run\n")
        self.commit()
        self.check(0)
        self.write(engine + "ops/maintain.py", "from run import main\n")
        self.write(engine + "scripts/export.py", "import linker_genie.product\n")
        report = self.check(1)
        self.assertIn("cycle", report)
        self.assertIn("reverse-import", report)
        self.assertIn("scripts/export.py", report)

    def test_directly_executed_scripts_resolve_siblings_in_their_own_folder(self):
        for root in ("services/genie/eval/judges/", "tools/checks/"):
            self.write(root + "score.py", "from pilot import record\n")
            self.write(root + "pilot.py", "record = 1\n")
        self.commit()
        self.write("services/genie/eval/other/pilot.py", "import score\n")
        self.check(0)
        self.write("services/genie/eval/judges/pilot.py", "import score\n")
        self.write("tools/checks/pilot.py", "import score\n")
        report = self.check(1)
        self.assertIn("services/genie/eval/judges/score.py", report)
        self.assertIn("tools/checks/score.py", report)
        self.assertNotIn("eval/other/pilot.py", report)

    def test_turn_planning_has_one_orchestrator_and_a_shared_contract(self):
        self.write(GENIE + "routing/contract.py", "class Route: pass\n")
        self.write(GENIE + "routing/turn.py", "from .contract import Route\n")
        self.write(GENIE + "routing/page_context.py", "class Page: pass\n")
        self.write(GENIE + "chat.py", "from .routing.contract import Route\n")
        self.commit()
        self.write(
            GENIE + "understand.py",
            "from .routing.turn import Route\nfrom .routing.page_context import Page\n",
        )
        self.check(0)
        self.write(
            GENIE + "chat.py",
            "from .routing.turn import Route\nfrom .routing.page_context import Page\n",
        )
        report = self.check(1)
        for name in ("turn", "page_context"):
            self.assertIn(GENIE + "routing/" + name + ".py", report)

    def test_types_only_are_safe_but_dynamic_back_edges_and_runtime_crossing_fail(self):
        self.write(PLANNER + "domain/card.ts", "export const number = 2;\n")
        self.write(
            PLANNER + "components/Card.tsx",
            'export { number } from "../domain/card";\n',
        )
        self.commit()
        domain = PLANNER + "domain/card.ts"
        self.write(
            domain,
            """
            import type { Card } from "../components/Card";
            import { type CardProps } from "../components/Card";
            export type { Token } from "../components/Card";
            // import("../components/Card")
            const text = 'import("../components/Card")';
        """,
        )
        self.check(0)
        self.write(domain, 'void import( /* dynamic */ "../components/Card.tsx");')
        report = self.check(1)
        self.assertIn("reverse-import", report)
        self.assertIn("cycle", report)
        self.write(domain, 'import { createRoot } from "@wordpress/element";')
        self.assertIn("@wordpress/element", self.check(1))

    def test_native_php_types_count_as_dependencies_without_static_calls(self):
        target = COMMERCE + "Mail/"
        namespace = "<?php namespace Linker\\Commerce\\Mail; "
        self.write(target + "Store.php", namespace + "class Store { const ID = 1; }")
        self.write(
            target + "Recovery.php",
            namespace
            + "class Recovery { function __construct(private readonly Store $store) {} }",
        )
        self.commit()
        self.write(
            target + "Store.php", namespace + "class Store { const ID = Recovery::ID; }"
        )
        self.assertIn("cycle", self.check(1))
        self.write(
            target + "Recovery.php",
            namespace + "class Recovery { function store(): ?Store { return null; } }",
        )
        self.assertIn("cycle", self.check(1))

    def test_mail_transport_cannot_reenter_landing_intake(self):
        endpoint = COMMERCE + "Landing/InquiryEndpoint.php"
        outbox = COMMERCE + "Mail/Outbox.php"
        self.write(
            endpoint,
            r"""<?php
            namespace Linker\Commerce\Landing;
            use Linker\Commerce\Mail\Outbox;
            class InquiryEndpoint { function submit() { return new Outbox(); } }
        """,
        )
        self.write(outbox, r"<?php namespace Linker\Commerce\Mail; class Outbox {}")
        self.commit()
        self.write(
            outbox,
            r"""<?php
            namespace Linker\Commerce\Mail;
            // new \Linker\Commerce\Landing\InquiryEndpoint();
            class Outbox { const LABEL = 'InquiryEndpoint::class'; }
        """,
        )
        self.check(0)
        self.write(
            outbox,
            r"""<?php
            namespace Linker\Commerce\Mail;
            class Outbox {
                function notify() { return new \Linker\Commerce\Landing\InquiryEndpoint(); }
            }
        """,
        )
        report = self.check(1)
        self.assertIn("reverse-import", report)
        self.assertIn("cycle", report)

    def test_landing_inquiries_have_one_explicit_insert_site(self):
        original = COMMERCE + "Landing/InquiryEndpoint.php"
        self.write(
            original,
            """<?php
            $table = $wpdb->prefix . 'linker_lp_inquiries';
            $wpdb->insert( $table, $row );
        """,
        )
        self.commit()
        other = COMMERCE + "Landing/NewStore.php"
        self.write(
            other,
            """<?php
            $wpdb->get_results( $wpdb->prepare('SELECT id FROM %i', $wpdb->prefix . 'linker_lp_inquiries') );
            $wpdb->insert( $wpdb->prefix . 'linker_lp_daily_stats', $row );
        """,
        )
        self.check(0)
        self.write(
            other,
            """<?php $wpdb->insert($wpdb->prefix . 'linker_lp_inquiries', $row);""",
        )
        report = self.check(1)
        self.assertIn("duplicate-writer", report)
        self.assertIn(other, report)
        (self.root / original).unlink()
        self.check(0)

    def test_test_harness_does_not_preserve_a_production_entry(self):
        main = PLANNER + "main.tsx"
        card = PLANNER + "components/Card.tsx"
        self.write(main, 'import("./components/Card");')
        self.write(card, "export const Card = () => 42;")
        self.write(
            "apps/planner/tests/direct.mjs", 'import "../src/components/Card.tsx";'
        )
        self.commit()
        self.write(main, "export const render = () => {};")
        self.assertIn("entry-unlinked", self.check(1))
        self.write(main, 'import "./components/New";')
        self.write(PLANNER + "components/New.tsx", "export const New = () => 2;")
        report = self.check(0)
        self.assertIn("review-test-only", report)
        self.assertIn(card, report)
        (self.root / main).unlink()
        self.assertIn("entry-removed", self.check(1))

    def test_emergency_exception_cannot_be_extended_or_deleted_before_repair(self):
        path = GENIE + "large.py"
        ledger = "tools/checks/architecture/exceptions.json"
        base = self.commit()
        text = "x = 1\n" * 1001
        self.write(path, text)
        today = datetime.now(UTC).date()
        record = {
            "rule": "oversize",
            "path": path,
            "base": base,
            "ceiling": 1000,
            "sha256": hashlib.sha256(text.encode()).hexdigest(),
            "owner": "ops",
            "reason": "restore live inquiry lookup",
            "expires": str(today + timedelta(days=1)),
            "repair": "move lookup out",
            "verification": "replay failed inquiry receipt after extraction",
        }
        for change in (
            {"rule": "duplicate-writer"},
            {"owner": "  "},
            {"verification": ""},
            {"expires": str(today)},
            {"expires": str(today + timedelta(days=8))},
            {"base": "f" * 40},
            {"sha256": "a" * 64},
            {"ceiling": 1001},
        ):
            with self.subTest(change=change):
                self.write(ledger, json.dumps([{**record, **change}]))
                self.assertIn("exception", self.check(1))
        self.write(ledger, json.dumps([record]))
        self.assertIn("EXCEPTION", self.check(0))
        self.commit()
        self.check(0)
        self.write(path, text.replace("1", "2"))
        self.assertIn("exception", self.check(1))
        self.write(path, text)
        self.write(
            ledger, json.dumps([{**record, "expires": str(today + timedelta(days=2))}])
        )
        self.assertIn("exception", self.check(1))
        self.write(ledger, "[]")
        self.assertIn("exception", self.check(1))
        self.write(path, "x = 1\n" * 1000)
        self.check(0)

    def test_baseline_debt_cannot_be_reclassified_as_test_or_generated(self):
        old = GENIE + "old.py"
        text = "x = 1\n" * 1001
        self.write(old, text)
        self.commit()
        hidden = "services/genie/tests/test_hidden.py"
        (self.root / hidden).parent.mkdir()
        self.git("mv", old, hidden)
        self.assertIn("scope-change", self.check(1))
        self.git("mv", hidden, GENIE + "new.py")
        self.check(0)
        (self.root / (GENIE + "new.py")).rename(self.root / (GENIE + "final.py"))
        self.check(0)

    def test_invalid_expiry_is_not_a_waiver(self):
        name = GENIE + "large.py"
        text = "x = 1\n" * 1001
        base = self.commit()
        self.write(name, text)
        self.write(
            "tools/checks/architecture/exceptions.json",
            json.dumps(
                [
                    {
                        "rule": "oversize",
                        "path": name,
                        "base": base,
                        "ceiling": 1000,
                        "sha256": hashlib.sha256(text.encode()).hexdigest(),
                        "owner": "ops",
                        "reason": "restore intake",
                        "repair": "extract storage",
                        "expires": str(datetime.now(UTC).date() + timedelta(days=1))
                        + "x",
                        "verification": "retry",
                    }
                ]
            ),
        )
        self.assertIn("exception", self.check(1))

    def test_inventory_names_the_version_and_distinguishes_historical_evidence(self):
        self.write(GENIE + "route.py", "from . import chat\n" + "x = 1\n" * 1000)
        self.write(GENIE + "chat.py", "from .route import Rule\n")
        self.write(GENIE + "test_chat.py", "x = 1\n" * 1100)
        self.write("plugins/linker-tools/build/bundle.js", "\n" * 4000)
        self.write("apps/planner/node_modules/js/index.js", "\n" * 4000)
        commit = self.commit()
        self.write(GENIE + "chat.py", "")
        report = json.loads(self.check(0, "--inventory", commit))
        self.assertEqual(report["commit"], commit)
        self.assertEqual(
            report["roles"], {"source": 2, "test": 1, "generated": 1, "external": 1}
        )
        self.assertEqual(report["oversize"], {GENIE + "route.py": 1001})
        self.assertEqual(
            report["reverse_imports"], [[GENIE + "chat.py", GENIE + "route.py"]]
        )
        self.assertEqual(len(report["cyclic_edges"]), 2)

    def test_production_dependencies_cannot_be_hidden_in_test_code(self):
        self.write(GENIE + "test_calc.py", "def run(): return 3\n")
        self.commit()
        self.write(GENIE + "normal.py", "from .test_calc import run\n")
        self.assertIn("reverse-import", self.check(1))

    def test_symlinked_source_cannot_bypass_the_candidate_snapshot(self):
        self.write(GENIE + "route.py", "x = 1\n")
        self.commit()
        (self.root / (GENIE + "bridge.py")).symlink_to("route.py")
        self.assertIn("symlink", self.check(2))
        self.assertIn("symlink", self.check(2, "--head", self.commit(), base="HEAD^1"))

    def test_landing_table_variable_has_function_scope_and_latest_assignment(self):
        endpoint = COMMERCE + "Landing/Store.php"
        source = """<?php
        class Store {
            function save() {
                global $wpdb;
                $table = $wpdb->prefix . 'linker_lp_inquiries';
                transaction(static function () use ($wpdb, $table) {
                    if (true) { $wpdb->insert($table, []); }
                });
            }
        """
        self.write(endpoint, source + "}")
        base = self.commit()
        self.assertEqual(
            json.loads(self.check(0, "--inventory", base))["landing_writers"],
            [endpoint],
        )
        for body in (
            "$wpdb->insert($table, []); $table = $wpdb->prefix . 'linker_lp_inquiries';",
            "$table = $wpdb->prefix . 'linker_lp_daily_stats'; $wpdb->insert($table, []);",
            "$table = 'linker_lp_inquiries'; $table = 'stats'; $wpdb->replace($table, []);",
            "$table = 'linker_lp_inquiries'; $table = get_stats_table(); $wpdb->insert($table, []);",
            "$table = 'linker_lp_inquiries'; transaction(function ($table) use ($wpdb) { $wpdb->insert($table, []); });",
        ):
            with self.subTest(body=body):
                self.write(
                    endpoint,
                    source + "function stats($table) { global $wpdb; " + body + " } }",
                )
                self.check(0)
        self.write(
            endpoint,
            source
            + """function second() {
            global $wpdb;
            $table = 'stats';
            $table = $wpdb->prefix . 'linker_lp_inquiries';
            $wpdb->insert($table, []);
        } }""",
        )
        self.assertIn("duplicate-writer", self.check(1))
