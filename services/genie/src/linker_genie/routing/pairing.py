"""Choose compatibility and document evidence for a product combination."""

from __future__ import annotations

import re
from dataclasses import replace

from linker_genie.fixed_answers import ESA_BATTERY
from linker_genie.lexicon import normalize
from linker_genie.manual_evidence import clearance_question
from linker_genie.routing.backup import BACKUP_HINT, BACKUP_MODE, Backup
from linker_genie.routing.catalog_criteria import (
    BATTERIES,
    BATTERY_WORD,
    ENGINEERING_DETAIL,
    INVERTERS,
    PAIRING_CUE,
    PAIRING_WORDS,
    STORAGE_WORD,
    catalog_request,
)
from linker_genie.routing.contract import SEARCH_LIMIT, Call, NamedModel, Route, Subject
from linker_genie.routing.documents import (
    DOCUMENTS_HINT,
    SERIES_PAIRING_HINT,
    documents_calls,
    limit_route_calls,
    show_product_with_documents,
)
from linker_genie.routing.model_guidance import family_hint, model_hint
from linker_genie.routing.question import Question
from linker_genie.routing.search import ASKED_CODE
from linker_genie.tools import MAX_TOOL_CALLS

_EQUIPMENT_PREFIX = re.compile(
    r"(?i:\b(?:inverter|battery|wechselrichter|batterie)\b)(?:[ -]+[A-Z\d][A-Z\d.-]*)*\s+$"
)

_EQUIPMENT_SUFFIX = re.compile(
    r"\s+(?:inverter|battery|wechselrichter|batterie)\b", re.I
)


def _pairing(subject: Subject, lang: str) -> Call | None:
    """Check two products or list a single product’s documented partners."""
    if len(subject.ids) >= 2:
        return Call(
            "linker/check-compatibility", {"product_ids": list(subject.ids[:2])}
        )
    if len(subject.ids) == 1:
        product_id = subject.ids[0]
        device = subject.device_class.get(product_id)
        label = subject.labels.get(product_id)
        if device in (*INVERTERS, *BATTERIES) and label:
            return Call(
                "linker/search-products",
                {
                    "device_class": device,
                    "with_pairings": True,
                    "text": label,
                    "lang": lang,
                    "limit": 1,
                },
            )
    return None


def asks_pairing(q: Question, backup: Backup) -> bool:
    pairing_question = (
        bool(backup.pair)
        or q.intent == "pairing_compatibility"
        or (bool(q.subject.ids) and bool(PAIRING_CUE.search(q.message)))
    )
    if backup.calls and not backup.pair:
        pairing_question = pairing_question and bool(
            BATTERY_WORD.search(q.message) or STORAGE_WORD.search(q.message)
        )
    return pairing_question


def missing_partner(
    q: Question, calls: tuple[Call, ...], notes: tuple[NamedModel, ...]
) -> Route | None:
    if len(q.subject.ids) == 1 and notes:
        known_codes = {normalize(note.code) for note in notes}
        # A second model explicitly attached to an equipment name also needs its
        # own lookup when its brand and family have left the catalogue.
        missing = list(
            dict.fromkeys(
                match.group(0)
                for match in ASKED_CODE.finditer(q.message)
                if normalize(match.group(0)) not in known_codes
                and any(ch.isdigit() for ch in match.group(0))
                and (
                    _EQUIPMENT_PREFIX.search(q.message[: match.start()])
                    or _EQUIPMENT_SUFFIX.match(q.message[match.end() :])
                )
            )
        )
        if missing:
            extra = tuple(
                Call(
                    "linker/search-products",
                    {"text": code, "lang": q.lang, "limit": SEARCH_LIMIT},
                )
                for code in missing[: MAX_TOOL_CALLS - len(calls)]
            )
            calls += extra
            notes += tuple(
                NamedModel(code, searched=i < len(extra), unknown=True)
                for i, code in enumerate(missing)
            )
            # Remove the product designations before testing the rest of the
            # sentence. An extra specification or question still needs evidence.
            question = q.message
            for note in notes:
                question = re.sub(
                    r"(?<!\w)(?:[A-Z][\w.-]*\s+|\d+\s+)*(?i:"
                    + re.escape(note.code)
                    + r")(?!\w)",
                    " ",
                    question,
                )
            if catalog_request(question, q.matches, PAIRING_WORDS):
                return Route(
                    "pairing",
                    calls,
                    show_products=True,
                    no_handoff=True,
                    catalog_only=not q.earlier and len(extra) == len(missing),
                    named_models=notes,
                    hint="Check each named model. A missing catalogue model cannot confirm this pairing.",
                    reasons=q.reasons,
                )
            model_calls, notes = documents_calls(
                calls,
                notes,
                q.message,
                q.matches,
                q.subject,
                q.lang,
                prefetch_knowledge=False,
            )
            return Route(
                "documents",
                model_calls,
                no_handoff=True,
                named_models=notes,
                hint=(
                    "If the named model is missing from the results, its pairing "
                    "is unverified. Answer the technical question from the known "
                    "product or its manufacturer documents." + SERIES_PAIRING_HINT
                ),
                reasons=q.reasons,
            )
    return None


