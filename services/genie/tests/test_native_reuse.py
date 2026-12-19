"""A paired release can reuse verified native data but never its old authority."""

from __future__ import annotations

import hashlib
import json
import time
from contextlib import closing
from dataclasses import asdict
from pathlib import Path
from typing import Any

import pytest

from index import build, native_reuse


def test_parser_profile_covers_native_code_and_locked_dependencies(
    tmp_path: Path,
) -> None:
    from shutil import copyfile

    root = Path(__file__).resolve().parents[1]
    baseline = native_reuse.parser_profile(root)
    for name in [*native_reuse.PARSER_FILES, "uv.lock"]:
        (tmp_path / name).parent.mkdir(parents=True, exist_ok=True)
        copyfile(root / name, tmp_path / name)
    lock = tmp_path / "uv.lock"
    lock.write_text(
        lock.read_text().replace(
            'name = "docling"\nversion = "2.136.0"',
            'name = "docling"\nversion = "2.136.1"',
        )
    )
    assert native_reuse.parser_profile(tmp_path) != baseline
    copyfile(root / "uv.lock", lock)
    (tmp_path / "index/parse.py").write_text("changed")
    assert native_reuse.parser_profile(tmp_path) != baseline


def test_parser_profile_aliases_require_an_exact_explicit_match(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    current = native_reuse.PARSER_PROFILE
    alias = "a" * 64
    monkeypatch.setattr(native_reuse, "PARSER_PROFILE_ALIASES", (alias,))

    assert native_reuse.parser_profile_allowed(current)
    assert native_reuse.parser_profile_allowed(alias)
    assert not native_reuse.parser_profile_allowed("b" * 64)


def test_reuse_only_accepts_a_newer_lease_for_the_original_content() -> None:
    native = native_reuse.NativeCorpus(
        "https://site.test", "s", "m", 42, build.Chunked([], [], [], [], set(), 0.0), {}
    )
    for field, wrong in [
        ("epoch", 42),
        ("model_identity_revision", "other"),
        ("source_revision", "other"),
    ]:
        lease = {
            "epoch": 43,
            "source_revision": "s",
            "model_identity_revision": "m",
            field: wrong,
        }
        with pytest.raises(RuntimeError):
            native.authorize(
                "https://site.test",
                {"source_revision": "s", "model_identity_revision": "m"},
                lease,
            )


def archived(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, *, single: bool = False
) -> tuple[Path, dict[str, Any], dict[str, Any], dict[str, Any]]:
    from test_publication import manifest

    from index import corpus, parse, store
    from index.chunking import Chunk
    from linker_genie.embedding import GeminiEmbedder, pack, sha256_of
    from linker_genie.preparation import RUNTIME_SERVING_REVISION
    from linker_genie.retrieval import DocumentIndex

    data = manifest()
    # The one source passage names MODEL-1 only. A second product binding
    # is an incomplete publication even if the mock ACK claims success.
    if single:
        data["products"] = data["products"][:1]
        data["documents"][0]["product_ids"] = [1]
    pdf = b"fixture"
    sha = hashlib.sha256(pdf).hexdigest()
    data["documents"][0]["blob_sha256"] = sha
    base = tmp_path / "builds" / "original"
    docs = base / "corpus"
    path = base / "index.sqlite"
    (tmp_path / f"{sha}.pdf").write_bytes(pdf)
    (tmp_path / sha).mkdir()
    stamp = parse.ParseStatus(
        sha,
        "docling 2.136.0",
        "success",
        1,
        parser_revision=native_reuse.PARSER_REVISION,
    )
    (tmp_path / sha / "status.json").write_text(json.dumps(asdict(stamp)))
    row = corpus.DocumentRow(
        sha,
        ("https://site.test/shared.pdf",),
        "Shared",
        "Gemeinsam",
        (),
        tuple(p["model"] for p in data["products"]),
        "datasheet",
        "en",
        1,
        "indexed",
    )
    text = "MODEL-1 stores nominal energy"
    chunk = Chunk("A", sha, 1, "", "text", "", text, "en", 10)
    # A stale proof from the input generation must never grant a passage.
    meta = corpus.Meta(
        "original",
        GeminiEmbedder.model,
        3072,
        "docling 2.136.0",
        512,
        embedding=GeminiEmbedder.fingerprint,
        publication={"manifest": data, "chunk_products": {}, "chunk_scopes": {}},
        serving_revision=RUNTIME_SERVING_REVISION,
        recipe_revision="old",
        model_identity_revision=data["model_identity_revision"],
        activation_epoch=42,
    )
    corpus.write(
        docs,
        meta,
        [row],
        [(p["product_id"], p["model"]) for p in data["products"]],
        [chunk],
        [pack([1.0] + [0.0] * 3071)],
    )
    store.export(docs, path)
    with closing(DocumentIndex(path, encoder=None)) as idx:
        loaded = idx.loaded()
    checksum = sha256_of(path)
    original = {
        "source": "https://site.test",
        "version": base.name,
        "file": {"name": path.name, "sha256": checksum, "bytes": path.stat().st_size},
        "parser": meta.parser,
        "activation_epoch": 42,
        "permission_coverage": {"total_chunks": 1, "projected_chunks": 0},
        "chunks": 1,
        **{
            k: loaded[k]
            for k in (
                "source_revision",
                "model_identity_revision",
                "recipe_revision",
                "serving_revision",
            )
        },
    }
    (base / "manifest.json").write_text(json.dumps(original))
    (base / "coverage.json").write_text(
        json.dumps([asdict(build.Coverage(sha, row.urls[0], "indexed", 1, 1, 1, {}))])
    )
    monkeypatch.setattr(
        native_reuse,
        "CORPUS_SEAL",
        native_reuse.digest(
            {name: sha256_of(base / name) for name in native_reuse.CORPUS_FILES}
        ),
    )
    remote = {
        "current": base.name,
        "index_version": base.name,
        "sha256": checksum,
        "sha256_ok": True,
        "activation": {
            **loaded,
            "epoch": 42,
            "sha256": checksum,
            "consumer": "knowledge",
        },
    }
    return path, loaded, remote, data


@pytest.mark.parametrize(
    "change",
    [
        "checksum",
        "epoch",
        "parser",
        "origin",
        "intermediate",
        "manifest",
        "active",
        "pdf",
    ],
)
def test_reuse_refuses_unverified_inputs(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, change: str
) -> None:
    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    match change:
        case "checksum":
            remote["sha256"] = "wrong"
        case "epoch":
            remote["activation"]["epoch"] = 43
        case "parser":
            next(tmp_path.glob("*/status.json")).write_text("{}")
        case "origin":
            loaded["source_revision"] = "wrong"
        case "intermediate":
            (path.parent / "corpus/chunks.jsonl").write_text("[]")
        case "manifest":
            (path.parent / "manifest.json").write_text("{}")
        case "active":
            remote["current"] = "other"
        case "pdf":
            next(tmp_path.glob("*.pdf")).write_bytes(b"changed")
    with pytest.raises((RuntimeError, KeyError)):
        native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)


