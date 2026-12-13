"""Release evidence that reaches buyer retrieval with only the reviewed rows."""

from pathlib import Path

from test_publication_columns import ESA, chunks
from test_publication_compiler import compiled_index, manifest

from linker_genie.publication import Snapshot


def test_esa_current_rack_energy_reaches_search_without_collapsed_rows(
    tmp_path: Path,
) -> None:
    loaded = compiled_index(tmp_path, ESA, chunks(ESA))
    try:
        hits = loaded.search(
            "Rack Nominal Energy", "en", [6321], publication=Snapshot.read(manifest())
        )
        target = [h for h in hits if "| Rack Nominal Energy (kWh) | 261.25 |" in h.text]
        assert target and all(h.page == 2 and h.product_ids == (6321,) for h in target)
        for hit in hits:
            assert "52.25 5" not in hit.text
            assert "Derating Temperature (°C) | 45 +45" not in hit.text
            assert "GW125/261-ESA-LCN-G11" not in hit.text
    finally:
        loaded.close()


def test_independent_battery_axis_supersedes_accessory_headings_only(
    tmp_path: Path,
) -> None:
    import json
    from dataclasses import replace

    from index.chunking import Chunk

    fixture = (
        Path(__file__).parent / "fixtures/publication-compiler/battery-section.json"
    )
    native = [Chunk(**item) for item in json.loads(fixture.read_bytes())]
    for edited in (False, True):
        target = tmp_path / str(edited)
        target.mkdir()
        source = list(native)
        if edited:
            source[0] = replace(
                source[0], source_headings=("Only available for HS3-10K-T2-W/G-PX",)
            )
        loaded = compiled_index(target, source[-1].doc_sha256, source)
        try:
            hits = loaded.search(
                "Rated Capacity", "en", [2093], publication=Snapshot.read(manifest())
            )
            assert any(
                "| Rated Capacity [Ah] | 100 |" in h.text and h.page == 121
                for h in hits
            ) == (not edited)
        finally:
            loaded.close()


def test_certificate_only_names_its_current_subject() -> None:
    import json
    from dataclasses import replace

    from test_chunking import Words
    from test_publication import authority

    from index.chunking import Chunk
    from index.publication import compile_publication
    from linker_genie.publication_scope import authorize_chunk

    original = Chunk(
        **json.loads(
            (
                Path(__file__).parent
                / "fixtures/publication-compiler/ht-certificate.json"
            ).read_bytes()
        )
    )
    record = {
        "title": "VDE-AR-N 4110",
        "document_id": "cert",
        "document_revision": "rv1",
        "blob_sha256": original.doc_sha256,
        "product_ids": [9340],
        "type": "certificate",
        "url": "https://site.test/certificate.pdf",
    }
    item = {
        "product_id": 9340,
        "model": "GW120K-HT",
        "product_revision": "v1",
        "documents": ["cert"],
        "brand": "GoodWe",
    }
    source = {
        "schema_version": 1,
        "source_revision": "rev",
        "model_identity_revision": "local",
        "documents": [record],
        "products": [item],
    }
    snap = Snapshot.read(source)
    chunks_out, proofs = compile_publication(
        [original], source, authority(source), Words()
    )
    hits = [c for c in chunks_out if c.id != original.id and c.id in proofs]
    assert len(hits) == 1
    unit = hits[0]
    assert (
        "GW120K-HT" in unit.text and "GW110K" not in unit.text and "kW" not in unit.text
    )
    proof = proofs[unit.id]

    def allowed(text: str) -> bool:
        return bool(
            authorize_chunk(
                original.doc_sha256,
                [9340],
                proof["associations"],
                proof,
                products=snap.products,
                documents=snap.documents,
                chunk_id=unit.id,
                text=text,
            )
        )

    assert allowed(unit.text)
    assert not allowed(unit.text + " 60 kW")
    snap.documents["cert"]["type"] = "manual"
    assert not allowed(unit.text)
    snap.documents["cert"]["type"] = "certificate"
    switched = replace(original, text=original.text.replace("GW120K-HT", "GW110K-HT"))
    changed, _ = compile_publication([switched], source, authority(source), Words())
    assert len(changed) == 1


