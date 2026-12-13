"""Distinguish standalone backup requirements from mixed questions."""

from __future__ import annotations

import re
from dataclasses import dataclass

from linker_genie.lexicon import Match, normalize
from linker_genie.routing.catalog_criteria import (
    BATTERIES,
    INVERTER_WORD,
    INVERTERS,
    PAIRING_CUE,
    PAIRING_WORDS,
    catalog_request,
)
from linker_genie.routing.contract import Call, Route
from linker_genie.routing.question import Question
from linker_genie.routing.search import catalog_shaped, catalog_shapes

BACKUP_HINT = (
    "Use the inverter's published backup requirements with their full conditions and sources. "
    "Use the product FAQ and manufacturer documents for any outstanding information."
)
_TRANSFER_SWITCH = re.compile(
    r"\b(?:transfer switch(?:es)?|umschalter|umschaltschrank|umschalteinrichtung)\b",
    re.I,
)
BACKUP_MODE = re.compile(r"\b(?:back[- ]?up|ersatzstrom\w*|notstrom\w*)\b", re.I)
_BACKUP_COMPONENT = re.compile(
    r"\b(?:accessor(?:y|ies)|equipment|hardware|software\w*|firmware\w*|switch(?:gear)?|sts|zubehör)\b",
    re.I,
)
_BACKUP_REQUEST_WORDS = frozenset(
    "which what is are a an the do does my this i need needs require requires required for "
    "to operate operation with and of on in backup back up power inverter transfer static switch "
    "cabinet accessory accessories equipment hardware software firmware version minimum at least "
    "welche welcher welches welchen was ist sind der die das den dem ein eine einen einem ich mein "
    "braucht brauche benötigt benötige erforderlich für zum zur im mit und ab mindestens "
    "wechselrichter umschalter umschaltschrank umschalteinrichtung ersatzstrom ersatzstrombetrieb "
    "notstrom notstrombetrieb zubehör software firmware softwareversion firmwareversion version".split()
)


_PAIR_EQUIPMENT_CODE = re.compile(
    r"(?<![\w./-])[A-Za-z][A-Za-z0-9.]*(?:-[A-Za-z0-9.]+)+(?![\w./-])"
)


@dataclass(frozen=True)
class Backup:
    """Evidence that a combined question must carry into a later decision."""

    calls: tuple[Call, ...]
    pair: tuple[Call, ...]
    accessory_documents: bool


def backup_requirements(
    q: Question,
    written: list[Match],
    unknown_codes: tuple[str, ...],
    brand_conflict: bool,
) -> Backup | Route:
    """Resolve simple requests immediately and preserve evidence for mixed requests."""
    backup_question = _TRANSFER_SWITCH.search(q.message) or (
        BACKUP_MODE.search(q.message) and _BACKUP_COMPONENT.search(q.message)
    )
    backup_calls: tuple[Call, ...] = ()
    backup_pair: tuple[Call, ...] = ()
    if backup_question and len(written) >= 2 and not brand_conflict:
        inverters = [
            pid for pid in q.subject.ids if q.subject.device_class.get(pid) in INVERTERS
        ]
        # A short code or an explicitly offered alternative can be absent from
        # the catalogue even when the other two model names were resolved.
        known = {normalize(code) for code in q.subject.catalog_models}
        prefixes = catalog_shapes(q.subject)
        alternatives = list(unknown_codes)
        for token in _PAIR_EQUIPMENT_CODE.finditer(q.message):
            code = token.group()
            normalized = normalize(code)
            if (
                not any(ch.isdigit() for ch in code)
                or normalized in known
                or any(normalized in normalize(model.value) for model in written)
            ):
                continue
            if catalog_shaped(code, prefixes) or re.search(
                r"\b(?:or|oder)\s+$", q.message[: token.start()], re.I
            ):
                alternatives.append(code)
        if len(q.subject.ids) > 2 or len(inverters) > 1 or alternatives:
            models = ", ".join(
                dict.fromkeys([*(m.value for m in written), *alternatives])
            )
            answer = (
                f"Sie haben {models} genannt. Für welchen Wechselrichter und welche Batterie soll ich die Kompatibilität und den Ersatzstrombetrieb prüfen?"
                if q.lang == "de"
                else f"You mentioned {models}. Which inverter and battery should I check for compatibility and backup?"
            )
            return Route(
                "clarify",
                no_cards=True,
                no_handoff=True,
                answer=answer,
                reasons=q.reasons,
            )
        if len(inverters) == 1 and any(
            q.subject.device_class.get(pid) in BATTERIES for pid in q.subject.ids
        ):
            backup_pair = (
                Call(
                    "linker/check-compatibility", {"product_ids": list(q.subject.ids)}
                ),
            )
            backup_calls = (
                Call(
                    "linker/get-product",
                    {
                        "product_id": inverters[0],
                        "lang": q.lang,
                        "requirement_kind": "backup",
                    },
                ),
            )
            if catalog_request(
                q.message,
                q.matches,
                PAIRING_WORDS
                | _BACKUP_REQUEST_WORDS
                | {"please", "bitte", "bms", "sts"},
            ):
                return Route(
                    "pairing",
                    (*backup_pair, *backup_calls),
                    no_handoff=True,
                    hint="Answer the exact pairing from its check. " + BACKUP_HINT,
                    reasons=q.reasons,
                )
    accessory_documents = False
    if len(q.subject.ids) == 1 and not unknown_codes and not brand_conflict:
        pid = q.subject.ids[0]
        device = q.subject.device_class.get(pid)
        accessory_documents = device == "accessories" and bool(
            backup_question
            or (
                INVERTER_WORD.search(q.message)
                and (
                    q.intent == "pairing_compatibility" or PAIRING_CUE.search(q.message)
                )
            )
        )
        if device in INVERTERS and backup_question:
            backup_calls = (
                Call(
                    "linker/get-product",
                    {"product_id": pid, "lang": q.lang, "requirement_kind": "backup"},
                ),
            )
            if catalog_request(q.message, q.matches, _BACKUP_REQUEST_WORDS):
                return Route(
                    "requirements",
                    backup_calls,
                    no_handoff=True,
                    hint=BACKUP_HINT,
                    reasons=q.reasons,
                )
    return Backup(backup_calls, backup_pair, accessory_documents)
