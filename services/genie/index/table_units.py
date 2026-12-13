"""Generate bounded product-specific answers with their original table evidence."""

from __future__ import annotations

import hashlib
from collections.abc import Callable, Sequence
from dataclasses import replace
from typing import Any

from index.chunking import Chunk, Tokenizer
from index.publication_proof import ScopeProof, constrain, product_scope
from index.table_anchors import (
    axis_source_for,
    footnote_sources_for,
    recover_missing_property,
)
from index.table_context import (
    _is_feature_availability_note,
    _is_table_caption,
    _quote_covers_axis,
    _quote_shares_axis_family,
    _series_cover_for_axis,
)
from linker_genie.manual_tables import regional_label, review_context, reviewed_rows
from linker_genie.model_aliases import woo_model
from linker_genie.publication import Snapshot
from linker_genie.publication_scope import author_scope_allows
from linker_genie.source_models import (
    model_pattern,
)
from linker_genie.table_projection import (
    SourceCell,
    cells_digest,
    model_axis,
    projection_id,
    read_cells,
    render_projection,
    render_single_model,
    reviewed_pairs,
    row_cells_single,
    row_footnotes,
    safe_rows,
    safe_rows_single,
)


def _pack_rows(
    cells: Sequence[SourceCell],
    column: int,
    rows: Sequence[int],
    header: str,
    tokenizer: Tokenizer,
    max_tokens: int,
    render: Callable[[Sequence[int]], str | None] | None = None,
) -> list[list[int]]:
    """Keep source row boundaries; an oversized field is never silently cut."""
    project = render or (lambda group: render_projection(cells, column, group))
    groups: list[list[int]] = []
    current: list[int] = []
    current_notes: tuple[str, ...] | None = None
    for row in rows:
        footnotes = row_footnotes(cells, row, column)
        assert footnotes is not None
        notes = tuple(sorted(note["text"] for note in footnotes))
        if current and notes != current_notes:
            groups.append(current)
            current = []
        text = project([*current, row])
        assert text is not None
        if tokenizer.count(header + "\n" + text) > max_tokens:
            if current:
                groups.append(current)
                current = []
            text = project([row])
            assert text is not None
            if tokenizer.count(header + "\n" + text) > max_tokens:
                continue
        current.append(row)
        current_notes = notes
    if current:
        groups.append(current)
    return groups


def _single_model_render(
    cells: Sequence[SourceCell], model: str
) -> Callable[[Sequence[int]], str | None]:
    def render(group: Sequence[int]) -> str | None:
        return render_single_model(cells, group, model)

    return render


