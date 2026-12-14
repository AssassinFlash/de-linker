"""A document request only grants access to its intended set this turn."""

from contextlib import closing
from typing import Literal

import pytest
from test_attachments import PROBE_PDF, _upload
from test_publication import authority, manifest
from test_understand import FakeJev, _abilities, _reading, _request
from test_upload_answers import _answer, _parts_pdf, _revisions
from test_upload_columns import MODELS, _turn

from linker_genie.lexicon import Vocabulary
from linker_genie.schema import Upload
from linker_genie.understand import Prepared, Understander


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Do not use my uploaded PDFs. What is the AC power of H2-12K-T3 online?",
        ),
        (
            "de",
            "Bitte verwenden Sie die hochgeladenen PDFs nicht. Welche Leistung hat H2-12K-T3?",
        ),
        (
            "en",
            "Ignore the first PDF and the second PDF. Check the online manual for H2-12K-T3 instead.",
        ),
        (
            "de",
            "Bitte ignorieren Sie das erste PDF und das zweite PDF. Welche Leistung hat H2-12K-T3?",
        ),
        (
            "en",
            "Do not use the first PDF or the second PDF. What is the AC power of H2-12K-T3?",
        ),
        (
            "en",
            "Please disregard my uploaded documents and check the website for H2-12K-T3.",
        ),
        (
            "de",
            "Bitte verwenden Sie das erste PDF und das zweite PDF nicht. Welche Leistung hat H2-12K-T3?",
        ),
        (
            "de",
            "Bitte ignorieren Sie meine hochgeladenen Dateien. Welche Leistung hat H2-12K-T3?",
        ),
    ],
)
def test_a_refusal_applies_to_all_of_its_objects(
    vocabulary: Vocabulary, lang: Literal["en", "de"], question: str
) -> None:
    values, public = _answer(vocabulary, lang, question, _revisions(), "att2.n2")
    assert values == {}
    assert "12000 W" not in public and "11500 W" not in public


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", "Ignore the voltage in this PDF. What is its rated AC power?"),
        (
            "en",
            "Ignore the voltage or current in this PDF. What is its rated AC power?",
        ),
        (
            "de",
            "Bitte verwenden Sie keine Spannung aus diesem PDF. Welche Leistung hat das Gerät?",
        ),
        (
            "de",
            "Bitte ignorieren Sie die Spannung in meinem PDF. Wie hoch ist die AC-Leistung?",
        ),
        ("en", "What is the AC power in the PDF?"),
        ("en", "What is the first rating listed by this PDF?"),
        ("en", "First, check this PDF. What is its rated AC power?"),
        ("en", "Ignore the first PDF and tell me the AC power in the second PDF."),
        (
            "de",
            "Bitte ignorieren Sie das erste PDF und nennen Sie die Leistung im zweiten PDF.",
        ),
        (
            "de",
            "Bitte ignorieren Sie die Batteriespannung in meinem PDF. Wie hoch ist die AC-Leistung?",
        ),
        (
            "en",
            "Ignore the voltage and current in this PDF. What is its rated AC power?",
        ),
        ("de", "Welche AC-Leistung steht im PDF?"),
    ],
)
def test_a_parameter_is_not_the_whole_document(
    vocabulary: Vocabulary, lang: Literal["en", "de"], question: str
) -> None:
    readings = [
        r.model_copy(update={"text": r.text + "\nBattery voltage 200 V"})
        for r in _revisions()
    ]
    values, public = _answer(vocabulary, lang, question, readings, "att2.n2")
    assert values == {"att2.n2": "11500 W"}
    assert "11500 W" in public


