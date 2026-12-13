"""Retain model-specific evidence obligations in the answer when calls are dropped."""

from __future__ import annotations

from linker_genie.lexicon import Match
from linker_genie.routing.contract import SEVERAL_MODELS, NamedModel
from linker_genie.routing.lookups import several

# The three obligations for a message that names models (#363, #364, #367).
# prompts/en/system.md carries this paragraph unchanged. The German prompt
# states the same three obligations in its own words. The per-turn reminder
# (agent.py) appends this paragraph, so the English wording has one source.
# Dossier 2026-10-19 §1.1, §1.11 and §2 item 10: no competitor publishes the
# aggregation, so the obligations are this ticket's design.
NAMED_MODEL_RULE = (
    "Several models in one message are each searched on their own. "
    "Report every searched model from its own result and show each product "
    "returned. Say a model has no entry only when that model's search returned "
    "nothing. A model the routing note marks as not searched must be described "
    "as not searched, never as absent. When the note says the customer named a "
    "brand the product data does not list for that model, name the brand the "
    "customer wrote and the brand from the product data in the same sentence, "
    "and show the product. A code the product data does not contain is outside "
    "the range; offer the closest products the search returned. None of these "
    "is a question for the team."
)
# The short form of the first obligation, for a route hint that names the codes.
_NOT_SEARCHED_HINT = (
    "Say they were not searched. Never say they are absent from the product data."
)


def family_hint(matches: list[Match]) -> str:
    """For a family named without a model: the search shows only part of it."""
    if any(m.kind == "model" for m in matches):
        return ""
    if not any(m.kind == "series" for m in matches):
        return ""
    return (
        " The customer named a product family, and the search shows only part "
        "of it: say what differs across the family (for example single-phase "
        "and three-phase models), answer the question for the products shown "
        "by naming each shown model with its figure as a placeholder (for "
        "example its ac_power_kw), never a lowest or highest value of the "
        "whole family, and ask which model or phase is wanted."
    )


def must_show(notes: tuple[NamedModel, ...]) -> bool:
    """Cards for a conflict, an unknown code, or two or more named models."""
    if any(note.is_conflict or note.unknown for note in notes):
        return True
    return several(notes)


def note_reasons(notes: tuple[NamedModel, ...]) -> list[str]:
    reasons: list[str] = []
    if any(note.is_conflict for note in notes):
        reasons.append("brand and model disagree")
    if any(note.unknown for note in notes):
        reasons.append("model code not in the product data")
    if several(notes):
        reasons.append("several models")
    return reasons


def model_hint(notes: tuple[NamedModel, ...], *, winner_only: bool = False) -> str:
    """What the model is told about each named code. English, both locales.

    `winner_only` is an extreme whose aggregate may be applied. Grounding then
    allows exactly that card, so this hint must not ask for a card per code.
    """
    parts: list[str] = []
    conflicts = [note for note in notes if note.is_conflict and note.searched]
    if conflicts:
        named = "; ".join(
            f"{note.code} is {note.catalog_brand} in the product data; "
            f"the customer wrote {note.written_brand}"
            for note in conflicts
        )
        parts.append(
            named + ". Name the brand the customer wrote and the brand from the "
            "product data in the same sentence, show that product as a card, and "
            "do not say the model is missing. This is not a question for the team."
        )
    unknown = [note.code for note in notes if note.unknown and note.searched]
    if unknown:
        if winner_only:
            parts.append(
                "These model codes are not in the product data: "
                + ", ".join(unknown)
                + ". Say that plainly. When extreme.applied is true, show only "
                "the winner card. Do not hand the question to the team."
            )
        else:
            parts.append(
                "These model codes are not in the product data: "
                + ", ".join(unknown)
                + ". Say that plainly and offer the closest products the search "
                "returned. Do not hand the question to the team."
            )
    known = [note.code for note in notes if note.searched_known]
    if len(known) >= SEVERAL_MODELS:
        listed = ", ".join(known)
        if winner_only:
            report = (
                "Name each one from its own result. "
                "When extreme.applied is true, show only the winner card. "
            )
        else:
            report = "Report each one from its own result and show each found product. "
        parts.append(
            "Every named model was searched on its own: "
            + listed
            + ". "
            + report
            + "Never say a model has no entry unless that model's search "
            "returned nothing."
        )
    missed = [note.code for note in notes if not note.searched]
    if missed:
        parts.append(
            "Not searched this turn: " + ", ".join(missed) + ". " + _NOT_SEARCHED_HINT
        )
    if not parts:
        return ""
    return " " + " ".join(parts)


def hint_with_models(
    hint: str, before: tuple[NamedModel, ...], after: tuple[NamedModel, ...]
) -> str:
    """Swap the named-model paragraph after the page budget drops a call."""
    # An extreme hint already requires the winner card. Rebuilding the model
    # paragraph must keep that rule, or a dropped call puts "show each found
    # product" back beside it.
    winner_only = "extreme.applied" in hint
    old = model_hint(before, winner_only=winner_only)
    new = model_hint(after, winner_only=winner_only)
    if old and old in hint:
        return hint.replace(old, new, 1)
    if new.strip() == old.strip():
        return hint
    return (hint + new).strip()
