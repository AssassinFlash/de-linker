"""Check product qualifications, compatibility, stock and model-specific absence claims."""

from __future__ import annotations

import re

from linker_genie.facts import (
    RELEASED_VERDICTS,
    TurnFacts,
    pairing_card_sets,
    pairing_entries,
    stock_rows,
)
from linker_genie.fixed_answers import NOT_IN_RANGE_DE, NOT_IN_RANGE_EN
from linker_genie.grounding.citations import PLACEHOLDER, model_texts
from linker_genie.grounding.number_claims import MODEL_CODE
from linker_genie.routing.contract import NamedModel, Route
from linker_genie.routing.lookups import absence_allowed, lookup_models
from linker_genie.schema import (
    ActionBlock,
    AskBlock,
    CardsBlock,
    DocumentBlock,
    HandoffBlock,
    TextBlock,
    TurnOutput,
)
from linker_genie.stock import phrase as stock_phrase
from linker_genie.stock import simple_stock


def pairing_failures(output: TurnOutput, facts: TurnFacts) -> list[str]:
    """The released search-pairing answer keeps its prompt shape (#396).

    The prompt asks for one text block, one cards block, a document link and
    no ask once those cards stand. Both languages therefore ship the same
    block structure (b10). The subject is the searched product whose own
    `pairings` released a partner; b10 shows the inverter, not the battery,
    so requiring a shown partner would miss it. Any document the turn
    returned satisfies the link; the model may link the battery document
    instead of the pairing ref. A check-compatibility answer keeps its own
    rules.
    """
    documents_for: dict[int, list[str]] = {}
    has_release: set[int] = set()
    for call in facts.tool_calls:
        if not isinstance(call, dict) or not str(call.get("name") or "").endswith(
            "search-products"
        ):
            continue
        result = call.get("result")
        if not isinstance(result, dict):
            continue
        for item in result.get("qualified") or []:
            if not isinstance(item, dict):
                continue
            subject = item.get("product_id")
            if not isinstance(subject, int):
                continue
            expected: list[str] = []
            for pairing in pairing_entries(item) or []:
                if pairing.get("verdict") not in RELEASED_VERDICTS:
                    continue
                has_release.add(subject)
                paired = pairing.get("product_id")
                if not isinstance(paired, int):
                    continue
                for index, document in enumerate(pairing.get("documents") or []):
                    if (
                        isinstance(document, dict)
                        and isinstance(document.get("url"), str)
                        and document["url"]
                    ):
                        expected.append(f"compat.document.{paired}.{index}")
            if expected:
                documents_for[subject] = expected
    shown = {
        product_id
        for block in output.blocks
        if isinstance(block, CardsBlock)
        for product_id in block.product_ids
    }
    subjects = shown & has_release
    if not subjects:
        return []
    expected_docs = {
        ref for subject in subjects for ref in documents_for.get(subject, [])
    }
    failures: list[str] = []
    if any(isinstance(block, AskBlock) for block in output.blocks):
        failures.append("a released pairing answer asks no question")
    linked = {block.ref for block in output.blocks if isinstance(block, DocumentBlock)}
    if expected_docs and not linked:
        failures.append("a released pairing answer links no document")
    return failures


def unreleased_pair_failures(output: TurnOutput, facts: TurnFacts) -> list[str]:
    """A not_released answer links the check's document (#396).

    The prompt makes the answer the condition placeholders plus the check's
    compat.document refs. A turn with a released set is the card path and is
    not this shape. The next step is the document; a model that drops it
    would otherwise pass grounding and fail b09's next-step row.
    """
    verdict = facts.facts.get("compat.verdict")
    if verdict is None or verdict.value != "not_released":
        return []
    if pairing_card_sets(facts):
        return []
    expected = {
        ref
        for ref in facts.documents
        if ref.rpartition(".")[0] == "compat.document"
        and ref.rpartition(".")[2].isdigit()
    }
    if not expected:
        return []
    linked = {block.ref for block in output.blocks if isinstance(block, DocumentBlock)}
    if not linked & expected:
        return ["a not_released answer links the check's document"]
    return []


