"""The dedicated #405 process must query its fixture directly."""

from __future__ import annotations

import json
import os
import select
import subprocess
import sys
import threading
from collections.abc import Iterator
from contextlib import contextmanager
from dataclasses import dataclass, field
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit

import httpx
import pytest
from conftest import SHELL, SHELL_TOKEN
from test_page_cache_405 import PROBE

from linker_genie.publication import PREFIX

BLOG = "/de/blog/"
READ = "/__page_cache_test/read"


@contextmanager
def _listen(handler: type[BaseHTTPRequestHandler]) -> Iterator[str]:
    with ThreadingHTTPServer(("127.0.0.1", 0), handler) as listener:
        thread = threading.Thread(target=listener.serve_forever)
        thread.start()
        try:
            yield f"http://127.0.0.1:{listener.server_port}"
        finally:
            listener.shutdown()
            thread.join()


@contextmanager
def _probe(root: Path, site: str, proxy: str) -> Iterator[httpx.Client]:
    env = {
        "PATH": os.defpath,
        "HOME": str(root),
        "PYTHONDONTWRITEBYTECODE": "1",
        "GENIE_LOG": str(root / "turns.sqlite"),
        "GENIE_WP_URL": site,
        "GENIE_SERVICE_TOKEN": SHELL_TOKEN,
        "HTTP_PROXY": proxy,
        "no_proxy": "unrelated.invalid",
    }
    with subprocess.Popen(
        [sys.executable, PROBE],
        env=env,
        stdout=subprocess.PIPE,
        stderr=subprocess.DEVNULL,
        text=True,
    ) as child:
        try:
            assert child.stdout is not None
            assert select.select([child.stdout], [], [], 90)[0]
            message = child.stdout.readline().split()
            assert len(message) == 2 and message[0] == "READY"
            with httpx.Client(
                base_url=f"http://127.0.0.1:{int(message[1])}",
                trust_env=False,
                headers={**SHELL, "Connection": "close"},
                timeout=30,
            ) as client:
                yield client
        finally:
            child.terminate()


@dataclass
class Traffic:
    direct: list[str] = field(default_factory=list)
    proxied: list[str] = field(default_factory=list)
    text: str = "OLD sample"
    unavailable: str = ""


@pytest.fixture(scope="module")
def observer(
    tmp_path_factory: pytest.TempPathFactory,
) -> Iterator[tuple[httpx.Client, Traffic]]:
    traffic = Traffic()

    class Site(BaseHTTPRequestHandler):
        via_proxy = False

        def do_GET(self) -> None:
            path = urlsplit(self.path).path
            if self.via_proxy:
                traffic.proxied.append(path)
                if path == BLOG:
                    self.send_error(502)
                    return
            else:
                traffic.direct.append(path)
            if path == traffic.unavailable:
                self.send_error(503)
                return
            if path == PREFIX + "/manifest":
                body = json.dumps(
                    {
                        "schema_version": 1,
                        "source_revision": "fixture",
                        "products": [],
                        "documents": [],
                    }
                )
            elif path.startswith("/wp-json/"):
                body = "[]"
            else:
                body = f"<main><p>{traffic.text}</p></main>"
            self.send_response(200)
            self.send_header(
                "Content-Type",
                "application/json" if path.startswith("/wp-json/") else "text/html",
            )
            self.end_headers()
            self.wfile.write(body.encode())

        def log_message(self, format: str, *args: object) -> None:
            pass

    class Proxy(Site):
        via_proxy = True

    with (
        _listen(Site) as site,
        _listen(Proxy) as proxy,
        _probe(tmp_path_factory.mktemp("probe"), site, proxy) as client,
    ):
        yield client, traffic


def test_loopback_reads_bypass_proxy_and_share_the_invalidation_cache(
    observer: tuple[httpx.Client, Traffic],
) -> None:
    client, traffic = observer
    question = {"type": "blog", "url": BLOG, "post_id": 4}
    first = client.post(READ, json=question)
    assert first.status_code == 200
    assert "OLD sample" in first.json()["text"]
    traffic.text = "NEW sample"
    assert "OLD sample" in client.post(READ, json=question).json()["text"]
    assert client.post("/pages/invalidate", json={"paths": [BLOG]}).json() == {
        "forgotten": 1
    }
    assert "NEW sample" in client.post(READ, json=question).json()["text"]
    assert traffic.proxied == []
    assert PREFIX + "/manifest" in traffic.direct
    assert traffic.direct.count(BLOG) == 2


@pytest.mark.parametrize(
    ("blocked", "stage", "reason"),
    [
        ("/de/error/", "page", "PageUnavailable"),
        (PREFIX + "/manifest", "publication", "HTTPStatusError"),
    ],
)
def test_a_direct_failure_identifies_the_stage_without_disclosing_the_request(
    observer: tuple[httpx.Client, Traffic],
    blocked: str,
    stage: str,
    reason: str,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    client, traffic = observer
    monkeypatch.setattr(traffic, "unavailable", blocked)
    response = client.post(
        READ, json={"type": "blog", "url": "/de/error/?private=hidden"}
    )
    assert response.status_code == 500
    assert response.json() == {"detail": {"stage": stage, "reason": reason}}
