"""Checks use synthetic events and no provider or production credentials."""

import base64
import hmac
import importlib.util
import json
import time
from collections.abc import Iterator
from email.message import Message
from pathlib import Path
from types import ModuleType
from unittest.mock import MagicMock, patch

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


@pytest.mark.parametrize(
    ("wire", "reason"),
    [
        (b'data: {"type":"finish","finishReason":"length"}', "incomplete_generation"),
        (b'data: {"type":"finish","finishReason":"error"}', "incomplete_generation"),
        (b'data: {"type":"tool-output-error"}', "tool_error"),
        (b'data: {"type":"tool-output-denied"}', "tool_error"),
    ],
)
def test_partial_reply_cannot_pass_the_real_answer_check(
    probe: ModuleType, wire: bytes, reason: str
) -> None:
    parts = [part for _, part in answer(1.0)]
    detail: dict[str, str | float] = {}
    assert not probe.stream_ok(
        [*parts[:-2], wire, *parts[-2:]], time.monotonic(), detail
    )
    assert detail["reason"] == reason


def test_stream_completion_follows_one_definitive_product_result(
    probe: ModuleType,
) -> None:
    events = [part for _, part in answer(1.0)]
    finish, done = events[-2:]
    for broken in (
        [finish, *events[:-2], done],
        [*events[:-1], finish, done],
        [
            p.replace(
                b'"tool-output-available"',
                b'"tool-output-available","preliminary":true',
            )
            for p in events
        ],
    ):
        assert not probe.stream_ok(broken, time.monotonic())


@pytest.mark.parametrize(
    "extra",
    [
        b'data: {"type":"tool-input-available","toolName":"search_ci_products","toolCallId":"b"}',
        b'data: {"type":"tool-input-start","toolName":"search_ci_products","toolCallId":"b"}',
        b'data: {"type":"tool-output-available","toolCallId":"orphan","output":{}}',
        b'data: {"type":"tool-output-available","toolCallId":"a","preliminary":true}',
        b'data: {"type":"tool-input-delta","toolCallId":"a","inputTextDelta":"{}"}',
        b'data: {"type":"tool-input-available","toolName":"other","toolCallId":"b"}',
    ],
)
def test_probe_rejects_an_extra_tool_even_after_valid_cards(
    probe: ModuleType, extra: bytes
) -> None:
    events = [part for _, part in answer(1.0)]
    assert not probe.stream_ok([*events[:-2], extra, *events[-2:]], time.monotonic())


def test_streamed_input_and_final_output_share_the_same_call(probe: ModuleType) -> None:
    events = [part for _, part in answer(1.0)]
    start = events[0].replace(b"tool-input-available", b"tool-input-start")
    now = time.monotonic()
    assert probe.stream_ok([start, *events], now)
    assert not probe.stream_ok([start.replace(b'"a"', b'"b"'), *events], now)


def test_only_an_open_input_can_receive_deltas(probe: ModuleType) -> None:
    events = [part for _, part in answer(1.0)]
    start = events[0].replace(b"tool-input-available", b"tool-input-start")
    delta = b'data: {"type":"tool-input-delta","toolCallId":"a","inputTextDelta":"{}"}'
    now = time.monotonic()
    assert probe.stream_ok([start, delta, *events], now)
    assert not probe.stream_ok([delta, *events], now)
    assert not probe.stream_ok([start, delta.replace(b'"a"', b'"x"'), *events], now)
    assert not probe.stream_ok([start, events[0], delta, *events[1:]], now)


def test_empty_tool_ids_cannot_bind_the_cards(probe: ModuleType) -> None:
    events = [part.replace(b'"a"', b'" "') for _, part in answer(1.0)]
    assert not probe.stream_ok(events, time.monotonic())


def run_stream(
    probe: ModuleType,
    frames: list[tuple[float, bytes]],
    *,
    status: int = 200,
    mime: str = "text/event-stream",
    version: str = "v1",
    interruption: Exception | None = None,
) -> str:
    """Drive the signed client through its HTTP and clock boundaries."""
    clock = MagicMock()
    clock.monotonic.return_value = 0.0
    clock.time.return_value = 1_800_000_000

    def events() -> Iterator[bytes]:
        for at, line in frames:
            clock.monotonic.return_value = at
            yield line
        if interruption:
            raise interruption

    headers = Message()
    headers["Content-Type"] = mime
    headers["X-Vercel-AI-UI-Message-Stream"] = version
    response = MagicMock(status=status, headers=headers)
    response.getheader.side_effect = headers.get
    response.__iter__.side_effect = events
    client = MagicMock()

    def request(*args: object) -> None:
        clock.monotonic.return_value = 0.2

    def enter() -> MagicMock:
        clock.monotonic.return_value = 0.5
        return response

    client.request.side_effect = request
    client.getresponse.return_value.__enter__.side_effect = enter
    with (
        patch.object(probe, "time", clock),
        patch.object(
            Path, "read_text", return_value="LINKER_GENIE_CHAT_SECRET=" + "k" * 48
        ),
        patch("http.client.HTTPSConnection", return_value=client),
    ):
        code: str = probe.probe()
    client.request.assert_called_once()
    return code