def _single_model_units(
    groups: dict[tuple[str, str], list[Chunk]],
    source: Snapshot,
    statuses: dict[str, str],
    current: dict[str, int],
    contexts: dict[str, list[dict[str, Any]]],
    by_id: dict[str, Chunk],
    tokenizer: Tokenizer,
    max_tokens: int,
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Authorize a single-product document's two-column tables (#900 §9.1).

    A 'property | value' table of a document that Woo links to exactly one
    current published product has no multi-model axis and previously no path at
    all. The projection is proven by: the document's single current product; a
    unique same-page original text declaration of exactly that model before the
    table; and per-row safety over the native cells. Rows naming any other or
    unresolved model are dropped row by row (a not-yet-published generation in
    the surrounding text denies itself, never the table).
    """
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    for (sha, table), parts in groups.items():
        first = parts[0]
        cells = read_cells(first.source_cells)
        if (
            cells is None
            or any(part.source_cells for part in parts[1:])
            or any(part.page != first.page for part in parts)
            or model_axis(cells) is not None
            or max((cell["col_end"] for cell in cells), default=0) != 2
        ):
            continue
        if any(
            span["source_sha256"] != sha or span["page"] != first.page
            for cell in cells
            for span in cell.get("model_spans", [])
        ):
            continue
        linked = {
            pid
            for document in source.documents.values()
            if document["blob_sha256"] == sha
            for pid in document["product_ids"]
            if pid in source.products
        }
        if len(linked) != 1:
            continue
        pid = next(iter(linked))
        product = source.products[pid]
        model = str(product.get("model", ""))
        if (
            not model
            or model.casefold() not in current
            or statuses.get(model.casefold(), "published") != "published"
        ):
            continue
        pattern = model_pattern(model)
        mentions = [
            chunk
            for chunk in (by_id.get(cid) for cid in first.preceding_text)
            if chunk is not None
            and chunk.doc_sha256 == sha
            and chunk.kind == "text"
            and pattern.search(chunk.text)
        ]
        if not mentions:
            continue
        # The declaration is the chunker's own reading-order provenance chain
        # (the same chain _table_columns joins), not a page radius: the ESA
        # datasheet declares its model on p.1 for the p.2 table. Every current
        # model in the whole chain must resolve to this table's one product;
        # the anchor itself is the mention nearest to the table.
        declaration = mentions[-1]
        if any(
            other != model.casefold()
            and model_pattern(other).search(
                "".join(
                    chunk.text
                    for chunk in (by_id.get(cid) for cid in first.preceding_text)
                    if chunk is not None
                    and chunk.doc_sha256 == sha
                    and chunk.kind == "text"
                )
            )
            for other in current
            if other
        ):
            continue
        proof = product_scope(source, sha, pid)
        if not proof["associations"]:
            continue
        if first.id in contexts:
            axis_products = {pid}
            boundaries = [
                boundary
                for boundary in contexts[first.id]
                if boundary.get("rating_cover") is not True
                and not _series_cover_for_axis(boundary, [model], by_id)
                and not _quote_covers_axis(boundary.get("quote"), [model])
                and _quote_shares_axis_family(
                    boundary.get("quote"), axis_products, source.products
                )
                and not _is_table_caption(boundary.get("quote"))
                and not _is_feature_availability_note(boundary.get("quote"))
            ]
            if boundaries:
                proof = constrain(proof, boundaries)
                if not author_scope_allows(proof, {pid}, source.products):
                    continue
        header = f"{model} | p. {first.page}"
        known = [*current, *statuses, model]
        native_rows = sorted(
            {
                row
                for cell in cells
                for row in range(cell["row_start"], cell["row_end"])
                if row > 0
            }
        )
        approved = reviewed_pairs(sha, table, cells_digest(cells))
        safe = [
            row
            for row in native_rows
            if (approved is None or row in approved)
            and row_cells_single(cells, row) is not None
            and row_footnotes(cells, row, 1) is not None
            and safe_rows_single(cells, [row], model, known)
        ]
        for rows in _pack_rows(
            cells,
            1,
            safe,
            header,
            tokenizer,
            max_tokens,
            render=_single_model_render(cells, model),
        ):
            text = render_single_model(cells, rows, model)
            assert text is not None
            cid = projection_id(sha, first.page, table, model, text)
            output.append(
                replace(
                    first,
                    id=cid,
                    header=header,
                    text=text,
                    tokens=tokenizer.count(header + "\n" + text),
                    source_rows=tuple(rows),
                    source_cells=(),
                )
            )
            scopes[cid] = {
                **proof,
                "basis": "table_single_model",
                "source_chunk_ids": list(
                    dict.fromkeys(
                        [
                            *proof["source_chunk_ids"],
                            declaration.id,
                            *(part.id for part in parts),
                        ]
                    )
                ),
                "single_model_projection": {
                    "source_sha256": sha,
                    "source_table": table,
                    "source_page": first.page,
                    "source_cells": list(cells),
                    "source_cells_sha256": cells_digest(cells),
                    "source_rows": rows,
                    "model_column": 1,
                    "product_id": pid,
                    "model": model,
                    "text_sha256": hashlib.sha256(text.encode()).hexdigest(),
                    "declaration": {
                        "chunk_id": declaration.id,
                        "text": declaration.text,
                        "page": declaration.page,
                    },
                },
            }
    return output, scopes


def project_tables(
    relevant: list[Chunk],
    source: Snapshot,
    statuses: dict[str, str],
    contexts: dict[str, list[dict[str, Any]]],
    tokenizer: Tokenizer,
    max_tokens: int,
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Project multi-model and single-product tables from the same native rows."""
    output: list[Chunk] = []
    result: dict[str, ScopeProof] = {}
    by_id = {chunk.id: chunk for chunk in relevant}
    groups: dict[tuple[str, str], list[Chunk]] = {}
    for chunk in relevant:
        if chunk.kind == "table" and chunk.source_table:
            groups.setdefault((chunk.doc_sha256, chunk.source_table), []).append(chunk)
    current = {
        str(product.get("model", "")).casefold(): pid
        for pid, product in source.products.items()
        if product.get("model")
    }
    for (sha, table), parts in groups.items():
        first = parts[0]
        cells = read_cells(first.source_cells)
        if (
            cells is None
            or any(part.source_cells for part in parts[1:])
            or any(part.page != first.page for part in parts)
        ):
            continue
        if any(
            span["source_sha256"] != sha or span["page"] != first.page
            for cell in cells
            for span in [
                *cell.get("model_spans", []),
                *cell.get("external_axis", {}).get("model_spans", []),
            ]
        ):
            continue
        if any(
            note["pdf_span"]["source_sha256"] != sha
            for cell in cells
            for note in cell.get("external_axis", {}).get("footnotes", [])
        ):
            continue
        cells = recover_missing_property(parts, cells)
        axis = model_axis(cells)
        if axis is None:
            continue
        external = [cell["external_axis"] for cell in cells if "external_axis" in cell]
        axis_source: list[dict[str, str]] | None = None
        if external:
            # The physical header is the original native text immediately before
            # this table, not a matching model string elsewhere in the document.
            axis_source = axis_source_for(first, cells, by_id)
            if axis_source is None:
                continue
        note_sources = footnote_sources_for(first, cells, by_id) if external else []
        source_quotes = {note["quote"] for note in note_sources}
        # Keep proven legacy whole passages in place. A projection does not
        # weaken their all-column current-association rule or reuse their IDs.
        known = [*current, *statuses, *axis]
        native_rows = sorted(
            {
                row
                for cell in cells
                for row in range(cell["row_start"], cell["row_end"])
                if row > 0 or (external and external[0]["first_row_is_data"])
            }
        )
        for column, label in enumerate(axis, 1):
            # A physically proven column label may name its product under the
            # manufacturer's other writing (#900 §9.6 explicit alias table).
            resolved = woo_model(label)
            pid = current.get(resolved)
            if pid is None or statuses.get(resolved, "published") != "published":
                continue
            proof = product_scope(source, sha, pid)
            if not proof["associations"]:
                continue
            boundaries: list[dict[str, Any]] = []
            if first.id in contexts:
                # The exact, physically proven table axis is narrower than an
                # unqualified engineering-range cover heading. Other authored
                # model restrictions remain authoritative — except kinds that
                # cannot restrict a physically proven axis column: a quote
                # naming every axis label covers the axis family rather than
                # narrowing it; a plain topic heading about products outside
                # the axis family restricts its own section; another table's
                # caption titles that table; and a feature-availability note
                # restricts a capability, not which models a spec table
                # covers.
                axis_products = {
                    current[label.casefold()]
                    for label in axis
                    if label.casefold() in current
                }
                boundaries = [
                    boundary
                    for boundary in contexts[first.id]
                    if boundary.get("rating_cover") is not True
                    and not _series_cover_for_axis(boundary, axis, by_id)
                    and not _quote_covers_axis(boundary.get("quote"), axis)
                    and _quote_shares_axis_family(
                        boundary.get("quote"), axis_products, source.products
                    )
                    and not _is_table_caption(boundary.get("quote"))
                    and not _is_feature_availability_note(boundary.get("quote"))
                ]
            review = review_context(first.section, boundaries)
            selected = reviewed_rows(
                sha, first.page, table, cells_digest(cells), review
            )
            if selected is None and boundaries:
                proof = constrain(proof, boundaries)
                if not author_scope_allows(proof, {pid}, source.products):
                    continue
            model = str(source.products[pid]["model"])
            header = f"{model} | p. {first.page}"
            safe = [
                row
                for row in native_rows
                if (selected is None or row in selected)
                and render_projection(cells, column, [row]) is not None
                and safe_rows(cells, column, [row], model, known)
                and all(
                    note["text"] in source_quotes
                    for note in row_footnotes(cells, row, column) or []
                )
            ]
            for rows in _pack_rows(cells, column, safe, header, tokenizer, max_tokens):
                text = render_projection(cells, column, rows)
                assert text is not None
                text = regional_label(sha, table) + text
                used_quotes = {
                    note["text"]
                    for row in rows
                    for note in row_footnotes(cells, row, column) or []
                }
                used_sources = [
                    note for note in note_sources if note["quote"] in used_quotes
                ]
                cid = projection_id(sha, first.page, table, model, text)
                output.append(
                    replace(
                        first,
                        id=cid,
                        header=header,
                        text=text,
                        tokens=tokenizer.count(header + "\n" + text),
                        source_rows=tuple(rows),
                        source_cells=(),
                    )
                )
                result[cid] = {
                    **proof,
                    "source_chunk_ids": list(
                        dict.fromkeys(
                            [
                                *proof["source_chunk_ids"],
                                *(part["chunk_id"] for part in axis_source or []),
                                *(note["chunk_id"] for note in used_sources),
                                *(part.id for part in parts),
                            ]
                        )
                    ),
                    "table_projection": {
                        "source_sha256": sha,
                        "source_table": table,
                        "source_page": first.page,
                        "source_cells": list(cells),
                        "source_cells_sha256": cells_digest(cells),
                        "source_rows": rows,
                        "model_column": column,
                        "product_id": pid,
                        "model": model,
                        "text_sha256": hashlib.sha256(text.encode()).hexdigest(),
                        **(
                            {"reviewed_section": review} if selected is not None else {}
                        ),
                        **({"axis_source": axis_source} if axis_source else {}),
                        **({"footnote_sources": used_sources} if used_sources else {}),
                    },
                }
    single_units, single_scopes = _single_model_units(
        groups, source, statuses, current, contexts, by_id, tokenizer, max_tokens
    )
    output.extend(single_units)
    result.update(single_scopes)
    return output, result
