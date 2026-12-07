"""One named, published model's evidence from the customer's uploaded datasheet."""

import base64
import io
import json
from pathlib import Path

import pypdfium2
import pytest
from test_pdf_cover_visibility import _pdf
from test_publication import authority, manifest
from test_understand import FakeJev, _abilities, _reading, _request

from linker_genie.lexicon import Vocabulary
from linker_genie.schema import AttachmentReading, Upload
from linker_genie.understand import Prepared, Understander

DATASHEET = (
    Path(__file__).parent
    / "fixtures/publication-compiler/0f0e75ad3f318318d1ba3f1d84a0f2c1f4864555b2deb45f4a1d0fd4cfa7acd7.pdf"
)
MODELS = {
    "H2-10K-T3": "published",
    "H2-12K-T3": "published",
    "H2-15K-T3": "unavailable",
}
QUESTION = "What is the maximum PV array power of the H2-10K-T3 in this datasheet?"


def _turn(
    vocab: Vocabulary,
    message: str,
    *,
    pdf: bytes | None = None,
    earlier: list[AttachmentReading] | None = None,
    models: dict[str, str] | None = None,
    intent: str = "other",
) -> Prepared:
    request = _request(message)
    if pdf is not None:
        request.attachments = [
            Upload(
                name="SAJ-H2.pdf",
                type="application/pdf",
                data=base64.b64encode(pdf).decode(),
            )
        ]
    request.readings = earlier or []
    woo = authority(manifest(), extra_models=MODELS if models is None else models)
    return Understander(
        lambda: vocab,
        FakeJev(_reading(intent)),
        search=lambda _: {"hits": []},
        publication=woo,
    ).prepare(request, _abilities([]))


@pytest.mark.parametrize(
    ("model", "value", "neighbor"),
    [("H2-10K-T3", "20000", "24000"), ("H2-12K-T3", "24000", "20000")],
)
def test_named_published_model_gets_its_own_uploaded_datasheet_column(
    vocabulary: Vocabulary, model: str, value: str, neighbor: str
) -> None:
    result = _turn(
        vocabulary, QUESTION.replace("H2-10K-T3", model), pdf=DATASHEET.read_bytes()
    )
    [reading] = result.readings
    assert reading.model == model
    assert reading.text.startswith(f"--- page 2 ---\n| MODEL | {model} |")
    assert f"| Max. PV Array Power [Wp]@STC | {value} |" in reading.text
    assert value + " Wp" in {fact.value for fact in result.facts.facts.values()}
    surface = json.dumps(
        [reading.model_dump(), result.attachments, result.facts.tool_calls]
    )
    assert neighbor not in surface
    assert "30000" not in surface
    # These labels and the shared voltage cell are on the same physical page.
    assert "H2-15K-T3" not in surface
    assert "Max. DC Voltage" not in surface


