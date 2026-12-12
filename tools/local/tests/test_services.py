import hashlib
import json
import os
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from threading import Thread

import pytest

from linker_local.checkout import Checkout
from linker_local.instance import Instance
from linker_local.planner_worker import PlannerWorker
from linker_local.processes import ProcessError
from linker_local.services import (
    SERVICES,
    _engine_environment,
    engine_resource_version,
    genie_environment,
    genie_index,
    planner_environment,
)


def test_resource_version_uses_the_current_woo_projection(tmp_path: Path) -> None:
    (tmp_path / "app.py").write_bytes(b"engine-source")
    feed = b'{ "compatibility_version": "v1", "compatibility": { "version": "v1" } }'
    document = json.loads(feed)
    expected = hashlib.sha256()
    expected.update(b"engine-source")
    expected.update(feed)
    expected.update(
        json.dumps(
            document["compatibility"],
            sort_keys=True,
            separators=(",", ":"),
            ensure_ascii=False,
        ).encode()
    )
    assert engine_resource_version(tmp_path, feed) == expected.hexdigest()
    for broken in ({}, {"compatibility_version": "other", "compatibility": {}}):
        with pytest.raises(ProcessError, match="shared publication preparation"):
            engine_resource_version(tmp_path, json.dumps(broken).encode())


def test_each_service_has_its_own_port_log_and_option() -> None:
    instance = Instance("a", 8888, 8889, 8890, Path("/data"))

    assert [(s.name, s.port(instance), s.option) for s in SERVICES] == [
        ("engine", 8889, "linker_engine_url"),
        ("genie", 8890, "linker_genie_url"),
    ]
    engine = SERVICES[0].process(instance)
    assert (engine.pid_file, engine.log_file) == (
        Path("/data/a/run/engine.pid"),
        Path("/data/a/logs/engine.log"),
    )
    assert SERVICES[0].app == "linker_engine.application:app"


def test_planner_config_is_private_isolated_and_preserves_operator_changes(
    tmp_path: Path,
) -> None:
    import json
    import stat

    a = Instance("a", 8888, 8889, 8890, tmp_path)
    b = Instance("b", 8891, 8892, 8893, tmp_path)
    path_a = Path(planner_environment(a)["LINKER_PLANNER_CONFIG"])
    path_b = Path(planner_environment(b)["LINKER_PLANNER_CONFIG"])
    values_a = json.loads(path_a.read_bytes())
    values_b = json.loads(path_b.read_bytes())
    assert values_a["directory"] != values_b["directory"]
    assert values_a["directory"] == str(a.dir / "planner/workspace")
    assert values_a["max_csv_bytes"] < values_a["max_body_bytes"]
    assert values_a["schema_version"] == 1
    # The engine registers the search executor only when the policy names it;
    # without it the shipped quick start's own button answers 503.
    assert values_a["equipment_search"] == {"work_budget": 1000}
    assert stat.S_IMODE(path_a.stat().st_mode) == 0o600
    changed = {**values_a, "max_page_size": 17}
    path_a.write_text(json.dumps(changed))
    assert planner_environment(a)["LINKER_PLANNER_CONFIG"] == str(path_a)
    assert json.loads(path_a.read_bytes()) == changed


def test_each_instance_logs_genie_turns_in_its_own_directory() -> None:
    a = Instance("a", 8888, 8889, 8890, Path("/data"))
    b = Instance("b", 8891, 8892, 8893, Path("/data"))

    index = Path("/data/index/builds/v/index.sqlite")

    assert genie_environment(a, index, "t", "separate-authority") == {
        "GENIE_WP_URL": "http://127.0.0.1:8888",
        "GENIE_LOG": "/data/a/genie/turns.sqlite",
        "GENIE_INDEX": "/data/index/builds/v/index.sqlite",
        "GENIE_SERVICE_TOKEN": "t",
        "GENIE_CHAT_ORIGIN": "http://127.0.0.1:8888",
        "LINKER_GENIE_CHAT_SECRET": "separate-authority",
        "LINKER_GENIE_WORK_MODE": "enforce",
        "LINKER_GENIE_WORK_PATH": "/data/a/genie/private/work.sqlite",
    }
    assert (
        genie_environment(a, index, "t", "separate-authority")["GENIE_LOG"]
        != genie_environment(b, index, "t", "other-authority")["GENIE_LOG"]
    )


def _builds(root: Path, *versions: str) -> Path:
    for version in versions:
        directory = root / "index" / "builds" / version
        directory.mkdir(parents=True)
        (directory / "index.sqlite").write_bytes(b"")
    return root


