"""Opening an authorised bilingual PDF must not drop a buyer on its ratings grid."""

import sqlite3
from contextlib import closing

import pytest

from linker_genie import retrieval
from linker_genie.chat_documents import FileRequest


@pytest.mark.parametrize("lang,expected", [("de", [10, 4]), ("en", [39, 33])])
def test_manual_navigation_is_limited_to_current_ranked_edition_and_permission(
    lang: str, expected: list[int]
) -> None:
    with closing(sqlite3.connect(":memory:")) as db:
        db.executescript("""
            CREATE TABLE chunks(doc_sha256,section,text,page);
            CREATE TABLE documents(sha256,doc_type);
            INSERT INTO documents VALUES ('edition','manual'),('other','manual'),('product-sheet','datasheet');
        """)
        content = "One current heading with enough authorised words to describe an installation step for these equipment models."
        for i, heading in [
            (8, "2.4. Datenblatt"),
            (4, "1.1. Anwendungsbereich"),
            (33, "1.1. Application Scope"),
            (39, "INSTALLATION INSTRUCTIONS"),
            (10, "3.1.1. Anforderungen an die Installationsumgebung"),
            (7, "Installation Instructions"),
            (5, "Installation Instructions"),
            (6, "Installation Instructions"),
            (2, "Installation Instructions"),
        ]:
            db.execute(
                "INSERT INTO chunks(rowid,doc_sha256,section,text,page) VALUES (?,?,?,?,?)",
                (
                    i,
                    {5: "other", 6: "product-sheet"}.get(i, "edition"),
                    heading,
                    content if i != 2 else "x",
                    i,
                ),
            )
        scope = [8, 4, 33, 39, 10, 5, 6, 2]
        assert retrieval.manual_entries(db, scope, [8, 6], lang) == expected
        assert retrieval.manual_entries(db, [8], [8], lang) == []
        assert retrieval.manual_entries(db, scope, [], lang) == []


@pytest.mark.parametrize(
    "lang,install,expected",
    [("en", True, 39), ("de", True, 10), ("de", False, 4), ("en", False, 33)],
)
def test_file_link_uses_localised_chapter_not_neighbouring_table(
    lang: str, install: bool, expected: int
) -> None:
    from types import SimpleNamespace
    from typing import cast

    from linker_genie.publication import Snapshot

    doc = {
        "url": "https://de-linker.com/a.pdf",
        "type": "manual",
        "document_revision": "live",
        "product_ids": [19],
        "lang": "de",
    }
    permission = cast(Snapshot, SimpleNamespace(documents={"bilingual": doc}))
    hit = {
        "doc_type": "manual",
        "doc_url": doc["url"],
        "document_id": "bilingual",
        "document_revision": "live",
        "product_ids": [19],
        "evidence_product_id": 19,
    }
    pages = [
        {**hit, "page": 8, "section": "2.4. Datenblatt", "text": "H2-10K-T3 | 10 kW"}
    ]
    for page, section in [
        (4, "1.1. Anwendungsbereich"),
        (10, "3.1.1. Anforderungen an die Installationsumgebung"),
        (33, "1.1. Application Scope"),
        (39, "Installation Instructions"),
    ]:
        pages.append(
            {**hit, "page": page, "section": section, "text": "Opening passage"}
        )
    files = FileRequest(19, "H2-10K-T3", ("manual",), installation=install)
    assert [p["page"] for p in files.pages(pages, permission, lang)] == [expected]
