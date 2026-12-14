"""Only the permitted revision can supply the number in a customer answer."""

import json
from contextlib import closing
from typing import Literal

import pytest
from test_attachments import PROBE_PDF, _upload
from test_publication import authority, manifest
from test_understand import FakeJev, _abilities, _reading, _request
from test_upload_columns import MODELS, _turn
from test_upload_scope import _archived

from linker_genie.facts import TurnFacts
from linker_genie.lexicon import Vocabulary
from linker_genie.schema import AttachmentReading, TextBlock, TurnOutput, TurnRequest
from linker_genie.turn_answers import answer
from linker_genie.turn_execution import _answer_events, _ship, check_shipped_publication
from linker_genie.understand import Understander


def _revisions() -> list[AttachmentReading]:
    old = _archived()
    return [
        old,
        old.model_copy(
            update={"id": "att2", "text": old.text.replace("12000", "11500")}
        ),
    ]


def _answer(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    message: str,
    readings: list[AttachmentReading],
    ref: str,
) -> tuple[dict[str, str], str]:
    request = _request(message, lang)
    request.readings = readings
    with (
        closing(authority(manifest(), extra_models=MODELS)) as woo,
        closing(_abilities([])) as tools,
    ):
        permission = woo.snapshot()
        prepared = Understander(
            lambda: vocabulary,
            FakeJev(_reading("documents_specs")),
            search=lambda _: {"hits": []},
            publication=woo,
        ).prepare(request, tools, permission=permission)

        def write(
            _request: TurnRequest, _retry: str | None
        ) -> tuple[TurnOutput, TurnFacts]:
            # Even if the writer picks an old or disallowed fact, it must not ship.
            lead = (
                "Die Nennleistung beträgt "
                if lang == "de"
                else "The rated AC power is "
            )
            return TurnOutput(
                language=lang, blocks=[TextBlock(text=lead + "{fact:" + ref + "}.")]
            ), prepared.facts

        result, extra = answer(request, prepared, write, lambda _: (TurnFacts(), []))
        shipped, _ = _ship(request, prepared, result, extra, [])
        check_shipped_publication(shipped, result.facts, permission)
        woo.validate(permission)
    values = {
        key: fact.value
        for key, fact in prepared.facts.facts.items()
        if key.startswith("att") and fact.value.endswith(" W")
    }
    return values, json.dumps(shipped["blocks"], ensure_ascii=False)


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", "Do not use this PDF. Look up the H2-12K-T3 rating online."),
        ("en", "Please ignore my uploaded PDF. Look up the H2-12K-T3 rating online."),
        (
            "de",
            "Bitte ignorieren Sie mein hochgeladenes PDF. Welche Leistung hat H2-12K-T3?",
        ),
        ("en", "Ignore my recently uploaded document and look up H2-12K-T3 online."),
        (
            "de",
            "Bitte verwenden Sie mein angehängtes Dokument nicht. Wie viel Leistung hat H2-12K-T3?",
        ),
        ("en", "Please ignore my attachment and find the power of H2-12K-T3."),
        ("en", "Please ignore the PDF and look up H2-12K-T3 online."),
        ("de", "Bitte verwenden Sie das PDF nicht. Suchen Sie nach H2-12K-T3."),
        (
            "de",
            "Bitte dieses PDF nicht verwenden. Welche Leistung hat H2-12K-T3 laut online Datenblatt?",
        ),
        (
            "de",
            "Bitte verwenden Sie dieses PDF nicht. Suchen Sie das Online-Handbuch für H2-12K-T3.",
        ),
        ("en", "I uploaded this PDF. Don't use this PDF for H2-12K-T3."),
    ],
)
def test_explicit_refusal_blocks_even_an_otherwise_valid_answer(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    question: str,
) -> None:
    values, public = _answer(vocabulary, lang, question, _revisions(), "att2.n2")
    assert values == {}
    assert "12000 W" not in public and "11500 W" not in public


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "This PDF does not mention voltage. What AC power does it list for H2-12K-T3?",
        ),
        ("de", "Dieses PDF nennt keine Spannung. Welche AC-Leistung hat H2-12K-T3?"),
        ("en", "Do not ignore my attachment. What is the rating for H2-12K-T3?"),
    ],
)
def test_a_negative_statement_about_content_does_not_discard_the_file(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    question: str,
) -> None:
    values, public = _answer(vocabulary, lang, question, _revisions(), "att2.n2")
    assert values == {"att2.n2": "11500 W"}
    assert "11500 W" in public


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", "What is its rated AC power in this PDF?"),
        ("en", "What is the rated AC power in my latest PDF?"),
        ("en", "What is the first rating on page one in my latest PDF?"),
        ("en", "What is the first rating in this PDF?"),
        (
            "de",
            "Welche Leistung steht auf der ersten Seite in meinem hochgeladenen PDF?",
        ),
        (
            "en",
            "Do not use the datasheet on your website. Use this PDF. What is the rated AC power?",
        ),
        (
            "en",
            "Use this PDF instead of the datasheet on your website. What is its rated power?",
        ),
        (
            "de",
            "Bitte verwenden Sie dieses PDF statt des Datenblatts auf Ihrer Website. Wie hoch ist die Leistung?",
        ),
        ("de", "Wie hoch ist die AC-Leistung laut dieser PDF?"),
    ],
)
@pytest.mark.parametrize("requested", ["att1.n2", "att2.n2"])
def test_a_singular_reference_uses_only_the_latest_verified_rating(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    question: str,
    requested: str,
) -> None:
    values, public = _answer(vocabulary, lang, question, _revisions(), requested)
    assert values == {"att2.n2": "11500 W"}
    assert "12000 W" not in public
    if requested == "att2.n2":
        assert "11500 W" in public


