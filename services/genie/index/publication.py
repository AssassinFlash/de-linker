"""Public entry points for native evidence and full publication compilation."""

from __future__ import annotations

from typing import Any

from index.certificate_fragments import (
    compile_certificate_fragments as compile_certificate_fragments,
)
from index.certificate_units import (
    compile_certificate_subjects as compile_certificate_subjects,
)
from index.chunking import MAX_TOKENS, Chunk, Tokenizer
from index.inventory import inventory as inventory
from index.native_columns import table_columns
from index.native_scope import _recognized as _recognized
from index.native_scope import compile_native
from index.publication_proof import ScopeProof as ScopeProof
from index.table_compiler import compile_scopes
from linker_genie.publication import PublicationClient

# Retain the low-level entry used by the native column regression suite.
_table_columns = table_columns


def applicability(
    chunks: list[Chunk], manifest: dict[str, Any], authority: PublicationClient
) -> dict[str, list[int]]:
    """Compatibility view of the complete scope proof written by a new build."""
    return {
        cid: proof["product_ids"]
        for cid, proof in scope_proofs(chunks, manifest, authority).items()
    }


def scope_proofs(
    chunks: list[Chunk], manifest: dict[str, Any], authority: PublicationClient
) -> dict[str, ScopeProof]:
    """Read proofs for the native text without generating derived answer units."""
    return compile_native(chunks, manifest, authority).proofs


def compile_publication(
    chunks: list[Chunk],
    manifest: dict[str, Any],
    authority: PublicationClient,
    tokenizer: Tokenizer,
    max_tokens: int = MAX_TOKENS,
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Original strict passages plus automatic per-model source answer units.

    Run before embedding: the model must see the selected current column's
    text, never the old multi-model text with merely narrower permission IDs.
    """
    return compile_scopes(chunks, manifest, authority, tokenizer, max_tokens)
