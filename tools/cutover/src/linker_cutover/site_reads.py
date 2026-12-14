"""Read-only HTTP checks against an isolated drill or the public site."""

from __future__ import annotations

import ssl
import urllib.error
import urllib.parse
import urllib.request
from http.client import HTTPMessage
from typing import IO

from linker_cutover.errors import CutoverError


class _NoRedirects(urllib.request.HTTPRedirectHandler):
    """An opener part that refuses every redirect, so a 3xx stays a 3xx.

    urllib follows redirects by default, and that is what made `verify`'s
    redirect assertion unfalsifiable: the 301 it asked about came back as the
    200 at the end of the chain, so the drill's record shows `/design-canvas/`
    answering 200 on a site that answers 301. Refusing the redirect hands the
    response to `HTTPDefaultErrorHandler`, which raises `HTTPError` — the
    status `http` reports is then the one the address itself answered.
    """

    def redirect_request(
        self,
        req: urllib.request.Request,
        fp: IO[bytes],
        code: int,
        msg: str,
        headers: HTTPMessage,
        newurl: str,
    ) -> urllib.request.Request | None:
        """Never build the follow-up request; see the class comment."""
        del req, fp, code, msg, headers, newurl
        return None


# Local drills must reach the fixture directly even on a Mac with a global proxy.
# Keep environment and system proxy discovery intact for every other origin.
OPENER = urllib.request.build_opener(_NoRedirects)
LOOPBACK_OPENER = urllib.request.build_opener(
    urllib.request.ProxyHandler({}), _NoRedirects
)


def read_site(
    base_url: str, path: str, *, cache_buster: str | None = None
) -> tuple[int, str]:
    """Fetch one path from the site and return (status, body).

    Callers can provide a cache-buster. Production serves through
    LiteSpeed's full-page cache (docs/local-stack.md "与线上一致的部分"),
    and checks need an uncached response.

    Both openers preserve the status returned by the requested address.
    """
    try:
        return _fetch(base_url, path, cache_buster)
    except _ReadTimeout:
        # A shared host's origin render occasionally spikes past the read
        # timeout once (measured 2026-11-08: every verify path answers
        # 200 in 4-9s on independent passes, one random page exceeds 30s
        # inside a 20-page verify burst). Retry just that read once,
        # keeping the URL and redirect policy, like the TLS EOF retry.
        print(f"cutover: read timeout, retrying GET {path}", flush=True)
        return _fetch(base_url, path, cache_buster)


def _fetch(base_url: str, path: str, cache_buster: str | None) -> tuple[int, str]:
    url = base_url.rstrip("/") + "/" + path.lstrip("/")
    host = urllib.parse.urlsplit(url).hostname
    opener = LOOPBACK_OPENER if host in {"127.0.0.1", "localhost", "::1"} else OPENER
    if cache_buster:
        separator = "&" if "?" in url else "?"
        url = f"{url}{separator}cbq={cache_buster}"
    request = urllib.request.Request(
        url,
        headers={
            "User-Agent": (
                "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 "
                "(KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36"
            )
        },
    )
    try:
        try:
            response = opener.open(request, timeout=30)
        except urllib.error.URLError as error:
            if not isinstance(error.reason, ssl.SSLEOFError):
                raise
            # The production verification lost TLS before obtaining a response.
            # Retry just this read once, keeping the same URL and redirect policy.
            print(f"cutover: TLS EOF before response, retrying GET {path}", flush=True)
            response = opener.open(request, timeout=30)
        with response:
            return response.status, response.read().decode("utf-8", errors="replace")
    except urllib.error.HTTPError as error:
        # A 3xx lands here too, by design: `_NoRedirects` leaves it to the
        # default error handler, which raises with the status and the body.
        return error.code, error.read().decode("utf-8", errors="replace")
    except OSError as error:  # a refused connection, a DNS failure, a timeout
        if _is_read_timeout(error):
            raise _ReadTimeout(url) from error
        raise CutoverError(f"GET {url}: {error}") from error


def _is_read_timeout(error: BaseException) -> bool:
    """Whether an OSError chain is a read timeout (socket.timeout/TimeoutError)."""
    seen: BaseException | str | None = error
    while isinstance(seen, BaseException):
        if isinstance(seen, TimeoutError):
            return True
        if isinstance(seen, urllib.error.URLError):
            seen = seen.reason
            continue
        seen = seen.__cause__ or seen.__context__
    return False


class _ReadTimeout(CutoverError):
    """A read that timed out once; the caller retries it exactly once more."""
