"""Use the question to decide whether a signed page is relevant to this turn."""

from __future__ import annotations

import re
from typing import TYPE_CHECKING

from linker_genie.contact import normalize

if TYPE_CHECKING:
    from linker_genie.chat_tools import Desk

_FAQ = re.compile(
    r"(?:(?:where (?:can i|do i) find|show me|open|where is) (?:the |your )?"
    r"|(?:wo finde ich|zeig mir|öffne|wo ist) (?:die |den |ihre )?)?faqs?"
)
_REGISTER = re.compile(
    r"(?:how (?:do|can) (?:i|we) )?(?:register for|open|create|set up) "
    r"(?:a |an )?(?:(?:business|company|partner) )?account"
    r"|(?:wie kann ich |wie können wir )?(?:ein )?(?:geschäfts|firmen|partner|kunden)?konto "
    r"(?:eröffnen|erstellen|anlegen|registrieren)"
)


def destination(desk: Desk) -> str:
    """Keep site navigation distinct from model-specific requests for manuals."""
    words = normalize(desk.question).split()
    phrase = " ".join(w for w in words if w not in {"please", "bitte"})
    if _FAQ.fullmatch(phrase):
        return desk.wording(
            "[FAQ and documents](/faq-download/)",
            "[FAQ und Dokumente](/de/faq-dokumente/)",
        )
    if _REGISTER.fullmatch(phrase):
        return desk.wording(
            "[Create your business account](/my-account/register/)",
            "[Partnerkonto erstellen](/de/mein-konto/registrieren/)",
        )
    return ""


_DEVICE = re.compile(
    r"\b(?:this|that|current|the same) (?:one|product|model|unit|device|system|inverter|battery|page)\b"
    r"|\b(?:dies\w*|aktuell\w*) (?:modell\w*|gerät\w*|produkt\w*|speicher\w*|wechselrichter\w*|seite)\b"
    r"|\b(?:mppts?|mpp tracker|kwp|kwh|ac output|pv input|rated power|output voltage|"
    r"nennleistung|ausgangsleistung|ausgangsspannung|datenblatt|datasheet)\b"
)


def about_product(desk: Desk) -> bool:
    """A product page is evidence of location, not of what the visitor asked for."""
    if desk.intent is not None and desk.intent.about_this_page >= 0.5:
        return True
    question = normalize(desk.question)
    if _DEVICE.search(question):
        return True
    if desk.page.product_id is None:
        return False
    pid = desk.permission.canonical(desk.page.product_id)
    product = desk.permission.products.get(pid) if pid else None
    if not product:
        return False
    return any(
        f" {normalize(str(product[field]))} " in f" {question} "
        for field in ("model", "sku")
        if product.get(field)
    )
