"""Reconcile each named model with the calls that actually ran."""

from __future__ import annotations

from dataclasses import dataclass, replace
from typing import Any, Literal

from linker_genie.routing.contract import SEVERAL_MODELS, NamedModel

# How one named model's calls turned out, once the turn's tool log is known.
# `product_ids` are lexicon ids, not the search result, so they cannot say
# "searched and returned nothing". That state is the `empty` outcome.
LookupOutcome = Literal["products", "empty", "failed", "unsearched"]


@dataclass(frozen=True)
class ModelLookup:
    """One named model joined to this turn's tool calls."""

    note: NamedModel
    outcome: LookupOutcome


def lookup_models(
    notes: tuple[NamedModel, ...],
    calls: list[dict[str, Any]],
    qualified_ids: set[int],
) -> tuple[ModelLookup, ...]:
    """Join each note to the calls that looked its code up.

    A covering call is search-products whose `text` is the code, or
    get-product for one of its product ids. A call the model makes later
    counts the same way: a note the budget left unsearched becomes searched
    when that call is in the log.

    - `products`: a covering call succeeded and returned one of the model's
      products, or get-product fetched one.
    - `empty`: a covering search succeeded and qualified none of the model's
      products. That is "searched and returned nothing". An unknown code has
      no catalog ids, so a successful search of that code is this outcome.
    - `failed`: the route searched the code, or a covering call came back not
      ok, and no covering call succeeded. A route call that raises
      AbilityError is omitted from the log (understand.py); the note stays
      searched and the outcome is `failed`.
    - `unsearched`: nothing looked the code up.

    A successful search-products call with no `text` confirms notes the route
    already marked searched. It does not look up a code the route left out.
    Production search calls carry `text` (abilities.record).
    """
    qualified = set(qualified_ids)
    legacy_ok = any(
        _search_call(call) and _call_ok(call) and _call_text(call) is None
        for call in calls
    )
    found: list[ModelLookup] = []
    for note in notes:
        specific_ok = False
        specific_bad = False
        got_product = False
        for call in calls:
            if _search_call(call) and _call_text(call) == note.code:
                if _call_ok(call):
                    specific_ok = True
                else:
                    specific_bad = True
            elif _get_call(call) and _call_product(call) in note.product_ids:
                if _call_ok(call):
                    specific_ok = True
                    got_product = True
                else:
                    specific_bad = True
        covered = specific_ok or (legacy_ok and note.searched)
        if covered:
            own = bool(set(note.product_ids) & qualified)
            outcome: LookupOutcome = "products" if own or got_product else "empty"
            searched = True
        elif specific_bad or note.searched:
            outcome = "failed"
            searched = True
        else:
            outcome = "unsearched"
            searched = False
        refreshed = (
            replace(note, searched=searched) if note.searched != searched else note
        )
        found.append(ModelLookup(refreshed, outcome))
    return tuple(found)


def absence_allowed(lookup: ModelLookup) -> bool:
    """Whether the answer may say this code is absent from the product data.

    Only an `empty` outcome: this code's own search succeeded and qualified
    none of its products. A failed search is an outage. A conflict is named
    (`is_conflict`), not called absent. An unsearched code is never absent.
    """
    if lookup.note.is_conflict:
        return False
    return lookup.outcome == "empty"


def _call_name(call: dict[str, Any]) -> str:
    return str(call.get("name", ""))


def _call_args(call: dict[str, Any]) -> dict[str, Any]:
    arguments = call.get("arguments")
    return arguments if isinstance(arguments, dict) else {}


def _call_ok(call: dict[str, Any]) -> bool:
    return call.get("ok") is True


def _call_text(call: dict[str, Any]) -> str | None:
    text = _call_args(call).get("text")
    return text if isinstance(text, str) and text else None


def _call_product(call: dict[str, Any]) -> int | None:
    product_id = _call_args(call).get("product_id")
    return product_id if isinstance(product_id, int) else None


def _search_call(call: dict[str, Any]) -> bool:
    return _call_name(call).endswith("search-products")


def _get_call(call: dict[str, Any]) -> bool:
    return _call_name(call).endswith("get-product")


def several(notes: tuple[NamedModel, ...], *, searched: bool = False) -> bool:
    """Whether `notes` reaches `SEVERAL_MODELS`.

    `searched` counts only models this turn looked up. The route's "show
    cards" decision counts every catalog model the customer named, including
    one the budget left out.
    """
    if searched:
        count = sum(1 for note in notes if note.searched_known)
    else:
        count = sum(1 for note in notes if not note.unknown)
    return count >= SEVERAL_MODELS
