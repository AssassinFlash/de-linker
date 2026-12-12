"""Legacy bake-off assets. Existing page vectors are read by index.eval.bakeoff.

Page rendering and OCR for new experiments stay local in index.eval.page_text.
Only the resulting text may enter the embedding client in index.eval.page_vectors.
"""

from index.paths import INDEX_DIR
from linker_genie.embedding import GEMINI

RENDER_DPI = 150
PAGE_VECTORS = INDEX_DIR / "page-vectors" / f"{GEMINI}.sqlite"


if __name__ == "__main__":
    raise SystemExit(
        "Remote page image embedding is disabled. Run index.eval.page_text locally "
        "and index.eval.page_vectors for text embeddings."
    )
