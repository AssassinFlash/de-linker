"""Keep a guided product choice and its next quantity reply together."""

from __future__ import annotations

import re
from typing import TYPE_CHECKING

if TYPE_CHECKING:
    from linker_genie.chat_tools import Desk, Json

COUNT_PROMPTS = (
    "How many units do you need for the new system?",
    "Wie viele Geräte benötigen Sie für das neue System?",
)


def requested_units(desk: Desk) -> int | None:
    """Only a short answer to the immediately preceding, committed single-product offer."""
    page = desk.page.product_id
    if not page or desk.fresh or not desk.history or desk.correction:
        return None
    match = re.fullmatch(
        r"([1-9][0-9]{0,3})(?:\s*(?:units?|pcs?|pieces?|st(?:ü|ue)ck|stk|geräte?))?\.?",
        desk.question.strip(),
        flags=re.IGNORECASE,
    )
    if not match:
        return None
    last = desk.history[-1]
    if last.get("role") != "assistant" or not any(
        part.get("type") == "text" and part["text"].rstrip().endswith(COUNT_PROMPTS)
        for part in last["parts"]
    ):
        return None
    ids = desk.previous_ids()
    canonical = desk.permission.canonical(page)
    if not canonical or len(ids) != 1 or desk.permission.canonical(ids[0]) != canonical:
        return None
    return int(match[1])


def prepare_card(desk: Desk, output: Json) -> tuple[Json, str]:
    """Bind the offered quantity and its instructions to the same authorized card."""
    items = output.get("items", [])
    page = desk.page.product_id
    if len(items) != 1 or not page:
        return output, ""
    item = items[0]
    canonical = desk.permission.canonical(page)
    if not canonical or canonical != desk.permission.canonical(item["product_id"]):
        return output, ""
    units = requested_units(desk)
    if units is None:
        return output, _first_question(desk)
    payload = item.get("draft_action_payload")
    if not payload or payload.get("product_id") != item["product_id"]:
        return output, ""
    card = {**item, "draft_action_payload": {**payload, "quantity": units}}
    en = "unit" if units == 1 else "units"
    de = "Gerät" if units == 1 else "Geräte"
    instructions = desk.wording(
        f"Select “+ Solution draft” to add {units} {en}. Include the installation postcode "
        "and planned date in your inquiry so the team can check the system.",
        f"Mit „+ Lösungsentwurf“ fügen Sie {units} {de} hinzu. Geben Sie in Ihrer Anfrage "
        "die Postleitzahl des Standorts und den Montagetermin an, damit das Team das System prüfen kann.",
    )
    return {**output, "items": [card]}, instructions


def _first_question(desk: Desk) -> str:
    text = desk.question.strip().casefold()
    if not any(
        marker in text
        for marker in ("ask one question at a time", "fragen sie jeweils einzeln")
    ):
        return ""
    if text.startswith(
        ("i am planning a new system with ", "ich plane ein neues system mit ")
    ):
        return desk.wording(*COUNT_PROMPTS)
    if text.startswith(
        (
            "i am extending an existing system with ",
            "ich erweitere ein bestehendes system um ",
        )
    ):
        return desk.wording(
            "Which model is already installed?",
            "Welches Modell ist bereits installiert?",
        )
    if text.startswith(
        (
            "i am replacing a unit in an existing system with ",
            "ich ersetze ein gerät in einem bestehenden system durch ",
        )
    ):
        return desk.wording(
            "Which model would you like to replace?",
            "Welches Modell möchten Sie ersetzen?",
        )
    return ""