def _devices() -> list[AttachmentReading]:
    first = _archived()
    second = first.model_copy(
        update={
            "id": "att2",
            "text": first.text.replace("H2-12K-T3", "H2-10K-T3").replace(
                "12000", "10000"
            ),
        }
    )
    return [first, second]


@pytest.mark.parametrize(
    ("lang", "question", "clarification"),
    [
        ("en", "What is its rated AC power in this PDF?", "Which model do you mean?"),
        (
            "de",
            "Wie hoch ist die AC-Leistung laut dieser PDF?",
            "Welches Modell meinen Sie?",
        ),
    ],
)
def test_an_ambiguous_file_reference_asks_for_the_model(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    question: str,
    clarification: str,
) -> None:
    values, public = _answer(vocabulary, lang, question, _devices(), "att2.n2")
    assert values == {}
    assert clarification in public


def test_a_named_device_uses_its_own_file_even_if_another_one_is_newer(
    vocabulary: Vocabulary,
) -> None:
    values, public = _answer(
        vocabulary,
        "en",
        "What is the H2-12K-T3 rating in this PDF?",
        _devices(),
        "att1.n2",
    )
    assert values == {"att1.n2": "12000 W"}
    assert "12000 W" in public


@pytest.mark.parametrize(
    "message",
    [
        "Compare the ratings in both PDFs.",
        "Compare this PDF with my attachment.",
        "Vergleichen Sie dieses PDF mit meinem Anhang.",
    ],
)
def test_a_comparison_can_still_refer_to_multiple_documents(
    vocabulary: Vocabulary,
    message: str,
) -> None:
    result = _turn(vocabulary, message, earlier=_devices(), intent="compare")
    assert [item["id"] for item in result.attachments] == ["att1", "att2"]
    assert {fact.value for fact in result.facts.facts.values()} >= {
        "12000 W",
        "10000 W",
    }


def test_a_named_comparison_keeps_its_own_catalogue_sources(
    vocabulary: Vocabulary,
) -> None:
    result = _turn(
        vocabulary,
        "Compare H2-10K-T3 with H2-12K-T3.",
        earlier=_devices(),
        intent="compare",
    )
    assert result.route.name == "compare"
    assert result.route.calls[0].ability == "linker/compare-products"
    assert result.route.calls[0].arguments["product_ids"] == [4107, 4108]


@pytest.mark.parametrize(
    "message",
    [
        "What is the rating in this PDF?",
        "Do not use my uploaded PDF. Find the parts list online.",
    ],
)
def test_a_withdrawn_revision_cannot_fall_back_to_the_older_one(
    vocabulary: Vocabulary,
    message: str,
) -> None:
    result = _turn(
        vocabulary,
        message,
        earlier=_revisions(),
        models={**MODELS, "H2-12K-T3": "unavailable"},
    )
    assert result.route.name == "scripted"
    assert not result.attachments and not result.facts.facts


def _parts_pdf() -> bytes:
    pdf = PROBE_PDF.read_bytes()
    for before, after in [
        (
            b"SAJ H2-10K-T3 datasheet excerpt (probe fixture)",
            b"Item | Qty) Tj T* (SAJ H2-10K-T3 | 2",
        ),
        (b"Rated power 10000 W", b"SAJ H2-12K-T3 | 1"),
        (b"Battery voltage 180-750 V", b"SMA Sunny Boy 5.0"),
    ]:
        pdf = pdf.replace(before, after.ljust(len(before)))
    return pdf