@pytest.mark.parametrize(
    "question",
    [
        "Read the maximum PV array power from this datasheet.",
        "Compare H2-10K-T3 and H2-12K-T3 in this datasheet.",
        "Compare H2-10K-T3 and H2-10K-T2 in this datasheet.",
        "What is the maximum PV array power of the H2-10K-T2?",
        "What is the maximum PV array power of the H2-15K-T3?",
        "Read this datasheet.\n\nAttached: H2-10K-T3.pdf",
    ],
)
def test_mixed_upload_requires_one_explicit_current_model(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _turn(vocabulary, question, pdf=DATASHEET.read_bytes())
    assert result.route.name == "scripted"
    assert not result.attachments and not result.facts.facts
    assert all(not (r.text or r.ratings) for r in result.readings)


def test_second_visible_table_prevents_a_unique_reading(vocabulary: Vocabulary) -> None:
    with (
        pypdfium2.PdfDocument(DATASHEET) as original,
        pypdfium2.PdfDocument.new() as doubled,
    ):
        doubled.import_pages(original, [1, 1])
        encoded = io.BytesIO()
        doubled.save(encoded)
    result = _turn(vocabulary, QUESTION, pdf=encoded.getvalue())
    assert result.route.name == "scripted"
    assert not result.attachments and not result.facts.facts
    assert all(not r.text for r in result.readings)


def test_later_question_only_has_the_selected_still_published_column(
    vocabulary: Vocabulary,
) -> None:
    attachment = _turn(vocabulary, QUESTION, pdf=DATASHEET.read_bytes()).readings
    later = _turn(
        vocabulary, "Which unit is used for that maximum?", earlier=attachment
    )
    assert "20000 Wp" in {fact.value for fact in later.facts.facts.values()}
    assert "24000" not in json.dumps(later.attachments)
    for question in ("And the H2-12K-T3?", "And the H2-10K-T2?"):
        other = _turn(vocabulary, question, earlier=attachment)
        assert not other.attachments
        assert "20000 Wp" not in {fact.value for fact in other.facts.facts.values()}
    withdrawn = _turn(
        vocabulary,
        "What was the rating?",
        earlier=attachment,
        models={**MODELS, "H2-10K-T3": "unavailable"},
    )
    assert withdrawn.route.name == "scripted"
    assert not withdrawn.attachments and not withdrawn.facts.facts


def test_a_merged_value_cell_has_no_model_owner(
    tmp_path: Path, vocabulary: Vocabulary
) -> None:
    header_rule = "225 600 m 225 640 l S"
    source = (
        "1 w 30 600 m 375 600 l S 30 620 m 375 620 l S 30 640 m 375 640 l S "
        "30 600 m 30 640 l S 150 600 m 150 640 l S 375 600 m 375 640 l S "
        + header_rule
        + " BT /F1 9 Tf 35 627 Td (MODEL) Tj ET BT /F1 9 Tf 155 627 Td (H2-10K-T3) Tj ET "
        "BT /F1 9 Tf 230 627 Td (H2-12K-T3) Tj ET "
        "BT /F1 9 Tf 35 607 Td (Max. PV power [Wp]) Tj ET "
        "BT /F1 9 Tf 155 607 Td (18500) Tj ET BT /F1 9 Tf 230 607 Td (19500) Tj ET"
    )
    bound = _turn(vocabulary, QUESTION, pdf=_pdf(tmp_path, source).read_bytes())
    assert "18500 Wp" in {fact.value for fact in bound.facts.facts.values()}
    for ambiguous in (
        source.replace(header_rule, "225 620 m 225 640 l S"),
        source.replace("H2-12K-T3", "H2-10K-T3"),
        source.replace(header_rule, "q /Zero gs " + header_rule + " Q"),
    ):
        withheld = _turn(
            vocabulary, QUESTION, pdf=_pdf(tmp_path, ambiguous).read_bytes()
        )
        assert withheld.route.name == "scripted"
        assert not withheld.attachments and not withheld.facts.facts


@pytest.mark.parametrize(
    "question",
    [
        QUESTION,
        "Welche maximale PV-Leistung hat der H2-10K-T3 laut diesem Datenblatt?",
    ],
)
def test_explicit_file_question_uses_its_verified_reading(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _turn(
        vocabulary, question, pdf=DATASHEET.read_bytes(), intent="documents_specs"
    )
    assert result.route.name == "upload"
    assert result.route.calls == ()
    assert not result.knowledge_error
    assert "20000 Wp" in {fact.value for fact in result.facts.facts.values()}


def test_catalog_document_request_keeps_its_publication_checks(
    vocabulary: Vocabulary,
) -> None:
    result = _turn(
        vocabulary,
        "Find the manufacturer's online manual for H2-10K-T3.",
        pdf=DATASHEET.read_bytes(),
        intent="documents_specs",
    )
    assert result.route.name == "documents"
    assert "linker/search-knowledge" in {call.ability for call in result.route.calls}


def test_model_only_receives_the_uploaded_source_for_a_file_question(
    vocabulary: Vocabulary,
) -> None:
    from pydantic_ai.messages import ModelMessage, ModelResponse, ToolCallPart
    from pydantic_ai.models.function import AgentInfo, FunctionModel
    from test_cycle import _event_loop

    from linker_genie.agent import make_generate

    prepared = _turn(
        vocabulary, QUESTION, pdf=DATASHEET.read_bytes(), intent="documents_specs"
    )
    offered: list[str] = []

    def answer(_messages: list[ModelMessage], info: AgentInfo) -> ModelResponse:
        offered.extend(tool.name for tool in info.function_tools)
        return ModelResponse(
            parts=[
                ToolCallPart(
                    "final_result",
                    {
                        "language": "en",
                        "blocks": [
                            {
                                "type": "text",
                                "text": "The uploaded datasheet gives the maximum.",
                            }
                        ],
                    },
                )
            ]
        )

    with _event_loop():
        generate = make_generate(
            _abilities([]), model=FunctionModel(answer), prepared=prepared
        )
        generate(_request(QUESTION), None)
        generate(_request(QUESTION), "Use the corresponding attachment's figure.")
    assert offered == []
