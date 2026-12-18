"""Pasted spreadsheet quantities reach the same review card as uploaded files."""

import pytest

from linker_genie import parts
from linker_genie.lexicon import Vocabulary
from linker_genie.schema import PartsBlock, TextBlock, TurnMessage


def _review(
    vocabulary: Vocabulary, *messages: str, locale: str = "en"
) -> tuple[str, PartsBlock]:
    history = [TurnMessage(role="user", content=text) for text in messages]
    source = parts.find(history, [], [], vocabulary)
    assert source is not None
    output, card = parts.answer(parts.build(source, history, vocabulary), locale)
    assert isinstance(output.blocks[0], TextBlock)
    return output.blocks[0].text, card


def test_empty_count_in_a_pasted_price_list_is_confirmed_row_by_row(
    vocabulary: Vocabulary,
) -> None:
    text = (
        "Parts list:\nModel\tQuantity\tPrice\n"
        "GoodWe GW10K-ETA-G20\t\t1350\nSAJ H2-10K-T3\t\t1200"
    )
    reply, card = _review(vocabulary, text)
    assert card.add is None and card.ask_line == 1 and "Row 1" in reply
    assert [row.quantity for row in card.rows] == [0, 0]
    reply, card = _review(vocabulary, text, "Row 1: 3")
    assert card.add is None and card.ask_line == 2 and "Row 2" in reply
    _, card = _review(vocabulary, text, "Row 1: 3", "Row 2: 8")
    assert card.add and [(i.product_id, i.quantity) for i in card.add.items] == [
        (3556, 3),
        (4107, 8),
    ]


def test_german_clipboard_can_start_with_the_heading(vocabulary: Vocabulary) -> None:
    text = "Modell\tMenge\tPreis\nSAJ H2-10K-T3\t\t1350\nSAJ BU2-5.0-HV1\t\t1200"
    reply, card = _review(vocabulary, text, locale="de")
    assert card.add is None and card.ask_line == 1 and "Zeile 1" in reply
    reply, card = _review(vocabulary, text, "Zeile 1: 8", locale="de")
    assert card.add is None and card.ask_line == 2 and "Zeile 2" in reply
    _, card = _review(vocabulary, text, "Zeile 1: 8", "Zeile 2: 14", locale="de")
    assert card.add and [i.quantity for i in card.add.items] == [8, 14]


@pytest.mark.parametrize(
    "table",
    [
        "Model\tQuantity\nSAJ H2-10K-T3\t\nSAJ H2-12K-T3\t",
        "Stückliste:\nMenge\tModell\tPreis\n\tSAJ H2-10K-T3\t1350\n8\tSAJ H2-12K-T3\t1200",
        "Model\tPrice\nSAJ H2-10K-T3\t1350",
        "Parts list:\nModel\tQuantity\nSAJ H2-10K-T3",
    ],
)
def test_quantity_is_missing_even_when_a_price_is_present(
    vocabulary: Vocabulary, table: str
) -> None:
    _, card = _review(vocabulary, table)
    assert card.add is None and card.ask_line == 1
    assert card.rows[0].text == "SAJ H2-10K-T3" and card.rows[0].quantity == 0


def test_declared_count_wins_over_line_number_and_price(vocabulary: Vocabulary) -> None:
    text = (
        "Pos.;Modell;Menge (Stk.);Preis\n"
        "1;SAJ H2-10K-T3;8;1350\n2;SAJ H2-12K-T3;14;1200"
    )
    _, card = _review(vocabulary, text)
    assert card.add and [i.quantity for i in card.add.items] == [8, 14]


def test_price_column_cannot_supply_a_count_on_either_input_path(
    vocabulary: Vocabulary,
) -> None:
    cells = [["Modell", "Einzelpreis (EUR)"], ["SAJ H2-10K-T3", "1350"]]
    text = "Stückliste:\n" + "\n".join("\t".join(row) for row in cells)
    _, card = _review(vocabulary, text, locale="de")
    assert card.add is None and card.ask_line == 1
    assert parts.parse_table(cells) == [parts.Parsed("SAJ H2-10K-T3", 0)]