@pytest.mark.parametrize("excluded", ["this PDF", "my uploaded PDF"])
def test_a_fresh_parts_list_needs_the_same_permission_to_use_the_document(
    vocabulary: Vocabulary,
    excluded: str,
) -> None:
    pdf = _parts_pdf()
    active = _turn(vocabulary, "Here is my parts list.", pdf=pdf)
    assert active.route.name == "parts"
    rejected = _turn(
        vocabulary, f"Do not use {excluded}. Find the parts list online.", pdf=pdf
    )
    assert rejected.route.name not in {"parts", "scripted"}
    assert not rejected.attachments
    assert not any(key.startswith("att") for key in rejected.facts.facts)


def test_same_turn_files_are_retained_but_different_products_need_clarification(
    vocabulary: Vocabulary,
) -> None:
    request = _request("What is its rating in this PDF?")
    doc = PROBE_PDF.read_bytes()
    other = doc.replace(b"H2-10K-T3", b"H2-12K-T3").replace(b"10000 W", b"12000 W")
    request.attachments = [
        _upload(body, "application/pdf", "info.pdf") for body in (doc, other)
    ]
    with (
        closing(authority(manifest(), extra_models=MODELS)) as woo,
        closing(_abilities([])) as tools,
    ):
        result = Understander(
            lambda: vocabulary,
            FakeJev(_reading("documents_specs")),
            search=lambda _: {"hits": []},
            publication=woo,
        ).prepare(request, tools)
    assert [item.id for item in result.readings] == ["att1", "att2"]
    events = list(_answer_events(result, {}))
    for event in ("attachment", "reading"):
        assert [
            data["id"]
            for name, data in events
            if event == name and isinstance(data, dict)
        ] == ["att1", "att2"]
    assert result.route.name == "clarify"
    assert not result.attachments and not result.facts.facts


@pytest.mark.parametrize(
    ("lang", "message"),
    [
        ("en", "Ignore the second PDF. Use the first PDF for H2-12K-T3."),
        ("de", "Welche Leistung steht im 1. PDF?"),
        ("en", "Use the older PDF, not the newest PDF."),
        (
            "en",
            "Use the first PDF I uploaded, not the second one. What is the rated AC power?",
        ),
        (
            "de",
            "Bitte ignorieren Sie das zweite PDF. Welche Leistung steht im ersten PDF?",
        ),
        ("de", "Welche Leistung steht in der ersten hochgeladenen Datei?"),
    ],
)
@pytest.mark.parametrize("attempt", ["att1.n2", "att2.n2"])
def test_named_revision_can_never_answer_from_the_excluded_revision(
    vocabulary: Vocabulary,
    lang: Literal["en", "de"],
    message: str,
    attempt: str,
) -> None:
    values, public = _answer(vocabulary, lang, message, _revisions(), attempt)
    assert values == {"att1.n2": "12000 W"}
    assert "11500 W" not in public
    if attempt == "att1.n2":
        assert "12000 W" in public


@pytest.mark.parametrize(
    "message",
    [
        "Which rating is in the third PDF?",
        # The model check treats "1st" as an unresolved identifier.
        # Selecting a file cannot override that check.
        "What rating is in the 1st PDF?",
        "Ignore the first PDF. Use the first PDF for H2-12K-T3.",
        "What is the rating in the first or second PDF?",
    ],
)
def test_unavailable_or_contradictory_positions_require_clarification(
    vocabulary: Vocabulary, message: str
) -> None:
    values, public = _answer(vocabulary, "en", message, _revisions(), "att2.n2")
    assert values == {}
    assert "Which file should I use?" in public


def test_a_pruned_history_cannot_renumber_the_first_document(
    vocabulary: Vocabulary,
) -> None:
    kept = [
        r.model_copy(update={"id": f"att{i}"}) for i, r in enumerate(_revisions(), 9)
    ]
    values, public = _answer(
        vocabulary, "en", "Use the first PDF I uploaded.", kept, "att9.n2"
    )
    assert values == {}
    assert "Which file should I use?" in public


def test_requested_position_precedes_any_model_filter(vocabulary: Vocabulary) -> None:
    result = _turn(vocabulary, "Use the first PDF for H2-10K-T3.", earlier=_devices())
    assert result.route.name == "clarify"
    assert not result.attachments and not result.facts.facts


def test_document_ordinals_do_not_invent_a_missing_upload(
    vocabulary: Vocabulary,
) -> None:
    result = _turn(
        vocabulary,
        "Find the first PDF for H2-12K-T3 on the site.",
        intent="documents_specs",
    )
    assert result.route.name == "documents"
    assert not result.attachments
