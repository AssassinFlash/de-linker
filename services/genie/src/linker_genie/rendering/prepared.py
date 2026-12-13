"""Answer directly when the collected product facts suffice before generation."""

from __future__ import annotations

import re

from linker_genie.datasheet_parameter import datasheet_parameter_answer
from linker_genie.facts import TurnFacts, stock_rows
from linker_genie.grid_certificates import grid_certificate_listing
from linker_genie.manual_evidence import clearance_question
from linker_genie.rendering.cards import catalog_cards, eligible_card_ids
from linker_genie.rendering.catalog import compare_brands
from linker_genie.rendering.installation import prepared_cabinet_installation
from linker_genie.rendering.pairing import prepared_pairing
from linker_genie.routing.contract import SEARCH_LIMIT, Route
from linker_genie.schema import (
    Block,
    CardsBlock,
    HandoffBlock,
    Locale,
    TextBlock,
    TurnOutput,
)
from linker_genie.stock import phrase

# Both statuses, when the products do not share one (#415). The page's own
# lines, so a blanket "In stock" is not written over an out-of-stock card.
MIXED_STATUS = {
    "en": ("Some of these products are in stock and some are currently unavailable."),
    "de": ("Einige dieser Produkte sind auf Lager, andere derzeit nicht verfügbar."),
}


def prepared_answer(
    facts: TurnFacts,
    route: Route,
    language: Locale,
    *,
    question: str = "",
    page_product_id: int | None = None,
) -> TurnOutput | None:
    """Return an unhydrated answer when the native result determines it completely."""
    if route.name == "requirements":
        return _requirements(facts, route, language)
    if route.name == "documents":
        certificates = grid_certificate_listing(facts, route, question, language)
        if certificates is not None:
            return certificates
        parameter = datasheet_parameter_answer(facts, route, question, language)
        if parameter is not None:
            return parameter
    if route.name == "documents" and clearance_question(question):
        return prepared_cabinet_installation(
            facts, route, language, question, page_product_id
        )
    if route.name == "service":
        ref = f"handoff.sentence_{language}"
        if ref in facts.facts:
            return TurnOutput(
                language=language, blocks=[HandoffBlock(summary=f"{{fact:{ref}}}")]
            )
        return None
    if not route.catalog_only:
        return None
    if route.name == "products" and facts.qualified_ids:
        shown = eligible_card_ids(facts, route)[:SEARCH_LIMIT]
        refs = [str(pid) for pid in shown]
        if route.answer:
            return TurnOutput(
                language=language,
                blocks=[
                    TextBlock(text=route.answer, refs=refs),
                    CardsBlock(product_ids=shown),
                ],
            )
        return catalog_cards(facts, language, shown, refs)
    if route.name == "pairing":
        return prepared_pairing(facts, route, language, page_product_id)
    if route.name != "compare":
        return None
    return compare_brands(facts, route, language)


def _requirements(
    facts: TurnFacts, route: Route, language: Locale
) -> TurnOutput | None:
    """The receipt must match both the requested product and the requirement kind."""
    lookup = route.calls[0]
    pid, kind = lookup.arguments["product_id"], lookup.arguments["requirement_kind"]
    for receipt in facts.tool_calls:
        if not (
            receipt.get("ok")
            and receipt["name"] == lookup.ability
            and receipt["arguments"] == lookup.arguments
            and receipt["result"].get("product_id") == pid
            and receipt["result"].get("model")
            and "requirements" in receipt["result"]
        ):
            continue
        model = receipt["result"]["model"]
        refs = [
            ref
            for ref in facts.supporting_documents
            if ref.startswith(f"p{pid}.requirement.{kind}.")
        ]
        if not refs:
            return None
        text = f"**{model}**\n\n" + "\n\n".join(f"{{fact:{ref}}}" for ref in refs)
        return TurnOutput(
            language=language, blocks=[TextBlock(text=text, refs=[str(pid), *refs])]
        )
    return None