@pytest.mark.parametrize("projections", [False, True])
@pytest.mark.parametrize("complete", [False, True])
def test_reuse_runs_fresh_leased_identification_without_a_parser_cache_write_or_model_call(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, projections: bool, complete: bool
) -> None:
    import httpx
    from test_chunking import Words

    import paired_release
    import publication_worker
    import publish_index
    from index import corpus, parse, paths, tokenizer
    from linker_genie.retrieval import DocumentIndex

    path, loaded, remote, manifest = archived(tmp_path, monkeypatch, single=complete)
    tmp_path.chmod(0o700)
    rest = tmp_path / "rest.json"
    rest.write_text(
        json.dumps(
            {
                "site_url": "https://site.test",
                "username": "fixture",
                "application_password": "unused",
            }
        )
    )
    for key, value in {
        "LINKER_PUBLICATION_JOBS_URL": "https://site.test/wp-json/linker/v1/publication/jobs",
        "LINKER_PUBLICATION_USER": "user",
        "LINKER_PUBLICATION_PASSWORD": "fixture",
        "GENIE_SERVICE_TOKEN": "fixture",
    }.items():
        monkeypatch.setenv(key, value)
    monkeypatch.setattr(paths, "PDF_DIR", tmp_path)
    monkeypatch.setattr(paths, "PARSED_DIR", tmp_path)
    monkeypatch.setattr(publication_worker, "INDEX_DIR", tmp_path)
    monkeypatch.setattr("publication_worker.sys.platform", "darwin")
    monkeypatch.setattr(publication_worker, "read_loaded", lambda *_: dict(loaded))
    monkeypatch.setattr(publish_index, "release", lambda *a, **k: remote)
    monkeypatch.setattr(tokenizer.HFTokenizer, "from_pretrained", lambda *_: Words())
    for owner, name in [
        (parse, "run"),
        (build, "chunk_all"),
        *([] if projections else [(build, "EmbeddingCache")]),
        (build, "document_embedder"),
        (publication_worker, "fetch_inventory"),
    ]:
        monkeypatch.setattr(
            owner,
            name,
            lambda *a, **k: pytest.fail("unexpected extraction or provider access"),
        )
    trace = []
    selected = ["old"]

    def runtime(_: Any, action: str) -> dict[str, Any]:
        if action == "activate":
            trace.append("activate")
            selected[0] = "new"
        return {"current": selected[0]}

    monkeypatch.setattr(paired_release.Runtime, "call", runtime)

    def service(request: httpx.Request) -> httpx.Response:
        body = json.loads(request.content)
        endpoint = request.url.path.split("/")[-1]
        trace.append(endpoint)
        if endpoint == "claim":
            return httpx.Response(
                200,
                json={
                    "job": {
                        "manifest": manifest,
                        "job_id": "job",
                        "lease_token": "lease",
                        "activation_epoch": 43,
                        "lease_expires_at": int(time.time()) + 300,
                        "source_revision": manifest["source_revision"],
                        "model_identity_revision": manifest["model_identity_revision"],
                        "recipe_revision": body["recipe_revision"],
                    }
                },
            )
        assert body["lease_token"] == "lease" and body["activation_epoch"] == 43
        if endpoint == "identify":
            assert "MODEL-1" in body["texts"][0]
            return httpx.Response(
                200,
                json={
                    "model_identity_revision": manifest["model_identity_revision"],
                    "models": [{"model": "MODEL-1", "status": "published"}],
                },
            )
        assert endpoint == "ack" and body["status"] == "ready"
        return httpx.Response(200, json={"accepted": True, "complete": True})

    original = httpx.Client
    monkeypatch.setattr(
        httpx,
        "Client",
        lambda *a, **k: original(
            *a, **{**k, "transport": httpx.MockTransport(service)}
        ),
    )

    def publish(directory: Path, *args: Any, **kwargs: Any) -> dict[str, Any]:
        assert kwargs["activation"]["epoch"] == 43
        meta = corpus.read_meta(directory / "corpus")
        assert meta.publication["chunk_products"] == {"A": [1]}
        kwargs["before_activate"]()
        with closing(DocumentIndex(directory / "index.sqlite", encoder=None)) as idx:
            loaded.update(idx.loaded())
        return {"index_version": directory.name}

    monkeypatch.setattr(publish_index, "publish", publish)
    args = [
        "--host",
        "synthetic",
        "--previous",
        "old",
        "--candidate",
        "new",
        "--worker-id",
        "test",
        "--journal",
        str(tmp_path / "journal"),
        "--loaded-url",
        "http://localhost/knowledge/loaded",
        "--verify-reuse",
        str(path),
        "--rest-config",
        str(rest),
    ]
    if projections:
        cache = build.EmbeddingCache(tmp_path / "embedding-cache.sqlite")
        ch, vec = next(corpus.read_chunks(path.parent / "corpus"))
        key = cache._key(
            json.dumps(paired_release.CachedEmbedder().fingerprint, sort_keys=True),
            build.passage(ch, "Shared"),
        )
        cache._db.execute("INSERT INTO vectors VALUES(?,?)", (key, vec))
        cache._db.commit()
        cache.close()
        args[args.index("--verify-reuse")] = "--recompile-from"
        with pytest.raises(SystemExit):
            paired_release.main(["preflight", *args])
        args.extend(
            [
                "--projection-sha256",
                paired_release.reuse_digest(path, "original", 42)[1],
            ]
        )
    assert paired_release.main(["preflight", *args]) == 0 and trace == []
    if not complete:
        assert paired_release.main(["publish", *args]) != 0
        assert trace == ["claim", "identify"] and selected == ["old"]
        assert (
            json.loads((tmp_path / "journal").read_bytes())["phase"]
            == "restored_before_activation"
        )
        return
    assert paired_release.main(["publish", *args]) == 0
    assert trace == ["claim", "identify", "activate", "ack"]
    assert loaded["activation_epoch"] == 43
    assert (
        not (tmp_path / "journal").exists()
        and (tmp_path / "embedding-cache.sqlite").exists() is projections
    )