# A cheapest claim next to a model code, when prices are hidden (#368).
# Explaining that no cheapest product can be named has the word and no code.
_CHEAPEST_WORD = re.compile(
    r"\b(?:cheapest|günstigst\w*|guenstigst\w*|billigst\w*|preiswertest\w*)\b",
    re.IGNORECASE,
)


def extreme_failures(output: TurnOutput, facts: TurnFacts) -> list[str]:
    """An applied extreme names that one product. A hidden price names none.

    The ability already filtered and sorted the catalogue. Grounding keeps the
    answer on that result: one card, the model code, and no price ranking when
    the account cannot see prices.
    """
    hidden = facts.facts.get("search.extreme_price_hidden")
    winner = facts.facts.get("search.extreme_product_id")
    if hidden is not None and winner is None:
        failures: list[str] = []
        for text in model_texts(output):
            plain = PLACEHOLDER.sub("", text)
            if _CHEAPEST_WORD.search(plain) and MODEL_CODE.search(plain):
                failures.append(
                    "prices are hidden for this account: do not name a cheapest product"
                )
        return failures
    if winner is None:
        return []
    product_id = int(winner.value)
    failures = []
    cards = [block for block in output.blocks if isinstance(block, CardsBlock)]
    if len(cards) != 1 or cards[0].product_ids != [product_id]:
        failures.append(
            f"an extreme of the product range is product {product_id} and only that card"
        )
    model = facts.facts.get("search.extreme_model")
    if model is not None and all(
        model.value not in text for text in model_texts(output)
    ):
        failures.append(f"an extreme of the product range is named {model.value}")
    return failures


def route_failures(output: TurnOutput, facts: TurnFacts, route: Route) -> list[str]:
    failures: list[str] = []
    cards = [b for b in output.blocks if isinstance(b, CardsBlock)]
    if route.show_products and facts.qualified_ids:
        shown = {pid for block in cards for pid in block.product_ids}
        if not shown & facts.qualified_ids:
            failures.append(
                "the customer named products: show the search result as cards"
            )
    if route.no_cards and cards:
        failures.append(f"a {route.name} turn shows no product cards")
    if route.action and facts.configurator_link() is not None:
        if not any(
            isinstance(b, ActionBlock) and b.name == route.action for b in output.blocks
        ):
            failures.append(f"a {route.name} turn carries the {route.action} action")
    if route.no_handoff and any(isinstance(b, HandoffBlock) for b in output.blocks):
        failures.append(f"a {route.name} turn is not a question for the team")
    if route.delivery and not any(isinstance(b, HandoffBlock) for b in output.blocks):
        failures.append("a delivery question goes to the team")
    if route.name == "service" and any(
        isinstance(b, HandoffBlock) for b in output.blocks
    ):
        if any(not isinstance(b, HandoffBlock) for b in output.blocks):
            # The mailbox sentence once, as the handoff block (trial question 18
            # printed it twice: a text block and the handoff block).
            failures.append("a handoff turn is the handoff block alone")
    return failures


# A count, not a model code. "H2-10K-T3" has no "quantity" and no "N in stock".
_STOCK_QUANTITY = re.compile(
    r"\b(?:quantity|quantities|units?|pieces?|stück(?:e|zahl)?|lagerbestand)\b"
    r"|\b\d+\s+in stock\b",
    re.IGNORECASE,
)

# The page's status sentence is the whole clause (stock.phrase). "nicht
# verfügbar" is also an absence phrase; this sentence is the status, not a
# claim the model is missing.
_STATUS_CLAUSE = re.compile(
    "^(?:"
    + "|".join(
        re.escape(stock_phrase(lang, flag))
        for lang in ("en", "de")
        for flag in (True, False)
    )
    + r")\.?$",
    re.IGNORECASE,
)


def _stated_status(text: str, language: str) -> set[str]:
    """Page status lines that stand in `text`."""
    folded = text.casefold()
    return {
        stock_phrase(language, flag)
        for flag in (True, False)
        if stock_phrase(language, flag).casefold() in folded
    }