def technical_route(
    q: Question,
    backup: Backup,
    pairing_question: bool,
    calls: tuple[Call, ...],
    notes: tuple[NamedModel, ...],
) -> Route | None:
    asks_clearance = clearance_question(q.message)
    engineering_question = BACKUP_MODE.sub(" ", q.message) if backup.pair else q.message
    pairing_detail = (
        pairing_question
        and bool(q.subject.ids)
        and (asks_clearance or ENGINEERING_DETAIL.search(engineering_question))
    )
    if (
        q.intent == "documents_specs"
        or (asks_clearance and q.subject.ids)
        or pairing_detail
        or backup.accessory_documents
        or (backup.calls and not pairing_question)
    ):
        # Known products are fetched with get-product; a code with no product
        # id is searched. Either call counts as searched. What does not fit
        # the four-call budget is searched=False — never reported absent.
        # Dossier 2026-10-19 §1.11: no competitor publishes this aggregation.
        doc_calls, notes = documents_calls(
            calls, notes, q.message, q.matches, q.subject, q.lang
        )
        hint = DOCUMENTS_HINT
        if backup.calls:
            doc_calls = tuple(
                backup.calls[0]
                if call.ability == "linker/get-product"
                and call.arguments["product_id"]
                == backup.calls[0].arguments["product_id"]
                else call
                for call in doc_calls
            )
            hint += " " + BACKUP_HINT
        if pairing_question and (pairing := _pairing(q.subject, q.lang)):
            hint += SERIES_PAIRING_HINT
            doc_calls, notes = limit_route_calls(
                (doc_calls[0], pairing, *doc_calls[1:]), notes
            )
        return Route(
            "documents",
            doc_calls,
            show_products=show_product_with_documents(q.message),
            no_handoff=True,
            hint=hint + family_hint(q.matches) + model_hint(notes),
            reasons=q.reasons,
            named_models=notes,
        )
    if pairing_question:
        pairing = _pairing(q.subject, q.lang)
        if pairing is not None:
            return Route(
                "pairing",
                (pairing, *backup.calls),
                no_handoff=True,
                catalog_only=not q.earlier
                and catalog_request(q.message, q.matches, PAIRING_WORDS),
                hint="The pairing result is fetched; answer from it."
                + (" " + BACKUP_HINT if backup.calls else ""),
                reasons=q.reasons,
            )
    return None


def _esa_battery_fit(compact: str) -> bool:
    """The recorded ESA battery question, not a compare and not a nearby fit.

    `lexicon.normalize` drops spaces. "which battery works" and "welcher
    Speicher passt zum SAJ" do not match. A compare names the ESA and is
    excluded so this sentence does not replace that answer.
    """
    return (
        re.fullmatch(
            r"(?:whichbatteryfits(?:the)?goodweesa|welcherspeicherpasst(?:zum|zur)?goodweesa)"
            r"(?:[0-9]+kw)?",
            compact,
        )
        is not None
    )


def attach_esa_battery(route: Route, message: str, lang: str) -> Route:
    """Stamp the signed battery sentence without skipping the model.

    A products route with `answer` set still runs the model: `_answer`
    short-circuits only person, clarify, scripted, roof and parts. `finish()`
    replaces the model's prose when this reason is present. A route that
    already has its own sentence, a stock answer, or another name is left
    alone. Product ids stay the tool's; this stamp names the codes only.
    """
    if (
        route.stock
        or route.answer
        or route.name not in ("products", "pairing", "model")
    ):
        return route
    if not _esa_battery_fit(normalize(message)):
        return route
    language = "de" if lang == "de" else "en"
    return replace(
        route,
        answer=ESA_BATTERY[language],
        reasons=(*route.reasons, "esa battery"),
    )
