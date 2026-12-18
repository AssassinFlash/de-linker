"""Read every ordered Excel tab and keep one reviewable attachment across turns."""

import base64
import io
import zipfile
from xml.sax.saxutils import escape

import pytest
from fastapi.testclient import TestClient
from test_attachments import See
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp
from test_chat_uploads import uploads as uploads

import linker_genie.app as service
from linker_genie import attachments, parts
from linker_genie.lexicon import Vocabulary
from linker_genie.schema import AttachmentReading, TurnMessage, Upload

_MAIN = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
_REL = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
_PACKAGE = "http://schemas.openxmlformats.org/package/2006/relationships"
_INVERTERS = [["Model", "Quantity"], ["H2-10K-T3", "8"]]
_BATTERIES = [["Artikel", "Menge"], ["US5000", "14"]]


def _sheet(rows: list[list[str]]) -> str:
    content = "".join(
        "<row>"
        + "".join(
            f'<c t="inlineStr"><is><t>{escape(cell)}</t></is></c>' for cell in row
        )
        + "</row>"
        for row in rows
    )
    return f'<worksheet xmlns="{_MAIN}"><sheetData>{content}</sheetData></worksheet>'


def _book(*tabs: str, hidden: int = 0) -> Upload:
    pages = []
    links: list[str] = []
    data = io.BytesIO()
    with zipfile.ZipFile(data, "w", zipfile.ZIP_DEFLATED) as book:
        for i, tab in enumerate(tabs, 1):
            # Neither the sheet numbers nor the relationship order give tab order.
            target = f"worksheets/sheet{len(tabs) - i + 1}.xml"
            book.writestr("xl/" + target, tab)
            if i == 2:
                target = "/xl/" + target
            state = 'state="hidden"' if hidden == i else ""
            pages.append(f'<sheet name="List{i}" sheetId="{i}" r:id="r{i}" {state}/>')
            links.insert(
                0,
                f'<Relationship Id="r{i}" Type="{_REL}/worksheet" Target="{target}"/>',
            )
        book.writestr(
            "xl/workbook.xml",
            f'<workbook xmlns="{_MAIN}" xmlns:r="{_REL}"><sheets>{"".join(pages)}</sheets></workbook>',
        )
        book.writestr(
            "xl/_rels/workbook.xml.rels",
            f'<Relationships xmlns="{_PACKAGE}">{"".join(links)}</Relationships>',
        )
    return Upload(
        name="parts.xlsx",
        type="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        data=base64.b64encode(data.getvalue()).decode(),
    )


@pytest.mark.parametrize("reverse", [False, True])
def test_two_tabs_survive_upload_and_history_in_tab_order(
    vocabulary: Vocabulary, reverse: bool
) -> None:
    tabs = [_sheet(_INVERTERS), _sheet(_BATTERIES)]
    expected = [("H2-10K-T3", 8), ("US5000", 14)]
    if reverse:
        tabs.reverse()
        expected.reverse()
    [reading] = attachments.read([_book(*tabs)], [], None)
    assert reading.failed is None and not reading.truncated
    saved = AttachmentReading.model_validate_json(reading.model_dump_json())
    message = TurnMessage(role="user", content="[parts.xlsx]")
    for fresh, previous in (([reading], []), ([], [saved])):
        messages = [message]
        if previous:
            messages.append(TurnMessage(role="user", content="Show my list"))
        source = parts.find(messages, fresh, previous, vocabulary)
        assert source and not source.unreadable and not source.truncated
        assert [(row.text, row.quantity) for row in source.parsed] == expected


@pytest.mark.parametrize(
    "upload",
    [
        _book(_sheet(_INVERTERS), _sheet(_BATTERIES), hidden=2),
        _book(
            _sheet(_INVERTERS), _sheet(_BATTERIES).replace("<row>", '<row hidden="1">')
        ),
        _book(
            _sheet(_INVERTERS),
            _sheet(_BATTERIES).replace(
                "<sheetData>",
                '<cols><col min="1" max="2" hidden="1"/></cols><sheetData>',
            ),
        ),
        _book(_sheet(_INVERTERS), "<worksheet>"),
        _book(_sheet(_INVERTERS), _sheet([["Artikel", "Menge"], ["", "14"]])),
        _book(_sheet(_INVERTERS), _sheet([*_BATTERIES, ["", "9"]])),
    ],
    ids=[
        "hidden tab",
        "hidden rows",
        "hidden columns",
        "corrupt sheet",
        "missing model",
        "partial tab",
    ],
)
def test_incomplete_workbook_cannot_offer_the_first_tab_alone(
    vocabulary: Vocabulary, upload: Upload
) -> None:
    [reading] = attachments.read([upload], [], None)
    assert reading.failed == "unreadable_list"
    messages = [TurnMessage(role="user", content="[parts.xlsx]")]
    source = parts.find(messages, [reading], [], vocabulary)
    assert source and source.unreadable
    assert parts.build(source, messages, vocabulary).add is None


