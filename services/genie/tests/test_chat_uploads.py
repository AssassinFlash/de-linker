"""Exercise uploads on the signed public stream, without a provider or a remote catalogue."""

import base64
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient
from test_attachments import See, _photo
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp
from test_pdf_cover_visibility import _pdf
from test_upload_columns import DATASHEET, QUESTION

import linker_genie.app as service
from linker_genie.lexicon import Entry, Vocabulary, normalize


@pytest.fixture(autouse=True)
def uploads(wp: WP, monkeypatch: pytest.MonkeyPatch) -> See:
    words = Vocabulary()
    for i, model in enumerate(("H2-10K-T3", "H2-12K-T3")):
        wp.rows[i].update(model=model, title="SAJ " + model)
        wp.manifest["products"][i]["model"] = model
        words.add(normalize(model), Entry("model", model, model, frozenset([i + 1])))

    class Catalog:
        def get(self, permission: Any) -> Vocabulary:
            return words

    see = See()
    monkeypatch.setattr(service.app.state.runtime, "_vocabulary", Catalog())
    monkeypatch.setattr(service.app.state.runtime, "vision", lambda: see)
    return see


def send(
    wp: WP,
    text: str,
    *,
    pdf: bool = False,
    csv: bool = False,
    photo: bool = False,
    language: str = "en",
) -> str:
    body = ask(text, f"message-{len(wp.commits)}")
    encoded = ""
    if pdf or photo or csv:
        if csv:
            mime, name, data = "text/csv", "list.csv", b"Model,Quantity\nH2-10K-T3,22\n"
        elif pdf:
            mime, name, data = "application/pdf", "file.pdf", DATASHEET.read_bytes()
        else:
            mime, name, data = "image/jpeg", "file.jpg", _photo(48, 48)
        encoded = base64.b64encode(data).decode()
        body["messages"][0]["parts"].append(
            {
                "type": "file",
                "mediaType": mime,
                "filename": name,
                "url": f"data:{mime};base64,{encoded}",
            }
        )
    resp = TestClient(service.app).post(
        URL, json=body, headers=headers(locale=language)
    )
    stream = events(resp)
    assert stream[-1]["type"] == "finish", stream
    if encoded:
        assert encoded not in resp.text
    wp.context["readings"].extend(wp.commits[-1]["readings"])
    return "".join(e["delta"] for e in stream if e["type"] == "text-delta")


def test_pdf_question_uses_requested_column_not_the_provider_model(wp: WP) -> None:
    answer = send(wp, QUESTION, pdf=True)
    [reading] = wp.commits[-1]["readings"]
    assert reading["model"] == "H2-10K-T3"
    assert "20000" in reading["text"] and "24000" not in reading["text"]
    assert "20000 Wp" in answer and "page 2" in answer and "24000" not in answer
    assert not any(part["type"].startswith("tool-") for part in wp.history[-1]["parts"])


def test_second_document_takes_precedence_over_earlier_column(wp: WP) -> None:
    send(wp, QUESTION, pdf=True)
    answer = send(
        wp,
        "Welche maximale PV-Leistung hat H2-12K-T3 laut diesem Datenblatt?",
        pdf=True,
        language="de",
    )
    assert "24000 Wp" in answer and "Seite 2" in answer and "20000" not in answer
    assert wp.commits[-1]["readings"][0]["id"] == "att2"
    follow = send(wp, "What is the rated AC power in this PDF?")
    assert "12000 W" in follow and "10000" not in follow


def test_list_a_rating_is_a_question_about_the_datasheet(wp: WP) -> None:
    answer = send(
        wp,
        "Please list the rated AC power of H2-10K-T3 in this datasheet.",
        pdf=True,
    )
    assert "10000 W" in answer and "page 2" in answer
    assert not any(part["type"].startswith("tool-") for part in wp.history[-1]["parts"])


def test_unnamed_datasheet_is_not_a_parts_order(wp: WP) -> None:
    answer = send(wp, "What is the maximum PV array power in this PDF?", pdf=True)
    assert "model" in answer.lower() and "20000" not in answer
    assert not any(part["type"].startswith("tool-") for part in wp.history[-1]["parts"])


def test_photo_confirms_one_exact_product_without_a_parts_list(
    wp: WP, uploads: See
) -> None:
    answer = send(wp, "", photo=True)
    assert len(uploads.shown) == 1 and "H2-10K-T3" in answer
    [tool] = [p for p in wp.history[-1]["parts"] if p["type"].startswith("tool-")]
    assert tool["type"] == "tool-search_ci_products"
    assert tool["input"] == {"product_id": 1}


def test_unreadable_photo_asks_for_the_model_without_reusing_a_file(
    wp: WP, uploads: See
) -> None:
    send(wp, QUESTION, pdf=True)
    uploads.answer = {"kind": "nameplate", "model": None}
    answer = send(wp, "", photo=True)
    assert "model" in answer.lower() and "H2-" not in answer
    assert not any(part["type"].startswith("tool-") for part in wp.history[-1]["parts"])


def test_german_common_dc_rating_is_not_assigned_to_a_specific_product(wp: WP) -> None:
    answer = send(
        wp,
        "Wie hoch ist laut diesem Datenblatt die maximale DC-Spannung?",
        pdf=True,
        language="de",
    )
    assert "1000 V" in answer and "Seite 2" in answer
    assert "H2-" not in answer and "20000" not in answer
    assert not any(part["type"].startswith("tool-") for part in wp.history[-1]["parts"])


def test_parts_quantity_is_preserved_and_does_not_redirect_the_next_pdf(wp: WP) -> None:
    send(wp, "Check these parts", csv=True)
    [tool] = [p for p in wp.history[-1]["parts"] if p["type"].startswith("tool-")]
    assert tool["type"] == "tool-match_bom_or_nameplate"
    assert tool["output"]["items"][0]["draft_action_payload"] == {
        "product_id": 1,
        "quantity": 22,
    }
    assert "20000 Wp" in send(wp, QUESTION, pdf=True)


@pytest.mark.parametrize(
    "unit,second,valid",
    [
        ("V", "1000", True),
        ("V", "1100", False),
        ("V", "", False),
        ("A", "1000", False),
        ("Wp", "1000", False),
    ],
)
def test_common_voltage_requires_matching_units_and_every_column(
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
    unit: str,
    second: str,
    valid: bool,
) -> None:
    pdf = _pdf(
        tmp_path,
        "1 w 30 600 m 375 600 l S 30 620 m 375 620 l S 30 640 m 375 640 l S "
        "30 600 m 30 640 l S 150 600 m 150 640 l S 375 600 m 375 640 l S "
        "225 600 m 225 640 l S "
        "BT /F1 9 Tf 35 627 Td (MODEL) Tj ET BT /F1 9 Tf 155 627 Td (H2-10K-T3) Tj ET "
        "BT /F1 9 Tf 230 627 Td (H2-12K-T3) Tj ET "
        f"BT /F1 9 Tf 35 607 Td (Max. DC voltage [{unit}]) Tj ET "
        f"BT /F1 9 Tf 155 607 Td (1000) Tj ET BT /F1 9 Tf 230 607 Td ({second}) Tj ET",
    )
    monkeypatch.setitem(globals(), "DATASHEET", pdf)
    answer = send(wp, "What is the maximum DC voltage in this datasheet?", pdf=True)
    if valid:
        assert "1000 V" in answer and "page 1" in answer.lower()
    else:
        assert "1000" not in answer and "1100" not in answer