def test_projection_rebuild_requires_the_native_prefix_and_existing_vectors(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from dataclasses import replace

    import paired_release

    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    native = native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)
    raw = native.chunked.chunks[0]
    derived = replace(raw, id="B", text="Approved projection")
    a = native.vectors[raw.id][1]
    b = b"b" * len(a)
    with pytest.raises(RuntimeError, match="membership"):
        native.reattach([raw, derived])
    native.verify_projections([raw, derived], [a, b])
    with pytest.raises(RuntimeError, match="prefix"):
        native.verify_projections([derived, raw], [b, a])
    with pytest.raises(RuntimeError, match="retained"):
        native.verify_projections([raw, derived], [b, b])
    with pytest.raises(RuntimeError):
        native.verify_projections([raw, raw], [a, a])
    with pytest.raises(RuntimeError):
        native.verify_projections([raw, derived], [a, b"short"])
    expected = paired_release.reuse_digest(path, "original", 42)[1]
    # These are archival inputs with no current grants at all. Equality
    # proves vector preservation, never permission to activate the archive.
    with pytest.raises(RuntimeError, match="coverage"):
        paired_release.verify_projections(
            expected, path.parent, {"activation_epoch": 41}, 42
        )
    for digest, prior in [("f" * 64, 41), (expected, 42)]:
        with pytest.raises(RuntimeError):
            paired_release.verify_projections(
                digest, path.parent, {"activation_epoch": prior}, 42
            )


