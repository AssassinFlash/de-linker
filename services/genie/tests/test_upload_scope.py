"""The model seen in a document and the model being asked about must agree."""

import json
from contextlib import closing
from pathlib import Path

import httpx
import pytest
from test_pdf_cover_visibility import _pdf
from test_understand import FakeJev, _abilities, _reading, _request
from test_upload_columns import MODELS, QUESTION, _turn

from linker_genie.lexicon import Vocabulary
from linker_genie.publication import PublicationClient
from linker_genie.schema import AttachmentReading
from linker_genie.understand import Understander


def _manual(tmp_path: Path) -> bytes:
    lines = [
        "Model H2-12K-T3",
        "Rated AC power 12000 W",
        "This single model manual gives the nominal rating on this page.",
        "Other devices require their respective documents for technical advice.",
        "Please refer to the installation instructions for commissioning.",
    ]
    return _pdf(
        tmp_path,
        " ".join(
            f"BT /F1 10 Tf 30 {700 - 20 * n} Td ({line}) Tj ET"
            for n, line in enumerate(lines)
        ),
    ).read_bytes()


def test_an_unprojected_upload_cannot_answer_for_a_different_product(
    vocabulary: Vocabulary, tmp_path: Path
) -> None:
    prepared = _turn(
        vocabulary, QUESTION, pdf=_manual(tmp_path), intent="documents_specs"
    )
    assert prepared.route.name == "scripted"
    assert not prepared.attachments and not prepared.facts.facts
    assert not any(r.text for r in prepared.readings)


def _archived() -> AttachmentReading:
    return AttachmentReading(
        id="att1",
        name="earlier.pdf",
        pages=1,
        pages_read=1,
        kind="document",
        text="--- page 1 ---\nModel H2-12K-T3\nRated AC power 12000 W",
    )


@pytest.mark.parametrize(
    "question",
    [
        "Find the datasheet for H2-10K-T3.",
        "Find the datasheet for H2-10K-T2.",
        "Find the online manual instead of this PDF.",
        "Suchen Sie im Online-Handbuch statt im Anhang.",
    ],
)
def test_an_unrelated_saved_document_does_not_block_or_supply_a_catalogue_question(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _turn(
        vocabulary, question, earlier=[_archived()], intent="documents_specs"
    )
    assert result.route.name != "scripted"
    assert not result.attachments
    assert not any(ref.startswith("att1") for ref in result.facts.facts)


def test_a_relevant_saved_reading_is_rechecked_each_turn(
    vocabulary: Vocabulary,
) -> None:
    question = "What was its rated AC power?"
    earlier = [_archived()]
    prepared = _turn(vocabulary, question, earlier=earlier)
    assert "12000 W" in {f.value for f in prepared.facts.facts.values()}
    revoked = _turn(
        vocabulary,
        question,
        earlier=earlier,
        models={**MODELS, "H2-12K-T3": "unavailable"},
    )
    assert revoked.route.name == "scripted"
    assert not revoked.attachments and not revoked.facts.facts


def test_a_saved_model_cannot_relabel_another_models_column(
    vocabulary: Vocabulary,
) -> None:
    earlier = _archived().model_copy(
        update={
            "model": "H2-10K-T3",
            "text": "--- page 1 ---\n| MODEL | H2-12K-T3 |\n| Rated AC power [W] | 12000 |",
        }
    )
    result = _turn(
        vocabulary,
        "What is its rating in this datasheet?",
        earlier=[earlier],
        intent="documents_specs",
    )
    assert result.route.name == "scripted"
    assert not result.attachments and not result.facts.facts


def test_identical_pdf_text_is_identified_once_per_turn_and_never_across_turns(
    vocabulary: Vocabulary,
) -> None:
    text = _archived().text + " Example" * 1900
    requests: list[str] = []
    current = "published"

    def respond(request: httpx.Request) -> httpx.Response:
        assert request.url.path.endswith("/identify")
        body = json.loads(request.content)
        window = body["text"]
        requests.append(window)
        assert len(window.encode()) <= 16_000
        rows = (
            [{"model": "H2-12K-T3", "status": current}] if "H2-12K-T3" in window else []
        )
        return httpx.Response(200, json={"models": rows})

    with closing(
        PublicationClient("https://site.test", httpx.MockTransport(respond))
    ) as woo:
        turn = _request("What is its rated AC power?")
        turn.readings = [
            _archived().model_copy(update={"id": f"att{i}", "text": text})
            for i in (1, 2)
        ]
        understander = Understander(
            lambda: vocabulary, FakeJev(_reading("other")), publication=woo
        )
        first = understander.prepare(turn, _abilities([]))
        assert [doc["id"] for doc in first.attachments] == ["att1", "att2"]
        assert requests == [turn.messages[-1].content, text]
        current = "unavailable"
        revoked = understander.prepare(turn, _abilities([]))
        assert not revoked.attachments and not revoked.facts.facts
        assert revoked.route.name == "scripted"
        assert requests == [turn.messages[-1].content, text] * 2


def test_latest_plain_pdf_is_not_mixed_with_an_earlier_rating(
    vocabulary: Vocabulary, tmp_path: Path
) -> None:
    earlier = _archived().model_copy(
        update={"text": _archived().text.replace("12000", "11500")}
    )
    selected = _turn(
        vocabulary,
        "What is its rated AC power in this PDF?",
        pdf=_manual(tmp_path),
        earlier=[earlier],
    )
    assert [r["id"] for r in selected.attachments] == ["att2"]
    assert "12000 W" in {f.value for f in selected.facts.facts.values()}
    assert "11500 W" not in {f.value for f in selected.facts.facts.values()}


def test_a_byte_window_cannot_turn_a_longer_label_into_a_withdrawn_prefix(
    vocabulary: Vocabulary,
) -> None:
    # The 16,000th UTF-8 byte falls between T and 3. Woo only sees complete
    # strings and cannot know that a query ends mid-word.
    text = "für " * 3198 + "x H2-12K-T3 rated power 12000 W"
    assert text.encode()[:16_000].endswith(b"H2-12K-T")
    first = _turn(
        vocabulary,
        "What is its rated AC power?",
        earlier=[_archived().model_copy(update={"text": text})],
        models={**MODELS, "H2-12K-T": "unavailable"},
    )
    assert "12000 W" in {fact.value for fact in first.facts.facts.values()}

    revoked = _turn(
        vocabulary,
        "What is its rated AC power?",
        earlier=[_archived().model_copy(update={"text": text + "\nH2-12K-T"})],
        models={**MODELS, "H2-12K-T": "unavailable"},
    )
    assert revoked.route.name == "scripted" and not revoked.attachments


def test_reopening_a_replaced_plain_pdf_keeps_the_verified_revision(
    vocabulary: Vocabulary,
) -> None:
    older = _archived()
    newer = older.model_copy(
        update={"id": "att2", "text": older.text.replace("12000", "11500")}
    )
    selected = _turn(
        vocabulary,
        "What value does this PDF give for H2-12K-T3?",
        earlier=[older, newer],
    )
    assert [doc["id"] for doc in selected.attachments] == ["att2"]
    values = {fact.value for fact in selected.facts.facts.values()}
    assert "11500 W" in values and "12000 W" not in values
