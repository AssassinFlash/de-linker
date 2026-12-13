"""A slow encoder must not own the published document reader."""

from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from threading import Event

import pytest
from test_publication import authority
from test_publication_columns import chunks, index, manifest
from test_retrieval import AxisEncoder

from linker_genie.knowledge import KnowledgeSearch, KnowledgeUnavailable


def test_encoder_wait_does_not_lock_the_index_or_expand_permission(
    tmp_path: Path,
) -> None:
    started, release = Event(), Event()

    class SlowEncoder(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            started.set()
            release.wait(timeout=3)
            raise OSError("offline")

    loaded = index(tmp_path, chunks())
    loaded.encoder = SlowEncoder()
    search = KnowledgeSearch(lambda: loaded, authority(manifest()))
    with ThreadPoolExecutor(2) as pool:
        try:
            waiting = pool.submit(
                search, {"query": "Standby Power", "lang": "en", "product_ids": [3586]}
            )
            assert started.wait(2)
            probe = pool.submit(search.loaded)
            assert probe.result(timeout=0.5)["index_version"] == loaded.version
            release.set()
            result = waiting.result(timeout=2)
            assert result["ranking"] == "keywords"
            assert result["hits"]
            assert "IP66" not in str(result["hits"])
        finally:
            release.set()
            pool.shutdown(wait=True)
            loaded.close()


def test_index_switch_during_encoder_wait_cannot_serve_an_old_hit(
    tmp_path: Path,
) -> None:
    started, release = Event(), Event()

    class SlowEncoder(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            started.set()
            release.wait(timeout=3)
            raise OSError("offline")

    newer = tmp_path / "new"
    newer.mkdir()
    first = index(tmp_path, chunks())
    second = index(newer, chunks())
    first.encoder = SlowEncoder()
    current = [first]
    search = KnowledgeSearch(lambda: current[0], authority(manifest()))
    try:
        with ThreadPoolExecutor(2) as pool:
            pending = pool.submit(
                search, {"query": "Standby Power", "lang": "en", "product_ids": [3586]}
            )
            assert started.wait(2)
            current[0] = second
            release.set()
            with pytest.raises(KnowledgeUnavailable, match="index changed"):
                pending.result(timeout=2)
    finally:
        release.set()
        first.close()
        second.close()


def test_busy_encoder_falls_back_without_reporting_vector_success(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from threading import BoundedSemaphore

    from linker_genie import query_vectors

    loaded = index(tmp_path, chunks())
    loaded.encoder = AxisEncoder()
    search = KnowledgeSearch(lambda: loaded, authority(manifest()))
    monkeypatch.setattr(query_vectors, "_SLOTS", BoundedSemaphore(0))
    try:
        response = search(
            {"query": "Standby Power", "lang": "en", "product_ids": [3586]}
        )
        assert response["ranking"] == "keywords"
        assert response["hits"]
        assert loaded.ranking == "rrf"
    finally:
        loaded.close()