def stock_answer(
    facts: TurnFacts, language: Locale, *, handoff: str | None = None
) -> TurnOutput | None:
    """The status sentence and its cards.

    None when this turn has no usable stock flag. One shared flag is the
    page's own line (stock.phrase), with no quantity. Differing flags name
    both page lines, so a blanket "In stock" is not written over a card that
    is out of stock. `handoff` is the team sentence for a delivery question
    in the same message. A missing flag is not false.
    """
    rows = stock_rows(facts)
    if not rows:
        return None
    ids = [product_id for product_id, _flag in rows][:SEARCH_LIMIT]
    flags = {flag for _product_id, flag in rows}
    refs = [f"p{product_id}.stock" for product_id in ids]
    cards = CardsBlock(product_ids=ids)
    status = (
        MIXED_STATUS[language] if len(flags) != 1 else phrase(language, flags.pop())
    )
    blocks: list[Block] = [
        TextBlock(text=status, refs=refs),
        cards,
    ]
    if handoff:
        blocks.append(HandoffBlock(summary=handoff))
    return TurnOutput(language=language, blocks=blocks)


_RATED_AC_METRIC = re.compile(
    r"\b(?:rated ac (?:output(?: power)?|power)|ac rated (?:output(?: power)?|power)|"
    r"ac[- ]nennleistung)\b"
)
_RATED_AC_QUESTION_OPENING = re.compile(r"^(?:what(?: is|'s)|welche|wie hoch ist)\b")


def _asks_only_rated_ac_power(question: str, model: str) -> bool:
    """Recognize a single metric and model; leave extra requests to the model."""
    text = " ".join(question.casefold().replace("’", "'").split()).removesuffix("?")
    opening = _RATED_AC_QUESTION_OPENING.match(text)
    metric = _RATED_AC_METRIC.search(text)
    if opening is None or metric is None:
        return False
    # The remaining words may identify the product or the source, not a second
    # measurement, condition or action. Match the metric independently from
    # the wording that introduces it.
    return (
        text[opening.end() : metric.start()].strip() in {"", "the", "die"}
        and re.fullmatch(
            rf"(?:of (?:the )?|hat (?:der |die |das )?|des )?(?:[\w-]+ )?"
            rf"{re.escape(model.casefold())}(?: laut datenblatt| according to the datasheet)?",
            text[metric.end() :].strip(),
        )
        is not None
    )


def rated_ac_power_answer(
    facts: TurnFacts, route: Route | None, question: str, language: Locale
) -> TurnOutput | None:
    """Answer a standalone rated-AC question from an unambiguous on-grid row."""
    if route is None or route.name != "documents" or route.show_products:
        return None
    if len(route.named_models) != 1:
        return None
    model = route.named_models[0]
    if not model.searched_known or model.is_conflict or len(model.product_ids) != 1:
        return None
    if not _asks_only_rated_ac_power(question, model.code):
        return None

    candidates: dict[str, tuple[str, str]] = {}
    for ref, products in facts.knowledge_products.items():
        if (
            products != model.product_ids
            or ref not in facts.technical_chunks
            or ref in facts.qualifications
        ):
            continue
        document = facts.documents.get(ref)
        source = facts.facts.get(f"{ref}.text")
        if document is None or document.page is None or source is None:
            continue
        rows = re.findall(
            r"^\|\s*([^|\n]+?)\s*\|[ \t]*([^|\n]*?)\s*\|[ \t]*$", source.value, re.M
        )
        if not any(
            label.casefold() in {"model", "modell"}
            and cell.casefold() == model.code.casefold()
            for label, cell in rows
        ):
            continue
        on_grid = False
        for label, cell in rows:
            if not cell:
                on_grid = label.casefold() in {
                    "ac output [on-grid]",
                    "ac-ausgang [netzgekoppelt]",
                }
                continue
            if not on_grid or label.casefold() not in {
                "rated ac power [w]",
                "nennleistung ac [w]",
            }:
                continue
            tagged = re.fullmatch(r"\[(n[1-9]\d*)=(\d+(?:[.,]\d+)? W)\]", cell)
            if tagged is None:
                continue
            key = f"{ref}.{tagged[1]}"
            fact = facts.facts.get(key)
            if (
                fact is not None
                and fact.source == "search-knowledge"
                and fact.value == tagged[2]
            ):
                candidates[key] = (ref, fact.value)

    if not candidates or len({value for _, value in candidates.values()}) != 1:
        return None
    key, (ref, _) = next(iter(candidates.items()))
    value = f"{{fact:{key}}}"
    text = (
        f"Die AC-Nennleistung des {model.code} beträgt im Netzbetrieb {value}."
        if language == "de"
        else f"The rated AC power of the {model.code} is {value} in grid-connected operation."
    )
    return TurnOutput(language=language, blocks=[TextBlock(text=text, refs=[ref])])
