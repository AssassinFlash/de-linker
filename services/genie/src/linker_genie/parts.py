"""A customer's parts list becomes products: pasted, uploaded or photographed (#251).

docs/specs/13-genie.md goal 2: "零件清单 → 产品：粘贴、上传表格或拍照的清单逐行匹配，
有疑问逐条问，一次填进 Lösungsentwurf". The list is resolved before
the shell: it finds the list in the turn (a pasted message, a CSV or Excel file read
through the #236 attachment channel, or a photo's transcription), parses each row
deterministically, matches it against the product vocabulary of #233 (`lexicon.py`),
and marks every row:

- `matched`: the row names one of our products (brand, model, SKU or family);
- `uncertain`: the row names a brand, a family or a category but not one product,
  or names several: the customer answers the first such row, one at a time;
- `missing`: nothing in the row is one of our products (the customer's brand or
  model is not in our range);
- `skipped`: the customer set an uncertain row aside.

The list is never stored as a list: the source text stays where it already lives
(a pasted message in the thread, or the attachment reading the proxy keeps with the
conversation, #236), and the customer's answers are ordinary messages after it. Every
turn rebuilds the same rows from those two, so a reload loses nothing and no new
state is written.

The model does not take part: the answer and the card are code's (like a request for
a person, contact.py), so a row count, a product or a quantity can never be a model's
invention, and `parts` turns record provider "service".

Copy: docs/acceptance/2026-10-19/251/copy-review.md.
"""

from __future__ import annotations

import re
from typing import Literal

from linker_genie import parts_input
from linker_genie.lexicon import Vocabulary
from linker_genie.parts_cards import (
    COUNT_WORDS,
    card_quantities,
    previous_card_selection,
)
from linker_genie.parts_input import (
    MAX_QUANTITY,
    MAX_ROWS,
    Parsed,
    _quantity,
    has_rating,
)
from linker_genie.parts_matching import (
    MAX_OPTIONS,
    PartsList,
    Row,
    Source,
    _fits,
    _model_ids,
    _row_number,
    asks_phase,
    build,
    skip,
)
from linker_genie.parts_sheet import (
    MAX_XLSX_ENTRY,
    XLSX_TYPE,
    rows_of,
)
from linker_genie.schema import (
    AttachmentReading,
    PartsBlock,
    PartsRow,
    TextBlock,
    TurnMessage,
    TurnOutput,
)
from linker_genie.source_models import model_pattern

__all__ = [
    "COUNT_WORDS",
    "MAX_OPTIONS",
    "MAX_QUANTITY",
    "MAX_ROWS",
    "MAX_XLSX_ENTRY",
    "Parsed",
    "PartsList",
    "Row",
    "Source",
    "XLSX_TYPE",
    "answer",
    "build",
    "card_quantities",
    "find",
    "has_rating",
    "looks_like_list",
    "parse_table",
    "parse_text",
    "previous_card_selection",
    "rows_of",
    "rows_of_reading",
    "rows_truncated",
    "skip",
]


# A list word, EN and DE: it lets a pasted list without quantities through (the
# rows themselves still have to name products). "Order"/"quote" are here because a
# customer pastes a list with "please quote these"; the row count decides the shape,
# never the word alone.
_LIST_WORDS = re.compile(
    r"\b(?:parts?[ -]list|list|bill of materials|st(?:ü|ue)ckliste|teileliste|"
    r"materialliste|liste|these|them|add|order|quote|angebot|anfrage|best(?:e|ä)llen|"
    r"hinzuf(?:ü|ue)gen|entwurf|l(?:ö|oe)sungsentwurf)\b",
    re.IGNORECASE,
)
# A noun that names a list, for a fresh photo/document: "here is my parts list".
# The add/quote/order words above only help a *pasted* list be recognised; they
# do not make a datasheet photo a list, and they do not continue an earlier list
# (see `_continues`).
_LIST_NOUNS = re.compile(
    r"\b(?:parts?[ -]list|list|bill of materials|st(?:ü|ue)ckliste|teileliste|"
    r"materialliste|liste)\b",
    re.IGNORECASE,
)
# A request to add the list to the draft, which continues an earlier list after
# all its rows are settled. It needs both a verb and a target: "quote these" is
# an inquiry, not an add.
_ADD_VERB = re.compile(
    r"\b(?:add|adds|adding|added|put|take|"
    r"hinzuf(?:ü|ue)gen|hinzugef(?:ü|ue)gt|f(?:ü|ue)gen|"
    r"(?:ü|ue)bernehmen|aufnehmen)\b",
    re.IGNORECASE,
)
_ADD_TARGET = re.compile(
    r"\b(?:draft|list|them|these|it|entwurf|liste|sie|diese|"
    r"l(?:ö|oe)sungsentwurf)\b",
    re.IGNORECASE,
)


