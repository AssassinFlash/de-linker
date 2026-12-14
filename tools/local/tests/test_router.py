"""Exercise the local PHP router through HTTP without a WordPress installation."""

import http.client
import json
import os
import re
import select
import subprocess
from collections.abc import Iterator

import pytest

from linker_local import server
from linker_local.checkout import Checkout
from linker_local.instance import HOST

# WordPress treats a request matching PHP_SELF as the entry point itself.
# Make this visible as a redirect, without following it in the client.
FRONT = """<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (isset($_GET['linker_public_document'])) {
    http_response_code(410);
} elseif ($path !== '/index.php' && $path === $_SERVER['PHP_SELF']) {
    header('Location: /', true, 301);
} elseif (!in_array($path, ['/', '/index.php', '/de/angebote/'], true)) {
    http_response_code(404);
}
echo json_encode([
    'self' => $_SERVER['PHP_SELF'],
    'script' => $_SERVER['SCRIPT_NAME'],
    'entry' => $_SERVER['SCRIPT_FILENAME'] === __FILE__,
    'path_info' => $_SERVER['PATH_INFO'] ?? null,
    'uri' => $_SERVER['REQUEST_URI'],
    'query' => $_SERVER['QUERY_STRING'] ?? '',
    'get' => $_GET,
    'method' => $_SERVER['REQUEST_METHOD'],
]);
"""


@pytest.fixture(scope="module")
def site(tmp_path_factory: pytest.TempPathFactory) -> Iterator[int]:
    root = tmp_path_factory.mktemp("router")
    (root / "index.php").write_text(FRONT)
    uploads = root / "wp-content" / "uploads" / "2026" / "11"
    uploads.mkdir(parents=True)
    (uploads / "Data sheet.PDF").write_bytes(b"private document")
    (uploads / "image.webp").write_bytes(b"image bytes")
    (root / "outside.pdf").write_bytes(b"ordinary static file")
    (root / "wp-admin").mkdir()
    (root / "wp-admin" / "index.php").write_text("<?php echo $_SERVER['PHP_SELF'];")
    (root / "wp-login.php").write_text("<?php echo $_SERVER['PHP_SELF'];")
    php = os.environ.get("PHP", "php")
    # Let PHP claim a free port atomically. Only the startup line is needed.
    with subprocess.Popen(
        [php, "-n", "-S", f"{HOST}:0", "-t", root, Checkout.here().router],
        env={"PATH": os.environ["PATH"]},
        stderr=subprocess.PIPE,
        text=True,
    ) as worker:
        try:
            assert worker.stderr is not None
            assert select.select([worker.stderr], [], [], server.START_TIMEOUT)[0]
            banner = worker.stderr.readline()
            address = re.search(rf"{re.escape(HOST)}:(\d+)", banner)
            assert address, banner
            yield int(address[1])
        finally:
            worker.terminate()


def request(
    site: int, target: str, method: str = "GET"
) -> tuple[int, str | None, bytes]:
    conn = http.client.HTTPConnection(HOST, site, timeout=5)
    try:
        conn.request(method, target)
        response = conn.getresponse()
        return response.status, response.getheader("Location"), response.read()
    finally:
        conn.close()


def test_missing_asset_reaches_the_front_controller_instead_of_home(site: int) -> None:
    target = "/wp-content/uploads/2026/11/missing.webp"
    status, location, body = request(site, target)
    assert (status, location) == (404, None)
    data = json.loads(body)
    assert data["uri"] == target
    assert data["self"] == data["script"] == "/index.php"
    assert data["entry"]
    assert data["path_info"] is None


@pytest.mark.parametrize(
    ("name", "document"),
    [
        ("Data%20sheet.PDF", "2026/11/Data sheet.PDF"),
        ("missing.pdf", "2026/11/missing.pdf"),
    ],
)
def test_upload_pdfs_reach_the_document_gate_before_static_files(
    site: int, name: str, document: str
) -> None:
    target = f"/wp-content/uploads/2026/11/{name}?preview=de"
    status, location, body = request(site, target)
    assert (status, location) == (410, None)
    data = json.loads(body)
    assert data["uri"] == target
    assert data["get"] == {"preview": "de", "linker_public_document": document}
    assert data["self"] == data["script"] == "/index.php"
    assert data["entry"]


def test_permalink_keeps_request_identity_but_uses_the_native_index_script(
    site: int,
) -> None:
    query = "ref=a%2Fb&lang=de"
    target = "/de/angebote/?" + query
    status, location, body = request(site, target, "POST")
    assert (status, location) == (200, None)
    actual = json.loads(body)
    native = json.loads(request(site, "/index.php")[2])
    for key in ("self", "script", "entry", "path_info"):
        assert actual[key] == native[key]
    assert actual["uri"] == target
    assert actual["query"] == query
    assert actual["get"] == {"ref": "a/b", "lang": "de"}
    assert actual["method"] == "POST"


@pytest.mark.parametrize(
    ("target", "body"),
    [
        ("/wp-content/uploads/2026/11/image.webp?rev=1", b"image bytes"),
        ("/outside.pdf", b"ordinary static file"),
        ("/wp-login.php", b"/wp-login.php"),
        ("/wp-admin/", b"/wp-admin/index.php"),
    ],
)
def test_real_files_and_directory_indexes_keep_native_handling(
    site: int, target: str, body: bytes
) -> None:
    assert request(site, target) == (200, None, body)


def test_directory_canonicalization_keeps_the_query(site: int) -> None:
    assert request(site, "/wp-admin?next=a%2Fb") == (301, "/wp-admin/?next=a%2Fb", b"")


def test_parent_segments_are_still_rejected(site: int) -> None:
    assert request(site, "/assets/../index.php") == (400, None, b"")