def answer(first: float) -> list[tuple[float, bytes]]:
    items = [{"product_id": n, "price_visible": False} for n in (1961, 4106, 1960)]
    cards = {
        "type": "tool-output-available",
        "toolCallId": "a",
        "output": {"items": items},
    }
    return [
        (
            0.7,
            b'data: {"type":"tool-input-available","toolName":"search_ci_products","toolCallId":"a"}',
        ),
        (first, b'data: {"type":"text-delta","delta":"CHS2 PRIVATE_MARKER"}'),
        (1.75, b"data: " + json.dumps(cards).encode()),
        (2.0, b'data: {"type":"finish"}'),
        (2.25, b"data: [DONE]"),
    ]


def test_late_result_keeps_invalid_status_and_reports_timing_without_content(
    probe: ModuleType, capsys: pytest.CaptureFixture[str]
) -> None:
    assert run_stream(probe, answer(1.5)) == "200/invalid"
    captured = capsys.readouterr()
    assert captured.out == ""
    assert "PRIVATE_MARKER" not in captured.err
    assert "LINKER_GENIE" not in captured.err
    assert json.loads(captured.err) == {
        "probe": "genie_stream",
        "status": "200/invalid",
        "reason": "slow_first_result",
        "request_sent_ms": 200,
        "headers_ms": 500,
        "first_event_ms": 700,
        "first_result_ms": 1500,
        "total_ms": 2250,
    }


@pytest.mark.parametrize(
    ("frames", "reason"),
    [
        (answer(1.499), "ok"),
        (answer(1.0)[:-1], "missing_done"),
        (answer(1.0)[:-2] + answer(1.0)[-1:], "missing_finish"),
        (answer(1.0)[1:], "missing_cards"),
        (answer(1.0)[:1] + answer(1.0)[2:], "missing_chs2"),
        ([(s, b.replace(b"1961", b"1900")) for s, b in answer(1.0)], "wrong_product"),
        ([(s, b.replace(b"false", b"true")) for s, b in answer(1.0)], "invalid_cards"),
        ([(0.8, b'data: {"type":"abort"}')], "abort"),
        ([(0.8, b'data: {"type":"error","message":"PRIVATE_MARKER"}')], "error"),
        ([(0.8, b"data: []")], "invalid_event"),
        ([(22.1, b"data: [DONE]")], "duration_limit"),
        ([(0.8, b"x" * 512001)], "size_limit"),
    ],
    ids=lambda value: value if isinstance(value, str) else None,
)
def test_stream_reports_the_failed_check_without_response_data(
    probe: ModuleType,
    capsys: pytest.CaptureFixture[str],
    frames: list[tuple[float, bytes]],
    reason: str,
) -> None:
    code = run_stream(probe, frames)
    assert code == ("200" if reason == "ok" else "200/invalid")
    captured = capsys.readouterr()
    assert "PRIVATE_MARKER" not in captured.err
    detail = json.loads(captured.err)
    assert detail["reason"] == reason
    assert detail["status"] == code
    if reason in ("missing_done", "missing_finish"):
        assert detail["first_result_ms"] == 1000


@pytest.mark.parametrize(
    ("status", "mime", "version", "code", "reason"),
    [
        (503, "text/html", "v1", "503", "http_status"),
        (200, "text/html", "v1", "200/invalid", "content_type"),
        (200, "text/event-stream", "PRIVATE_MARKER", "200/invalid", "stream_version"),
    ],
)
def test_http_diagnostic_omits_header_values(
    probe: ModuleType,
    capsys: pytest.CaptureFixture[str],
    status: int,
    mime: str,
    version: str,
    code: str,
    reason: str,
) -> None:
    assert run_stream(probe, [], status=status, mime=mime, version=version) == code
    captured = capsys.readouterr()
    assert "PRIVATE_MARKER" not in captured.err
    detail = json.loads(captured.err)
    assert detail["reason"] == reason and detail["status"] == code
    assert detail["headers_ms"] == detail["total_ms"] == 500
    assert "first_event_ms" not in detail


@pytest.mark.parametrize(
    ("error", "reason"),
    [
        (TimeoutError("PRIVATE_MARKER"), "timeout"),
        (ConnectionResetError("PRIVATE_MARKER"), "connection_error"),
    ],
)
def test_stream_interruption_preserves_000_and_partial_timing(
    probe: ModuleType, capsys: pytest.CaptureFixture[str], error: Exception, reason: str
) -> None:
    assert run_stream(probe, answer(1.0)[:2], interruption=error) == "000"
    captured = capsys.readouterr()
    assert "PRIVATE_MARKER" not in captured.err
    detail = json.loads(captured.err)
    assert detail["reason"] == reason and detail["status"] == "000"
    assert detail["first_result_ms"] == 1000


@pytest.mark.parametrize(
    "error", [OSError("sensitive path"), ValueError("private value")]
)
def test_missing_probe_credentials_report_a_fixed_reason_only(
    probe: ModuleType, capsys: pytest.CaptureFixture[str], error: Exception
) -> None:
    with patch.object(probe, "secret", side_effect=error):
        assert probe.probe() == "000"
    detail = json.loads(capsys.readouterr().err)
    assert detail["reason"] == "credential_unavailable"
    assert detail["status"] == "000" and detail["total_ms"] >= 0
    assert set(detail) == {"probe", "status", "reason", "total_ms"}
