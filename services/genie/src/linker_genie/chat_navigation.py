"""Use the question to decide whether a signed page is relevant to this turn."""

from __future__ import annotations

import re
from typing import TYPE_CHECKING

from linker_genie.contact import declines_contact, normalize

if TYPE_CHECKING:
    from linker_genie.chat_tools import Desk

_FAQ = re.compile(
    r"(?:(?:where (?:can i|do i) find|show me|open|where is) (?:the |your )?"
    r"|(?:wo finde ich|zeig mir|öffne|wo ist) (?:die |den |ihre )?)?faqs?"
)
_CONTACT_PAGE = re.compile(
    r"(?:(?:where (?:is|can i find)|how (?:do|can) i open|open) (?:the |your )?)?contact(?: us)? page"
    r"|(?:wo (?:ist|finde ich) |wie öffne ich |öffne )?(?:die |ihre )?"
    r"(?:kontaktseite|seite kontakt(?:ieren sie uns)?)"
)
_REGISTER = re.compile(
    r"(?:how (?:do|can) (?:i|we) )?(?:register for|open|create|set up) "
    r"(?:a |an )?(?:(?:business|company|partner) )?account"
    r"|(?:wie kann ich |wie können wir )?(?:ein )?(?:geschäfts|firmen|partner|kunden)?konto "
    r"(?:eröffnen|erstellen|anlegen|registrieren)"
)


def visitor_reply(desk: Desk) -> str:
    """Keep site navigation distinct from model-specific requests for manuals."""
    words = normalize(desk.question).split()
    phrase = " ".join(w for w in words if w not in {"please", "bitte"})
    if declines_contact(phrase):
        return desk.wording(
            "We can continue here in the chat. What would you like to know?",
            "Wir können hier im Chat weitermachen. Was möchten Sie wissen?",
        )
    if _FAQ.fullmatch(phrase):
        return desk.wording(
            "[FAQ and documents](/faq-download/)",
            "[FAQ und Dokumente](/de/faq-dokumente/)",
        )
    if _CONTACT_PAGE.fullmatch(phrase):
        return desk.wording("[Contact us](/contact/)", "[Kontakt](/de/kontakt/)")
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
    return bool(_DEVICE.search(question))