def parse_text(text: str) -> list[Parsed]:
    return parts_input.parse_text(text, MAX_ROWS)


def parse_table(rows: list[list[str]]) -> list[Parsed]:
    return parts_input.parse_table(rows, MAX_ROWS)


def rows_truncated(source: str | list[list[str]], rows: list[Parsed]) -> bool:
    """Whether the source held more rows than MAX_ROWS (the card says so)."""
    count = (
        len(source)
        if isinstance(source, list)
        else len([line for line in source.splitlines() if line.strip()])
    )
    return count > MAX_ROWS and len(rows) >= MAX_ROWS


def find(
    messages: list[TurnMessage],
    fresh: list[AttachmentReading],
    readings: list[AttachmentReading],
    vocabulary: Vocabulary | None,
    supplied_models: tuple[str, ...] = (),
) -> Source | None:
    """The list this turn is working on, None when the turn is no list turn.

    A CSV or Excel reading of this turn is a list by itself (its file was picked
    as one). A photo or PDF is read as a list when the customer's message names a
    list or the transcription parses as one. A pasted list in the latest message
    wins over an earlier file when both exist.

    An earlier list is continued only on a confirmation (`Row N: …`, a short
    model that fits the open row) or a "skip"/"add to the draft" request; after
    the list is settled a datasheet or model question goes to the model, and an
    unrelated short message does not settle an open row.
    """
    if vocabulary is None:
        # Without the product words a row cannot be called ours; the turn log
        # names the reason (understand.py) and the list is left to the model.
        return None
    latest = messages[-1].content if messages else ""
    list_noun = bool(_LIST_NOUNS.search(latest))
    candidates: list[Source] = []
    for reading in fresh:
        if reading.failed:
            continue
        if reading.kind == "list":
            rows = parse_table(rows_of_reading(reading))
            since = len(messages) - 1
            candidates.append(
                Source("table", tuple(rows), since, reading.id, reading.truncated)
            )
        elif reading.kind in ("document", "photo") and (
            list_noun or ("?" not in latest and _photo_list(reading, vocabulary))
        ):
            text = "\n".join(
                line
                for line in reading.text.splitlines()
                if not line.startswith(("--- page ", "--- pages not read:"))
            )
            rows = parse_text(text)
            if len(rows) >= 2:
                since = len(messages) - 1
                candidates.append(
                    Source(
                        "photo",
                        tuple(rows),
                        since,
                        reading.id,
                        rows_truncated(text, rows),
                    )
                )
    if not candidates:
        for reading in reversed(readings):
            if reading.failed or reading.kind != "list":
                continue
            rows = parse_table(rows_of_reading(reading))
            if rows:
                source = Source(
                    "table",
                    tuple(rows),
                    _carried_at(messages, reading),
                    reading.id,
                    reading.truncated,
                )
                if _continues(source, messages, vocabulary):
                    candidates.append(source)
            break
    if candidates:
        return candidates[-1]
    if not messages or not messages[-1].role == "user":
        return None
    if looks_like_list(latest, vocabulary, supplied_models):
        return _pasted(latest, len(messages) - 1, vocabulary)
    for index in range(len(messages) - 1, -1, -1):
        if messages[index].role != "user" or not looks_like_list(
            messages[index].content, vocabulary
        ):
            continue
        source = _pasted(messages[index].content, index, vocabulary)
        return source if _continues(source, messages, vocabulary) else None
    return None