def test_ht_policy_retains_conditions_and_rejects_a_different_series() -> None:
    import json
    from dataclasses import replace

    from test_chunking import Words
    from test_publication_compiler import warranty_fixture

    from index.chunking import Chunk

    raw, original, _, _ = warranty_fixture()
    pair = [
        Chunk(**c)
        for c in json.loads(
            (
                Path(__file__).parent / "fixtures/publication-compiler/ht-sheet.json"
            ).read_bytes()
        )
    ]
    catalogue = raw["documents"]
    original = [c for c in original if c.doc_sha256 != catalogue[2]["blob_sha256"]]
    catalogue[2]["blob_sha256"] = pair[0].doc_sha256
    for doc in catalogue:
        doc["product_ids"] = [9338]
    raw["products"] = [
        {
            "product_id": 9338,
            "model": "GW100K-HT",
            "brand": "GoodWe",
            "documents": [d["document_id"] for d in catalogue],
            "product_revision": "v1",
        }
    ]
    for changed in (False, True):
        sheet = pair if not changed else [pair[0], replace(pair[1], text="GW100K-HTA")]
        from index.warranty import compile_procedures, compile_terms

        procedures, scopes = compile_procedures(
            original + sheet,
            [],
            {},
            Snapshot.read(raw),
            Words(),
            512,
            restricted_contexts={},
        )
        _, grants = compile_terms(
            original + sheet, procedures, scopes, Words(), 512, restricted_contexts={}
        )
        terms = [o for o in grants.values() if o["basis"] == "warranty_terms"]
        assert bool(terms) is not changed
        for term in terms:
            assert term["warranty_scope"]["conditional"] is True
            assert term["warranty_scope"]["family"][0] == "ht 1100v"


def test_battery_statement_only_releases_the_named_models_own_configuration() -> None:
    import json
    from dataclasses import replace

    from test_chunking import Words

    from index.chunking import Chunk

    original = Chunk(
        **json.loads(
            (
                Path(__file__).parent
                / "fixtures/publication-compiler/battery-configuration.json"
            ).read_bytes()
        )
    )
    doc = {
        "title": "Compatibility Statement of Battery",
        "document_id": "matrix",
        "document_revision": "v2",
        "blob_sha256": original.doc_sha256,
        "product_ids": [1954],
        "type": "compatibility",
        "role": "compatibility_list",
        "url": "https://site.test/matrix.pdf",
    }
    item = {
        "product_id": 1954,
        "model": "GW61.4-BAT-AC-G10",
        "product_revision": "v1",
        "documents": ["matrix"],
        "brand": "GoodWe",
    }
    source = {
        "schema_version": 1,
        "source_revision": "rev",
        "model_identity_revision": "local",
        "documents": [doc],
        "products": [item],
    }
    from index.document_listing import compile_listings
    from linker_genie.publication_scope import authorize_chunk

    snapshot = Snapshot.read(source)
    for altered, status in (
        (False, "published"),
        (True, "published"),
        (False, "unavailable"),
        (False, ""),
    ):
        row = (
            replace(original, text=original.text.replace("| 6 |", "| 11 |"))
            if altered
            else original
        )
        units, proofs = compile_listings(
            [row], snapshot, {"gw61.4-bat-ac-g10": status}, Words(), 512
        )
        excerpts = [u.text for u in units if u.id != row.id and u.id in proofs]
        assert excerpts == (
            []
            if altered or status != "published"
            else ["| Model | GW61.4-BAT-AC-G10 |\n| Modules | 6 |"]
        )
        if units:
            unit = units[0]
            scope = proofs[unit.id]
            for body, revision, allowed in (
                (unit.text, "v2", True),
                (unit.text.replace("| 6 |", "| 11 |"), "v2", False),
                (unit.text, "replaced", False),
            ):
                snapshot.documents["matrix"]["document_revision"] = revision
                accepted = authorize_chunk(
                    row.doc_sha256,
                    [1954],
                    scope["associations"],
                    scope,
                    products=snapshot.products,
                    documents=snapshot.documents,
                    chunk_id=unit.id,
                    text=body,
                )
                assert bool(accepted) is allowed
            snapshot.documents["matrix"]["document_revision"] = "v2"


