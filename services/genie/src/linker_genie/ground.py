"""Five anchoring checks on a structured turn (docs/specs/13-genie.md).

These run after Pydantic accepts the shape and before hydration is shown.
They do not rewrite the model's text. A failure is a reason to retry once.
The cycle, not this module, drops a number-only miss and still ships that
turn grounded (#439). Any other second miss falls back to the template.

The five checks, matching docs/specs/13-genie.md:

1. Every `{fact:ID}` and every `refs` id is in this turn's tool results, and
   a fact placeholder can be rendered (has a value).
2. Card / compare product IDs ⊆ this turn's tool product IDs; cards ⊆ text
   refs when a text block names products; recommended ⊆ search-products
   qualified when that tool ran.
3. Action names are on the allow-list (enforced by the schema) and arguments
   only use IDs from this turn's tools.
4. Out-of-scope company/service/logistics answers are only a handoff block
   (no product cards or actions beside it). The model chooses handoff via
   the schema; this check catches a mixed turn.
5. Bare numbers must not appear in model text (they belong in `{fact:ID}`).
   Digit runs inside a placeholder do not count. A series designator copied
   from a title ("OCEAN 2") still counts: the baseline grader does not treat
   that digit as a catalogue code (#439). `catalogue_name_phrases` remains
   for the quality citation check, which blanks the name before it looks.
   The measurement in the parenthesis, and any other digit, still counts.

Ask's wording "数字出现在被引块" is the knowledge-index citation rule
(docs/specs/10-knowledge-index.md): a number the answer states from a
document must occur in a cited chunk. A document's numbers reach the answer
only as figures of a retrieved chunk (`{fact:CHUNK_ID.nK}`, `figures.tag`),
and each figure's value is checked against the chunk texts of this turn.
Product facts (`pID.FIELD`) come from the product data, not from documents,
and are not held to the chunk texts. Check 5 forbids bare digits in the model
text either way.

Beside the five, the checks of the understanding layer (#233):

6. A document is a document block whose `ref` names a document of this turn's
   tools; no URL stands in the text, neither written nor through a placeholder.
7. The domain words of AGENTS.md §3 are kept: no article, catalogue, cart or
   basket (Artikel, Katalog, Warenkorb) in the model's text.
8. The route's requirements (routing.turn): a product word's search shows its cards; a
   sizing turn carries the configurator action and no cards; a product, document,
   pairing, comparison or sizing turn is never the team handoff.

And the price rule (#242):

9. No text writes a price, not even through a price placeholder; the product card
   carries it (prices.fill).
10. No text states an amount of money from a file the customer attached (#236): a
    price list or delivery terms are the customer's paper, never our price or
    delivery cost (the same rule `page.RULE` gives a page).
11. No text claims an inquiry, request or quote was sent (#250, A8): only the
    customer's Send button on the confirmation card sends.
12. A model is not described as absent unless that model's own search succeeded
    and returned none of its products (#364). A failed search is an outage, not
    an absence. The exemption is one sentence that names the brand the customer
    wrote and the catalog brand, with the product shown (#363, #367); the code
    may sit in another sentence. A model nothing looked up is never described as
    absent. A later search or get-product updates that note. Each searched model
    whose products qualified is shown as a card when the route requires cards.
    An applied extreme (#368) already requires that one card, so this card rule
    does not also require the others.

Registered reading of guarantee 2: "推荐 ⊆ search-products 的 qualified"
means qualified by this turn's tool results. That is search-products'
`qualified` list, plus the batteries its own `pairings` released (verdict
`released` / `released_with_accessory`) — the tool cleared those pairs, the
same rank as qualification. A product-page or compare turn whose cards come
from get-product / compare-products has no qualified set — those cards are
the subject of the answer, not recommendations, and they stay gated by
"product IDs ⊆ this turn's tool results". Card IDs are always required to
be cited in the text refs; that half of the guarantee is unconditional.
"""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Any

