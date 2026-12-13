"""Plans passed to tool execution, answer rendering and grounding. No transport dependencies."""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, Literal

# Jev's intent confidence from which code acts on it: the starting threshold measured
# 2026-10-17 — 57 of 60 messages reached it and 56 of those 57 were right
# (docs/research/2026-10-17-jev-intent/RESULTS.md); tuned later on live turns.
CONFIDENT = 0.8
# A yes/no answer of Jev counts from the same threshold.
LIKELY = 0.8
# Products a code-made search shows: search-products' own ceiling is 12
# (SearchProducts::MAX_LIMIT), and twelve cards for a family question was the
# failure of trial question 8 (docs/research/2026-10-17-knocket/TRIAL.md §2). Six
# fill two rows of the card grid; the answer asks one question to narrow the rest.
SEARCH_LIMIT = 6
# The smallest count that is "several models in one message" (#364). The
# acceptance case is three codes; two is already enough to report one and
# invent the other. Dossier 2026-10-19 §1.11 and §2 item 10: aggregating
# several models has no published implementation to copy, so the cut is this
# ticket's — one named model stays a single search.
SEVERAL_MODELS = 2


# Calls a documents route leaves to the model: one, for a follow-up search when the
# first chunks miss the product (trial question 10, 2026-10-17: the model searched
# again with the product IDs get-product returned).
DOCUMENTS_SPARE = 1


AnswerShape = Literal["talk", "promise", "partner"]


RouteName = Literal[
    "card_selection",
    "nameplate",
    "upload",
    "parts",
    "products",
    "documents",
    "requirements",
    "pairing",
    "compare",
    "sizing",
    "inquiry",
    "person",
    "service",
    "model",
    # A fixed question: an unmatched short body, or a shared suffix alone.
    # The service writes `Route.answer`. No tool call, no model.
    "clarify",
    # A fixed sentence: an inquiry open to guests, the whole-project remit, or
    # the weather. The service writes `Route.answer`. No tool call, no model.
    "scripted",
    # The Roof detail step (#497): its role and what skipping it costs. The
    # service writes `Route.answer`; size-hint supplies the configurator URL.
    # No model.
    "roof",
    "planning_project",
]


@dataclass(frozen=True)
class Call:
    ability: str
    arguments: dict[str, Any]
    # The attachment reading whose text made these arguments (the nameplate
    # search): the turn log purges the call with its reading when the
    # conversation is deleted (log.TurnLog.forget, review round 1 of PR #309,
    # item 6).
    from_reading: str | None = None


def _call_log(call: Call) -> dict[str, Any]:
    """A call for the route log, naming the reading it came from when it did."""
    entry: dict[str, Any] = {"name": call.ability, "arguments": call.arguments}
    if call.from_reading:
        entry["from_reading"] = call.from_reading
    return entry


@dataclass(frozen=True)
class NamedModel:
    """One model code the customer wrote, and what the catalog says about it.

    `searched` is false when the turn's tool budget left the code out: the answer
    says it was not searched, and never that the product data lacks it (#364).
    `unknown` is a code the catalog does not list. `written_brand` and
    `catalog_brand` are set when the written brand and the catalog brand disagree
    (#363, #367).
    """

    code: str
    product_ids: tuple[int, ...] = ()
    searched: bool = True
    written_brand: str = ""
    catalog_brand: str = ""
    unknown: bool = False

    @property
    def is_conflict(self) -> bool:
        """The customer wrote a brand the catalog does not list for this model."""
        return bool(self.written_brand and self.catalog_brand)

    @property
    def searched_known(self) -> bool:
        """Searched, and the catalog lists the code."""
        return self.searched and not self.unknown


@dataclass(frozen=True)
class Route:
    """What code runs before the model, and what the answer must contain."""

    name: RouteName
    calls: tuple[Call, ...] = ()
    # The answer must show cards of the products the code-made search returned.
    show_products: bool = False
    # The answer must carry this action (the configurator for sizing).
    action: str | None = None
    # Cards are not this answer's shape (sizing goes to the configurator).
    no_cards: bool = False
    # The answer may not be the team handoff (a product or document question).
    no_handoff: bool = False
    # The customer asked whether a product is in stock (#415). The answer is
    # the page's status sentence, never a quantity and never the team mailbox.
    stock: bool = False
    # The message also asks something else (#415 review round 3). The status
    # is one part of the model's answer; the service's deterministic status
    # answer is only the whole-question case (simple_stock).
    stock_beside: bool = False
    # The same message also asks about delivery. Stock is answered; delivery
    # is the team sentence (owner 2026-10-05). Not a second route.
    delivery: bool = False
    # A sentence for the model about what the code did and what is expected.
    hint: str = ""
    reasons: tuple[str, ...] = field(default=())
    # Calls the turn's budget left out (with_page), kept for the turn log.
    dropped: tuple[Call, ...] = ()
    # Models the customer named, in the order of the message (#363, #364, #367).
    named_models: tuple[NamedModel, ...] = ()
    # The service's own sentence: a `clarify` route, a `scripted` route, or a
    # stock question that names no product. Empty when the model or another
    # template writes the turn.
    answer: str = ""
    # Which next-step sentence this model turn keeps (#394). None when the
    # route already has its own block (cards, a document, the configurator).
    shape: AnswerShape | None = None
    catalog_only: bool = False

    def as_log(self) -> dict[str, Any]:
        log: dict[str, Any] = {
            "route": self.name,
            "calls": [_call_log(c) for c in self.calls],
            "show_products": self.show_products,
            "action": self.action,
            "no_cards": self.no_cards,
            "no_handoff": self.no_handoff,
            "stock": self.stock,
            "reasons": list(self.reasons),
        }
        if self.delivery:
            log["delivery"] = True
        if self.stock_beside:
            log["stock_beside"] = True
        if self.dropped:
            log["dropped_calls"] = [_call_log(c) for c in self.dropped]
        if self.named_models:
            log["named_models"] = [
                {
                    "code": note.code,
                    "searched": note.searched,
                    "unknown": note.unknown,
                    "written_brand": note.written_brand,
                    "catalog_brand": note.catalog_brand,
                    "product_ids": list(note.product_ids),
                }
                for note in self.named_models
            ]
        if self.shape:
            log["shape"] = self.shape
        return log


@dataclass(frozen=True)
class Subject:
    """The products a message is about: matched models, else the page's product."""

    ids: tuple[int, ...]
    device_class: dict[int, str]
    # The model of each product as the titles write it (search-products' text filter).
    labels: dict[int, str] = field(default_factory=dict)
    # The phase of each product, and the products of each series (lexicon.py).
    phase: dict[int, int] = field(default_factory=dict)
    series_members: dict[str, set[int]] = field(default_factory=dict)
    # Product → brand slugs, brand slug → the published name, product → title,
    # and the catalog's model codes. Empty on a subject built without a catalog,
    # which keeps a brand filter (the unit fixtures). The catalog search reads them to tell
    # a brand/model conflict from a model the catalog does not list.
    brand_of: dict[int, set[str]] = field(default_factory=dict)
    brand_names: dict[str, str] = field(default_factory=dict)
    names: dict[int, str] = field(default_factory=dict)
    catalog_models: tuple[str, ...] = ()
    # Short bodies that named more than one product, and trailing suffixes shared
    # by two or more products (lexicon.py). Empty when the subject has no catalog.
    unresolved_bodies: frozenset[str] = frozenset()
    shared_suffixes: frozenset[str] = frozenset()