def test_other_equipment_must_match_the_reviewed_pdf_grid_and_active_product_set() -> (
    None
):
    import json
    from dataclasses import replace

    from index.chunking import Chunk
    from index.table_gate import audit

    raw = Chunk(
        **json.loads(
            (
                Path(__file__).parent / "fixtures/publication-compiler/iot-cloud.json"
            ).read_bytes()
        )
    )
    sha = raw.doc_sha256
    models = [
        "EzManager3000",
        "GM330",
        "GMK330",
        "GW100K-HT",
        "GW120K-HT",
        "GW125/261-ESA-LCN-G10",
        "GW50K-ET-10",
        "SEC3000C",
    ]
    products = {i: {"model": m, "brand": "GoodWe"} for i, m in enumerate(models, 1)}
    related = {
        "evidence": {
            "matrix_reference": {
                "source_sha256": sha,
                "source_table": "docling:p13:#/tables/11",
            }
        }
    }
    key = sha, raw.source_table
    for c, active, sibling, permitted in (
        (raw, set(products), True, True),
        (raw, set(products), False, False),
        (raw, set(products) - {1}, True, False),
        (replace(raw, text=raw.text + " GW50K-ET-10"), set(products), True, False),
        (replace(raw, source_rows=(1, 2)), set(products), True, False),
        (replace(raw, source_cells=()), set(products), True, False),
    ):
        result = audit(
            [c],
            {"evidence": [1]} if sibling else {},
            related,
            {sha: "compatibility"},
            products,
            {sha: active},
        )
        assert (key in result.bare) is not permitted
        assert (result.exempted.get(key) == "reviewed_other_equipment") is permitted
        assert result.coverage["compatibility"]["with_scope"] == 0


def test_changed_grid_cannot_reuse_single_model_row_review() -> None:
    from dataclasses import replace

    from test_table_scope_fixes import compile_all, table_units

    selected = chunks(ESA)
    pos = next(i for i, c in enumerate(selected) if c.source_cells)
    grid = list(selected[pos].source_cells)
    assert grid[8]["text"] == "261.25"
    grid[8] = {**grid[8], "text": "101.9"}
    selected[pos] = replace(selected[pos], source_cells=tuple(grid))
    output, scopes = compile_all(selected)
    assert not table_units(ESA, output, scopes)


