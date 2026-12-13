"""Prove the original model axis and reject conflicting rows before projection."""

from __future__ import annotations

import hashlib
import re
from typing import Any

from index.chunking import Chunk
from index.publication_proof import TableColumns
from linker_genie.source_models import (
    unknown_models as _unknown_models,
)
from linker_genie.source_roles import (
    pack_model_row,
)

TECHNICAL_DATA = re.compile(
    r"\b(?:Technical\s+Data|Technische\s+Daten)\b", re.IGNORECASE
)


def _blocking_line(
    line: str,
    patterns: dict[str, re.Pattern[str]],
    shapes: set[str],
    families: set[str],
) -> bool:
    """A native row carrying a model reference that cannot inherit the axis."""
    if any(pattern.search(line) for pattern in patterns.values()):
        return True
    return _unknown_models(line, set(), shapes, families=families)


def table_columns(
    chunks: list[Chunk],
    models: dict[int, str],
    patterns: dict[str, re.Pattern[str]],
    statuses: dict[str, str],
    shapes: set[str],
    observed: dict[str, tuple[set[int], bool]],
    families: set[str],
) -> tuple[dict[str, TableColumns], set[str]]:
    """A source column heading authorizes only the immediately following TableItem.

    The chunker records native reading-order provenance. No page radius, generated
    header or repeated generic section name can join independent tables together.
    All fragments of this table retain all columns in their original order.
    """
    by_id = {chunk.id: chunk for chunk in chunks}
    positions = {chunk.id: i for i, chunk in enumerate(chunks)}
    groups: dict[tuple[str, str], list[Chunk]] = {}
    for chunk in chunks:
        if chunk.kind == "table" and chunk.source_table:
            groups.setdefault((chunk.doc_sha256, chunk.source_table), []).append(chunk)
    labels_to_ids = {model.casefold(): pid for pid, model in models.items() if model}
    output: dict[str, TableColumns] = {}
    conflicts: set[str] = set()
    for (_, table_id), parts in groups.items():
        first = parts[0]
        preceding = [by_id[cid] for cid in first.preceding_text if cid in by_id]
        if (
            len(preceding) != len(first.preceding_text)
            or any(
                part.preceding_text != first.preceding_text
                or part.section != first.section
                for part in parts
            )
            or any(
                chunk.kind != "text"
                or chunk.doc_sha256 != first.doc_sha256
                or chunk.section != first.section
                or positions[chunk.id] >= positions[first.id]
                for chunk in preceding
            )
        ):
            conflicts.update(part.id for part in parts)
            continue
        excluded = [part for part in parts if observed[part.id][1]]
        # An explicit component property is not a replacement model-column
        # axis. It remains denied. Only independent native rows with traceable
        # indices can use the already-proven, complete current system columns.
        role_rows: list[dict[str, Any]] = []
        if excluded and (
            any(
                not part.source_rows
                or len(part.source_rows) != len(part.text.splitlines())
                or part.source_rows != tuple(sorted(set(part.source_rows)))
                or any(row < 0 for row in part.source_rows)
                for part in parts
            )
            or any(
                _blocking_line(line, patterns, shapes, families)
                and not pack_model_row(line)
                for part in excluded
                for line in part.text.splitlines()
            )
        ):
            # This is a rejected TableItem, not merely absent column inheritance.
            # Explicit current models in its first fragment must not bypass the
            # group's failure through scope_proofs' direct passage branch.
            conflicts.update(part.id for part in parts)
            continue
        for part in excluded:
            for line, row in zip(part.text.splitlines(), part.source_rows, strict=True):
                # Isolate each authored component row by its own traceable index;
                # the chunker's single-line split is an optimization, not the
                # correctness condition (the German BAT-C datasheet keeps its
                # pack row inside a 17-row fragment).
                if pack_model_row(line):
                    role_rows.append(
                        {
                            "role": "pack_model",
                            "source_chunk_id": part.id,
                            "source_rows": [row],
                            "quote": line,
                        }
                    )
        text = "\n".join(chunk.text for chunk in preceding)
        headings = list(TECHNICAL_DATA.finditer(text))
        if not headings:
            continue
        heading = headings[-1]
        tail = text[heading.end() :]
        written = sorted(
            (match.start(), label, match.group())
            for label, pattern in patterns.items()
            for match in pattern.finditer(tail)
        )
        labels = {label for _, label, _ in written}
        # An unresolved or unpublished code denies itself a column, not the
        # labels that do resolve to published current products of this document
        # (#900: the not-yet-published G11 generation poisoned the whole G10
        # axis). The body width and local-axis checks below still refuse any
        # table whose physical columns do not match the kept axis exactly.
        axis_labels = {
            label
            for label in labels
            if statuses.get(label) == "published" and label in labels_to_ids
        }
        if len(axis_labels) < 2:
            continue
        ordered = list(
            dict.fromkeys(label for _, label, _ in written if label in axis_labels)
        )
        ids = [labels_to_ids[label] for label in ordered]
        if any(
            not observed[part.id][0].issubset(ids)
            for part in parts
            if part not in excluded
        ):
            conflicts.update(part.id for part in parts)
            continue
        rows = [line for part in parts for line in part.text.splitlines()]
        if not rows or any(
            not line.startswith("|")
            or not line.endswith("|")
            or len(line.split("|")) - 2 != len(ids) + 1
            for line in rows
        ):
            conflicts.update(part.id for part in parts)
            continue
        # A native table's own model axis cannot be overwritten by the preceding
        # text. Equal sets do not prove equal column order. Refuse the complete
        # TableItem when a local axis is partial, different or reversed.
        local_conflict = False
        for line in rows:
            if pack_model_row(line):
                continue
            cells = [cell.strip() for cell in line.split("|")[1:-1]]
            local = [
                [label for label, pattern in patterns.items() if pattern.search(cell)]
                for cell in cells[1:]
            ]
            if any(local) and (
                any(len(labels) != 1 for labels in local)
                or [labels_to_ids.get(labels[0]) for labels in local if labels] != ids
            ):
                local_conflict = True
                break
        if local_conflict:
            conflicts.update(part.id for part in parts)
            continue
        offset = 0
        sources = []
        for chunk in preceding:
            if offset + len(chunk.text) > heading.start():
                sources.append(chunk.id)
            offset += len(chunk.text) + 1
        columns: TableColumns = {
            "source_table": table_id,
            "header_chunk_ids": sources,
            "product_ids": ids,
            "labels": [
                next(value for _, key, value in written if key == label)
                for label in ordered
            ],
            "heading": " ".join(heading.group().split()),
        }
        excluded_labels = sorted(labels - axis_labels)
        if excluded_labels:
            columns["excluded_labels"] = excluded_labels
        for part in parts:
            if part in excluded:
                continue
            own_columns: TableColumns = {**columns}
            if excluded:
                own_columns["source_rows"] = list(part.source_rows)
                own_columns["source_chunk_id"] = part.id
                own_columns["text_sha256"] = hashlib.sha256(
                    part.text.encode()
                ).hexdigest()
                own_columns["excluded_role_rows"] = role_rows
            output[part.id] = own_columns
    return output, conflicts
