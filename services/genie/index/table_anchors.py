"""Resolve physical table, compatibility and warranty anchors from original chunks."""

from __future__ import annotations

import re
from collections.abc import Sequence
from typing import Any

from index.chunking import Chunk
from linker_genie.certificate_scope import has_explicit_exclusion
from linker_genie.compatibility_physical import physical_key, valid_physical_evidence
from linker_genie.table_projection import (
    COMPATIBILITY_STATEMENT,
    OVERVIEW_SECTIONS,
    SourceCell,
    cells_digest,
    compatibility_batteries,
    model_axis,
    overview_notes,
    read_cells,
)


def axis_source_for(
    table: Chunk, cells: Sequence[SourceCell], by_id: dict[str, Chunk]
) -> list[dict[str, str]] | None:
    """Consecutive same-page text chunks must end with the native header."""
    external = [cell["external_axis"] for cell in cells if "external_axis" in cell]
    if len(external) != 1:
        return None
    wanted = external[0]["source_text"]
    pieces: list[Chunk] = []
    for cid in reversed(table.preceding_text):
        origin = by_id.get(cid)
        if (
            origin is None
            or origin.page != table.page
            or origin.doc_sha256 != table.doc_sha256
            or origin.kind != "text"
        ):
            break
        pieces.insert(0, origin)
        joined = "\n".join(part.text for part in pieces)
        if len(joined) < len(wanted):
            continue
        if (
            joined.endswith(wanted)
            and joined.count(wanted) == 1
            and (len(joined) == len(wanted) or joined[-len(wanted) - 1] == "\n")
        ):
            return [{"chunk_id": part.id, "text": part.text} for part in pieces]
        break
    return None


def footnote_sources_for(
    table: Chunk, cells: Sequence[SourceCell], by_id: dict[str, Chunk]
) -> list[dict[str, Any]]:
    """Resolve each complete note to its own original, same-document chunk."""
    external = next(
        (cell["external_axis"] for cell in cells if "external_axis" in cell), None
    )
    if external is None:
        return []
    sources = []
    for note in external["footnotes"]:
        matches = [
            chunk
            for chunk in by_id.values()
            if chunk.doc_sha256 == table.doc_sha256
            and chunk.page == note["pdf_span"]["page"]
            and chunk.kind == "text"
            and not chunk.source_picture
            and chunk.lang in {"en", "de"}
            and chunk.text.splitlines().count(note["text"]) == 1
        ]
        if len(matches) == 1:
            source = matches[0]
            sources.append(
                {
                    "chunk_id": source.id,
                    "page": source.page,
                    "text": source.text,
                    "source_id": note["source_id"],
                    "quote": note["text"],
                    "lang": source.lang,
                }
            )
    return sources