from linker_genie.facts import (
    TurnFacts,
    checked_backup_refs,
    checked_condition_refs,
    single_released_check,
)
from linker_genie.figures import AMOUNT
from linker_genie.fixed_answers import LOGIN_PLACEHOLDER, LOGIN_REQUIRED
from linker_genie.grounding.catalog import (
    extreme_failures,
    named_model_failures,
    pairing_failures,
    route_failures,
    stock_failures,
    unreleased_pair_failures,
)
from linker_genie.grounding.citations import (
    PLACEHOLDER,
    Citation,
    check_cards,
    check_documents,
    check_references,
    model_texts,
)
from linker_genie.grounding.manual import certificate_failures, torque_failures
from linker_genie.grounding.number_claims import (
    check_numbers,
    figure_placement_failures,
)
from linker_genie.grounding.warranty import warranty_failures
from linker_genie.hydrate import leftover_placeholders
from linker_genie.routing.contract import Route
from linker_genie.schema import (
    ActionBlock,
    CardsBlock,
    CompareBlock,
    HandoffBlock,
    TextBlock,
    TurnOutput,
)

# AGENTS.md §3: products and product categories — never article, catalogue, cart or
# basket; the German counterparts are Artikel, Katalog and Warenkorb. The prompts
# carry the same list (prompts/*/system.md).
BANNED_WORDS = re.compile(
    r"\b(?:articles?|catalogues?|catalogs?|carts?|baskets?|"
    r"artikel[ns]?|katalog(?:e|en|s)?|warenk(?:o|ö)rb(?:e|en|s)?)\b",
    re.IGNORECASE,
)

# A sentence that claims an inquiry went out (#250, acceptance A8). Only the
# customer's Send button sends (inquiry.py); a model sentence that says otherwise
# must never ship. The patterns name the inquiry (or quote/proforma) itself, so
# "I sent you the datasheet" and "the document was sent" stay ordinary answers.
_SENT_CLAIM = re.compile(
    r"(?:\b(?:i|we)(?: have|'ve| ve)?(?: just| already)? "
    r"(?:sent|submitted|placed|filed|created) (?:\w+ )?"
    r"(?:inquiry|enquiry|request|quote|proforma|rfq)\b"
    r"|\b(?:your|the|my|our|this) (?:inquiry|enquiry|request|quote|proforma|rfq) "
    r"(?:has|have|was|were) (?:now |just |already )?(?:been )?"
    r"(?:sent|submitted|placed|filed)\b"
    r"|\b(?:ich|wir) habe(?:n)? (?:\w+ )?(?:anfrage|angebot|proformarechnung)"
    r" (?:\w+ )?(?:gesendet|abgeschickt|gestellt|erstellt|übermittelt|uebermittelt)\b"
    r"|\b(?:die|ihre|meine|unsere) (?:anfrage|angebot|proformarechnung)"
    r" (?:wurde|ist) (?:\w+ )?(?:gesendet|abgeschickt|gestellt|erstellt|"
    r"übermittelt|uebermittelt)(?: worden)?\b)",
    re.IGNORECASE,
)


@dataclass(frozen=True)
class CheckResult:
    ok: bool
    failures: tuple[str, ...]
    citations: tuple[Citation, ...] = ()
    # True when every failure came from the bare-number check. The cycle
    # reads this flag; it does not parse the failure prose (#439).
    unbound_only: bool = False

    @property
    def reason(self) -> str:
        return "; ".join(self.failures)


