"""Observe real loopback responses through the public Target entry point."""

from __future__ import annotations

import ssl
import threading
import urllib.error
from collections.abc import Iterator
from dataclasses import replace
from http import client as http_client
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from unittest.mock import DEFAULT, patch

import pytest

from linker_cutover.site_reads import LOOPBACK_OPENER, OPENER
from linker_cutover.target import CutoverError, Target, remote_target


def test_the_cache_buster_is_appended_to_every_read(
    site: tuple[Target, list[str]],
) -> None:
    """Production serves through LiteSpeed's cache; an uncache-busted read is not evidence."""
    target, requested = site
    assert target.http("/de/produkte/", cache_buster="abc") == (
        200,
        '<html lang="de">ok</html>',
    )
    assert requested == ["/de/produkte/?cbq=abc"]
    target.http("/?s=x", cache_buster="abc")
    assert requested[-1] == "/?s=x&cbq=abc"


@pytest.fixture
def site(tmp_path: Path) -> Iterator[tuple[Target, list[str]]]:
    """A loopback site, and the paths it was asked for.

    The last test's stand-in replaced `urllib.request.urlopen` with a function
    that returned 200 whatever the site said — which is how the probe below
    went on reporting a 301 as a 200. The stand-in is a server because the
    chain is the thing under test.
    """
    requested: list[str] = []

    class Site(BaseHTTPRequestHandler):
        """`/design-canvas/` is the redirect; every other path is a page."""

        def do_GET(self) -> None:  # noqa: N802 - http.server's own protocol name
            requested.append(self.path)
            if self.path.startswith("/design-canvas/"):
                self.send_response(301)
                self.send_header("Location", "/solution-configurator/?step=roof")
                self.end_headers()
                self.wfile.write(b"moved")
                return
            if self.path.startswith("/missing/"):
                self.send_response(404)
                self.end_headers()
                self.wfile.write(b"not found")
                return
            self.send_response(200)
            self.end_headers()
            self.wfile.write(b'<html lang="de">ok</html>')

        def log_message(self, format: str, *args: object) -> None:  # noqa: A002
            """Quiet: the server's access log is not what these tests read."""

    server = ThreadingHTTPServer(("127.0.0.1", 0), Site)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    target = Target(
        label="local:test",
        root=str(tmp_path),
        base_url=f"http://127.0.0.1:{server.server_port}",
        prefix=("wp",),
        shell_prefix=None,
        rsync_remote=None,
    )
    try:
        yield target, requested
    finally:
        server.shutdown()
        server.server_close()
        thread.join()


def test_a_redirect_is_reported_as_the_redirect_it_is(
    site: tuple[Target, list[str]],
) -> None:
    """A probe that follows redirects can never fail a 301 assertion.

    The drill's record lists `/design-canvas/` at 200 while the instance it ran
    against answers `301 Location: /solution-configurator/?step=roof`, and `verify`
    asserts exactly that 301. What the probe followed is not what the address
    answered, and both facts matter: the chain is not requested at all here.
    """
    target, requested = site
    status, body = target.http("/design-canvas/", cache_buster="r1")
    assert status == 301
    assert requested == ["/design-canvas/?cbq=r1"], "the redirect must not be followed"
    assert "solution-configurator" not in body


def test_an_error_status_is_the_status_the_address_answered(
    site: tuple[Target, list[str]],
) -> None:
    """A 404 is a finding about the site, not an exception the caller has to catch."""
    target, _ = site
    assert target.http("/missing/", cache_buster="r1") == (404, "not found")


def test_only_local_reads_skip_the_machine_proxy(
    site: tuple[Target, list[str]],
) -> None:
    """Even a system proxy which refuses local connections must not see the drill."""
    target, requested = site
    with patch.object(OPENER, "open", side_effect=OSError("machine proxy")) as opening:
        assert target.http("/design-canvas/", cache_buster="first") == (301, "moved")
        opening.assert_not_called()
        for host in (
            "example.invalid",
            "localhost.example.invalid",
            "127.0.0.1.invalid",
        ):
            external = replace(target, base_url=f"https://{host}")
            with pytest.raises(CutoverError, match="machine proxy"):
                external.http("/")
        assert opening.call_count == 3
    assert requested == ["/design-canvas/?cbq=first"]


@pytest.mark.parametrize("host", ["localhost", "127.0.0.1", "[::1]"])
def test_loopback_selection_is_independent_of_proxy_settings(host: str) -> None:
    target = replace(remote_target(), base_url=f"http://{host}:9012")
    with (
        patch.object(LOOPBACK_OPENER, "open", side_effect=OSError("direct")) as local,
        patch.object(OPENER, "open", side_effect=OSError("proxy")) as remote,
    ):
        with pytest.raises(CutoverError, match="direct"):
            target.http("/")
        local.assert_called_once()
        remote.assert_not_called()


def test_tls_eof_retries_only_the_interrupted_get(
    site: tuple[Target, list[str]],
) -> None:
    target, requested = site
    interrupted = urllib.error.URLError(ssl.SSLEOFError("handshake ended"))
    with patch.object(
        LOOPBACK_OPENER,
        "open",
        wraps=LOOPBACK_OPENER.open,
        side_effect=[interrupted, DEFAULT],
    ) as opening:
        assert target.http("/de/produkte/", cache_buster="batch")[0] == 200
        assert [call.args[0].full_url for call in opening.call_args_list] == [
            f"{target.base_url}/de/produkte/?cbq=batch"
        ] * 2
    assert requested == ["/de/produkte/?cbq=batch"]
    with patch.object(LOOPBACK_OPENER, "open", side_effect=interrupted) as opening:
        with pytest.raises(CutoverError, match="handshake ended"):
            target.http("/terms-of-sale/")
        assert opening.call_count == 2


def test_a_truncated_response_remains_observable_without_retry(
    site: tuple[Target, list[str]],
) -> None:
    """An incomplete response must reach the independent deployment observer."""
    target, requested = site
    # The real fault is a bare IncompleteRead from response.read(), which is an
    # HTTPException rather than an OSError; wrapping it in URLError would test
    # a path the host never takes.
    interrupted = http_client.IncompleteRead(b"")
    with patch.object(
        LOOPBACK_OPENER,
        "open",
        wraps=LOOPBACK_OPENER.open,
        side_effect=[interrupted, DEFAULT],
    ) as opening:
        with pytest.raises(http_client.IncompleteRead) as failure:
            target.http("/de/", cache_buster="batch")
        assert failure.value is interrupted
        assert opening.call_count == 1
    assert requested == []
