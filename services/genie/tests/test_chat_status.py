"""Only native order identities can open a buyer's inquiry."""

import pytest

from linker_genie.chat_status import status_reply
from linker_genie.schema import Locale


@pytest.mark.parametrize(
    ("lang", "base", "endpoint"),
    [("en", "/my-account/", "inquiry"), ("de", "/de/mein-konto/", "anfrage")],
)
def test_status_links_use_private_ids_not_public_numbers(
    lang: Locale, base: str, endpoint: str
) -> None:
    result = status_reply(
        lang,
        {
            "inquiries": [
                {
                    "id": 51,
                    "number": "A-625",
                    "status": "quotation-issued",
                    "quotation_number": "QT-private",
                    "quotation_expired": True,
                    "total": "335.00",
                },
                {
                    "id": 52,
                    "number": "A-726",
                    "status": "inquiry-received",
                    "url": "https://example.invalid/",
                },
            ]
        },
    )
    first, second = result.split("\n\n")
    assert "#A-625 · " in first and ("expired" in first or "abgelaufen" in first)
    assert "#A-726 · " in second
    assert f"]({base}{endpoint}/51/)" in first
    assert f"]({base}{endpoint}/52/)" in second
    assert result.count("](") == 2
    assert all(
        value not in result for value in ("QT-private", "335.00", "example.invalid")
    )
    for guest in (None, {"error": True}):
        assert f"]({base})" in status_reply(lang, guest)
    assert "#A-625" not in status_reply(lang, {"inquiries": []})


def test_missing_identity_keeps_text_without_guessing_an_order_link() -> None:
    for value in (None, "18", True, -1, 0):
        row = {"id": value, "number": "781", "status": "quotation-issued"}
        result = status_reply("en", {"inquiries": [row]})
        assert result == "#781 · Quotation in preparation"


def test_malformed_text_cannot_create_a_link() -> None:
    unsafe = {
        "id": 14,
        "number": "1](https://example.invalid/)",
        "status_label": "[x](/secret)",
    }
    result = status_reply(
        "de", {"inquiries": [unsafe, {"number": "3", "status_label": "[x](/bad)"}]}
    )
    assert not any(k in result for k in ("example.invalid", "/secret", "/bad"))