def external_axis_anchors(chunks: list[Chunk]) -> dict[str, dict[str, Any]]:
    """Derive canonical table anchors from original chunks, not projections."""
    from linker_genie.compatibility_esa import row_key, source_anchors, valid_row
    from linker_genie.table_projection import native_chunk_id_matches
    from linker_genie.warranty_named import is_named_policy_overview

    by_id = {chunk.id: chunk for chunk in chunks}
    positions = {chunk.id: i for i, chunk in enumerate(chunks)}
    originals: dict[tuple[str, int, str], list[str]] = {}
    for part in chunks:
        if (
            part.kind == "table"
            and part.source_table
            and native_chunk_id_matches(
                part.doc_sha256, part.page, "table", part.text, part.id
            )
        ):
            originals.setdefault(
                (part.doc_sha256, part.page, part.source_table), []
            ).append(part.id)
    anchors: dict[str, dict[str, Any]] = {}
    anchors.update(
        source_anchors((c.id, c.doc_sha256, c.page, c.kind, c.text) for c in chunks)
    )
    policy_shas: set[str] = {
        chunk.doc_sha256
        for chunk in chunks
        if chunk.page == 1
        and chunk.section == "OVERVIEW"
        and chunk.kind == "text"
        and not chunk.source_picture
        and native_chunk_id_matches(
            chunk.doc_sha256, chunk.page, "text", chunk.text, chunk.id
        )
        and is_named_policy_overview(chunk.text)
    }
    for chunk in chunks:
        for evidence in chunk.source_physical_evidence:
            if valid_row(evidence, chunk.doc_sha256, chunk.id, chunk.text):
                anchors[row_key(chunk.id)] = evidence
            if valid_physical_evidence(
                evidence, chunk.doc_sha256, chunk.id, chunk.text
            ):
                anchors[physical_key(chunk.id)] = evidence
        if chunk.source_pdf_cover:
            from linker_genie.warranty_scope import valid_pdf_cover

            if valid_pdf_cover(
                chunk.source_pdf_cover, chunk.doc_sha256, chunk.id, chunk.text
            ):
                anchors[chunk.id] = chunk.source_pdf_cover
        if chunk.kind != "table" or not chunk.source_table:
            continue
        cells = read_cells(chunk.source_cells)
        if cells is None:
            continue
        if chunk.id == "c29cbf257d51-p81-2a218164" and (
            next_part := by_id.get("c29cbf257d51-p81-5edfd445")
        ):
            cells = recover_missing_property([chunk, next_part], cells)
        external = any("external_axis" in cell for cell in cells)
        origin = axis_source_for(chunk, cells, by_id) if external else []
        if external and origin is None:
            continue
        anchors[chunk.id] = {
            "source_sha256": chunk.doc_sha256,
            "source_page": chunk.page,
            "source_table": chunk.source_table,
            "source_cells_sha256": cells_digest(cells),
            "axis_source": origin,
            "footnote_sources": footnote_sources_for(chunk, cells, by_id)
            if external
            else [],
        }
        if (
            not external
            and max(cell["col_end"] for cell in cells) == 2
            and model_axis(cells) is None
        ):
            anchors[chunk.id]["native_ids"] = originals.get(
                (chunk.doc_sha256, chunk.page, chunk.source_table), []
            )
            anchors[chunk.id]["preceding"] = [
                cid
                for cid in chunk.preceding_text
                if (original := by_id.get(cid)) is not None
                and original.kind == "text"
                and original.doc_sha256 == chunk.doc_sha256
                and 0 < original.page <= chunk.page
                and positions[cid] < positions[chunk.id]
                and native_chunk_id_matches(
                    chunk.doc_sha256, original.page, "text", original.text, cid
                )
            ]
            # The store rechecks axis_source against the live native text.
            # Keep even an unpublished model that would otherwise disappear
            # when a stale proof cites only the cover.
            preceding = anchors[chunk.id]["preceding"]
            if len(preceding) != len(chunk.preceding_text):
                del anchors[chunk.id]
                continue
            anchors[chunk.id]["axis_source"] = [
                {"chunk_id": cid, "text": by_id[cid].text}
                for cid in preceding
                if by_id[cid].page == chunk.page
            ]
        if (
            chunk.page == 1
            and chunk.section == COMPATIBILITY_STATEMENT
            and chunk.section in chunk.source_headings
        ):
            candidates = [
                other
                for other in chunks[: chunks.index(chunk)]
                if other.doc_sha256 == chunk.doc_sha256
                and other.page == chunk.page
                and other.kind == "text"
                and compatibility_batteries(other.text)
                and not has_explicit_exclusion(other.text)
            ]
            between = (
                chunks[chunks.index(candidates[0]) + 1 : chunks.index(chunk)]
                if len(candidates) == 1
                else []
            )
            if len(candidates) == 1 and not any(
                other.doc_sha256 == chunk.doc_sha256
                and (
                    (other.kind == "text" and other.text.strip())
                    or has_explicit_exclusion(other.text)
                )
                for other in between
            ):
                anchors[chunk.id]["axis_source"] = [
                    {"chunk_id": candidates[0].id, "text": candidates[0].text}
                ]
                anchors[chunk.id]["compatibility_section"] = chunk.section
                anchors[chunk.id]["compatibility_table_text"] = chunk.text
                anchors[chunk.id]["compatibility_source_rows"] = list(chunk.source_rows)
        if (
            chunk.section in OVERVIEW_SECTIONS
            and chunk.source_headings
            and chunk.source_headings[-1] == chunk.section
            and set(chunk.source_headings).issubset(
                {
                    chunk.section,
                    "Battery Compatibility Overview",
                    "Batteriekompatibilitätsübersicht",
                }
            )
        ):
            lang = OVERVIEW_SECTIONS[chunk.section]
            possible = [
                other
                for other in chunks
                if other.doc_sha256 == chunk.doc_sha256
                and other.page == chunk.page
                and other.kind == "text"
                and native_chunk_id_matches(
                    other.doc_sha256, other.page, "text", other.text, other.id
                )
            ]
            notes = overview_notes([other.text for other in possible], lang)
            if notes is not None:
                sources = [
                    other
                    for other in possible
                    if notes[0] in other.text.splitlines() or other.text == notes[1]
                ]
                if len(sources) == 2:
                    anchors[chunk.id]["axis_source"] = [
                        {"chunk_id": other.id, "text": other.text} for other in sources
                    ]
                    anchors[chunk.id]["overview_lang"] = lang
                    anchors[chunk.id]["overview_section"] = chunk.section
                    anchors[chunk.id]["overview_fragments"] = [
                        {
                            "chunk_id": other.id,
                            "text": other.text,
                            "rows": list(other.source_rows),
                        }
                        for other in chunks
                        if other.doc_sha256 == chunk.doc_sha256
                        and other.page == chunk.page
                        and other.kind == "table"
                        and other.source_table == chunk.source_table
                    ]
        headers = {
            c["col_start"]: re.sub(r"\s+", "", c["text"]).casefold()
            for c in cells
            if c["column_header"] and c["row_start"] == 0
        }
        if headers in (
            {0: "warrantyperiod", 1: "dateofmanufacture", 2: "product", 3: "series"},
            {
                0: "garantiezeitraum",
                1: "herstellungsdatum",
                2: "produktgruppe",
                3: "serien",
            },
        ):
            policy_shas.add(chunk.doc_sha256)
            anchors[chunk.id]["kind"] = "policy_table"
            anchors[chunk.id]["fragments"] = [
                {"chunk_id": c.id, "text": c.text, "rows": list(c.source_rows)}
                for c in chunks
                if c.doc_sha256 == chunk.doc_sha256
                and c.page == chunk.page
                and c.kind == "table"
                and c.source_table == chunk.source_table
                and native_chunk_id_matches(c.doc_sha256, c.page, "table", c.text, c.id)
            ]
    for chunk in chunks:
        if (
            chunk.doc_sha256 in policy_shas
            and chunk.kind == "text"
            and native_chunk_id_matches(
                chunk.doc_sha256, chunk.page, "text", chunk.text, chunk.id
            )
        ):
            anchors[chunk.id] = {
                "kind": "policy_text",
                "source_sha256": chunk.doc_sha256,
                "source_page": chunk.page,
                "text": chunk.text,
                "lang": chunk.lang,
                "section": chunk.section,
            }
    return anchors