def _pasted(text: str, since: int, vocabulary: Vocabulary) -> Source:
    """Separate the customer's closing question before applying the order row cap."""
    lines = [line.strip() for line in text.splitlines() if line.strip()]
    question = len(lines) > 1 and asks_phase(lines[-1])
    if question:
        tail = lines.pop()
        split = re.split(r"\s+[—–-]\s+|[;:，]\s*|,\s+", tail, maxsplit=1)
        if (
            len(split) == 2
            and asks_phase(split[1])
            and (
                _quantity(split[0]) is not None
                or _product_words(split[0], vocabulary)
                or re.search(r"\d", split[0])
            )
        ):
            lines.append(split[0])
        elif (
            _quantity(tail) is not None
            or _model_ids(tail, vocabulary)
            or re.search(
                r"\b(?:[A-Za-z0-9]+-){2,}[A-Za-z0-9]+|\b(?:[x×]\s*\d+|\d+\s*[x×])\b",
                tail,
                re.I,
            )
        ):
            # Preserve the line for confirmation when the boundary is unclear.
            lines.append(tail)
    if (
        lines[0].endswith(":")
        and _LIST_NOUNS.search(lines[0])
        and not _product_words(lines[0], vocabulary)
        and not re.search(r"\d", lines[0])
    ):
        lines.pop(0)
    text = "\n".join(lines)
    parsed = parse_text(text)
    return Source(
        "text",
        tuple(parsed),
        since,
        truncated=rows_truncated(text, parsed),
        phase_question=question,
    )


def _continues(
    source: Source, messages: list[TurnMessage], vocabulary: Vocabulary
) -> bool:
    """Whether the latest message continues this earlier list (module docstring)."""
    latest = messages[-1].content if messages else ""
    if not latest.strip():
        return False
    listing = _LIST_NOUNS.search(latest)
    if listing and re.search(
        r"\b(?:show(?: me)?|reopen|zeig(?:en|e)?(?: Sie)?(?: mir)?|öffnen(?: Sie)?)\s+"
        r"(?:(?:my|the|that|meine|unsere|die)\s+)?$",
        latest[: listing.start()],
        re.I,
    ):
        return True
    if _row_number(latest) is not None or skip(latest):
        return True
    if _add_request(latest):
        return True
    ids = _model_ids(latest, vocabulary)
    if len(ids) != 1 or len(latest.split()) > 8 or "?" in latest:
        return False
    # A model name settles the open row only if it fits it: an unrelated short
    # message between chip answers is a normal turn.
    before = build(source, list(messages[:-1]), vocabulary)
    row = next((row for row in before.rows if row.status == "uncertain"), None)
    return row is not None and _fits(row, next(iter(ids)), vocabulary)


def _add_request(text: str) -> bool:
    return bool(_ADD_VERB.search(text) and _ADD_TARGET.search(text))


def _photo_list(reading: AttachmentReading, vocabulary: Vocabulary) -> bool:
    """A photo whose transcription is a list: two or more rows, each a product.

    A photo opened through the card's list suggestion may arrive with no text
    ("Attached: IMG_0001.jpg"): the transcription is the only clue. A datasheet
    PDF is excluded by its name (a photo is re-encoded to .jpg, #236), so a
    document's product table is not taken for a customer's list.
    """
    if reading.name.lower().endswith(".pdf"):
        return False
    rows = parse_text(reading.text)
    return (
        len(rows) >= 2
        and sum(1 for row in rows if _product_words(row.text, vocabulary)) >= 2
    )