def test_automatic_inventory_reuses_only_unchanged_originals(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from dataclasses import replace

    from index import corpus, inventory

    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    native = native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)
    raw = tmp_path / "reviewed-originals"
    corpus.write(
        raw,
        corpus.read_meta(path.parent / "corpus"),
        native.chunked.documents,
        native.chunked.products,
        native.chunked.chunks,
    )
    (raw / "coverage.json").write_bytes((path.parent / "coverage.json").read_bytes())
    monkeypatch.setattr(
        native_reuse,
        "ORIGINAL_SEAL",
        native_reuse.digest(
            {
                k: hashlib.sha256((raw / k).read_bytes()).hexdigest()
                for k in native_reuse.ORIGINAL_FILES
            }
        ),
    )
    sha = native.chunked.documents[0].sha256
    doc = inventory.Document(
        sha,
        7,
        ["https://site.test/shared.pdf"],
        [],
        "Shared",
        "Gemeinsam",
        [],
        ["MODEL-1", "MODEL-2"],
        [1, 2],
        "datasheet",
        "en",
        True,
    )
    assert len(native_reuse.reviewed_originals(raw, tmp_path, [doc])[sha][2]) == 1
    for other in [
        replace(doc, models=["MODEL-2"]),
        replace(doc, title_en="Updated"),
        replace(doc, doc_type="manual"),
    ]:
        assert not native_reuse.reviewed_originals(raw, tmp_path, [other])
    (raw / "chunks.jsonl").write_text("{}")
    assert not native_reuse.reviewed_originals(raw, tmp_path, [doc])


def test_reparsed_report_requires_its_own_reviewed_parser_revision(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    status = next(tmp_path.glob("*/status.json"))
    original = json.loads(status.read_bytes())
    [(report, updated)] = native_reuse.REPARSED_BY_SHA.items()
    assert report == "000592098663cf71f5ea583073e3b41696bb0b19670336d9cd208d5a52d0740c"
    assert updated == "8efc88e5a51a98cfeccd93e0295eec08b2e4733d8a07c456594bb7c3fac93dda"
    status.write_text(json.dumps({**original, "parser_revision": updated}))
    # Other PDFs must still carry their historical stamp, even if this version
    # is the parser installed on the publishing Mac.
    with pytest.raises(RuntimeError, match="parser identity"):
        native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)
    monkeypatch.setattr(native_reuse, "REPARSED_BY_SHA", {original["sha256"]: updated})
    native = native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)
    assert len(native.chunked.chunks) == 1
    for change in (
        {"parser_revision": native_reuse.PARSER_REVISION},
        {"parser_revision": "unknown"},
        {"status": "failed"},
        {"pages": 32},
        {"errors": ["incomplete"]},
    ):
        status.write_text(
            json.dumps({**original, "parser_revision": updated, **change})
        )
        with pytest.raises(RuntimeError, match="parser identity"):
            native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)


def test_only_reviewed_projection_generations_can_be_recompiled(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    seal = native_reuse.CORPUS_SEAL
    monkeypatch.setattr(native_reuse, "CORPUS_SEAL", "0" * 64)
    monkeypatch.setattr(native_reuse, "REPROJECTED_CORPUS_SEAL", seal, raising=False)
    native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)
    trace = path.parent / "corpus/chunks.jsonl"
    trace.write_bytes(trace.read_bytes() + b"\n")
    with pytest.raises(RuntimeError, match="reviewed bytes"):
        native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)


def test_reuse_rejects_changes_to_native_axis_evidence_alone(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    chunks = path.parent / "corpus/chunks.jsonl"
    row = json.loads(chunks.read_bytes())
    row["source_cells"] = [{"external_axis": {"source_ids": ["unreviewed"]}}]
    chunks.write_text(json.dumps(row) + "\n")
    with pytest.raises(RuntimeError, match="reviewed bytes"):
        native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)


def test_reuse_checks_each_source_count_even_when_the_total_matches(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    path, loaded, remote, _ = archived(tmp_path, monkeypatch)
    root = path.parent
    chunks = root / "corpus/chunks.jsonl"
    row = json.loads(chunks.read_bytes())
    row["doc_sha256"] = "f" * 64
    chunks.write_text(json.dumps(row) + "\n")
    monkeypatch.setattr(
        native_reuse,
        "CORPUS_SEAL",
        native_reuse.digest(
            {
                name: hashlib.sha256((root / name).read_bytes()).hexdigest()
                for name in native_reuse.CORPUS_FILES
            }
        ),
    )
    with pytest.raises(RuntimeError, match="source coverage"):
        native_reuse.read_native(path, loaded, remote, tmp_path, tmp_path)
