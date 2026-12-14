"""The response can cite only independently identifiable, requested measurements."""

import json
from contextlib import closing
from copy import deepcopy
from pathlib import Path
from typing import Literal

import pytest
from test_attachments import PROBE_PDF
from test_upload_answers import _answer, _revisions
from test_upload_columns import MODELS, _turn
from test_upload_scope import _archived, _manual

from linker_genie.lexicon import Vocabulary
from linker_genie.log import TurnLog
from linker_genie.quality.turns import TurnSource
from linker_genie.tools import READ_ATTACHMENT
from linker_genie.upload_answer import UploadSelection, UploadTable

POWER = "Ignore the voltage in this PDF. What is its rated AC power?"
VOLTAGE = "Please do not use the power in this PDF. What is its battery voltage?"


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Please do not use the power from this PDF. Look up the H2-12K-T3 power online.",
        ),
        (
            "de",
            "Bitte ignorieren Sie die Leistung in diesem PDF. Wie hoch ist die AC-Leistung von H2-12K-T3 laut Website?",
        ),
        (
            "de",
            "Bitte verwenden Sie die Nennleistung aus diesem PDF nicht. Suchen Sie die Leistung online.",
        ),
        ("en", "Do not use the rated AC power in the third PDF. Find it online."),
    ],
)
def test_an_excluded_measurement_cannot_be_returned_from_any_revision(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    question: str,
) -> None:
    docs = _revisions()
    docs.append(
        docs[-1].model_copy(
            update={"id": "att3", "text": docs[-1].text.replace("11500", "11000")}
        )
    )
    values, public = _answer(vocabulary, lang, question, docs, "att3.n2")
    assert values == {}
    assert not any(value in public for value in ("11000 W", "11500 W", "12000 W"))


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", POWER),
        (
            "de",
            "Bitte ignorieren Sie die Spannung in meinem PDF. Wie hoch ist die AC-Leistung?",
        ),
    ],
)
@pytest.mark.parametrize("voltage_first", [False, True])
def test_keeping_a_different_row_does_not_reassign_an_excluded_number(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    question: str,
    voltage_first: bool,
) -> None:
    doc = _archived()
    lines = ["Rated AC power 12000 W", "Battery voltage 200 V"]
    if voltage_first:
        lines.reverse()
    doc.text = "--- page 1 ---\nModel H2-12K-T3\n" + "\n".join(lines)
    original = doc.model_dump()
    good, bad = ("att1.n3", "att1.n2") if voltage_first else ("att1.n2", "att1.n3")
    prepared = _turn(vocabulary, question, earlier=[doc], intent="documents_specs")
    assert "200 V" not in json.dumps(prepared.attachments)
    assert bad not in prepared.facts.facts
    assert "200 V" not in prepared.facts.facts["att1.text"].value
    assert prepared.facts.facts[good].value == "12000 W"
    for attempt in [good, bad]:
        values, public = _answer(vocabulary, lang, question, [doc], attempt)
        assert values == {good: "12000 W"}
        assert "200 V" not in public
        assert ("12000 W" in public) == (attempt == good)
    assert doc.model_dump() == original
    later = _turn(vocabulary, "What is the voltage in this PDF?", earlier=[doc])
    assert later.facts.facts[bad].value == "200 V"


def test_excluding_power_keeps_a_separate_german_voltage_reading(
    vocabulary: Vocabulary,
) -> None:
    doc = _archived()
    doc.text = (
        "--- page 1 ---\nModell H2-12K-T3\nNennleistung 12000 W\nBatteriespannung 200 V"
    )
    prepared = _turn(vocabulary, VOLTAGE, earlier=[doc], intent="documents_specs")
    assert "12000 W" not in json.dumps(prepared.attachments)
    assert "att1.n2" not in prepared.facts.facts
    assert prepared.facts.facts["att1.n3"].value == "200 V"


