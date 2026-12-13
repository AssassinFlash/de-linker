"""The browser's hints and PDF page limits must come from the original bytes."""

import hashlib
import shutil
from pathlib import Path

import pytest

from previews import index_previews

ROOT = Path(__file__).resolve().parents[2]


@pytest.mark.skipif(
    not shutil.which("pdfinfo"), reason="Preview preparation needs Poppler"
)
def test_registered_file_maps_real_pages_only_for_its_hash(tmp_path: Path) -> None:
    original = next(
        (ROOT / "plugins/linker-commerce").rglob(
            "linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf"
        )
    )
    content = original.read_bytes()
    sha = hashlib.sha256(content).hexdigest()
    path = tmp_path / f"{sha}.pdf"
    path.write_bytes(content)
    document = {
        "sha256": sha,
        "urls": ["https://example.com/wp-content/uploads/2026/10/example.pdf"],
    }
    assert index_previews([document], tmp_path) == {"pages": {}, "paths": []}
    preview = index_previews([document], tmp_path, minimum=1)
    assert preview["pages"] == {sha: 8}
    assert len(preview["paths"]) == 1
    path.write_bytes(content + b"changed")
    with pytest.raises(ValueError, match="SHA-256"):
        index_previews([document], tmp_path, minimum=1)
