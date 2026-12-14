"""Answer a single rated-output follow-up from a fresh Woo figure and its page."""

from __future__ import annotations

import math
import re
from dataclasses import dataclass
from decimal import Decimal
from typing import TYPE_CHECKING, Any

from linker_genie.chat_cards import display_value, public_url
from linker_genie.routing.contract import Route

if TYPE_CHECKING:
    from linker_genie.chat_tools import Desk

type Json = dict[str, Any]

_METRIC = r"(?:rated ac|ac rated) (?:output(?: power)?|power)"
_FOLLOW_UP = re.compile(
    rf"(?:what(?: is|['’]s) (?:the )?{_METRIC} of (?:this|that) (?:model|unit|device|inverter)"
    rf"|(?:what(?: is|['’]s)|and) its {_METRIC}"
    r"|(?:wie hoch ist|und) die ac[- ]nennleistung(?: dieses (?:modells|geräts|gerätes|wechselrichters))?"
    r"|welche ac[- ]nennleistung hat (?:dieses (?:modell|gerät)|dieser wechselrichter))"
)
# Woo SelectionFacts::ac_power takes the first present figure, using its unit.
_RATED_KEYS = (
    "ac_output_kw_nominal",
    "ac_output_w_nominal",
    "rated_ac_power_kw",
    "nominal_ac_power_kw",
    "rated_power_kw",
    "power_kw",
)


def _previous(desk: Desk) -> Json | None:
    """Only the last server-committed detail card can resolve 'this model'."""
    if len(desk.history) < 2 or desk.history[-2].get("role") != "user":
        return None
    last = desk.history[-1]
    if last.get("role") != "assistant":
        return None
    tools = [p for p in last["parts"] if p["type"].startswith("tool-")]
    if len(tools) != 1 or tools[0]["type"] != "tool-search_ci_products":
        return None
    part = tools[0]
    if part.get("state") != "output-available":
        return None
    selected = (part.get("input") or {}).get("product_id")
    items = (part.get("output") or {}).get("items") or []
    if type(selected) is not int or len(items) != 1:
        return None
    item: Json = items[0]
    if type(item.get("product_id")) is not int or selected != item["product_id"]:
        return None
    return item


@dataclass(frozen=True)
class Rating:
    kw: float
    ref: str
    doc: Json
    page: int

    @property
    def url(self) -> str:
        return f"{self.doc['url']}#page={self.page}"


def rating(row: Json) -> Rating | None:
    """Require the same active-power value in the selection fact and its cited figure."""
    facts, figures = row.get("facts"), row.get("figures")
    if not isinstance(facts, dict) or not isinstance(figures, dict):
        return None
    kw = facts.get("ac_power_kw")
    if (
        not isinstance(kw, (float, int))
        or isinstance(kw, bool)
        or not math.isfinite(kw)
        or kw <= 0
    ):
        return None
    key = next((k for k in _RATED_KEYS if k in figures), None)
    if not key:
        return None
    figure = figures[key]
    if not isinstance(figure, dict) or figure.get("qualifier"):
        return None
    value = figure.get("value")
    unit = figure.get("unit")
    if (
        unit not in ("kW", "W")
        or not isinstance(value, str)
        or not re.fullmatch(r"\d+(?:[.,]\d+)?", value)
    ):
        return None
    if Decimal(value.replace(",", ".")) != Decimal(str(kw)) * (
        1000 if unit == "W" else 1
    ):
        return None
    citation = figure.get("citation")
    if not isinstance(citation, dict):
        return None
    page = citation.get("page")
    url = public_url(citation.get("url"))
    if (
        type(page) is not int
        or page < 1
        or not url
        or not url.lower().endswith(".pdf")
        or "#" in url
    ):
        return None
    pid = row.get("product_id")
    for doc in row.get("documents") or []:
        if (
            isinstance(doc, dict)
            and doc.get("type") in ("datasheet", "manual")
            and url == doc.get("url")
            and pid in doc.get("product_ids", [])
            and doc.get("document_id")
            and doc.get("document_revision")
            and doc.get("blob_sha256")
        ):
            return Rating(kw, f"p{pid}.{key}.source", doc, page)
    return None


def _current(desk: Desk, pid: int, doc: Json) -> bool:
    current = desk.permission.documents.get(doc["document_id"])
    return bool(
        current
        and pid in current["product_ids"]
        and doc["document_id"] in desk.permission.products[pid]["documents"]
        and all(
            current.get(k) == doc[k]
            for k in ("type", "url", "document_revision", "blob_sha256")
        )
    )


def rated_follow_up(desk: Desk, products: dict[int, Json]) -> Route | None:
    if (
        desk.page.product_id
        or desk.page.solution_id
        or desk.page.planning_project_id
        or desk.page.draft_ids
        or not _FOLLOW_UP.fullmatch(
            " ".join(desk.question.casefold().split()).rstrip("?. ")
        )
    ):
        return None
    previous = _previous(desk)
    if not previous:
        return None
    pid = desk.permission.canonical(previous["product_id"])
    if (
        not pid
        or pid not in products
        or not products[pid].get("model")
        or previous.get("model") != products[pid]["model"]
    ):
        return Route(
            "clarify",
            answer=desk.wording(
                "Which model do you mean? Please enter its exact model number.",
                "Welches Modell meinen Sie? Bitte geben Sie die genaue Modellnummer an.",
            ),
        )
    row = desk.read("get-product", product_id=pid)
    model = products[pid]["model"]
    url = public_url(row.get("url"))
    if row.get("product_id") != pid or row.get("model") != model or not url:
        return Route(
            "clarify",
            answer=desk.wording(
                "I couldn’t verify the model. Please check the number on its nameplate.",
                "Ich konnte das Modell nicht bestätigen. Bitte prüfen Sie die Nummer auf dem Typenschild.",
            ),
        )
    link = f"[{model}]({url})"
    source = rating(row)
    if not source or not _current(desk, pid, source.doc):
        return Route(
            "scripted",
            answer=desk.wording(
                f"I couldn’t verify the rated AC output of the {link}.",
                f"Ich konnte die AC-Nennleistung des {link} nicht bestätigen.",
            ),
        )
    desk.rated_reference = source.ref
    value = display_value(source.kw, desk.lang)
    kind = (
        desk.wording("Datasheet", "Datenblatt")
        if source.doc["type"] == "datasheet"
        else desk.wording("Manual", "Handbuch")
    )
    return Route(
        "scripted",
        answer=desk.wording(
            f"The rated AC output of the {link} is **{value} kW**. [{kind}, p. {source.page}]({source.url})",
            f"Die AC-Nennleistung des {link} beträgt **{value} kW**. [{kind}, S. {source.page}]({source.url})",
        ),
    )