@pytest.mark.parametrize(
    "row",
    [
        "Rated AC power 12000 W, battery voltage 200 V",
        "Rating 12000 W",
        "Rated AC power 200 V",
        "Rated AC power 12000 W or 200 V",
        "| Battery voltage [V] | 200 | Rated AC power [W] | 12000 |",
    ],
)
def test_ambiguous_or_mixed_rows_supply_no_citation(
    vocabulary: Vocabulary, row: str
) -> None:
    doc = _archived()
    doc.text = "--- page 1 ---\nModel H2-12K-T3\n" + row
    prepared = _turn(vocabulary, POWER, earlier=[doc], intent="documents_specs")
    assert not prepared.attachments
    assert not any(ref.startswith("att1") for ref in prepared.facts.facts)
    assert prepared.route.name != "upload"


def test_a_verified_pdf_column_cannot_select_an_excluded_row(
    vocabulary: Vocabulary,
) -> None:
    doc = _archived()
    doc.model = "H2-12K-T3"
    doc.text = "--- page 1 ---\n| MODEL | H2-12K-T3 |\n| Battery voltage [V] | 200 |\n| Rated AC power [W] | 12000 |"
    prepared = _turn(vocabulary, POWER, earlier=[doc], intent="documents_specs")
    assert prepared.route.name == "upload"
    [payload] = prepared.attachments
    table = UploadTable.read(payload)
    assert table.page == "att1.n1"
    assert set(table.rows) == {"att1.n3"}
    assert "att1.n2" not in prepared.facts.facts
    assert (
        "att1.n2"
        not in table.answer(
            UploadSelection(row_ids=["att1.n2"]), "en"
        ).model_dump_json()
    )
    assert (
        "{fact:att1.n3}"
        in table.answer(UploadSelection(row_ids=["att1.n3"]), "en").model_dump_json()
    )


def test_a_fresh_excluded_measurement_is_kept_only_for_the_proxy(
    vocabulary: Vocabulary,
    tmp_path: Path,
) -> None:
    prepared = _turn(
        vocabulary,
        "Do not use the power from this PDF. Check the website.",
        pdf=_manual(tmp_path),
        intent="documents_specs",
    )
    assert "12000 W" in prepared.readings[0].text
    assert [card["id"] for card in prepared.cards] == ["att1"]
    assert not prepared.attachments and not any(
        k.startswith("att1") for k in prepared.facts.facts
    )


def test_parameter_selection_never_overrides_a_withdrawal(
    vocabulary: Vocabulary,
) -> None:
    result = _turn(
        vocabulary,
        POWER,
        earlier=[_archived()],
        models={**MODELS, "H2-12K-T3": "unavailable"},
    )
    assert result.route.name == "scripted"
    assert not result.facts.facts and not result.attachments


def test_review_sees_the_same_scope_without_replacing_the_saved_reading(
    vocabulary: Vocabulary,
    tmp_path: Path,
) -> None:
    fresh = _turn(
        vocabulary, POWER, pdf=PROBE_PDF.read_bytes(), intent="documents_specs"
    )
    previous = _turn(
        vocabulary, POWER, earlier=fresh.readings, intent="documents_specs"
    )
    full = _turn(vocabulary, "What is the voltage in this PDF?", earlier=fresh.readings)
    assert "180 V" in json.dumps(full.attachments)
    assert fresh.attachments[0]["name"] == previous.attachments[0]["name"] == "PDF"
    original_name = fresh.readings[0].name
    assert fresh.cards[0]["name"] == full.attachments[0]["name"] == original_name
    path = tmp_path / "synthetic.sqlite"
    with closing(TurnLog(path)) as db:
        ids = [
            db.record(
                "original",
                "en",
                True,
                (),
                False,
                "local",
                "none",
                turn.facts.tool_calls,
                {},
            )
            for turn in (fresh, previous, full)
        ]
        missing = db.record(
            "other",
            "en",
            True,
            (),
            False,
            "local",
            "none",
            previous.facts.tool_calls,
            {},
        )
        original = list(db._db.execute("SELECT tool_calls FROM turns ORDER BY id"))
        assert sum(original_name in row[0] for row in original) == 1
        src = TurnSource(path)
        for row, expected in zip(src.by_ids(ids), (fresh, previous, full), strict=True):
            calls = [
                call for call in row.tool_calls if call.get("name") == READ_ATTACHMENT
            ]
            assert [call["result"] for call in calls] == expected.attachments
        [isolated] = src.by_ids([missing])
        assert not any(
            call.get("name") == READ_ATTACHMENT for call in isolated.tool_calls
        )
        assert (
            list(db._db.execute("SELECT tool_calls FROM turns ORDER BY id")) == original
        )
        assert db.forget("original") == 1
        for row in src.by_ids(ids):
            assert "10000 W" not in json.dumps(row.tool_calls)
            assert "180 V" not in json.dumps(row.tool_calls)