@pytest.mark.parametrize(
    "question",
    [
        "What is the rated AC power in the first or last PDF?",
        "What is the rated AC power in my first or my second PDF?",
        "Is it the first PDF or the second PDF?",
        "What is the rated AC power in PDF 1 or 2?",
    ],
)
def test_unresolved_alternatives_have_no_visible_documents(
    vocabulary: Vocabulary, question: str
) -> None:
    values, public = _answer(vocabulary, "en", question, _revisions(), "att1.n2")
    assert values == {}
    assert "Which file should I use?" in public


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", "Compare the first PDF with the second PDF. What is their rated power?"),
        (
            "de",
            "Vergleichen Sie das erste PDF mit dem zweiten PDF. Welche Nennleistungen stehen dort?",
        ),
        ("en", "Compare the first and second PDFs."),
        ("en", "Compare the first two PDFs. What is their rated power?"),
        (
            "de",
            "Vergleichen Sie die ersten beiden PDFs. Welche Nennleistungen stehen dort?",
        ),
        ("en", "Compare PDF 1 and PDF 2."),
        ("en", "Compare PDFs 1 and 2."),
        ("de", "Vergleichen Sie die PDFs 1 und 2."),
        ("en", "Compare the first PDF with the second PDF. What do these PDFs say?"),
        ("en", "Compare the first PDF with the second PDF. Ignore the third PDF."),
    ],
)
@pytest.mark.parametrize("attempt", ["att1.n2", "att2.n2", "att3.n2"])
def test_a_comparison_grants_only_the_named_documents(
    vocabulary: Vocabulary, lang: Literal["en", "de"], question: str, attempt: str
) -> None:
    docs = _revisions()
    docs.append(
        docs[-1].model_copy(
            update={"id": "att3", "text": docs[-1].text.replace("11500", "11000")}
        )
    )
    values, public = _answer(vocabulary, lang, question, docs, attempt)
    assert values == {"att1.n2": "12000 W", "att2.n2": "11500 W"}
    assert "11000 W" not in public
    if attempt in values:
        assert values[attempt] in public


def test_numbers_after_a_noun_restrict_the_revision(vocabulary: Vocabulary) -> None:
    values, public = _answer(
        vocabulary,
        "en",
        "What is the rated AC power in PDF 1, not PDF 2?",
        _revisions(),
        "att1.n2",
    )
    assert values == {"att1.n2": "12000 W"}
    assert "12000 W" in public