def recover_missing_property(
    parts: list[Chunk], cells: tuple[SourceCell, ...]
) -> tuple[SourceCell, ...]:
    """Recover one printed label dropped only from the native cell array.

    BAT-C manual PDF p.81, printed p.80. The complete row and four repeated
    values survived in the native fragment. The box below encloses the three
    original PDF text-layer words, in cropped page coordinates. The neighbouring
    qualified rows have no such release and must not borrow this label.
    """
    if (
        parts[0].doc_sha256
        != "c29cbf257d51559ef53f5da36a46ca10b4e5738fbd4a0d06fd74fbaff4a7fcb7"
        or parts[0].source_table != "docling:p81:#/tables/51"
        or len(parts) != 2
        or parts[0].id != "c29cbf257d51-p81-2a218164"
        or parts[1].doc_sha256 != parts[0].doc_sha256
        or parts[1].source_table != parts[0].source_table
        or any(c.kind != "table" or c.source_picture or c.page != 81 for c in parts)
        or parts[1].id != "c29cbf257d51-p81-5edfd445"
        or parts[1].text.splitlines()[1:2]
        != ["| Depth of Discharge | 100% | 100% | 100% | 100% |"]
        or cells_digest(cells)
        != "285af65d350c970815244e0e1ce15e93c7e1e477e79dbd04b65c86dfcc576ae1"
    ):
        return cells
    label = SourceCell(
        row_start=9,
        row_end=10,
        col_start=0,
        col_end=1,
        text="Depth of Discharge",
        column_header=False,
        row_header=False,
        row_section=False,
        bbox=(62.24, 606.452, 118.856, 639.136),
        bbox_origin="TOPLEFT",
    )
    return tuple(
        sorted((*cells, label), key=lambda x: (x["row_start"], x["col_start"]))
    )