def test_all_tabs_and_csv_restore_global_line_numbers_and_one_cart(
    vocabulary: Vocabulary,
) -> None:
    book = _book(
        _sheet(_INVERTERS),
        _sheet([["", " "]]),
        _sheet([["Menge", "Artikel"], ["", "H2-12K-T3"]]),
    )
    csv = Upload(
        type="text/csv",
        name="more.csv",
        data=base64.b64encode(b"Model,Qty\nH2-10K-T3,5").decode(),
    )
    readings = attachments.read([book, csv], [], None)
    messages = [TurnMessage(role="user", content="[parts.xlsx]\n[more.csv]")]
    source = parts.find(messages, readings, [], vocabulary)
    assert source and not source.unreadable
    result = parts.build(source, messages, vocabulary)
    assert result.ask_line == 2 and result.add is None
    messages.append(TurnMessage(role="user", content="Zeile 2: 14"))
    restored = parts.find(messages, [], readings, vocabulary)
    assert restored
    cart = parts.build(restored, messages, vocabulary).add
    assert cart and [(i.product_id, i.quantity) for i in cart.items] == [
        (4107, 13),
        (4108, 14),
    ]


@pytest.mark.parametrize("limit", [2, 3, 4])
def test_all_tabs_share_the_original_row_cap(
    limit: int, monkeypatch: pytest.MonkeyPatch, vocabulary: Vocabulary
) -> None:
    monkeypatch.setattr(parts, "MAX_ROWS", limit)
    upload = _book(
        _sheet(_INVERTERS), _sheet([["Menge", "Artikel"], ["14", "H2-12K-T3"]])
    )
    [reading] = attachments.read([upload], [], None)
    assert reading.truncated is (limit < 4)
    messages = [TurnMessage(role="user", content="[parts.xlsx]")]
    source = parts.find(messages, [reading], [], vocabulary)
    assert source and not source.unreadable and source.truncated is (limit < 4)
    assert source.parsed[0].quantity == 8
    assert (parts.build(source, messages, vocabulary).add is None) is (limit < 4)


def test_all_worksheets_share_one_extraction_budget() -> None:
    padding = " " * (parts.MAX_XLSX_ENTRY // 2)
    upload = _book(_sheet(_INVERTERS) + padding, _sheet(_BATTERIES) + padding)
    [reading] = attachments.read([upload], [], None)
    assert reading.failed == "unreadable_list"


@pytest.mark.parametrize("hidden", [0, 2])
def test_public_stream_offers_both_models_or_no_draft(
    wp: WP, uploads: See, hidden: int
) -> None:
    file = _book(
        _sheet(_INVERTERS),
        _sheet([["Menge", "Artikel"], ["14", "H2-12K-T3"]]),
        hidden=hidden,
    )
    body = ask("Please check this parts list")
    body["messages"][0]["parts"].append(
        {
            "type": "file",
            "filename": file.name,
            "mediaType": file.type,
            "url": f"data:{file.type};base64,{file.data}",
        }
    )
    response = TestClient(service.app).post(URL, json=body, headers=headers())
    assert events(response)[-1]["type"] == "finish"
    [tool] = [p for p in wp.history[-1]["parts"] if p["type"].startswith("tool-")]
    assert tool["type"] == "tool-match_bom_or_nameplate"
    output = tool["output"]
    assert output["truncated"] is bool(hidden)
    if hidden:
        assert not output["items"] and output["unmatched"] == ["parts.xlsx"]
    else:
        assert [item["draft_action_payload"] for item in output["items"]] == [
            {"product_id": 1, "quantity": 8},
            {"product_id": 2, "quantity": 14},
        ]
