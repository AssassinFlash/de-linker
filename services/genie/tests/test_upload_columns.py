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
    ("model", "value", "neighbor", "ac_power"),
    [
        ("H2-10K-T3", "20000", "24000", "10000"),
        ("H2-12K-T3", "24000", "20000", "12000"),
    ],
)
def test_named_published_model_gets_its_own_uploaded_datasheet_column(
    vocabulary: Vocabulary, model: str, value: str, neighbor: str, ac_power: str
) -> None:
    result = _turn(
        vocabulary, QUESTION.replace("H2-10K-T3", model), pdf=DATASHEET.read_bytes()
    )
    [reading] = result.readings
    assert reading.model == model
    assert reading.text.startswith(f"--- page 2 ---\n| MODEL | {model} |")
    assert f"| Max. PV Array Power [Wp]@STC | {value} |" in reading.text
    assert "| AC Output [On-grid] | |" in reading.text
    assert f"| Rated AC Power [W] | {ac_power} |" in reading.text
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
    replacement = source.replace("18500", "17500")
    revised = _turn(
        vocabulary,
        QUESTION,
        pdf=_pdf(tmp_path, replacement).read_bytes(),
        earlier=bound.readings,
        intent="documents_specs",
    )
    assert [r["id"] for r in revised.attachments] == ["att2"]
    assert "17500 Wp" in {fact.value for fact in revised.facts.facts.values()}
    assert "18500 Wp" not in {fact.value for fact in revised.facts.facts.values()}
    later = _turn(
        vocabulary,
        QUESTION,
        earlier=[*bound.readings, *revised.readings],
        intent="documents_specs",
    )
    assert [item["id"] for item in later.attachments] == ["att2"]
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
        "According to the attachment, what is the maximum PV array power of H2-10K-T3?",
        "Wie hoch ist laut Anhang die maximale PV-Leistung des H2-10K-T3?",
        "What is the maximum PV power of H2-10K-T3 in the PDF I uploaded?",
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


@pytest.mark.parametrize(
    "question",
    [
        "Find the manufacturer's online manual for H2-10K-T3.",
        "Please find the manufacturer's online manual for H2-10K-T3 instead of this datasheet.",
        "Find the manufacturer's online manual for H2-10K-T3 instead of the attached PDF.",
        "Bitte suchen Sie das Online-Handbuch für H2-10K-T3 statt des angehängten Datenblatts.",
    ],
)
def test_catalog_document_request_keeps_its_publication_checks(
    vocabulary: Vocabulary,
    question: str,
) -> None:
    result = _turn(
        vocabulary,
        question,
        pdf=DATASHEET.read_bytes(),
        intent="documents_specs",
    )
    assert result.route.name == "documents"
    assert "linker/search-knowledge" in {call.ability for call in result.route.calls}
    if "instead of" in question or "statt" in question:
        assert not result.attachments


@pytest.mark.parametrize(("language", "page_word"), [("en", "page"), ("de", "Seite")])
def test_selected_source_values_and_their_physical_page_are_hydrated_by_the_service(
    vocabulary: Vocabulary, language: str, page_word: str
) -> None:
    from pydantic_ai.messages import ModelMessage, ModelResponse, ToolCallPart
    from pydantic_ai.models.function import AgentInfo, FunctionModel
    from test_cycle import _event_loop

    from linker_genie.agent import make_generate
    from linker_genie.ground import check
    from linker_genie.hydrate import hydrate
    from linker_genie.schema import TextBlock

    message = (
        QUESTION
        if language == "en"
        else "Welche maximale PV-Leistung hat der H2-10K-T3 laut diesem Datenblatt?"
    )
    prepared = _turn(
        vocabulary, message, pdf=DATASHEET.read_bytes(), intent="documents_specs"
    )
    req = _request(message, language)
    value = next(
        ref for ref, fact in prepared.facts.facts.items() if fact.value == "20000 Wp"
    )
    selected = [value]

    def answer(_messages: list[ModelMessage], info: AgentInfo) -> ModelResponse:
        assert not info.function_tools
        assert "json" in (info.instructions or "").casefold()
        return ModelResponse(
            parts=[ToolCallPart("final_result", {"row_ids": selected})]
        )

    with _event_loop():
        generate = make_generate(
            _abilities([]), model=FunctionModel(answer), prepared=prepared
        )
        for reason in (None, "Use the corresponding row of the uploaded data sheet."):
            output, _ = generate(req, reason)
            assert not check(
                output, prepared.facts, prepared.route, question=message
            ).failures
            [block] = hydrate(output, prepared.facts, language).blocks
            assert isinstance(block, TextBlock)
            for expected in (
                "H2-10K-T3",
                "DC Input",
                "Max. PV Array Power [Wp]@STC",
                "20000 Wp",
                page_word + " 2",
            ):
                assert expected in block.text
            assert page_word + " 1" not in block.text
        selected[:] = ["att1.n999"]
        output, _ = generate(req, None)
        [unproved] = hydrate(output, prepared.facts, language).blocks
        assert isinstance(unproved, TextBlock) and "20000" not in unproved.text