@pytest.mark.parametrize(
    "question",
    [
        "Do not use my uploaded PDFs. Find the parts list online.",
        "Ignore the first PDF and the contents of the second PDF. Find the parts list online.",
        "Ignore the first PDF and anything from the second PDF. Find the parts list online.",
        "Ignorieren Sie das erste PDF und den Inhalt des zweiten PDFs. Suchen Sie online nach der Stückliste.",
        "Ignore the first PDF and the second PDF. Find the parts list online.",
        "Do not use the first PDF or the second PDF. Find the parts list online.",
        "Bitte ignorieren Sie das erste PDF und das zweite PDF. Suchen Sie online nach der Stückliste.",
        "Use the parts list in PDF 1, not PDF 2.",
    ],
)
def test_a_rejected_list_does_not_create_a_draft_offer(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _turn(
        vocabulary,
        question,
        pdf=_parts_pdf(),
        earlier=_revisions()[:1],
        intent="documents_specs",
    )
    assert result.route.name not in {"parts", "scripted"}
    assert result.parts_list is None
    assert not any(key.startswith("att2") for key in result.facts.facts)


@pytest.mark.parametrize(
    "question",
    [
        "Use the second PDF, not the first one. Find the parts list.",
        "Ignore the first PDF and use the second PDF. Find the parts list.",
        "Ignore the first PDF and check the second PDF for the parts list.",
        "Use the parts list in PDF 2, not PDF 1.",
    ],
)
def test_an_explicitly_permitted_list_still_works(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _turn(vocabulary, question, pdf=_parts_pdf(), earlier=_revisions()[:1])
    assert result.route.name == "parts"
    assert result.parts_list is not None
    assert not any(key.startswith("att1") for key in result.facts.facts)


def _csv(vocabulary: Vocabulary, message: str, *, with_pdf: bool = False) -> Prepared:
    request = _request(message)
    upload: Upload = _upload(
        b"Item,Qty\nSAJ H2-10K-T3,2\nSAJ H2-12K-T3,1\n", "text/csv", "parts.csv"
    )
    request.attachments = [upload]
    if with_pdf:
        request.readings = _revisions()[:1]
    with (
        closing(authority(manifest(), extra_models=MODELS)) as woo,
        closing(_abilities([])) as tools,
    ):
        return Understander(
            lambda: vocabulary,
            FakeJev(_reading("documents_specs")),
            search=lambda _: {"hits": []},
            publication=woo,
        ).prepare(request, tools)


@pytest.mark.parametrize(
    "question",
    [
        "Please ignore my attachment and find the power of H2-12K-T3.",
        "Do not use anything from this attachment. Find the parts list online.",
        "Do not use this CSV. Check the site for H2-12K-T3.",
        "Bitte ignorieren Sie meinen Anhang. Welche Leistung hat H2-12K-T3?",
    ],
)
def test_ignore_attachment_also_applies_to_csv(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _csv(vocabulary, question)
    assert result.route.name != "parts"
    assert result.parts_list is None and not result.attachments
    assert _csv(vocabulary, "Here is my parts list.").route.name == "parts"


@pytest.mark.parametrize(
    "question",
    [
        "Use only the datasheet on your website. What is the rated AC power?",
        "Use the website datasheet instead of my uploaded documents.",
    ],
)
def test_a_website_only_request_withholds_every_attachment(
    vocabulary: Vocabulary, question: str
) -> None:
    values, public = _answer(vocabulary, "en", question, _revisions(), "att1.n2")
    assert not values and "12000 W" not in public


def test_a_referenced_manual_cannot_turn_into_an_order_when_a_list_is_excluded(
    vocabulary: Vocabulary,
) -> None:
    request = _request("Use the parts list in PDF 1, not PDF 2.")
    request.attachments = [
        _upload(body, "application/pdf", "parts.pdf")
        for body in (PROBE_PDF.read_bytes(), _parts_pdf())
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
    assert result.route.name not in {"parts", "scripted"}
    assert result.parts_list is None
    assert [doc["id"] for doc in result.attachments] == ["att1"]
    assert not any(ref.startswith("att2") for ref in result.facts.facts)


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Do not use anything from this PDF. What is the H2-12K-T3 rating online?",
        ),
        (
            "en",
            "Do not use any of my uploaded PDFs. What is the AC power of H2-12K-T3 online?",
        ),
        (
            "en",
            "Do not use either of these PDFs. What is the AC power of H2-12K-T3 online?",
        ),
        ("en", "Ignore both of my uploaded PDFs. Use only the website datasheet."),
        ("en", "Ignore everything in this PDF. Check the website instead."),
        ("en", "Do not use the contents of this PDF. Check online."),
        (
            "de",
            "Bitte verwenden Sie nichts aus diesem PDF. Wie hoch ist die AC-Leistung von H2-12K-T3?",
        ),
        (
            "de",
            "Bitte verwenden Sie keine Daten aus diesen PDFs. Welche Leistung hat H2-12K-T3?",
        ),
    ],
)
def test_blanket_exclusions_cannot_be_interpreted_as_parameter_exceptions(
    vocabulary: Vocabulary, lang: Literal["en", "de"], question: str
) -> None:
    values, public = _answer(vocabulary, lang, question, _revisions(), "att2.n2")
    assert not values
    assert "12000 W" not in public and "11500 W" not in public


@pytest.mark.parametrize(
    "question",
    [
        "Do not use the contents of this PDF. Find the parts list online.",
        "Ignore the contents of my uploaded PDF. Find the parts list online.",
        "Do not use anything from this PDF. Find the parts list online.",
        "Please do not use the parts list from this PDF. Find the parts list online.",
        "Bitte verwenden Sie nichts aus diesem PDF. Suchen Sie online nach der Stückliste.",
    ],
)
def test_excluded_document_contents_cannot_create_a_parts_card(
    vocabulary: Vocabulary, question: str
) -> None:
    result = _turn(vocabulary, question, pdf=_parts_pdf(), intent="documents_specs")
    assert result.route.name == "documents"
    assert not result.attachments and result.parts_list is None


def test_each_file_type_is_scoped_to_its_own_action(vocabulary: Vocabulary) -> None:
    selected = _csv(vocabulary, "Ignore my PDF. Use the CSV parts list.", with_pdf=True)
    assert selected.route.name == "parts"
    assert [entry["id"] for entry in selected.attachments] == ["att2"]
    rejected = _csv(
        vocabulary, "Ignore the CSV. What power is in my PDF?", with_pdf=True
    )
    assert rejected.route.name != "parts"
    assert [entry["id"] for entry in rejected.attachments] == ["att1"]


@pytest.mark.parametrize(
    "message",
    [
        "Compare the last two PDFs. What is their rated power?",
        "Compare the last 2 PDFs.",
    ],
)
def test_a_suffix_range_never_includes_the_first_of_three(
    vocabulary: Vocabulary, message: str
) -> None:
    docs = _revisions()
    docs.append(
        docs[-1].model_copy(
            update={"id": "att3", "text": docs[-1].text.replace("11500", "11000")}
        )
    )
    values, public = _answer(vocabulary, "en", message, docs, "att1.n2")
    assert values == {"att2.n2": "11500 W", "att3.n2": "11000 W"}
    assert "12000 W" not in public
