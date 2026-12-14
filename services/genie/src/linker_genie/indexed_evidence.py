"""Select evidence for this request from an immutable, read-only index.

Row membership, original table text and physical anchors belong to the open
generation. A row is only a candidate. Its full set of document bindings must
still be valid in the request's Woo publication, including other models sharing
the passage and any supporting manuals.
"""

from __future__ import annotations

import json
import sqlite3
from collections.abc import Callable, Iterator, Mapping, Sequence
from contextlib import contextmanager
from typing import TYPE_CHECKING, Any

from linker_genie.citation_permit import CitationSources, Permit
from linker_genie.compatibility_physical import physical_key, valid_physical_evidence
from linker_genie.current_citations import CurrentCitations
from linker_genie.evidence_generation import EvidenceGeneration, ProductRows
from linker_genie.hs3_evidence import SOURCES, hs3_anchors
from linker_genie.publication_scope import (
    authorize_chunk,
    projection_group_matches,
    table_header,
    valid_model_scope,
)
from linker_genie.table_projection import (
    native_chunk_id_matches,
    unqualified_table_columns,
)
from linker_genie.warranty_scope import valid_pdf_cover

if TYPE_CHECKING:
    from linker_genie.publication import Snapshot


class IndexedEvidence:
    """Load source evidence once, recheck current permission on each lookup."""

    def __init__(
        self,
        db: sqlite3.Connection,
        meta: Mapping[str, str],
        require_table_anchor: bool,
    ) -> None:
        self._db = db
        self._identity = meta.get("model_identity_revision", "")
        self._table_anchors_required = require_table_anchor
        self._generation = EvidenceGeneration(db, meta)
        with self._generation.read(self._load):
            pass

    def _load(self) -> None:
        db = self._db
        self._citations = CurrentCitations()
        self._rows_by_product: ProductRows = {}
        self._products: dict[int, str] = {}
        self._associations: list[tuple[str, str, str, int]] = []
        self._column_texts: dict[str, str] = {}
        self._anchors: dict[str, Any] = {}
        tables = {
            name
            for (name,) in db.execute(
                "SELECT name FROM sqlite_master WHERE type='table'"
            )
        }
        if not self._identity or not {
            "publication_products",
            "publication_documents",
            "chunk_products",
            "chunk_scopes",
        }.issubset(tables):
            return
        if not self._generation.matches_release():
            return
        self._products = dict(
            db.execute("SELECT product_id, product_revision FROM publication_products")
        )
        self._associations = db.execute(
            "SELECT document_id, document_revision, blob_sha256, product_id FROM publication_documents"
        ).fetchall()
        self._document_groups: dict[tuple[str, int], set[str]] = {}
        for did, _, sha, pid in self._associations:
            self._document_groups.setdefault((sha, pid), set()).add(did)
        self._rows_by_product = self._generation.rows_by_product()
        self._column_texts = self._prepare_table_texts()
        self._anchors = self._external_axis_anchors()

    @contextmanager
    def current(
        self,
        snapshot: Snapshot,
        requested: Sequence[int] | None,
        lang: str,
        wait: Callable[[], None] | None = None,
        *,
        doc_types: Sequence[str] | None = None,
        include_fragments: bool = False,
    ) -> Iterator[tuple[Snapshot, list[int] | None, dict[int, Permit]]]:
        """Keep ranking, text and neighbours in the authorized SQLite snapshot.

        Check eligibility before starting an external encoder. Release the
        transaction and reader during that wait, then resume only if this
        connection still sees the same commit and the Woo input is intact.
        """
        if not self._identity or self._identity != snapshot.model_identity_revision:
            yield snapshot, [], {}
            return
        with self._generation.read(self._load) as generation:
            publication = self._citations.capture(snapshot)
            products, permits = self._authorized(
                publication, requested, lang, doc_types, include_fragments
            )
            if not permits or wait is None:
                yield publication, products, permits
                return
        wait()
        with self._generation.read(self._load) as resumed:
            if resumed != generation or snapshot != publication:
                yield publication, [], {}
                return
            yield publication, products, permits

    def _authorized(
        self,
        snapshot: Snapshot,
        requested: Sequence[int] | None,
        lang: str,
        doc_types: Sequence[str] | None,
        include_fragments: bool,
    ) -> tuple[list[int] | None, dict[int, Permit]]:
        allowed = {
            pid
            for pid, revision in self._products.items()
            if pid in snapshot.products
            and snapshot.products[pid]["product_revision"] == revision
        }
        # Products in this generation have canonical IDs. Mixed storefront IDs
        # would otherwise narrow to only the untranslated part of the request.
        canonical = (
            None
            if requested is None
            else list(
                dict.fromkeys(
                    pid
                    for item in requested
                    if (pid := snapshot.canonical(item)) is not None and pid in allowed
                )
            )
        )
        wanted = allowed if canonical is None else set(canonical)
        # Use the sealed document kind from the same generation as the row.
        # A datasheet cannot satisfy a manual-only request, even if both
        # documents belong to the same product.
        rows = {
            row
            for pid in wanted
            for (kind, passage), group in self._rows_by_product.get(pid, {}).items()
            if passage or include_fragments
            if not doc_types or kind in doc_types
            for row in group
        }
        if not rows:
            return canonical, {}
        return canonical, self._citations.select(
            lang,
            rows,
            wanted,
            lambda missing: self._check_rows(snapshot, lang, allowed, missing),
        )

    def _check_rows(
        self, snapshot: Snapshot, lang: str, allowed: set[int], rows: set[int]
    ) -> dict[int, tuple[Permit, ...]]:
        associations: dict[str, list[dict[str, Any]]] = {}
        for did, revision, sha, pid in self._associations:
            current = snapshot.documents.get(did)
            if (
                pid not in allowed
                or current is None
                or current["document_revision"] != revision
                or current["blob_sha256"] != sha
                or pid not in current["product_ids"]
            ):
                continue
            associations.setdefault(sha, []).append(
                {
                    "document_id": did,
                    "document_revision": revision,
                    "blob_sha256": sha,
                    "url": current["url"],
                    "product_id": pid,
                    "product_revision": self._products[pid],
                }
            )
        output: dict[int, tuple[Permit, ...]] = {}

        def checked_model_scope(
            proof: Mapping[str, Any],
            ids: Sequence[int],
            products: Mapping[int, Mapping[str, Any]],
            *,
            sha: str,
            chunk_id: str,
            text: str,
        ) -> bool:
            # Nested certificate origins carry their own proof, even if they
            # refer to the same source chunk as an indexed row.
            if proof is not current_proof:
                return valid_model_scope(
                    proof, ids, products, sha=sha, chunk_id=chunk_id, text=text
                )
            if chunk_id not in self._citations.model_proofs:
                self._citations.model_proofs[chunk_id] = valid_model_scope(
                    proof, ids, products, sha=sha, chunk_id=chunk_id, text=text
                )
            return self._citations.model_proofs[chunk_id]

        sources = CitationSources(snapshot, lang, self._anchors)
        for row, sha, raw_ids, cid, page, text, raw_proof in self._db.execute(
            "SELECT c.rowid, c.doc_sha256, cp.product_ids, c.id, c.page, c.text, s.proof "
            "FROM chunks c JOIN chunk_products cp ON cp.chunk_id=c.id "
            "JOIN chunk_scopes s ON s.chunk_id=c.id "
            "WHERE c.rowid IN (SELECT value FROM json_each(?))",
            (json.dumps(sorted(rows)),),
        ):
            current_proof = json.loads(raw_proof)
            if not projection_group_matches(current_proof, self._document_groups):
                continue
            if current_proof.get("model_identity_revision") != self._identity:
                continue
            ids = set(json.loads(raw_ids))
            if not ids or not ids.issubset(allowed):
                continue
            product_ids = sorted(ids)
            authorized = authorize_chunk(
                sha,
                product_ids,
                associations.get(sha, []),
                current_proof,
                products=snapshot.products,
                documents=snapshot.documents,
                chunk_id=cid,
                page=page,
                text=text,
                external_axis_anchors=self._anchors,
                require_table_anchor=self._table_anchors_required,
                model_scope_check=checked_model_scope,
            )
            if not authorized:
                continue
            if cid not in self._citations.table_headers:
                self._citations.table_headers[cid] = table_header(
                    current_proof,
                    product_ids,
                    snapshot.products,
                    chunk_id=cid,
                    text=text,
                    projection_check=checked_model_scope,
                )
            header = self._citations.table_headers[cid]
            column_text = self._column_texts.get(cid)
            if header is None or column_text == "":
                continue
            # Authorization covers the entire source group. Bind the document,
            # support and conditions from the same association as its owner.
            by_owner: dict[int, Permit] = {}
            for association in authorized:
                owner = association["product_id"]
                if owner in by_owner:
                    continue
                permit = sources.permit(association, product_ids, current_proof, text)
                if permit is None:
                    break
                permit["table_header"] = header
                if column_text is not None:
                    permit["table_text"] = column_text
                by_owner[owner] = permit
            else:
                output[row] = tuple(by_owner.values())
        return output

    def _prepare_table_texts(self) -> dict[str, str]:
        """Reconstruct source conditions once per opened immutable generation.

        Native table fragments without grants and notes in other passages can
        constrain a row. Keep the complete source order, independent of the
        first requested products. No Woo permission is decided at load time.
        """
        scopes = {
            cid: json.loads(proof)
            for cid, proof in self._db.execute(
                # Qualified projections are excluded by their presence alone.
                # Keep the complete proof for all other native/single tables.
                "SELECT s.chunk_id, CASE WHEN json_type(s.proof,'$.table_projection') "
                """IS NOT NULL THEN '{"basis":"table_projection"}' ELSE s.proof END """
                "FROM chunk_scopes s JOIN chunks c ON c.id=s.chunk_id WHERE c.kind='table'"
            )
        }
        chunks = self._db.execute(
            "SELECT doc_sha256,page,kind,id,text FROM chunks ORDER BY rowid"
        ).fetchall()
        return unqualified_table_columns(chunks, scopes)

    def _external_axis_anchors(self) -> dict[str, Any]:
        """Read table digests and recheck HS3 source text under separate keys."""
        row = self._db.execute(
            "SELECT value FROM meta WHERE key = 'external_axis_anchors'"
        ).fetchone()
        source_rows = self._db.execute(
            "SELECT id,doc_sha256,page,kind,text FROM chunks WHERE id IN "
            "(SELECT value FROM json_each(?))",
            (json.dumps(list(SOURCES)),),
        ).fetchall()
        source_anchors = hs3_anchors(source_rows)
        from linker_genie.hs3_warranty_terms import ALL_SOURCES as HS3_WARRANTY_SOURCES
        from linker_genie.hs3_warranty_terms import anchors as hs3_warranty_anchors

        warranty_rows = self._db.execute(
            "SELECT id,doc_sha256,page,kind,text FROM chunks WHERE id IN "
            "(SELECT value FROM json_each(?))",
            (json.dumps(list(HS3_WARRANTY_SOURCES)),),
        ).fetchall()
        source_anchors.update(hs3_warranty_anchors(warranty_rows))
        from linker_genie.compatibility_esa import SOURCES as ESA_SOURCES
        from linker_genie.compatibility_esa import source_anchors as esa_source_anchors

        esa_rows = self._db.execute(
            "SELECT id,doc_sha256,page,kind,text FROM chunks WHERE id IN "
            "(SELECT value FROM json_each(?))",
            (json.dumps(list(ESA_SOURCES)),),
        ).fetchall()
        source_anchors.update(esa_source_anchors(esa_rows))
        if row is None:
            return source_anchors
        try:
            anchors = json.loads(row[0])
        except (TypeError, ValueError):
            return {}
        if not isinstance(anchors, dict):
            return {}
        verified: dict[str, Any] = {}
        for table_id, anchor in anchors.items():
            if not isinstance(table_id, str) or not isinstance(anchor, dict):
                continue
            if anchor.get("kind") == "esa_iot_row":
                from linker_genie.compatibility_esa import row_key as esa_row_key
                from linker_genie.compatibility_esa import valid_row as valid_esa_row

                sha, page, cid, text = (
                    anchor.get("source_sha256"),
                    anchor.get("source_page"),
                    anchor.get("target_chunk_id"),
                    anchor.get("source_text"),
                )
                if (
                    isinstance(sha, str)
                    and type(page) is int
                    and isinstance(cid, str)
                    and isinstance(text, str)
                    and table_id == esa_row_key(cid)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                        (cid,),
                    ).fetchone()
                    == (sha, page, "table", text)
                    and native_chunk_id_matches(sha, page, "table", text, cid)
                    and valid_esa_row(anchor, sha, cid, text)
                ):
                    verified[table_id] = anchor
                continue
            if anchor.get("kind") in {"series_axis", "iot_matrix"}:
                sha = anchor.get("source_sha256")
                page = anchor.get("source_page")
                cid = anchor.get("target_chunk_id")
                text = anchor.get("source_text")
                kind = "text" if anchor["kind"] == "series_axis" else "table"
                if (
                    isinstance(sha, str)
                    and type(page) is int
                    and isinstance(cid, str)
                    and isinstance(text, str)
                    and table_id == physical_key(cid)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                        (cid,),
                    ).fetchone()
                    == (sha, page, kind, text)
                    and native_chunk_id_matches(sha, page, kind, text, cid)
                    and valid_physical_evidence(anchor, sha, cid, text)
                ):
                    verified[table_id] = anchor
                continue
            if anchor.get("kind") == "policy_text":
                sha, page, text, lang, section = (
                    anchor.get("source_sha256"),
                    anchor.get("source_page"),
                    anchor.get("text"),
                    anchor.get("lang"),
                    anchor.get("section"),
                )
                if (
                    isinstance(sha, str)
                    and type(page) is int
                    and isinstance(text, str)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text,lang,section FROM chunks WHERE id = ?",
                        (table_id,),
                    ).fetchone()
                    == (sha, page, "text", text, lang, section)
                    and native_chunk_id_matches(sha, page, "text", text, table_id)
                ):
                    verified[table_id] = anchor
                continue
            if anchor.get("kind") == "pdf_cover":
                sha, page, cover_text = (
                    anchor.get("source_sha256"),
                    anchor.get("source_page"),
                    anchor.get("text"),
                )
                if (
                    isinstance(sha, str)
                    and isinstance(cover_text, str)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                        (table_id,),
                    ).fetchone()
                    == (sha, page, "text", cover_text)
                    and valid_pdf_cover(anchor, sha, table_id, cover_text)
                ):
                    verified[table_id] = anchor
                continue
            origins = anchor.get("axis_source")
            sha, page = anchor.get("source_sha256"), anchor.get("source_page")
            if (
                not isinstance(sha, str)
                or type(page) is not int
                or not isinstance(origins, list)
                or any(
                    not isinstance(origin, dict)
                    or not isinstance(origin.get("chunk_id"), str)
                    or not isinstance(origin.get("text"), str)
                    for origin in origins
                )
            ):
                continue
            table = self._db.execute(
                "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?", (table_id,)
            ).fetchone()
            if (
                table is None
                or table[:3] != (sha, page, "table")
                or not native_chunk_id_matches(sha, page, "table", table[3], table_id)
            ):
                continue
            if "compatibility_section" in anchor:
                if (
                    self._db.execute(
                        "SELECT section FROM chunks WHERE id = ?", (table_id,)
                    ).fetchone()
                    != (anchor["compatibility_section"],)
                    or anchor.get("compatibility_table_text") != table[3]
                ):
                    continue
            if "overview_section" in anchor and self._db.execute(
                "SELECT section FROM chunks WHERE id = ?", (table_id,)
            ).fetchone() != (anchor["overview_section"],):
                continue
            if anchor.get("kind") == "policy_table" or "overview_fragments" in anchor:
                fragments = (
                    anchor.get("fragments")
                    if anchor.get("kind") == "policy_table"
                    else anchor.get("overview_fragments")
                )
                if (
                    not isinstance(fragments, list)
                    or not fragments
                    or any(
                        not isinstance(fragment, dict)
                        or not isinstance(fragment.get("chunk_id"), str)
                        or not isinstance(fragment.get("text"), str)
                        or not isinstance(fragment.get("rows"), list)
                        or not native_chunk_id_matches(
                            sha, page, "table", fragment["text"], fragment["chunk_id"]
                        )
                        or self._db.execute(
                            "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                            (fragment["chunk_id"],),
                        ).fetchone()
                        != (sha, page, "table", fragment["text"])
                        for fragment in fragments
                    )
                ):
                    continue
            if any(
                self._db.execute(
                    "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                    (origin["chunk_id"],),
                ).fetchone()
                != (sha, page, "text", origin["text"])
                or not native_chunk_id_matches(
                    sha, page, "text", origin["text"], origin["chunk_id"]
                )
                for origin in origins
            ):
                continue
            notes = anchor.get("footnote_sources", [])
            if not isinstance(notes, list):
                notes = []
            verified_notes = []
            for note in notes:
                if (
                    not isinstance(note, dict)
                    or type(note.get("page")) is not int
                    or not isinstance(note.get("chunk_id"), str)
                    or not isinstance(note.get("text"), str)
                    or not isinstance(note.get("quote"), str)
                    or note.get("lang") not in ("en", "de")
                    or note["text"].splitlines().count(note["quote"]) != 1
                    or not native_chunk_id_matches(
                        sha, note["page"], "text", note["text"], note["chunk_id"]
                    )
                    or self._db.execute(
                        "SELECT doc_sha256,page,kind,text,lang FROM chunks WHERE id = ?",
                        (note["chunk_id"],),
                    ).fetchone()
                    != (sha, note["page"], "text", note["text"], note["lang"])
                ):
                    continue
                verified_notes.append(note)
            verified[table_id] = {**anchor, "footnote_sources": verified_notes}
        verified.update(source_anchors)
        return verified
