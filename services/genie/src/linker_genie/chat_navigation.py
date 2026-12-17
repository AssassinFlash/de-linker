"""Use the question to decide whether a signed page is relevant to this turn."""

from __future__ import annotations

import re
from typing import TYPE_CHECKING

from linker_genie.certificate_evidence import MODEL, certificate_document
from linker_genie.contact import declines_contact, normalize

if TYPE_CHECKING:
    from linker_genie.chat_tools import Desk

# Only the library shortcuts ask for a directory. A specific model needs evidence.
_GRID_CERTIFICATE_PROMPTS = {
    "which models have vde-ar-n 4105 or vde-ar-n 4110 grid certificates?",
    "für welche modelle liegen netzanschlusszertifikate nach vde-ar-n 4105 oder vde-ar-n 4110 vor?",
}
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


def _certificate_directory(desk: Desk) -> str:
    """A catalogue association helps locate a file, never proves coverage."""
    library = desk.wording("/faq-download/", "/de/faq-dokumente/")
    catalogue = desk.permission.catalogue_for(desk.lang)
    links = []
    for code in ("4105", "4110"):
        link = f"[VDE-AR-N {code}]({library}?tab=documents&type=certificate&q={code})"
        examples = set()
        for did, doc in desk.permission.documents.items():
            title = doc.get("title")
            if (
                not certificate_document(doc)
                or not isinstance(title, str)
                or not re.search(rf"\bVDE-AR-N\s+{code}\b", title, re.I)
            ):
                continue
            for pid in doc["product_ids"]:
                row = catalogue.get(pid, {})
                documents = row.get("documents")
                if not isinstance(documents, list) or did not in documents:
                    continue
                model = row.get("model")
                if isinstance(model, str) and MODEL.fullmatch(model):
                    examples.add(model)
        if examples:
            models = ", ".join(sorted(examples)[:3])
            link += desk.wording(
                f" · Linked models include {models}.",
                f" · Zugeordnete Modelle sind z. B. {models}.",
            )
        links.append(link)
    return "\n\n".join(
        [
            desk.wording(
                "Choose a standard to open the certificate list in our document library.",
                "Wählen Sie eine Norm, um die Zertifikatsliste in der Dokumentenbibliothek zu öffnen.",
            ),
            *links,
            desk.wording(
                "Check the exact model in the PDF. If you need help, send me the model number and standard.",
                "Prüfen Sie die genaue Modellbezeichnung im PDF. Nennen Sie mir gerne Modell und Norm, wenn Sie Hilfe benötigen.",
            ),
        ]
    )


def visitor_reply(desk: Desk) -> str:
    """Keep site navigation distinct from model-specific requests for manuals."""
    if desk.question.strip().casefold() in _GRID_CERTIFICATE_PROMPTS:
        return _certificate_directory(desk)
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