def check(
    output: TurnOutput,
    facts: TurnFacts,
    route: Route | None = None,
    *,
    question: str = "",
    page_product_id: int | None = None,
) -> CheckResult:
    """Run the anchoring checks. Empty failures means the turn is grounded."""
    failures: list[str] = []
    citations: list[Citation] = []
    ref_failures, ref_citations = check_references(output, facts)
    failures.extend(ref_failures)
    citations.extend(ref_citations)
    card_failures, card_citations = check_cards(output, facts)
    failures.extend(card_failures)
    citations.extend(card_citations)
    failures.extend(_actions(output, facts))
    number_failures, number_citations, chunk_failures = check_numbers(output, facts)
    failures.extend(number_failures)
    failures.extend(chunk_failures)
    citations.extend(number_citations)
    failures.extend(_login_required_is_a_login_request(output, facts))
    document_failures, document_citations = check_documents(output, facts)
    failures.extend(document_failures)
    citations.extend(document_citations)
    failures.extend(pairing_failures(output, facts))
    failures.extend(unreleased_pair_failures(output, facts))
    failures.extend(_domain_words(output))
    failures.extend(_no_price_in_text(output))
    failures.extend(figure_placement_failures(output, facts))
    failures.extend(_no_amount_from_attachments(output, facts))
    failures.extend(_no_sent_claim(output))
    failures.extend(warranty_failures(output, facts, route, question, page_product_id))
    failures.extend(torque_failures(output, facts, question))
    failures.extend(certificate_failures(output, facts))
    failures.extend(extreme_failures(output, facts))
    failures.extend(_handoff_only_when_out_of_scope(output, route))
    if route is not None:
        if route.name == "pairing":
            text = "\n".join(
                block.text for block in output.blocks if isinstance(block, TextBlock)
            )
            for ref in checked_backup_refs(facts, route):
                if f"{{fact:{ref}}}" not in text:
                    failures.append(
                        f"Use the inverter backup condition {{fact:{ref}}} with its source."
                    )
            for ref in (
                checked_condition_refs(facts) if single_released_check(facts) else ()
            ):
                if f"{{fact:{ref}}}" not in text and facts.facts[ref].value not in text:
                    failures.append(
                        f"Use the checked pairing condition {{fact:{ref}}}."
                    )
        failures.extend(route_failures(output, facts, route))
        failures.extend(named_model_failures(output, facts, route))
        failures.extend(stock_failures(output, facts, route))
    return CheckResult(
        ok=not failures,
        failures=tuple(failures),
        citations=tuple(citations),
        unbound_only=bool(number_failures) and len(failures) == len(number_failures),
    )


def _no_price_in_text(output: TurnOutput) -> list[str]:
    """Check 9. The price is the card's (#242): the service fills it there from the
    customer's own tool result, so no text names it, not even as a placeholder."""
    return [
        f"placeholder {fact_id!r} writes a price; the product card shows it, "
        "show the product as a card instead"
        for text in model_texts(output)
        for fact_id in leftover_placeholders(text)
        if fact_id.endswith(".price")
    ]


def _no_amount_from_attachments(output: TurnOutput, facts: TurnFacts) -> list[str]:
    """Check 10. An amount of money read from the customer's file (a price list, an
    offer, delivery terms) is never stated: not as our price, not as a delivery
    cost. `figures.mark_amounts` keeps such a figure's currency in its value."""
    failures: list[str] = []
    for text in model_texts(output):
        for fact_id in leftover_placeholders(text):
            fact = facts.facts.get(fact_id)
            if (
                fact is not None
                and fact.source == "read-attachment"
                and AMOUNT.search(fact.value)
            ):
                failures.append(
                    f"placeholder {fact_id!r} states an amount of money from the "
                    "customer's file; a price or a delivery cost never comes from an "
                    "attached file"
                )
    return failures


def _domain_words(output: TurnOutput) -> list[str]:
    failures: list[str] = []
    for text in model_texts(output):
        if re.search(
            r"\b(?:released_with_accessory|not_released|needed_accessory_ok)\b", text
        ) or re.search(
            r"(?:^|\bbackup\s*[:=]\s*)`?(?:none|needed)`?[.!]?\s*$", text.strip(), re.I
        ):
            failures.append(
                "Describe backup needs and compatibility in customer language."
            )
        found = BANNED_WORDS.findall(PLACEHOLDER.sub("", text))
        if found:
            failures.append(
                f"banned words {sorted({w.lower() for w in found})!r}: say product, "
                "product category or solution draft"
            )
    return failures


def _no_sent_claim(output: TurnOutput) -> list[str]:
    """Check 11. No sentence claims an inquiry went out (#250, A8).

    Only the customer's Send button on the confirmation card sends; the model has
    no ability that writes an inquiry. A model text that says one was sent would
    describe a state the site is not in, so it is refused like any other
    unsupported claim: the retry is told why, and the fallback carries no claim.
    """
    return [
        "the text claims the inquiry was sent; only the customer's Send button on "
        "the confirmation card sends it"
        for text in model_texts(output)
        if _SENT_CLAIM.search(PLACEHOLDER.sub("", text))
    ]


