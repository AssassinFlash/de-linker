"""Apply reviewed row restrictions and exclude unqualified native table fragments."""

from __future__ import annotations

import re
from collections.abc import Mapping, Sequence
from typing import Any
from unicodedata import normalize

from linker_genie.source_models import (
    CODE,
    ENGINEERING,
    MODEL_FIELD,
    codes,
    model_pattern,
)
from linker_genie.table_spans import native_chunk_id_matches


def _unresolved_table_marker(line: str, label: str, notes: set[str]) -> bool:
    """Keep explicit three-axis dimensions only when no suffix looks like a note."""
    axes = re.search(r"\b(?:[WwHhDdLl]\s*\*\s*){2}[WwHhDdLl]\b", label)
    if axes and re.search(
        r"\b(?:dimensions?|abmessungen|maße)\b", label, re.IGNORECASE
    ):
        line = re.sub(
            r"\b(?:[WwHhDdLl]\s*\*\s*){2}[WwHhDdLl]\b",
            "",
            line,
        )

        def dimensions(match: re.Match[str]) -> str:
            values = re.findall(r"\d+(?:[.,]\d+)?", match.group())
            # A same-number source declaration takes precedence over
            # the label's three-axis multiplication notation.
            if any(
                value.split(".")[0].split(",")[0].lstrip("0") in notes
                for value in values[1:]
            ):
                return match.group()
            return ""

        line = re.sub(
            r"(?<![\w.])\d+(?:[.,]\d+)?(?:\s*\*\s*\d+(?:[.,]\d+)?){2}(?![\w.*])",
            dimensions,
            line,
        )
    return re.search(r"[*†‡]", line) is not None


_ESA_EN_ROWS = frozenset(
    [
        2,
        4,
        5,
        6,
        7,
        8,
        11,
        13,
        14,
        15,
        18,
        19,
        21,
        30,
        31,
        34,
        35,
        36,
        37,
        40,
        41,
        48,
        50,
        51,
        52,
        56,
        59,
        60,
        63,
        66,
    ]
)


# In these property/value tables Docling merged some consecutive rows or
# mistook a data row for a heading. Use only cells checked against the original
# PDF, including the shared value column under the two ESA edition headings.
# This is a *restriction*, not a product grant. The Woo binding, physical
# cell proof, exact authored model declaration and footnotes are still required.
# Keys are the PDF digest, physical table and ordered cell digest.
_SHARED_EDITIONS: dict[tuple[str, str, str], frozenset[int]] = {
    # ESA DE
    (
        "7e445df020171aa8e3e69786a895c6e4e564a3939b2c0dd7a4ac5ef31e3e7e3b",
        "docling:p2:#/tables/0",
        "584f2c9a54d57bec1eb9a18864dd3de8474f657660d692c7f771c384e77d2bdb",
    ): frozenset([2, 13, 14, 17, 23, 28, 30, 31, 38, 54, 56, 58, 59, 60, 61]),
    # ESA EN
    (
        "c95aef48b1ea4fbd0ae8729c104774ce2b5ee7137809fc8fe20642be2780bbfe",
        "docling:p2:#/tables/0",
        "43e68b8fb04c1e581fc7cead813275f83b7c49581fe2637b95ff471b66a5dd46",
    ): _ESA_EN_ROWS,
    (
        "c95aef48b1ea4fbd0ae8729c104774ce2b5ee7137809fc8fe20642be2780bbfe",
        "docling:p2:#/tables/0",
        "69ca9e878d0d8434dba0f19bc0aff094cf796a0df2612a081a43b27198ead883",
    ): _ESA_EN_ROWS,
}
_REVIEWED_PAIRS = {
    **_SHARED_EDITIONS,
    # SEC3000C EN
    (
        "143fb6026284ffdb499ceb2efc5f46023a3bc84de4c215460fbe0d466b19ba54",
        "docling:p1:#/tables/0",
        "88949522d65239427ae4d6a60f7999077a2512ad2280b84ad3f7258b34914efa",
    ): frozenset([1, 2, 5, 8, 11, 12, 13, 14, 16, 17, 18, 20, 21, 22, 23, 24]),
}