def stock_failures(output: TurnOutput, facts: TurnFacts, route: Route) -> list[str]:
    """A simple stock turn states the page's status and no quantity (#415).

    A conflict, an unknown code, or several models keep the clarification.
    One shared flag must be stated. Differing flags must each be stated, or
    the status omitted: a blanket "In stock" is not grounded. The service
    writes the simple case; this is the net under it.
    """
    if not simple_stock(route):
        return []
    rows = stock_rows(facts)
    if rows is None:
        return []
    text = "\n".join(
        block.text for block in output.blocks if isinstance(block, TextBlock)
    )
    failures: list[str] = []
    if _STOCK_QUANTITY.search("\n".join(model_texts(output))):
        failures.append("a stock question states no quantity")
    flags = {flag for _product_id, flag in rows}
    stated = _stated_status(text, output.language)
    if len(flags) != 1:
        needed = {stock_phrase(output.language, flag) for flag in flags}
        if stated and stated != needed:
            failures.append("products differ: state each product's status, or none")
        return failures
    expected = stock_phrase(output.language, flags.pop())
    if expected not in text:
        failures.append(f"a stock question states {expected}")
    return failures


# A clause that says a model is missing from the catalog. The range phrases are
# the fallback's own sentences (fixed_answers.NOT_IN_RANGE_*): imported, not copied,
# so a rewording cannot leave this check matching text the customer no longer
# sees. The other phrases are ones campaign answers used and the prompts invite
# (#364 "no entry" / "product data"; the German prompt's "keinen Eintrag";
# #367 "kein Produkt", "nicht in unserem Sortiment", "nicht geführt",
# "finde ich … kein Produkt"). "our documents do not state" is a document
# answer and is not one of them. "finde ich … kein Produkt" is bounded by the
# clause split below. A character window would be an unsourced threshold
# (AGENTS.md §4), so the clause is the bound.
_ABSENCE = re.compile(
    "|".join(
        (
            r"no entry",
            re.escape(NOT_IN_RANGE_EN),
            r"not in our product data",
            r"we don'?t (?:carry|stock)",
            r"we do not (?:carry|stock)",
            r"not available",
            r"kein Produkt\b",
            r"keine Produkte\b",
            re.escape(NOT_IN_RANGE_DE),
            r"keinen Eintrag",
            r"nicht in den Produktdaten",
            r"gibt es bei uns nicht",
            r"führen wir nicht",
            r"nicht verfügbar",
            r"nicht in unserem Sortiment",
            r"nicht geführt",
            r"finde ich\b.*?kein Produkt\b",
        )
    ),
    re.IGNORECASE,
)
_CLAUSE = re.compile(r"[^\n.!?]+")

# A clause that points at a model without writing its code ("It is not…",
# "Es ist nicht…", "These two model codes return no entry"). This runs only
# inside an absence clause, so "es" here is the model. Bare "Sie" is the
# customer and is not a reference.
_REFERS = re.compile(
    r"\b(?:it|they|these|those|both|model codes?|this model|these models|"
    r"es|dieses modell|diese modelle|diese beiden|die beiden)\b",
    re.IGNORECASE,
)