def _actions(output: TurnOutput, facts: TurnFacts) -> list[str]:
    failures: list[str] = []
    fact_values = {fact.value for fact in facts.facts.values()}
    for block in output.blocks:
        if not isinstance(block, ActionBlock):
            continue
        args = block.args
        product_id = args.get("product_id")
        if product_id is not None and product_id not in facts.product_ids:
            failures.append(f"action {block.name} product_id is not from this turn")
        product_ids = args.get("product_ids")
        if isinstance(product_ids, list):
            for item in product_ids:
                if item not in facts.product_ids:
                    failures.append(f"action {block.name} product_ids contains {item}")
        # An action's URL is only allowed when a tool of this turn returned
        # it (size-hint's configurator_url). A URL the model invented — or a
        # view_inquiry URL, which no tool returns — is refused here; the
        # shell links such actions to the account page itself.
        url = args.get("url")
        if block.name == "open_configurator" and facts.configurator_link() is not None:
            # The service writes this URL from size-hint (hydrate.py); what the
            # model put there is replaced, not checked.
            continue
        if isinstance(url, str) and url and url not in fact_values:
            failures.append(f"action {block.name} url is not from this turn's tools")
    return failures


def _login_required_is_a_login_request(
    output: TurnOutput, facts: TurnFacts
) -> list[str]:
    """R7 unsigned-out: a guest inquiry fact may only ship the login sentence.

    The fact is recorded by `facts._from_inquiry` when inquiry-status answers
    401. The model has answered that turn with the team mailbox sentence
    (PR #96, German "Wo steht meine Proforma?"); grounding refuses that shape
    so the cycle falls back to `rendering.service.login_required` instead of hydrating
    the mailbox sentence.
    """
    if "inquiry.login_required" not in facts.facts:
        return []
    # Either exact sentence, or the placeholder. cycle.align_login rewrites
    # the block to the answer language before the customer sees it.
    accepted = {LOGIN_REQUIRED["en"], LOGIN_REQUIRED["de"], LOGIN_PLACEHOLDER}
    if (
        len(output.blocks) == 1
        and isinstance(output.blocks[0], TextBlock)
        and output.blocks[0].text in accepted
        and not output.blocks[0].refs
    ):
        return []
    return [
        "a guest inquiry turn must be the login request and nothing else "
        "(no team mailbox sentence, no inquiry data)"
    ]


def _handoff_only_when_out_of_scope(
    output: TurnOutput, route: Route | None = None
) -> list[str]:
    handoffs = [block for block in output.blocks if isinstance(block, HandoffBlock)]
    others = [block for block in output.blocks if not isinstance(block, HandoffBlock)]
    if handoffs and any(
        isinstance(block, CardsBlock | CompareBlock | ActionBlock) for block in others
    ):
        # Stock plus delivery: the card is the stock answer, the handoff
        # block is only the delivery half (owner 2026-10-05).
        if route is not None and route.stock and route.delivery:
            return []
        return ["a handoff turn may not also recommend products or actions"]
    return []


def shipped(output: dict[str, Any], route: Route, offer: str | None) -> list[str]:
    """Checks of the answer as it ships, the contact card included (#243).

    The service adds the card after `check()` held the model's answer to the route
    (contact.decide); this holds the shipped whole: one card at most, last, and only
    the one the service decided; a company turn is its mailbox sentence and, when
    offered, the card. A failure is the service's own mistake: the card is dropped.
    """
    blocks = [b for b in output.get("blocks") or [] if isinstance(b, dict)]
    cards = [b for b in blocks if b.get("type") == "contact"]
    failures: list[str] = []
    if len(cards) > 1:
        failures.append("one contact card at most")
    if cards and blocks[-1].get("type") != "contact":
        failures.append("the contact card comes last")
    if offer is None and cards:
        failures.append("a contact card without an offer")
    if offer is not None and [c.get("reason") for c in cards] != [offer]:
        failures.append(f"the contact card is the {offer} offer")
    if route.name == "service" and any(
        b.get("type") not in ("handoff", "contact") for b in blocks
    ):
        failures.append("a company turn is the handoff block and the contact card")
    return failures