def test_matrix_family_depends_on_the_original_heading_and_second_live_sheet() -> None:
    import json
    from dataclasses import replace

    from test_chunking import Words

    from index.chunking import Chunk
    from index.document_listing import compile_listings
    from linker_genie.publication_scope import authorize_chunk

    root = Path(__file__).parent / "fixtures/publication-compiler"
    fragment = Chunk(**json.loads((root / "ht-communications.json").read_bytes()))
    pair = [Chunk(**c) for c in json.loads((root / "ht-sheet.json").read_bytes())]
    docs = [
        {
            "title": name,
            "document_id": name,
            "document_revision": "v1",
            "blob_sha256": sha,
            "product_ids": [9338],
            "type": kind,
            "url": f"https://site.test/{name}.pdf",
        }
        for name, kind, sha in (
            ("matrix", "compatibility", fragment.doc_sha256),
            ("sheet", "datasheet", pair[0].doc_sha256),
        )
    ]
    item = {
        "product_id": 9338,
        "model": "GW100K-HT",
        "product_revision": "v1",
        "documents": ["matrix", "sheet"],
        "brand": "GoodWe",
    }
    source = {
        "schema_version": 1,
        "source_revision": "rev",
        "model_identity_revision": "local",
        "documents": docs,
        "products": [item],
    }
    snapshot = Snapshot.read(source)
    statuses = {"gw100k-ht": "published"}
    original, scopes = compile_listings(
        [fragment, *pair], snapshot, statuses, Words(), 512
    )
    assert len(original) == 1
    unit = original[0]
    assert "GW100K-HT" in unit.text and "GW110K" not in unit.text
    grant = scopes[unit.id]

    def eligible() -> bool:
        return bool(
            authorize_chunk(
                unit.doc_sha256,
                [9338],
                grant["associations"],
                grant,
                products=snapshot.products,
                documents=snapshot.documents,
                chunk_id=unit.id,
                text=unit.text,
            )
        )

    assert eligible()
    for replacement in (
        [fragment, pair[0]],
        [replace(fragment, source_headings=("Exclusive to other units",)), *pair],
        [replace(fragment, source_rows=(0, 1)), *pair],
    ):
        assert not compile_listings(replacement, snapshot, statuses, Words(), 512)[0]
    snapshot.documents["sheet"]["document_revision"] = "changed"
    assert not eligible()
    snapshot.documents["sheet"]["document_revision"] = "v1"
    snapshot.documents["sheet"]["product_ids"] = []
    assert not eligible()


def test_lynx_qualification_requires_the_active_manual_and_overview_note() -> None:
    import json
    from dataclasses import replace

    from test_chunking import Words

    from index.chunking import Chunk
    from index.document_listing import compile_listings
    from linker_genie.publication_scope import authorize_chunk

    root = Path(__file__).parent / "fixtures/publication-compiler"
    manual, matrix, note = [
        Chunk(**c) for c in json.loads((root / "lynx-conditions.json").read_bytes())
    ]
    docs = [
        {
            "title": name,
            "document_id": name,
            "document_revision": "v1",
            "blob_sha256": sha,
            "product_ids": [1949],
            "type": name,
            "url": f"https://site.test/{name}.pdf",
        }
        for name, sha in (
            ("compatibility", matrix.doc_sha256),
            ("manual", manual.doc_sha256),
        )
    ]
    item = {
        "product_id": 1949,
        "model": "LX C101-10",
        "product_revision": "v1",
        "documents": ["manual", "compatibility"],
        "brand": "GoodWe",
    }
    source = {
        "schema_version": 1,
        "source_revision": "rev",
        "model_identity_revision": "local",
        "documents": docs,
        "products": [item],
    }
    snapshot = Snapshot.read(source)
    statuses = {"lx c101-10": "published"}
    original, scopes = compile_listings(
        [manual, matrix, note], snapshot, statuses, Words(), 512
    )
    assert len(original) == 1
    unit = original[0]
    assert "25600" in unit.text and "June 1, 2024" in unit.text
    assert "maximum power" in unit.text and "LX C120" not in unit.text
    grant = scopes[unit.id]

    def eligible(text: str) -> bool:
        return bool(
            authorize_chunk(
                unit.doc_sha256,
                [1949],
                grant["associations"],
                grant,
                products=snapshot.products,
                documents=snapshot.documents,
                chunk_id=unit.id,
                text=text,
            )
        )

    assert eligible(unit.text)
    assert not eligible(unit.text.replace("25600", "26000"))
    for altered in (
        [matrix, note],
        [manual, matrix],
        [replace(manual, text=manual.text.replace("25600", "26000")), matrix, note],
        [manual, matrix, replace(note, text="")],
    ):
        assert not compile_listings(altered, snapshot, statuses, Words(), 512)[0]
    snapshot.documents["manual"]["document_revision"] = "new"
    assert not eligible(unit.text)
    snapshot.documents["manual"]["document_revision"] = "v1"
    snapshot.documents["manual"]["product_ids"] = []
    assert not eligible(unit.text)