def named_model_failures(
    output: TurnOutput, facts: TurnFacts, route: Route
) -> list[str]:
    """Each named model is reported from its own search (#363, #364, #367).

    The check is structural, like the sent-claim check: it does not rewrite the
    text. Absence is a clause, including one that points at a code named
    elsewhere ("these two model codes", "it is not"). A conflict may use an
    absence clause only when that same sentence names both brands and the
    product is shown. An unsearched code is never absent. A failed search is
    an outage: absence is refused, and the note is not "not searched".
    When an extreme was applied, that one card is already required: the
    per-model card rule would demand the other cards as well, so it yields.
    """
    if not route.named_models:
        return []
    looked = lookup_models(route.named_models, facts.tool_calls, facts.qualified_ids)
    full = "\n".join(model_texts(output))
    folded = full.casefold()
    clauses = [clause.strip() for clause in _CLAUSE.findall(full) if clause.strip()]
    if route.stock:
        clauses = [clause for clause in clauses if _STATUS_CLAUSE.match(clause) is None]
    cards = [block for block in output.blocks if isinstance(block, CardsBlock)]
    shown = {pid for block in cards for pid in block.product_ids}
    codes = [item.note.code for item in looked]
    # The applied winner is the only card. Absence claims are still refused.
    # A code searched beside that winner, or beside a hidden price, is named
    # in the text (#384). Known models beside an applied winner stay optional
    # here: the card rule already yielded, and requiring them would refuse the
    # one-card answer the extreme check demands.
    applied = facts.facts.get("search.extreme_product_id") is not None
    hidden = facts.facts.get("search.extreme_price_hidden") is not None
    failures: list[str] = []
    for item in looked:
        note = item.note
        about = _absence_about(note.code, clauses, codes, folded)
        if item.outcome == "unsearched":
            if note.code.casefold() not in folded:
                failures.append(f"say that {note.code} was not searched")
            if about:
                failures.append(
                    f"say that {note.code} was not searched, not that it is absent"
                )
            continue
        if (
            note.searched
            and note.code.casefold() not in folded
            and (hidden or (applied and note.unknown))
        ):
            failures.append(f"name {note.code} as well as the extreme result")
        if item.outcome == "failed" and about:
            failures.append(
                f"do not say {note.code} has no entry; that search did not succeed"
            )
            continue
        if (
            note.is_conflict
            and item.outcome == "products"
            and not _conflict_pointed(note, clauses, shown)
        ):
            failures.append(
                f"name {note.written_brand} and {note.catalog_brand} for "
                f"{note.code} in the same sentence, and show the product"
            )
        exempt = note.is_conflict and _conflict_exempt(note, about, shown, facts)
        if about and not (absence_allowed(item) or exempt):
            failures.append(
                f"do not say {note.code} has no entry; report that model's own "
                "search result"
            )
        if (
            not applied
            and route.show_products
            and note.searched_known
            and note.product_ids
        ):
            wanted = {pid for pid in note.product_ids if pid in facts.qualified_ids}
            if wanted and not wanted & shown:
                failures.append(f"show {note.code} as a card")
    return failures


def _absence_about(
    code: str, clauses: list[str], codes: list[str], full: str
) -> list[str]:
    """Absence clauses that assert `code` is missing.

    A clause that contains the code does. A clause that contains a different
    named code does not. A clause that names no code, but refers to a model
    ("it", "these model codes"), does when `code` appears somewhere in the
    answer — the campaign sentence named the codes in a different sentence
    from "no entry".
    """
    folded_code = code.casefold()
    others = [item.casefold() for item in codes if item.casefold() != folded_code]
    named = folded_code in full
    found: list[str] = []
    for clause in clauses:
        if not _ABSENCE.search(clause):
            continue
        folded = clause.casefold()
        if folded_code in folded:
            found.append(clause)
            continue
        if any(other in folded for other in others):
            continue
        if named and _REFERS.search(clause):
            found.append(clause)
    return found


def _conflict_pointed(note: NamedModel, clauses: list[str], shown: set[int]) -> bool:
    """Both brands in one sentence, and the product on a card.

    The code may sit in that sentence or in another. The route hint and the
    German prompt ask for the two brands together and the product shown.
    """
    written = note.written_brand.casefold()
    catalog = note.catalog_brand.casefold()
    together = any(
        written in clause.casefold() and catalog in clause.casefold()
        for clause in clauses
    )
    return together and bool(set(note.product_ids) & shown)


def _conflict_exempt(
    note: NamedModel, about: list[str], shown: set[int], facts: TurnFacts
) -> bool:
    """Absence is allowed only inside the sentence that names both brands.

    The product has to be on a card. A later sentence that only says the
    catalog brand ("GoodWe may help.") does not exempt the absence.
    """
    wanted = {pid for pid in note.product_ids if pid in facts.qualified_ids}
    if not wanted & shown:
        return False
    written = note.written_brand.casefold()
    catalog = note.catalog_brand.casefold()
    return all(
        written in clause.casefold() and catalog in clause.casefold()
        for clause in about
    )
