"""Characterization for the pure Docling document-block seam."""

import index.document_blocks as canonical
import index.extract as legacy


def test_clean_keeps_the_historical_pdf_hyphen_and_whitespace_rules() -> None:
    assert (
        canonical.clean("  GW99.99K\ufffeBTR-G10\n  50 / 60  ")
        == "GW99.99K-BTR-G10 50 / 60"
    )


def test_extract_keeps_compatibility_exports_for_document_blocks() -> None:
    assert legacy.clean is canonical.clean
    assert legacy.pages_of is canonical.pages_of
    assert legacy.load_document is canonical.load_document
    assert legacy._blocks is canonical._blocks
    assert legacy._picture_ancestor is canonical._picture_ancestor
    assert legacy._table_rows is canonical._table_rows