def test_genie_reads_the_newest_build(tmp_path: Path) -> None:
    data = _builds(
        tmp_path, "20261011T000000Z-repair", "20261016T072222Z", "20261016T065329Z"
    )
    (data / "index" / "builds" / "20261099T000000Z-empty").mkdir()

    index = genie_index({"LINKER_DATA": str(data)})

    assert index.path == data / "index/builds/20261016T072222Z/index.sqlite"
    assert index.line() == (
        f"genie index {index.path} (build 20261016T072222Z, the newest here)"
    )


def test_an_explicit_genie_index_wins(tmp_path: Path) -> None:
    data = _builds(tmp_path, "20261016T072222Z")
    chosen = tmp_path / "other.sqlite"
    chosen.write_bytes(b"")

    index = genie_index({"LINKER_DATA": str(data), "GENIE_INDEX": str(chosen)})

    assert (index.path, index.source) == (chosen, "GENIE_INDEX")


def test_an_explicit_genie_index_that_is_missing_fails(tmp_path: Path) -> None:
    with pytest.raises(ProcessError, match="is not a file"):
        genie_index({"GENIE_INDEX": str(tmp_path / "missing.sqlite")})


def test_no_index_fails_and_says_how_to_get_one(tmp_path: Path) -> None:
    with pytest.raises(ProcessError, match="no Genie document index") as error:
        genie_index({"LINKER_DATA": str(tmp_path)})

    assert "rsync -a linker-services:/opt/linker-genie/index/current/" in str(
        error.value
    )
    assert "just index" in str(error.value)


def test_local_engine_uses_its_own_woo_authority(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    paths: list[str] = []

    class Feed(BaseHTTPRequestHandler):
        def do_GET(self) -> None:
            paths.append(self.path)
            self.send_response(200)
            self.end_headers()
            self.wfile.write(
                b'{"products":[],"source_revision":"woo","compatibility_revision":"contract"}'
            )

        def log_message(self, format: str, *args: object) -> None:
            pass

    with HTTPServer(("127.0.0.1", 0), Feed) as server:
        thread = Thread(target=server.serve_forever, daemon=True)
        thread.start()
        instance = Instance("a", server.server_port, 8889, 8890, tmp_path)
        instance.dir.mkdir()
        try:
            environment = _engine_environment(instance, Checkout.here())
            worker = PlannerWorker(
                instance, Checkout.here().service("engine"), Path("uv")
            )
            assert (
                worker.environment()["LINKER_ENGINE_COMPATIBILITY"]
                == environment["LINKER_ENGINE_COMPATIBILITY"]
            )
            feed = Path(environment["LINKER_ENGINE_FEED"])
            generation = feed.parent / "publication-generation-current"
            generation.mkdir()
            frozen = generation / "feed.json"
            # Same source identity, deliberately different whitespace. Restart
            # must keep the exact worker-published bytes and their manifest.
            original = b'{ "products": [], "source_revision": "woo", "compatibility_revision": "contract" }'
            frozen.write_bytes(original)
            (generation / "compatibility.json").write_bytes(
                Checkout.here().engine_compatibility.read_bytes()
            )
            (generation / "manifest.json").write_text(
                json.dumps(
                    {"source_revision": "woo", "compatibility_revision": "contract"}
                )
            )
            feed.unlink()
            feed.symlink_to(frozen)
            managed = _engine_environment(instance, Checkout.here())
            assert managed["LINKER_ENGINE_COMPATIBILITY"] == str(
                generation / "compatibility.json"
            )
            assert (
                worker.environment()["LINKER_ENGINE_COMPATIBILITY"]
                == managed["LINKER_ENGINE_COMPATIBILITY"]
            )
            assert frozen.read_bytes() == original
            (generation / "manifest.json").write_text(
                json.dumps(
                    {"source_revision": "stale", "compatibility_revision": "contract"}
                )
            )
            with pytest.raises(
                ProcessError, match="could not read the engineering feed"
            ):
                _engine_environment(instance, Checkout.here())
            assert frozen.read_bytes() == original
            feed.unlink()
            feed.write_bytes(b"bootstrap")
            original_open = os.open

            def publication_swaps_before_open(path: Path, flags: int, mode: int) -> int:
                assert path == feed
                feed.unlink()
                feed.symlink_to(frozen)
                return original_open(path, flags, mode)

            with monkeypatch.context() as race:
                race.setattr(os, "open", publication_swaps_before_open)
                with pytest.raises(
                    ProcessError, match="could not read the engineering feed"
                ):
                    _engine_environment(instance, Checkout.here())
            assert frozen.read_bytes() == original
        finally:
            server.shutdown()
            thread.join()
    assert paths == ["/wp-json/linker/v1/engineering-feed"] * 4
    assert environment["LINKER_PUBLICATION_URL"] == (
        instance.url + "/wp-json/linker/v1/publication/manifest"
    )
    assert Path(environment["LINKER_ENGINE_FEED"]).read_bytes() == original
