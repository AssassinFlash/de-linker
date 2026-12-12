"""Preserve the rest of the bilingual legal document when replacing the AI rows."""

import runpy
from pathlib import Path

import pytest

patch = runpy.run_path(str(Path(__file__).parents[1] / "genie_privacy.py"))["patch"]


@pytest.mark.parametrize(
    ("lang", "notice"),
    [
        (
            "en",
            "Your name, email address, and account identifier are not sent with your messages to Genie.",
        ),
        (
            "de",
            "Ihr Name, Ihre E-Mail-Adresse und Ihre Kontokennung werden nicht mit Ihren Nachrichten an Genie übermittelt.",
        ),
    ],
)
def test_paired_rows_survive_replay(lang: str, notice: str) -> None:
    origin = (
        '<section id="section-4"><table><tbody><tr><th scope="row">DeepSeek</th><td>China</td><td>Text</td></tr>\n<tr><th scope="row">NVIDIA</th><td>US</td><td>Photo</td></tr><tr><td>VIES</td></tr></tbody></table><aside class="lg-callout"><p>'
        + notice
        + ' DeepSeek, NVIDIA.</p></aside></section><script>const s = "\\\\s";</script>'
    )
    result = patch(origin, lang)
    assert result[result.index("</section>") :] == origin[origin.index("</section>") :]
    assert "VIES" in result and "NVIDIA" not in result
    assert all(
        name in result
        for name in ("DeepSeek", "Google", "OpenRouter", "Jev", "PDF", "CSV")
    )
    assert patch(result, lang) == result
    with pytest.raises(ValueError):
        patch(origin.replace("NVIDIA", "Unknown"), lang)
    with pytest.raises(ValueError):
        patch(origin + origin, lang)
