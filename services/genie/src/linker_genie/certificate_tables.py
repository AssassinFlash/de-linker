"""Extract and replay certificate facts from their original rows, cells and page markers."""

from __future__ import annotations

import re
from collections.abc import Sequence
from typing import Any, TypeGuard

from linker_genie.certificate_evidence import (
    MODEL,
    certificate_model_wrap,
    has_explicit_exclusion,
    valid_source_anchor,
)
from linker_genie.source_models import model_pattern
from linker_genie.table_cells import cell_at, cells_digest, read_cells
from linker_genie.table_spans import SourceCell

_UNIT_CLAIM = re.compile(
    r"The power generating unit mentioned above meets the requirements of the application guide listed above\.",
    re.IGNORECASE,
)
_UNIT_LIMIT = re.compile(
    r"The certified product does not provide test terminal\. A connecting terminal plate has to be installed separately, if necessary\.",
    re.IGNORECASE,
)
_UNIT_4110 = re.compile(r"VDE-AR-N 4110:\s*2023-09\+Corr\.1:\s*2024-11", re.IGNORECASE)
_UNIT_4120 = re.compile(
    r"VDE-AR-N 4120:\s*2018-11\+Corr\.1:\s*2020-10\+A1:\s*2024-04", re.IGNORECASE
)
_UNIT_4130 = re.compile(r"VDE-AR-N 4130:\s*2018-11\+Corr\.1:\s*2020-10", re.IGNORECASE)
_UNIT_NUMBER = re.compile(r"No\.\s*\d{6,}RECO\d+-CER", re.IGNORECASE)


def unit_certificate_text(
    source: str, model: str, standard: str, statement: str
) -> str | None:
    axis = re.search(r"Models / Modelle(?P<models>[\s\S]+?)Rated Voltage /", source)
    first, second = _UNIT_4110.search(source), _UNIT_4120.search(standard)
    number, claim, limit = (
        _UNIT_NUMBER.search(standard),
        _UNIT_CLAIM.search(statement),
        _UNIT_LIMIT.search(statement),
    )
    if (
        axis is None
        or model_pattern(model).search(axis["models"]) is None
        or first is None
        or second is None
        or number is None
        or claim is None
        or limit is None
        or "SGS" not in statement
        or has_explicit_exclusion(source)
        or has_explicit_exclusion(standard)
        or has_explicit_exclusion(statement)
    ):
        return None
    return "\n".join(
        (
            number.group(0),
            f"Model: {model}",
            first.group(0),
            second.group(0),
            claim.group(0),
            limit.group(0),
        )
    )


def _valid_rows(rows: Any) -> TypeGuard[list[int]]:
    return (
        isinstance(rows, list)
        and bool(rows)
        and all(type(row) is int and row >= 0 for row in rows)
    )


def _table_cells(anchor: dict[str, Any], page: int) -> tuple[SourceCell, ...] | None:
    table = anchor.get("source_table")
    if (
        not isinstance(table, str)
        or re.fullmatch(rf"docling:p{page}:#/tables/\d+", table) is None
    ):
        return None
    cells = read_cells(anchor.get("source_cells"))
    if cells is None or cells_digest(cells) != anchor.get("cells_sha256"):
        return None
    return cells


def _two_rows(anchor: Any, sha: str, page: int) -> list[list[str]] | None:
    """Both attestations and RED require the complete original two-row table."""
    if (
        not valid_source_anchor(anchor, sha)
        or anchor["kind"] != "table"
        or anchor["page"] != page
        or not _valid_rows(anchor.get("source_rows"))
        or anchor["source_rows"] != [0, 1]
    ):
        return None
    cells = _table_cells(anchor, page)
    if cells is None or len(cells) != 6:
        return None
    matrix = []
    for row in range(2):
        values = []
        for column in range(3):
            cell = cell_at(cells, row, column)
            if cell is None:
                return None
            values.append(cell["text"])
        matrix.append(values)
    rendered = "\n".join("| " + " | ".join(row) + " |" for row in matrix)
    return matrix if rendered == anchor["text"] else None


def attestation_table_valid(anchor: Any, sha: str, page: int) -> bool:
    matrix = _two_rows(anchor, sha, page)
    return (
        matrix is not None
        and matrix[0] == ["Standards", "Report number", "Report date"]
        and matrix[1][0] == "ETSI EN 303 645 V2.1.1 (2020-06)"
        and re.fullmatch(r"ASBJ-WDG-P\d+", matrix[1][1]) is not None
        and re.fullmatch(r"\d{4}/\d{2}/\d{2}", matrix[1][2]) is not None
    )


def red_table_valid(anchor: Any, sha: str) -> bool:
    return _two_rows(anchor, sha, 2) == [
        ["Domaine couvert / Scope", "Normes / Standards", "Résultat / Result"],
        [
            "✓ Art. 3.3 d) Protection du reseau / Protection of Network",
            "EN 18031-1:2024",
            "Conform(e)",
        ],
    ]


def report_table_text(
    cells: Any, model: str
) -> tuple[str, list[tuple[int, str, str]]] | None:
    """Read the model and tested-sample conclusion from one native report table."""
    native = read_cells(cells)
    return _report_fields(native, model) if native else None


