"""Pasted equipment and the question after it are distinct inputs."""

from __future__ import annotations

import pytest

from linker_genie import parts
from linker_genie.lexicon import Vocabulary
from linker_genie.schema import PartsBlock, TextBlock, TurnMessage


def phase_answer(
    raw: str,
    vocabulary: Vocabulary,
    lang: str,
    missing: set[str] | None = None,
) -> tuple[str, PartsBlock]:
    messages = [TurnMessage(role="user", content=raw)]
    source = parts.find(messages, [], [], vocabulary)
    assert source is not None
    data = parts.build(source, messages, vocabulary, unavailable_rows=missing)
    output, block = parts.answer(data, lang)
    return "\n".join(
        item.text for item in output.blocks if isinstance(item, TextBlock)
    ), block


@pytest.mark.parametrize(
    ("lang", "heading", "question", "single", "three"),
    [
        (
            "en",
            "Here is my equipment list:",
            "Which are the single-phase inverters?",
            "Single-phase",
            "Three-phase",
        ),
        (
            "de",
            "Meine Liste:",
            "Welche Wechselrichter sind dreiphasig?",
            "Einphasig",
            "Dreiphasig",
        ),
    ],
)
def test_question_and_preamble_are_never_order_lines(
    vocabulary: Vocabulary,
    lang: str,
    heading: str,
    question: str,
    single: str,
    three: str,
) -> None:
    rows = ["1. GW3K-EHA-G20 x 2", "2. GW5K-ETA-G20 x 2", "3. B2-5.0-HV1 x 2"]
    response, card = phase_answer(
        "\n".join([heading, *rows, question]), vocabulary, lang
    )
    assert len(card.rows) == 3
    assert all(row.status == "matched" and row.quantity == 2 for row in card.rows)
    assert not card.truncated
    assert single in response and three in response
    assert (
        response.index(single) < response.index("GW3K-EHA-G20") < response.index(three)
    )
    assert response.index("GW5K-ETA-G20") > response.index(three)
    assert "B2-5.0-HV1" not in response


def test_truncation_bounds_the_phase_answer_and_does_not_infer_from_model_codes(
    vocabulary: Vocabulary,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setitem(vocabulary.phase, 6523, 3)
    rows = ["GW3K-EHA-G20 x 2", "GW5K-ETA-G20 x 1"] * 100
    raw = "\n".join([*rows, "H2-10K-T3 x 9", "Which inverters are single-phase?"])
    text, block = phase_answer(raw, vocabulary, "en")
    assert block.truncated and len(block.rows) == parts.MAX_ROWS
    assert "first part" in text and "H2-10K-T3" not in text
    assert text.count("GW5K-ETA-G20") == 1
    assert "GW3K-EHA-G20" not in text.split("unconfirmed")[0]


def test_an_unavailable_model_is_not_reintroduced_by_the_phase_summary(
    vocabulary: Vocabulary,
) -> None:
    raw = "GW3K-EHA-G20 x 1\nH2-10K-T3 x 3\nWhich inverters are three-phase?"
    text, block = phase_answer(raw, vocabulary, "en", {"GW3K-EHA-G20"})
    assert block.rows[0].status == "missing"
    assert "GW3K-EHA-G20" not in text and "H2-10K-T3" in text