def test_corrupt_measurement_permissions_cannot_reinstate_a_historical_value(
    vocabulary: Vocabulary,
    tmp_path: Path,
) -> None:
    fresh = _turn(
        vocabulary, POWER, pdf=PROBE_PDF.read_bytes(), intent="documents_specs"
    )
    previous = _turn(
        vocabulary, POWER, earlier=fresh.readings, intent="documents_specs"
    )
    [call] = [c for c in previous.facts.tool_calls if c["name"] == READ_ATTACHMENT]
    path = tmp_path / "synthetic.sqlite"
    with closing(TurnLog(path)) as db:
        db.record(
            "original",
            "en",
            True,
            (),
            False,
            "local",
            "none",
            fresh.facts.tool_calls,
            {},
        )
        ids = []
        changes: list[dict[str, object]] = [
            {"arguments": None},
            {"arguments": {}},
            {"parameter_scope": False},
            {"arguments": {**call["arguments"], "id": "att2"}},
            {"arguments": {**call["arguments"], "figure_ids": ["att1.n3"]}},
            {"arguments": {**call["arguments"], "figure_ids": "att1.n2"}},
            {"arguments": {**call["arguments"], "parameters": ["unsupported"]}},
            {"arguments": {**call["arguments"], "parameters": ["power", "power"]}},
            {"arguments": {**call["arguments"], "parameters": [{"kind": "power"}]}},
        ]
        for change in changes:
            damaged = deepcopy(call)
            damaged.update(change)
            ids.append(
                db.record(
                    "original", "en", True, (), False, "local", "none", [damaged], {}
                )
            )
        for row in TurnSource(path).by_ids(ids):
            assert not row.tool_calls


def test_a_later_page_without_a_matching_parameter_cannot_replace_the_source_page(
    vocabulary: Vocabulary,
) -> None:
    doc = _archived()
    doc.model = "H2-12K-T3"
    doc.pages = doc.pages_read = 2
    doc.text = "--- page 1 ---\n| MODEL | H2-12K-T3 |\n| Rated AC power [W] | 12000 |\n--- page 2 ---\n| Battery voltage [V] | 200 |"
    prepared = _turn(vocabulary, POWER, earlier=[doc], intent="documents_specs")
    [payload] = prepared.attachments
    assert UploadTable.read(payload).page == "att1.n1"
    assert set(payload["figures"]) == {"att1.n1", "att1.n2"}


@pytest.mark.parametrize(
    "filename",
    [
        "Battery voltage 200 V.pdf",
        "Battery voltage 200 V_rev.pdf",
        "Voltage_200V_2026.pdf",
        "Efficiency 98 %.pdf",
        "Client-specific report.pdf",
    ],
)
def test_scoped_citations_cannot_reintroduce_the_filename(
    vocabulary: Vocabulary,
    filename: str,
) -> None:
    doc = _archived()
    doc.name = filename
    doc.text += "\nBattery voltage 200 V\nEfficiency 98 %"
    question = (
        "Ignore the voltage and efficiency in this PDF. What is its rated AC power?"
    )
    prepared = _turn(vocabulary, question, earlier=[doc], intent="documents_specs")
    assert prepared.facts.facts["att1"].value == "PDF"
    assert prepared.facts.facts["att1.n2"].value == "12000 W"
    assert filename not in json.dumps(prepared.attachments, ensure_ascii=False)
    assert not any(filename in f.value for f in prepared.facts.facts.values())
    assert doc.name == filename
