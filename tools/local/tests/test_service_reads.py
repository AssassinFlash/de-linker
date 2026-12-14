"""The two HTTP calls made during local service startup must stay on their own ports."""

from __future__ import annotations

import json
import os
import subprocess
import sys
from collections.abc import Iterator
from contextlib import contextmanager
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from threading import Thread

import pytest

from linker_local.checkout import Checkout
from linker_local.downloads import fetch
from linker_local.instance import Instance
from linker_local.processes import ProcessError
from linker_local.services import _engine_environment, _planner_probe

FEED = b'{"products":[],"source_revision":"local"}'
VERSION = {
    "schema_version": 1,
    "runtime_sha256": "a" * 64,
    "execution_key": "b" * 64,
    "storage_binding": "c" * 64,
    "limits": {
        "max_body_bytes": 512,
        "max_csv_bytes": 256,
        "max_page_size": 32,
        "max_json_depth": 8,
    },
}


@contextmanager
def endpoint(
    body: bytes, *, status: int = 200, location: str = "", truncated: bool = False
) -> Iterator[tuple[str, list[tuple[str, str, bool]]]]:
    requests: list[tuple[str, str, bool]] = []

    class Handler(BaseHTTPRequestHandler):
        def do_GET(self) -> None:
            payload = self.rfile.read(int(self.headers.get("Content-Length", 0)))
            private = self.headers.get("X-Linker-Service-Token") is not None
            requests.append((self.command, self.path, private))
            if self.command == "POST" and (
                self.headers.get("X-Linker-Service-Token") != "synthetic"
                or self.headers.get("X-Linker-Planner-Principal-Kind") != "team"
                or self.headers.get("X-Linker-Planner-Principal-Subject")
                != "local:readiness"
                or self.headers.get("Content-Type") != "application/json"
                or json.loads(payload) != {"schema_version": 1}
            ):
                self.send_error(400)
                return
            self.send_response(status)
            self.send_header("Content-Length", str(len(body)))
            if location:
                self.send_header("Location", location)
            self.end_headers()
            self.wfile.write(body[:-1] if truncated else body)

        do_POST = do_GET

        def log_message(self, format: str, *args: object) -> None:
            pass

    with HTTPServer(("127.0.0.1", 0), Handler) as server:
        thread = Thread(target=server.serve_forever, args=(0.01,))
        thread.start()
        try:
            yield f"http://127.0.0.1:{server.server_port}", requests
        finally:
            server.shutdown()
            thread.join()


def with_proxy(
    root: Path, proxy: str, action: str, origin: str
) -> subprocess.CompletedProcess[str]:
    # Start with a clean urllib opener, without changing the runner's proxy.
    return subprocess.run(
        [sys.executable, "-IB", __file__, action, origin, str(root)],
        env={"HOME": str(root), "PATH": os.defpath, "http_proxy": proxy},
        capture_output=True,
        text=True,
        timeout=15,
    )


def test_private_version_goes_only_to_the_engine(tmp_path: Path) -> None:
    with (
        endpoint(json.dumps(VERSION).encode()) as (engine, direct),
        endpoint(b"proxy") as (proxy, forwarded),
    ):
        result = with_proxy(tmp_path, proxy, "version", engine)
        assert forwarded == [("GET", engine + "/archive.zip", False)]
        assert direct == [("POST", "/planning/version", True)]
        assert result.returncode == 0, result.stderr


def read_feed(root: Path, origin: str) -> Path:
    site = Instance("local", int(origin.rsplit(":", 1)[1]), 8889, 8890, root)
    site.dir.mkdir(exist_ok=True)
    checkout = Checkout(root)
    checkout.engine_compatibility.parent.mkdir(parents=True)
    checkout.engine_compatibility.write_bytes(b"{}")
    environment = _engine_environment(site, checkout)
    return Path(environment["LINKER_ENGINE_FEED"])


def test_catalogue_comes_from_the_instance_even_with_a_proxy(tmp_path: Path) -> None:
    with endpoint(FEED) as (site, direct), endpoint(b"proxy") as (proxy, forwarded):
        result = with_proxy(tmp_path, proxy, "feed", site)
        assert forwarded == [("GET", site + "/archive.zip", False)]
        assert direct == [("GET", "/wp-json/linker/v1/engineering-feed", False)]
        assert result.returncode == 0, result.stderr


@pytest.mark.parametrize("status", [301, 302, 303, 307, 308])
def test_a_valid_version_at_a_second_port_cannot_pass_readiness(status: int) -> None:
    with (
        endpoint(json.dumps(VERSION).encode()) as (other, redirected),
        endpoint(b"", status=status, location=other + "/impersonator") as (
            engine,
            direct,
        ),
    ):
        with pytest.raises(ProcessError, match="did not pass readiness"):
            _planner_probe(engine, "synthetic")
        assert direct == [("POST", "/planning/version", True)]
        assert redirected == []


@pytest.mark.parametrize("status", [301, 302, 303, 307, 308])
def test_redirected_feed_is_not_saved(tmp_path: Path, status: int) -> None:
    with (
        endpoint(FEED) as (other, redirected),
        endpoint(b"", status=status, location=other + "/catalogue") as (site, direct),
    ):
        with pytest.raises(ProcessError, match="could not read the engineering feed"):
            read_feed(tmp_path, site)
        assert direct == [("GET", "/wp-json/linker/v1/engineering-feed", False)]
        assert redirected == []
        assert not (tmp_path / "local/engine/feed.json").exists()


def test_readiness_rejects_a_base_with_an_unexpected_path() -> None:
    with endpoint(json.dumps(VERSION).encode()) as (engine, direct):
        with pytest.raises(ProcessError, match="did not pass readiness"):
            _planner_probe(engine + "/other", "synthetic")
        assert direct == []


def test_interrupted_feed_keeps_the_previous_catalogue(tmp_path: Path) -> None:
    previous = tmp_path / "local/engine/feed.json"
    previous.parent.mkdir(parents=True)
    previous.write_bytes(b"old")
    with endpoint(FEED, truncated=True) as (site, direct):
        with pytest.raises(ProcessError, match="could not read the engineering feed"):
            read_feed(tmp_path, site)
        assert direct == [("GET", "/wp-json/linker/v1/engineering-feed", False)]
        assert previous.read_bytes() == b"old"


@pytest.mark.parametrize(
    "status,body,truncated",
    [
        (503, json.dumps(VERSION).encode(), False),
        (200, b'{"schema_version":1}', False),
        (200, json.dumps(VERSION).encode(), True),
    ],
)
def test_failed_or_incomplete_version_is_not_retried(
    status: int, body: bytes, truncated: bool
) -> None:
    with endpoint(body, status=status, truncated=truncated) as (engine, direct):
        with pytest.raises(ProcessError, match="did not pass readiness"):
            _planner_probe(engine, "synthetic")
        assert direct == [("POST", "/planning/version", True)]


if __name__ == "__main__":
    _, action, origin, root = sys.argv
    if action == "version":
        assert _planner_probe(origin, "synthetic") == VERSION
    else:
        assert read_feed(Path(root), origin).read_bytes() == FEED
    # In the very same process a normal download must still use its proxy.
    assert (
        fetch(origin + "/archive.zip", cache=Path(root) / "cache").read_bytes()
        == b"proxy"
    )