def rows_of_reading(reading: AttachmentReading) -> list[list[str]]:
    """A CSV/Excel reading's table: its text is tab-separated rows (attachments.py)."""
    rows: list[list[str]] = []
    for line in reading.text.splitlines():
        if line.startswith("[") and line.endswith("]"):
            continue
        rows.append(line.split("\t"))
    return rows


def _carried_at(messages: list[TurnMessage], reading: AttachmentReading) -> int:
    """The index of the message that carried a file ("Attached: <name>"), else 0."""
    for index in range(len(messages) - 1, -1, -1):
        if messages[index].role == "user" and reading.name in messages[index].content:
            return index
    return 0


def looks_like_list(
    text: str, vocabulary: Vocabulary, supplied_models: tuple[str, ...] = ()
) -> bool:
    """Whether a pasted message is a parts list, not a question about products.

    Two product-bearing lines (or one line that states a quantity and names a
    product) make a list; a question with two models on one line does not. A list
    word lets rows without quantities through, but the rows still have to name
    products.
    """
    if re.search(
        r"\b(?:compare|comparing|comparison|vergleich\w*|unterschied\w*)\b", text, re.I
    ):
        return False
    lines = [line.strip() for line in text.splitlines() if line.strip()]
    if not lines:
        return False
    labels = [model_pattern(label) for label in supplied_models]
    product_lines = sum(
        1
        for line in lines
        if _product_words(line, vocabulary)
        or any(label.search(line) for label in labels)
    )
    quantities = sum(1 for line in lines if _quantity(line) is not None)
    if len(lines) >= 2 and product_lines >= 2:
        return quantities >= 1 or bool(_LIST_WORDS.search(text))
    if len(lines) == 1 and product_lines == 1 and quantities == 1:
        return True
    return False


def _product_words(line: str, vocabulary: Vocabulary) -> bool:
    return any(
        match.kind in ("brand", "series", "model", "category")
        for match in vocabulary.match(line)
    )


# ---------------------------------------------------------------------------
# Matching: a row's words against the product vocabulary (#233), the same rules


# ---------------------------------------------------------------------------
# The turn: a code-written sentence and the card the shell renders

# Functional UI text: the service writes this turn, so the wording is fixed here
# and reviewed in docs/acceptance/2026-10-19/251/copy-review.md.
SUMMARY = {
    "en": {
        "lead": "I checked your list: {matched} of {total} lines match our products.",
        "lead_one": "I checked your list: one of {total} lines matches our products.",
        "lead_single": "I checked your list: the line matches our products.",
        "lead_truncated": (
            "I checked the first part of your list: {matched} match our products."
        ),
        "lead_truncated_one": (
            "I checked the first part of your list: one matches our products."
        ),
        "none": "I could not match any line of your list to our products.",
        "none_truncated": (
            "I could not match any of the rows I read of your list to our products."
        ),
        "one_ask": "One line needs your confirmation.",
        "asks": "{count} lines need your confirmation: one at a time.",
        "one_missing": "One line is not in our product range.",
        "missing": "{count} lines are not in our product range.",
        "add_one": "You can add the confirmed product to your solution draft.",
        "add": "You can add the confirmed products to your solution draft.",
    },
    "de": {
        "lead": "Ich habe Ihre Liste geprüft: {matched} von {total} Zeilen passen zu unseren Produkten.",
        "lead_one": "Ich habe Ihre Liste geprüft: Eine von {total} Zeilen passt zu unseren Produkten.",
        "lead_single": "Ich habe Ihre Liste geprüft: Die Zeile passt zu unseren Produkten.",
        "lead_truncated": (
            "Ich habe den ersten Teil Ihrer Liste geprüft: "
            "{matched} passen zu unseren Produkten."
        ),
        "lead_truncated_one": (
            "Ich habe den ersten Teil Ihrer Liste geprüft: "
            "Eine passt zu unseren Produkten."
        ),
        "none": "Ich konnte keine Zeile Ihrer Liste einem unserer Produkte zuordnen.",
        "none_truncated": (
            "Ich konnte keine der gelesenen Zeilen Ihrer Liste "
            "unseren Produkten zuordnen."
        ),
        "one_ask": "Eine Zeile braucht Ihre Bestätigung.",
        "asks": "{count} Zeilen brauchen Ihre Bestätigung: eine nach der anderen.",
        "one_missing": "Eine Zeile ist nicht in unserem Sortiment.",
        "missing": "{count} Zeilen sind nicht in unserem Sortiment.",
        "add_one": "Sie können das bestätigte Produkt Ihrem Lösungsentwurf hinzufügen.",
        "add": "Sie können die bestätigten Produkte Ihrem Lösungsentwurf hinzufügen.",
    },
}