_HEADING_WORDS = frozenset(
    "and or and/or und oder und/oder bzw only for nur für to bis".split()
)
_HEADING_TOKEN = re.compile(r"[^\W_]+(?:[./-][^\W_]+)*")


def _model_heading(line: str, residual: str) -> bool:
    """Distinguish an annotated list of identifiers from an accessory sentence."""
    if MODEL_FIELD.search(line) or re.search(
        r"\b(?:technical data|technische daten|specifications?|spezifikationen|gilt nur für|on[ -]grid|off[ -]grid)\b",
        line,
        re.I,
    ):
        return True
    # Punctuation, superscripts and bracketed notes can decorate a header.
    # Remove annotations only for deciding whether the line is prose. The
    # caller checks *all* identifiers, including those inside brackets.
    label, _, _ = residual.partition(":")
    layout = re.sub(r"\([^()]*\)|\[[^\[\]]*\]", " ", label)
    # Model codes use the manufacturer's alphabet. Surrounding words can
    # use any script, including the prose around a regulatory reference.
    for token in _HEADING_TOKEN.findall(layout):
        if (
            any(c.isdigit() for c in token)
            or token.casefold() in _HEADING_WORDS
            or (token.isupper() and len(token) <= 3)
        ):
            continue
        return False
    return True


def page_declarations_match(
    model: str, texts: Sequence[str], sha: str, table: str, digest: str
) -> bool:
    """A second heading still has authority when Woo does not sell that edition.

    Docling can join the first heading onto the preceding page's last paragraph.
    Only an independently reviewed shared column may also name a sibling edition.
    """
    own = model.casefold()
    subject = model_pattern(own)
    shape = re.sub(r"\d+", "#", own)
    headings: set[str] = set()
    for text in texts:
        for line in text.splitlines():
            line = line.strip()
            normalized = normalize("NFKC", line)
            residual = subject.sub(" ", normalized)
            labels = [s for s in codes(residual) if not ENGINEERING.fullmatch(s)]
            # A different variant of this exact family cannot be ignored just
            # because the manufacturer surrounded it with localized prose.
            sibling = bool(
                "-" in own
                and any(
                    re.sub(r"\d+", "#", code.casefold()) == shape for code in labels
                )
            )
            if not labels or not (sibling or _model_heading(normalized, residual)):
                continue
            # The shared-column review requires the original unadorned
            # sibling heading. A list or a qualified note is not equivalent.
            if not CODE.fullmatch(line):
                return False
            headings.update(s.casefold() for s in labels)
    if (sha, table, digest) not in _SHARED_EDITIONS:
        return not headings
    # The frozen review covers exactly two editions of one system. It cannot
    # authorize an unrelated product, a missing heading or an extra variant.
    stem, _, suffix = own.rpartition("-")
    if len(headings) != 1 or not stem:
        return False
    other, _, edition = headings.pop().rpartition("-")
    return other == stem and re.sub(r"\d+", "#", suffix) == re.sub(r"\d+", "#", edition)


def reviewed_pairs(sha: str, table: str, digest: str) -> frozenset[int] | None:
    if any(blob == sha and grid == table for blob, grid, _ in _REVIEWED_PAIRS):
        return _REVIEWED_PAIRS.get((sha, table, digest), frozenset())
    return None


def independent_projection(scope: Mapping[str, Any], sha: str, page: int) -> bool:
    value = scope.get("single_model_projection")
    if scope.get("basis") != "table_single_model" or not isinstance(value, dict):
        return False
    if value.get("source_page") != page or value.get("source_sha256") != sha:
        return False
    rows = value.get("source_rows")
    accepted = reviewed_pairs(
        sha, str(value.get("source_table")), str(value.get("source_cells_sha256"))
    )
    return bool(
        accepted
        and isinstance(rows, list)
        and rows
        and all(type(row) is int and row in accepted for row in rows)
    )