def _report_fields(
    native: Sequence[SourceCell], model: str
) -> tuple[str, list[tuple[int, str, str]]] | None:
    if MODEL.fullmatch(model) is None:
        return None
    required = ("Report ID", "Model/Type", "Standard Specification", "Conclusion")
    fields: list[tuple[int, str, str]] = []
    for label in required:
        candidates = [
            cell
            for cell in native
            if cell["col_start"] == 0 and label.casefold() in cell["text"].casefold()
        ]
        if len(candidates) != 1:
            return None
        row = candidates[0]["row_start"]
        value = cell_at(native, row, 1)
        if value is None:
            return None
        fields.append((row, candidates[0]["text"], value["text"]))
    identifier, subject, standard, conclusion = (item[2] for item in fields)
    sample = re.search(
        r'The sample has passed the items of UN "Manual of Tests and Criteria" '
        r"ST/SG/AC\.10/11/Rev\.8/Section 38\.3\.",
        conclusion,
    )
    if (
        re.fullmatch(r"\d{8}J\d{5}", identifier) is None
        or re.fullmatch(
            re.escape(model) + r"\s+(?:\d+(?:\.\d+)?\s*(?:V|Ah|kWh)\s*)+",
            subject,
            re.IGNORECASE,
        )
        is None
        or "ST/SG/AC.10/11/Rev.8/Section 38.3" not in standard
        or sample is None
    ):
        return None
    return f"Report ID: {identifier}\nModel/Type: {model}\n{sample.group(0)}", fields


def unit_table_text(
    cells: Any, model: str, wrap: Any, sha: str, statement: str
) -> tuple[str, list[tuple[int, str]]] | None:
    """Prove an SGS unit model from the physically wrapped native model cell."""
    native = read_cells(cells)
    return _unit_fields(native, model, wrap, sha, statement) if native else None


def _unit_fields(
    native: Sequence[SourceCell], model: str, wrap: Any, sha: str, statement: str
) -> tuple[str, list[tuple[int, str]]] | None:
    labels = [cell for cell in native if cell["text"] == "Model / Modell"]
    # Only the split model cell can contain the extra space at the native hyphen.
    models = [
        cell
        for cell in native
        if len(cell["text"]) == len(model) + 1
        and "- " in cell["text"]
        and certificate_model_wrap(wrap, sha, model, cell)
    ]
    numbers = [
        (cell, number)
        for cell in native
        if (number := _UNIT_NUMBER.search(cell["text"]))
    ]
    standards = [
        cell
        for cell in native
        if all(
            pattern.search(cell["text"])
            for pattern in (_UNIT_4110, _UNIT_4120, _UNIT_4130)
        )
    ]
    claim, limit = _UNIT_CLAIM.search(statement), _UNIT_LIMIT.search(statement)
    if (
        len(labels) != 1
        or len(models) != 1
        or len(numbers) != 1
        or len(standards) != 1
        or labels[0]["row_start"] != models[0]["row_start"]
        or claim is None
        or limit is None
        or "SGS" not in statement
        or has_explicit_exclusion(statement)
    ):
        return None
    first, second, third = (
        _UNIT_4110.search(standards[0]["text"]),
        _UNIT_4120.search(standards[0]["text"]),
        _UNIT_4130.search(standards[0]["text"]),
    )
    assert first and second and third
    number_text = numbers[0][1].group(0)
    text = "\n".join(
        (
            number_text,
            f"Model: {model}",
            first.group(0),
            second.group(0),
            third.group(0),
            claim.group(0),
            limit.group(0),
        )
    )
    fields = [
        (numbers[0][0]["row_start"], number_text),
        (models[0]["row_start"], models[0]["text"]),
        *(
            (standards[0]["row_start"], item.group(0))
            for item in (first, second, third)
        ),
    ]
    return text, fields


def valid_table_passage(
    evidence: Any,
    *,
    unit: bool,
    sha: str,
    page: int,
    model: str,
    text: str,
    source_ids: Sequence[str],
) -> bool:
    """Validate each fragment once. Require label and value in the same witness."""
    if not isinstance(evidence, dict) or (unit and page != 1):
        return False
    cells = _table_cells(evidence, page)
    fragments = evidence.get("fragments")
    if cells is None or not isinstance(fragments, list) or not fragments:
        return False

    if unit:
        statement = evidence.get("statement_anchor")
        if (
            not valid_source_anchor(statement, sha)
            or statement["kind"] != "text"
            or statement["page"] != page
            or statement["chunk_id"] not in source_ids
        ):
            return False
        result = _unit_fields(
            cells, model, evidence.get("model_wrap"), sha, statement["text"]
        )
        if result is None or result[0] != text:
            return False
        fields = [(row, "", value) for row, value in result[1]]
    else:
        report = _report_fields(cells, model)
        if report is None or report[0] != text:
            return False
        fields = report[1]

    rows: dict[int, list[str]] = {}
    for fragment in fragments:
        if (
            not valid_source_anchor(fragment, sha)
            or fragment["kind"] != "table"
            or fragment["page"] != page
            or fragment["chunk_id"] not in source_ids
            or fragment.get("source_table") != evidence["source_table"]
            or not _valid_rows(fragment.get("source_rows"))
        ):
            return False
        for row in fragment["source_rows"]:
            rows.setdefault(row, []).append(fragment["text"])
    return all(
        any(label in body and value in body for body in rows.get(row, []))
        for row, label, value in fields
    )