def summary(result: PartsList, locale: str, *, offer: bool = True) -> str:
    """Describe the checked rows with the same limits on both chat paths."""
    language: Literal["en", "de"] = "de" if locale.startswith("de") else "en"
    if any(row.quantity < 1 for row in result.rows):
        return (
            "Bitte geben Sie für jede Position eine ganze Stückzahl über null an."
            if language == "de"
            else "Enter a whole number greater than zero for each quantity."
        )
    words = SUMMARY[language]
    total = len(result.rows)
    matched = sum(1 for row in result.rows if row.status == "matched")
    uncertain = sum(1 for row in result.rows if row.status == "uncertain")
    missing = sum(1 for row in result.rows if row.status == "missing")
    sentences: list[str] = []
    if matched:
        if result.truncated:
            key = "lead_truncated_one" if matched == 1 else "lead_truncated"
            sentences.append(words[key].format(matched=matched))
        elif matched == 1 and total == 1:
            sentences.append(words["lead_single"])
        elif matched == 1:
            sentences.append(words["lead_one"].format(total=total))
        else:
            sentences.append(words["lead"].format(matched=matched, total=total))
    if uncertain:
        sentences.append(
            words["one_ask"]
            if uncertain == 1
            else words["asks"].format(count=uncertain)
        )
    if not matched and not uncertain:
        key = "none_truncated" if result.truncated else "none"
        sentences.append(words[key])
    if missing and not (not matched and not uncertain):
        sentences.append(
            words["one_missing"]
            if missing == 1
            else words["missing"].format(count=missing)
        )
    if result.phases is not None:
        labels = (
            ("Einphasig", "Dreiphasig", "Phasenzahl ungeklärt", "keine bestätigt")
            if language == "de"
            else ("Single-phase", "Three-phase", "Phase unconfirmed", "none confirmed")
        )
        for phase, label in zip((1, 3, 0), labels[:3], strict=True):
            models = [name for group, name in result.phases if group == phase]
            if models or phase:
                sentences.append(label + " · " + (", ".join(models) or labels[3]) + ".")
    if result.truncated:
        sentences.append(
            f"Bitte teilen Sie die Liste in Abschnitte mit höchstens {MAX_ROWS} Zeilen auf."
            if language == "de"
            else f"Please split the list into groups of up to {MAX_ROWS} rows."
        )
    add = result.add
    if add is not None and offer:
        sentences.append(words["add_one"] if add.products == 1 else words["add"])
    return " ".join(sentences)


def answer(result: PartsList, locale: str) -> tuple[TurnOutput, PartsBlock]:
    """Present the confirmed rows with their draft action."""
    language: Literal["en", "de"] = "de" if locale.startswith("de") else "en"
    block = PartsBlock(
        rows=[
            PartsRow(
                line=row.line,
                text=row.text,
                quantity=row.quantity,
                status=row.status,
                product_id=row.product_id,
                label=row.label,
                options=list(row.options),
            )
            for row in result.rows
        ],
        ask_line=result.ask_line,
        add=result.add,
        truncated=result.truncated,
    )
    return (
        TurnOutput(language=language, blocks=[TextBlock(text=summary(result, locale))]),
        block,
    )