def _single_sources(
    scope: Mapping[str, Any],
    sha: str,
    page: int,
    answer: str,
    originals: Mapping[str, tuple[str, int, str, str, int]],
    filtered: Mapping[str, str],
) -> bool:
    """Compare the derived answer with its original declaration and qualified native rows."""
    value = scope.get("single_model_projection")
    refs = scope.get("source_chunk_ids")
    if not isinstance(value, dict) or not isinstance(refs, list):
        return False
    declaration = value.get("declaration")
    if (
        not isinstance(declaration, dict)
        or value.get("source_page") != page
        or value.get("source_sha256") != sha
        or not all(isinstance(i, str) for i in refs)
    ):
        return False
    cid = declaration.get("chunk_id")
    if not isinstance(cid, str) or cid not in refs or cid not in originals:
        return False
    source, number, kind, body, position = originals[cid]
    if (
        (source, number, kind, body)
        != (sha, declaration.get("page"), "text", declaration.get("text"))
        or number > page
        or not native_chunk_id_matches(sha, number, kind, body, cid)
    ):
        return False
    parts = []
    for key in refs:
        if key not in originals:
            return False
        source, number, kind, body, at = originals[key]
        if kind != "table":
            continue
        if (
            source != sha
            or number != page
            or at <= position
            or not native_chunk_id_matches(sha, page, kind, body, key)
        ):
            return False
        parts.append(key)
    if not parts:
        return False
    # Explicitly reviewed exceptions have a pinned cell digest and set of rows.
    # In all other tables the same note/continuation rules as native passages apply.
    if independent_projection(scope, sha, page):
        return True
    kept = {line for key in parts for line in filtered.get(key, "").splitlines()}
    rows = answer.splitlines()[1:]
    return bool(rows) and all(line in kept for line in rows)


