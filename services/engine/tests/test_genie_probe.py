"""Checks use synthetic events and no provider or production credentials."""

import base64
import hmac
import importlib.util
import json
import time
from pathlib import Path
from types import ModuleType

import pytest


@pytest.fixture
def probe() -> ModuleType:
    path = Path(__file__).parents[1] / "ops/genie_probe.py"
    spec = importlib.util.spec_from_file_location("genie_probe", path)
    assert spec and spec.loader
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def test_probe_ticket_has_no_customer_rights(probe: ModuleType, tmp_path: Path) -> None:
    key = b"k" * 48
    env = tmp_path / "server.env"
    env.write_text("LINKER_GENIE_CHAT_SECRET=" + key.decode() + "\n")
    body, signature = probe.ticket(probe.secret(env)).split(".")
    assert hmac.compare_digest(
        hmac.digest(key, body.encode(), "sha256"),
        base64.urlsafe_b64decode(signature + "="),
    )
    claims = json.loads(base64.urlsafe_b64decode(body + "==="))
    assert claims["scope"] == "genie:probe"
    assert claims["uid"] == claims["conv_id"] == 0
    assert claims["exp"] - claims["iat"] == 45
    assert claims["sees_prices"] is False
    assert len(claims["subject"]) == 64 and len(claims["jti"]) == 32
    assert probe.ticket(key).split(".")[0] != body


def test_answer_requires_real_public_cards_and_completion(probe: ModuleType) -> None:
    cards = [{"product_id": n, "price_visible": False} for n in (1961, 4106, 1960)]
    begin = b'data: {"type":"tool-input-available","toolName":"search_ci_products","toolCallId":"a"}'
    delta = b'data: {"type":"text-delta","delta":"SAJ CHS2-50K"}'
    end = [b'data: {"type":"finish"}', b"data: [DONE]"]

    def output() -> bytes:
        return (
            b'data: {"type":"tool-output-available","toolCallId":"a","output":{"items":'
            + json.dumps(cards).encode()
            + b"}}"
        )

    start = time.monotonic()
    good = [begin, delta, output(), *end]
    assert probe.stream_ok(good, start)
    assert not probe.stream_ok(good, start - 1.6)
    assert not probe.stream_ok(good[:-1], start)
    assert not probe.stream_ok([begin, delta, *end], start)
    assert not probe.stream_ok([delta, output(), *end], start)
    cards[1]["price_visible"] = True
    assert not probe.stream_ok([begin, delta, output(), *end], start)