def unqualified_table_columns(
    chunks: Sequence[tuple[str, int, str, str, str]],
    scopes: Mapping[str, Mapping[str, Any]],
) -> dict[str, str]:
    """Retain only complete native rows without unresolved note conditions.

    The applicability proof's basis does not change the source's conditions.
    Walk every native table, including fragments without an individual scope,
    in source order. Old indexes without fragment provenance use a conservative
    same-page grouping. Qualified projections already have their own validator.
    """
    records: dict[str, tuple[str, int, str, int]] = {}
    result: dict[str, str] = {}
    single: dict[str, tuple[str, int, str]] = {}
    notes_by_sha: dict[str, set[str]] = {}
    for position, (sha, page, kind, cid, text) in enumerate(chunks):
        if kind == "text" and "*" in text:
            notes_by_sha.setdefault(sha, set()).update(
                match.group(1).lstrip("0")
                for match in re.finditer(r"(?<!\w)\*\s*(\d+)(?!\d)", text)
            )
        if kind != "table":
            continue
        scope = scopes.get(cid, {})
        if scope.get("basis") == "table_single_model":
            # A generated projection ID is deliberately different from a native ID.
            single[cid] = sha, page, text
            continue
        if scope.get("basis") == "table_projection" or "table_projection" in scope:
            continue
        if not native_chunk_id_matches(sha, page, kind, text, cid):
            # Keep the fragment's original position as an unknown barrier.
            text = ""
        records[cid] = (sha, page, text, position)

    claims: dict[tuple[str, int, str], tuple[str, ...]] = {}
    bad_pages: set[tuple[str, int]] = set()
    rejected: set[str] = set()
    owners: dict[str, tuple[str, int, str]] = {}
    for cid, (sha, page, _, _) in records.items():
        scope = scopes.get(cid, {})
        native = scope.get("native_table")
        if native is None:
            continue
        ids = native.get("source_chunk_ids") if isinstance(native, dict) else None
        table = native.get("source_table") if isinstance(native, dict) else None
        if (
            isinstance(ids, list)
            and all(isinstance(item, str) for item in ids)
            and any(item not in records for item in ids)
        ):
            rejected.update(item for item in ids if item in records)
            rejected.add(cid)
            continue
        if (
            not isinstance(table, str)
            or not table
            or not isinstance(ids, list)
            or not ids
            or not all(isinstance(item, str) for item in ids)
            or len(set(ids)) != len(ids)
            or cid not in ids
            or any(
                item not in records or records[item][:2] != (sha, page) for item in ids
            )
            or [records[item][3] for item in ids]
            != sorted(records[item][3] for item in ids)
        ):
            bad_pages.add((sha, page))
            continue
        key = (sha, page, table)
        part_ids = tuple(ids)
        if key in claims and claims[key] != part_ids:
            bad_pages.add((sha, page))
        claims[key] = part_ids
        for item in ids:
            if item in owners and owners[item] != key:
                bad_pages.add((sha, page))
            owners[item] = key

    groups: dict[tuple[str, int, str], list[tuple[str, str]]] = {}
    for cid, (sha, page, text, _) in records.items():
        if cid in rejected:
            result[cid] = ""
            continue
        owner = owners.get(cid)
        if owner is None or (sha, page) in bad_pages:
            # Older indexes have no table membership; include every native
            # table fragment on the page rather than dropping a condition.
            owner = (sha, page, "")
        groups.setdefault(owner, []).append((cid, text))
    for parts in groups.values():
        conditional = False
        text_by_id: dict[str, list[str]] = {}
        data_by_id: dict[str, int] = {}
        last_data: tuple[str, int] | None = None
        for cid, text in parts:
            lines: list[str] = []
            text_by_id[cid] = lines
            data_by_id[cid] = 0
            if not text and last_data is not None:
                previous, index = last_data
                del text_by_id[previous][index]
                data_by_id[previous] -= 1
                last_data = None
            for line in text.splitlines() if text else [""]:
                if not line.startswith("|") or not line.endswith("|"):
                    conditional = True
                    continue
                cells = [cell.strip() for cell in line.split("|")[1:-1]]
                if len(cells) < 2:
                    conditional = True
                    continue
                if not cells[0]:
                    # A bare value continuation cannot be a section heading.
                    # A note marker on it may qualify the preceding row, even
                    # if that row was emitted in the previous fragment.
                    if _unresolved_table_marker(line, "", set()):
                        if last_data is not None:
                            previous, index = last_data
                            del text_by_id[previous][index]
                            data_by_id[previous] -= 1
                            last_data = None
                        conditional = True
                    continue
                marked = _unresolved_table_marker(
                    line, cells[0], notes_by_sha.get(records[cid][0], set())
                )
                section = not any(cells[1:])
                if section:
                    last_data = None
                    conditional = conditional or marked
                    if not conditional:
                        lines.append(line)
                elif not conditional and not marked:
                    lines.append(line)
                    data_by_id[cid] += 1
                    last_data = (cid, len(lines) - 1)
        result.update(
            {
                cid: "\n".join(lines) if data_by_id[cid] else ""
                for cid, lines in text_by_id.items()
            }
        )
    if single:
        required: set[str] = set()
        for cid in single:
            refs = scopes[cid].get("source_chunk_ids")
            if isinstance(refs, list):
                required.update(ref for ref in refs if isinstance(ref, str))
        originals = {
            cid: (sha, page, kind, text, i)
            for i, (sha, page, kind, cid, text) in enumerate(chunks)
            if cid in required
        }
        for cid, (sha, page, text) in single.items():
            if not _single_sources(scopes[cid], sha, page, text, originals, result):
                result[cid] = ""
    return result
