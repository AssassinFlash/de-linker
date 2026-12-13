"""The understanding layer of one turn: product words, Jev, the route, its calls.

`Understander.prepare()` runs before the model: it matches the last customer message
against the product vocabulary (lexicon), asks Jev its four questions, lets the router
choose the route, and makes the route's ability calls. The model then writes the answer
from those results (agent.py), and grounding holds it to what the route requires
(ground.py).

Every failure here is logged on the turn and by the `linker_genie` logger, and the turn
goes on with what is left: without product words when the Store API cannot be read,
and with deepseek-flash deciding alone when Jev cannot answer — the one degradation
ticket #233 allows. None of them is silent. A document search that fails does not go
on: it is kept as `knowledge_error` and ends the turn in the cycle's fallback, because
an answer without the documents it needed must not ship (#257).
"""

from __future__ import annotations

import logging
import re
from collections.abc import Callable, Sequence
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass, field, replace
from functools import partial
from typing import Any, Literal, Protocol

from linker_genie import (
    attachments,
    contact,
    knowledge,
    page,
    parts,
    planning,
    solution,
    timing,
)
from linker_genie.abilities import Abilities, AbilityError
from linker_genie.conversation import (
    customer_messages,
    last_customer_message,
    without_upload_footer,
)
from linker_genie.datasheet_parameter import (
    datasheet_parameter_answer,
    page_parameter_question,
)
from linker_genie.embedding import EmbeddingError
from linker_genie.facts import TurnFacts, merge
from linker_genie.failure import note
from linker_genie.jev import JevError, Reading, page_state
from linker_genie.language import turn_language, with_tool_lang
from linker_genie.lexicon import Match, Vocabulary
from linker_genie.nameplate import Identified, card, identify, with_known_brand
from linker_genie.publication import PublicationClient, Snapshot
from linker_genie.routing.contract import Call, Route, Subject
from linker_genie.routing.customer_service import person
from linker_genie.routing.documents import DOCUMENTS_HINT
from linker_genie.routing.identification import nameplate
from linker_genie.routing.page_context import with_page
from linker_genie.routing.turn import plan
from linker_genie.schema import (
    MAX_READINGS,
    AttachmentReading,
    PageContext,
    TurnOutput,
    TurnRequest,
)
from linker_genie.source_models import model_pattern, unknown_models
from linker_genie.storeapi import VocabularyError
from linker_genie.vision import See

logger = logging.getLogger("linker_genie")

# The ordinary pairing tool can discover another product when the customer
# actually asks for a partner, even if Jev did not classify the turn.
_PAIRING_ASK = re.compile(
    r"\b(?:which|what)\s+(?:batter(?:y|ies)|inverters?)\s+"
    r"(?:fits?|pairs?\s+with|works?\s+with|(?:is|are)\s+compatible\s+with)\b"
    r"|\bwelch\w*\s+(?:Batterie\w*|Speicher\w*|Wechselrichter)\s+"
    r"(?:passt|passen|(?:ist|sind)\s+kompatibel)\b",
    re.IGNORECASE,
)


_UPLOAD_REFERENCE = re.compile(
    r"\b(?:this|my|uploaded|attached)\s+(?:data\s?sheet|document|file|pdf)\b"
    r"|\b(?:(?:the|my|this)\s+attachment|(?:the\s+)?(?:data\s?sheet|document|file|pdf)\s+(?:I|we)\s+(?:just\s+)?(?:uploaded|attached))\b"
    r"|\b(?:diese[msrn]?|mein(?:e[msrn]?)?|hochgeladen\w*|angehängt\w*|beigefügt\w*)\s+(?:datenblatt(?:s|es)?|dokument|datei|pdf)\b"
    r"|\b(?:laut|im|dem|meinem|diesem)\s+anhang\b",
    re.IGNORECASE,
)
_EXCLUDED_SOURCE = re.compile(
    r"\b(?:instead\s+of|rather\s+than|anstelle(?:\s+von)?|statt)\s+"
    r"(?:(?:the|der|die|das|den|dem|des)\s+)?$",
    re.IGNORECASE,
)


def _upload_reference(message: str) -> Literal["selected", "excluded"] | None:
    choice: Literal["excluded"] | None = None
    for ref in _UPLOAD_REFERENCE.finditer(message):
        if not _EXCLUDED_SOURCE.search(message[: ref.start()]):
            return "selected"
        choice = "excluded"
    return choice


def _scoped_pdf(item: AttachmentReading) -> bool:
    return item.kind == "document" and item.pages is not None and bool(item.model)


class Reader(Protocol):
    def read(
        self,
        message: str,
        page: dict[str, Any],
        history: Sequence[tuple[str, str]] = (),
    ) -> Reading: ...


@dataclass
class Prepared:
    """What code did before the model: the route, its results and their facts."""

    route: Route
    facts: TurnFacts = field(default_factory=TurnFacts)
    # [{name, arguments, result}] of the calls that answered, for the model's prompt.
    results: list[dict[str, Any]] = field(default_factory=list)
    log: dict[str, Any] = field(default_factory=dict)
    # The document search of the route failed (the encoder or the index): the
    # generation raises it (agent.make_generate), no answer is written without it.
    knowledge_error: str | None = None
    # Jev's answers, None when Jev did not run or failed: the contact offer reads
    # its "asks for a person or is frustrated" (contact.decide, #243).
    reading: Reading | None = None
    # The files read this turn (#236): the proxy keeps them with the conversation.
    readings: list[AttachmentReading] = field(default_factory=list)
    # Every reading of the conversation as a tool result, for the model's prompt.
    attachments: list[dict[str, Any]] = field(default_factory=list)
    # What the shell shows for each file of this turn (nameplate.card).
    cards: list[dict[str, Any]] = field(default_factory=list)
    # The parts list this turn works on (#251): the rows, their states and the one
    # add-to-draft action. The turn is the service's own (parts.answer), no model
    # writes it, so nothing here can be invented.
    parts_list: parts.PartsList | None = None
    card_quantities: dict[int, int] = field(default_factory=dict)
    # This layer's own phase timings (#336, timing.py); the app adopts them into
    # the turn's clock. None when the layer did not time itself.
    timing: timing.Timing | None = None
    product_scope: tuple[int, ...] = ()
    discover_pairings: bool = False
    page_parameter: TurnOutput | None = None

    @property
    def calls_made(self) -> int:
        return len(self.route.calls)


def nothing(request: TurnRequest) -> Prepared:
    """No understanding: the model decides alone (tests that bypass the layer)."""
    del request
    return Prepared(route=Route("model"))


class Understander:
    """The layer, with its two sources injected (both may be absent)."""

    def __init__(
        self,
        vocabulary: Callable[[], Vocabulary] | None,
        jev: Reader | None,
        jev_missing: str = "OPENROUTER_API_KEY is not configured",
        search: knowledge.Search | None = None,
        pages: page.Reader | None = None,
        see: See | None = None,
        publication: PublicationClient | None = None,
    ) -> None:
        self._vocabulary = vocabulary
        self._jev = jev
        self._jev_missing = jev_missing
        self._search = search or knowledge.SEARCH
        self._pages = pages or no_pages
        # deepseek-flash reading an image (vision.py); None without a key, and then
        # every file of a turn is logged as not read.
        self._see = see
        self._publication = publication

    def prepare(
        self,
        request: TurnRequest,
        client: Abilities,
        *,
        get_vocabulary: Callable[[], Vocabulary] | None = None,
        permission: Snapshot | None = None,
        on_stage: timing.Stage | None = None,
    ) -> Prepared:
        request = without_upload_footer(request)
        messages = customer_messages(request)
        message = messages[-1] if messages else ""
        # Route calls, fact collection and attachment decimals follow the
        # answer language. The page locale stays on the request for the prompt.
        language = turn_language(request)
        log: dict[str, Any] = {}
        # The layer's own clock (#336, timing.py): measurement only; it travels
        # with the Prepared, and the app adopts it into the turn's record.
        clock = timing.Timing(on_stage)
        phrase = contact.asks_for_person(message)
        if phrase is not None:
            # A request for a person is answered in code, before Jev and the model
            # (#243): the turn is contact.answer() and the contact card.
            log["person_phrase"] = phrase
            route = person([f"person phrase: {phrase}"])
            log.update(route.as_log())
            return Prepared(route=route, log=log, timing=clock)

        def load_words() -> Vocabulary | None:
            with timing.phase(clock, timing.VOCABULARY):
                return self._load_vocabulary(log, get_vocabulary)

        if self._publication is not None and message:
            with ThreadPoolExecutor(max_workers=1) as pool:
                identification = pool.submit(_text_statuses, message, self._publication)
                vocabulary = load_words()
                typed_statuses = identification.result()
        else:
            vocabulary = load_words()
            typed_statuses = {}

        def match_words() -> list[Match]:
            found = vocabulary.match(message) if vocabulary else []
            log["matches"] = [
                {"kind": m.kind, "value": m.value, "words": m.words} for m in found
            ]
            return found

        # This turn's files are read first (#236): a nameplate decides the route.
        has_files = bool(request.attachments or request.readings)
        fresh: list[AttachmentReading] = []
        if request.attachments:
            with timing.phase(clock, timing.ATTACHMENTS):
                fresh = [
                    with_known_brand(item, vocabulary)
                    for item in attachments.read(
                        request.attachments,
                        request.readings,
                        self._see,
                        model=_requested_model(message, typed_statuses, vocabulary),
                    )
                ]
        reference = _upload_reference(message)
        if self._publication and request.readings:
            previous = [
                item
                for item in request.readings
                if _reading_applies(item, message, typed_statuses)
            ]
            if reference == "selected":
                if len(fresh) == 1 and _scoped_pdf(fresh[0]):
                    # The new ID already follows the kept files. Only this upload
                    # contributes facts when a customer supplies a new revision.
                    previous = []
                elif (
                    not fresh
                    and previous
                    and all(
                        _scoped_pdf(item) and item.model == previous[-1].model
                        for item in previous
                    )
                ):
                    previous = previous[-1:]
            request = request.model_copy(update={"readings": previous})
        files = fresh or request.readings
        file_question = (
            reference == "selected" and len(files) == 1 and _scoped_pdf(files[0])
        )
        plate = _first_nameplate(fresh, vocabulary)
        source = (
            None
            if plate is not None or vocabulary is None
            else parts.find(
                request.messages,
                fresh,
                request.readings,
                vocabulary,
                tuple(typed_statuses),
            )
        )
        unavailable_rows: set[str] = set()
        if self._publication is not None:
            from linker_genie.publication_copy import upload_unavailable

            pasted = (
                source is not None
                and source.kind == "text"
                and source.since == len(request.messages) - 1
            )
            if "unavailable" in typed_statuses.values() and not (
                pasted and "published" in typed_statuses.values()
            ):
                return Prepared(
                    route=Route(
                        "scripted", no_cards=True, answer=upload_unavailable(language)
                    ),
                    log={"publication": "supplied_model_unavailable"},
                    timing=clock,
                )
            if source and source.kind in {"text", "table"}:
                labels = (
                    typed_statuses
                    if pasted
                    else _text_statuses(
                        "\n".join(row.text for row in source.parsed), self._publication
                    )
                )
                unavailable_rows = _withdrawn_rows(source, labels)
            # Stored attachment readings are historical too. Recheck their supplied
            # model before adding any text or ratings to this turn's facts.
            readings = [*request.readings, *fresh]
            statuses = self._publication.identify(
                [r.model for r in readings if r.model]
            )
            blocked: dict[str, str] = {}
            for item in readings:
                if item.model and statuses.get(item.model.casefold()) != "published":
                    blocked[item.id] = statuses.get(item.model.casefold(), "unknown")
                elif item.kind == "document" or (
                    item.kind == "photo" and source and source.reading_id == item.id
                ):
                    # A transcribed parts list may use the row-matching route,
                    # never the technical-answer route or another file's identity.
                    if source and source.reading_id == item.id and vocabulary:
                        row_statuses = _model_list_rows(
                            source, self._publication, vocabulary
                        )
                        if row_statuses:
                            unavailable_rows = _withdrawn_rows(source, row_statuses)
                            # Keep only parsed rows in the proxy's existing list format.
                            # A later technical question must not reuse the raw document.
                            table, truncated = attachments.list_text(
                                [
                                    (str(row.quantity), row.text)
                                    for row in source.parsed
                                ],
                                source.truncated,
                            )
                            fresh = [
                                r.model_copy(
                                    update={
                                        "kind": "list",
                                        "text": table,
                                        "truncated": truncated,
                                    }
                                )
                                if r.id == item.id
                                else r
                                for r in fresh
                            ]
                            continue
                    status = _document_status(item, self._publication, vocabulary)
                    if status != "published":
                        blocked[item.id] = status
            if blocked:
                safe = [
                    r.model_copy(
                        update={"text": "", "ratings": [], "product_type": None}
                    )
                    if r.id in blocked
                    else r
                    for r in fresh
                ]
                route = Route(
                    "scripted",
                    no_cards=True,
                    answer=upload_unavailable(
                        language,
                        identified="unavailable" in blocked.values(),
                    ),
                )
                return Prepared(
                    route=route,
                    readings=safe,
                    log={"publication": "upload_identification_only"},
                    timing=clock,
                )
        if source is not None:
            match_words()
            # A parts list is code's whole turn (#251): the rows are matched here,
            # the answer and the card are parts.answer's, and the model does not
            # run. Jev is not asked, as for a nameplate: the list decides.
            assert vocabulary is not None  # parts.find requires it
            with timing.phase(clock, timing.PARTS):
                result = parts.build(
                    source,
                    list(request.messages),
                    vocabulary,
                    unavailable_rows=unavailable_rows,
                )
            log["parts"] = {
                "kind": source.kind,
                "reading": source.reading_id,
                "rows": len(result.rows),
                "matched": sum(1 for row in result.rows if row.status == "matched"),
                "uncertain": sum(1 for row in result.rows if row.status == "uncertain"),
                "missing": sum(1 for row in result.rows if row.status == "missing"),
                "truncated": result.truncated,
            }
            route = Route(
                "parts",
                no_cards=True,
                no_handoff=True,
                reasons=(f"parts list: {len(result.rows)} rows",),
            )
            log.update(route.as_log())
            prepared = Prepared(
                route=route, log=log, readings=fresh, parts_list=result, timing=clock
            )
            _add_readings(
                prepared,
                [*request.readings, *fresh],
                fresh,
                None,
                vocabulary,
                language,
            )
            return prepared
        selection = parts.previous_card_selection(
            message, request.previous_card_quantities, vocabulary
        )
        if selection and not request.attachments:
            match_words()
            route = Route("card_selection", no_handoff=True)
            log.update(route.as_log())
            return Prepared(
                route=route, log=log, timing=clock, card_quantities=selection
            )
        reading: Reading | None = None
        about_page = False
        if plate is not None:
            # A nameplate is confirmed before anything else is answered about it, so
            # Jev is not asked: the route is the nameplate's (routing.identification.nameplate).
            matches = match_words()
            subject = _subject(request, matches, vocabulary)
            route = nameplate(plate, language, subject, [])
        elif fresh and all(item.kind == "document" for item in fresh) and not message:
            # These are the upload labels the shell appends, not a catalogue query.
            matches = match_words()
            subject = _subject(request, matches, vocabulary)
            route = Route("model", no_handoff=True)
        else:
            with ThreadPoolExecutor(max_workers=1) as pool:
                classification = pool.submit(
                    self._read, request, message, vocabulary, log, clock
                )
                matches = match_words()
                subject = _subject(request, matches, vocabulary)
                bare = vocabulary.bare(message) if vocabulary else False
                reading = classification.result()
            # Jev's yes/no answers count from 0.5, the cut the measurement scored
            # about_this_page by (59 of 60 right, docs/research/2026-10-17-jev-intent/).
            about_page = reading is not None and reading.about_this_page >= 0.5
            if about_page and request.page_context.product_id:
                subject = _with_page_product(subject, request, vocabulary)
            route = plan(
                message,
                matches,
                reading,
                subject,
                language,
                bare,
                earlier=tuple(messages[:-1]),
            )
            # Jev's answer decides when the page's own content is read (#234).
            route = with_page(
                route,
                request.page_context,
                about_page,
                request.user.logged_in,
                subject,
                message,
                planning_context=request.planning_context,
            )
            if (
                reading is not None
                and reading.saved_protection_question is not None
                and reading.saved_protection_question >= 0.5
                and route.name
                in ("model", "planning_project", "sizing", "documents", "products")
                and planning.is_protection_report(
                    request.planning_context, request.page_context
                )
            ):
                route = Route(
                    "planning_project",
                    no_cards=True,
                    no_handoff=True,
                    reasons=("verified saved protection explanation",),
                )
            if (
                reading is not None
                and reading.saved_material_question is not None
                and reading.saved_material_question >= 0.5
                and "verified saved protection explanation" not in route.reasons
                and route.name
                in ("model", "planning_project", "sizing", "documents", "products")
                and planning.is_material_report(
                    request.planning_context, request.page_context
                )
            ):
                route = Route(
                    "planning_project",
                    no_cards=True,
                    no_handoff=True,
                    reasons=("verified saved material explanation",),
                )
        if file_question and route.name in {"documents", "products"}:
            route = Route(
                "upload",
                no_cards=True,
                no_handoff=True,
                reasons=("customer asks about the verified upload",),
            )
        log.update(route.as_log())
        # A catalog-wide recommendation or a pairing can discover products that
        # were not named. A model lookup and a technical comparison use the
        # resolved subject, including a current page the question refers to.
        scoped = route.name in ("documents", "requirements", "compare") or (
            route.name == "products"
            and any(model.product_ids for model in route.named_models)
            and (
                reading is None
                or reading.intent not in ("find_products", "pairing_compatibility")
            )
            and not any(call.arguments.get("extreme") for call in route.calls)
        )
        prepared = Prepared(
            route=route,
            log=log,
            reading=reading,
            readings=fresh,
            timing=clock,
            product_scope=subject.ids if scoped else (),
            discover_pairings=route.name == "products"
            and bool(_PAIRING_ASK.search(message)),
        )
        if vocabulary is not None:
            prepared.card_quantities = parts.card_quantities(
                message, matches, vocabulary
            )
        search = self._search
        if isinstance(search, knowledge.KnowledgeSearch) and permission is not None:
            search = partial(search.search, snapshot=permission)
        calls = route.calls
        page_id = request.page_context.product_id
        if (
            route.name == "documents"
            and not route.named_models
            and request.page_context.type == "product"
            and page_id is not None
            and subject.ids == (page_id,)
            and about_page
            and not has_files
            and page_parameter_question(message)
        ):
            # A cited Woo field can answer the whole question. Read it before
            # starting the document search it may already satisfy.
            native = tuple(call for call in calls if call.ability != knowledge.NAME)
            _run_calls(
                prepared, request, client, search, self._pages, clock, calls=native
            )
            prepared.page_parameter = datasheet_parameter_answer(
                prepared.facts, route, message, language, page_product_id=page_id
            )
            if prepared.page_parameter is not None:
                prepared.route = replace(route, calls=native)
                log.update(prepared.route.as_log())
                return prepared
            calls = tuple(call for call in calls if call.ability == knowledge.NAME)
        _run_calls(prepared, request, client, search, self._pages, clock, calls=calls)
        if route.name == "requirements" and not any(
            fact.source == "product-requirement"
            for fact in prepared.facts.facts.values()
        ):
            lookup = Call(
                knowledge.NAME,
                {"query": message, "lang": language, "product_ids": list(subject.ids)},
            )
            prepared.route = replace(
                route,
                name="documents",
                calls=(*route.calls, lookup),
                hint=DOCUMENTS_HINT + " " + route.hint,
            )
            prepared.log.update(prepared.route.as_log())
            _run_calls(
                prepared, request, client, search, self._pages, clock, calls=(lookup,)
            )
        # PDF parts rows are saved for list continuation. They do not provide
        # a manual's technical facts on a later, unrelated question.
        historical = [
            item
            for item in request.readings
            if not (item.kind == "list" and item.pages is not None)
        ]
        supplied = [*historical, *fresh]
        if reference == "excluded":
            supplied = [item for item in supplied if not _scoped_pdf(item)]
        _add_readings(
            prepared,
            supplied,
            fresh,
            plate,
            vocabulary,
            language,
        )
        return prepared

    def _load_vocabulary(
        self,
        log: dict[str, Any],
        getter: Callable[[], Vocabulary] | None = None,
    ) -> Vocabulary | None:
        get_vocabulary = getter if getter is not None else self._vocabulary
        if get_vocabulary is None:
            return None
        try:
            return get_vocabulary()
        except VocabularyError as error:
            log["vocabulary_error"] = str(error)
            logger.warning("genie vocabulary unavailable: %s", error)
            return None

    def _read(
        self,
        request: TurnRequest,
        message: str,
        vocabulary: Vocabulary | None,
        log: dict[str, Any],
        clock: timing.Timing | None = None,
    ) -> Reading | None:
        if self._jev is None:
            log["jev_error"] = self._jev_missing
            logger.warning("genie jev unavailable: %s", self._jev_missing)
            return None
        product_id = request.page_context.product_id
        name = vocabulary.names.get(product_id) if vocabulary and product_id else None
        history = [(m.role, m.content) for m in request.messages[:-1]]
        # The phase covers the read as the turn waited for it — retries and backoff
        # included; the successful call's own seconds stay in the reading's log
        # (jev.Reading.as_log), which is a different, narrower number.
        with timing.phase(clock, timing.JEV):
            try:
                current_page = page_state(
                    request.page_context.type, name, request.page_context.title
                )
                if planning.is_material_report(
                    request.planning_context, request.page_context
                ):
                    current_page["saved_report"] = True
                if planning.is_protection_report(
                    request.planning_context, request.page_context
                ):
                    current_page["saved_protection_report"] = True
                if (
                    planning.saved_panel_count(
                        request.planning_context, request.page_context
                    )
                    is not None
                ):
                    current_page["saved_roof_panel_count_available"] = True
                reading = self._jev.read(
                    message,
                    current_page,
                    history,
                )
            except JevError as error:
                log["jev_error"] = str(error)
                logger.warning(
                    "genie jev failed, deepseek-flash decides this turn: %s", error
                )
                return None
        log["jev"] = reading.as_log()
        return reading


def _first_nameplate(
    fresh: list[AttachmentReading], vocabulary: Vocabulary | None
) -> Identified | None:
    for reading in fresh:
        found = identify(reading, vocabulary)
        if found is not None:
            return found
    return None


def _withdrawn_rows(source: parts.Source, labels: dict[str, str]) -> set[str]:
    withdrawn = [
        model_pattern(label)
        for label, status in labels.items()
        if status == "unavailable"
    ]
    return {
        row.text
        for row in source.parsed
        if any(pattern.search(row.text) for pattern in withdrawn)
    }


def _model_list_rows(
    source: parts.Source, authority: PublicationClient, vocabulary: Vocabulary
) -> dict[str, str]:
    """Recognize product-only rows without releasing a manual as a parts list."""
    labels = _text_statuses("\n".join(row.text for row in source.parsed), authority)
    names = {label.casefold(): status for label, status in labels.items()}
    for brand in vocabulary.brand_names.values():
        names.update(
            {f"{brand} {label}".casefold(): status for label, status in labels.items()}
        )
    rows = {
        row.text: names.get(row.text.casefold(), "unknown") for row in source.parsed
    }
    # Only item descriptions go into a parts card. Physical ratings in an
    # unidentified row belong to the document permission check instead.
    for row, status in rows.items():
        if status == "unknown" and parts.has_rating(row):
            return {}
    if "published" in rows.values():
        return labels
    return {}


def _text_statuses(text: str, authority: PublicationClient) -> dict[str, str]:
    # The Woo text oracle accepts 16,000 bytes; model labels are at most 200
    # bytes. Four bytes per character keeps UTF-8 intact, including the overlap.
    statuses: dict[str, str] = {}
    for start in range(0, len(text), 3800):
        statuses.update(authority.identify_text(text[start : start + 4000]))
        if start + 4000 >= len(text):
            break
    return statuses


def _reading_applies(
    item: AttachmentReading, message: str, statuses: dict[str, str]
) -> bool:
    if item.kind != "document":
        return True
    if not (item.text or item.ratings or item.product_type):
        return False
    if item.pages is None or not item.model:
        return True
    # A stored PDF column answers follow-ups for that model only.
    own = {item.model.casefold()}
    return set(statuses) <= own and not unknown_models(
        message, own, set(), section=True
    )


def _requested_model(
    message: str, statuses: dict[str, str], vocabulary: Vocabulary | None
) -> str | None:
    """One literal model in the customer's own question, currently published by Woo."""
    if vocabulary is None or len(statuses) != 1:
        return None
    label, status = next(iter(statuses.items()))
    literal = model_pattern(label).search(message)
    if (
        status != "published"
        or not literal
        or unknown_models(message, {label}, set(), section=True)
    ):
        return None
    ids = {
        pid
        for m in vocabulary.match(label)
        if m.kind == "model"
        for pid in m.product_ids
    }
    return literal[0] if len(ids) == 1 else None


def _document_status(
    item: AttachmentReading, authority: PublicationClient, vocabulary: Vocabulary | None
) -> str:
    """Only this file's own model and current Woo status can release its text."""
    if not item.text.strip():
        return "unknown"
    statuses = _text_statuses(item.text, authority)
    if any(
        status == "unavailable" and model_pattern(label).search(item.text)
        for label, status in statuses.items()
    ):
        return "unavailable"
    if vocabulary is None or set(statuses.values()) != {"published"}:
        return "unknown"
    labels = set(statuses)
    ids: set[int] = set()
    for label in labels:
        matches = [m for m in vocabulary.match(label) if m.kind == "model"]
        if not model_pattern(label).search(item.text) or not matches:
            return "unknown"
        ids.update(pid for m in matches for pid in m.product_ids)
    if len(ids) == 1 and not unknown_models(item.text, labels, set(), section=True):
        return "published"
    return "unknown"


def _add_readings(
    prepared: Prepared,
    readings: list[AttachmentReading],
    fresh: list[AttachmentReading],
    plate: Identified | None,
    vocabulary: Vocabulary | None,
    locale: str,
) -> None:
    """Every reading of the conversation as this turn's facts; a card per new file.

    The conversation keeps the latest `MAX_READINGS` (the proxy cuts the same way).
    """
    pieces = [prepared.facts]
    new = {item.id for item in fresh}
    for item in readings[-MAX_READINGS:]:
        payload, gathered = attachments.record(item, locale)
        if item.id not in new:
            # Logged in full with the turn that read it; named here (log once).
            gathered.tool_calls = [attachments.recorded(item.id)]
        pieces.append(gathered)
        prepared.attachments.append(payload)
    prepared.facts = merge(pieces)
    shown = [
        pid
        for result in prepared.results
        if result["name"] == "linker/search-products"
        for pid in _qualified(result["result"])
    ]
    labels = dict(vocabulary.labels) if vocabulary else {}
    for item in fresh:
        identified = (
            plate if plate is not None and plate.reading_id == item.id else None
        )
        if identified is None and item.kind == "nameplate":
            identified = identify(item, vocabulary)
        prepared.cards.append(card(item, identified, shown, labels))
    if fresh:
        prepared.log["attachments"] = [
            {
                "id": item.id,
                "kind": item.kind,
                "failed": item.failed,
                "match": c.get("match"),
            }
            for item, c in zip(fresh, prepared.cards, strict=True)
        ]


def _qualified(result: Any) -> list[int]:
    found: list[int] = []
    for item in (
        (result or {}).get("qualified") or [] if isinstance(result, dict) else []
    ):
        pid = item.get("product_id") if isinstance(item, dict) else None
        if isinstance(pid, int) and pid not in found:
            found.append(pid)
    return found


def _subject(
    request: TurnRequest, matches: list[Match], vocabulary: Vocabulary | None
) -> Subject:
    ids: list[int] = []
    for match in matches:
        if match.kind == "model":
            for product_id in sorted(match.product_ids):
                if product_id not in ids:
                    ids.append(product_id)
    if not ids and request.page_context.type == "product":
        # A product page's question without a model word is about that product
        # ("datasheet please" on the H2-10K-T3 page).
        if request.page_context.product_id:
            ids.append(request.page_context.product_id)
    if not ids and request.page_context.type == "draft":
        # On the solution draft, "do these work together?" is about its products.
        ids.extend(dict.fromkeys(request.page_context.draft_ids or []))
    return Subject(
        ids=tuple(ids),
        device_class=dict(vocabulary.device_class) if vocabulary else {},
        labels=dict(vocabulary.labels) if vocabulary else {},
        phase=dict(vocabulary.phase) if vocabulary else {},
        series_members=dict(vocabulary.series_members) if vocabulary else {},
        brand_of={k: set(v) for k, v in vocabulary.brand_of.items()}
        if vocabulary
        else {},
        brand_names=dict(vocabulary.brand_names) if vocabulary else {},
        names=dict(vocabulary.names) if vocabulary else {},
        catalog_models=vocabulary.model_codes() if vocabulary else (),
        unresolved_bodies=vocabulary.unresolved_bodies if vocabulary else frozenset(),
        shared_suffixes=vocabulary.shared_suffixes if vocabulary else frozenset(),
    )


def _with_page_product(
    subject: Subject, request: TurnRequest, vocabulary: Vocabulary | None
) -> Subject:
    product_id = request.page_context.product_id
    if product_id is None or product_id in subject.ids:
        return subject
    return replace(subject, ids=(product_id, *subject.ids))


def no_pages(context: PageContext, question: str, logged_in: bool) -> dict[str, Any]:
    """The page reader of a service that has none configured: every read fails."""
    del context, question, logged_in
    raise page.PageUnavailable("no page reader is configured")


def _run_calls(
    prepared: Prepared,
    request: TurnRequest,
    client: Abilities,
    search: knowledge.Search = knowledge.SEARCH,
    pages: page.Reader = no_pages,
    clock: timing.Timing | None = None,
    *,
    calls: tuple[Call, ...] | None = None,
) -> None:
    """Run the route's calls side by side; results and facts keep the route's order.

    The calls do not depend on each other (routing.turn makes them from the message, the
    page and the subject alone), so the page read runs while the abilities and the
    document search do (review of PR #295: the page read added its time to every
    page question when it ran first). Each call is timed under its own ability
    key from its worker thread (#336, timing.py); the block's wall is the
    enclosing `understand.calls` phase, which is what the turn waited for.
    """
    question = last_customer_message(request)

    def one(call: Call) -> tuple[dict[str, Any], Any, TurnFacts]:
        with timing.phase(clock, timing.call_key(call.ability)):
            if call.ability == page.NAME:
                # The page is read in this process from the site (page.py, #234).
                payload, gathered = page.record(
                    pages, request.page_context, question, request.user.logged_in
                )
                return call.arguments, payload, gathered
            language = turn_language(request)
            if call.ability == solution.NAME:
                # The customer's own saved solution (#496): the shell's
                # read-only ability, as this customer, then the figures tagged
                # the way the page reader tags a page's.
                payload, gathered = solution.record(
                    client,
                    int(call.arguments.get("solution_id") or 0),
                    request.user.context,
                    language,
                )
                return call.arguments, payload, gathered
            if call.ability == planning.NAME:
                payload, gathered = planning.record(
                    request.planning_context, request.page_context
                )
                return {}, payload, gathered
            if call.ability == knowledge.NAME:
                # The document search runs in this process (knowledge.py, #257).
                arguments = with_tool_lang(knowledge.NAME, call.arguments, language)
                payload, gathered = knowledge.record(search, arguments, language)
                return arguments or {}, payload, gathered
            # Size-hint arguments are the dict plan() put on the call
            # (prefill.stated_size_hint). Sending that object keeps the route
            # log and the wire the same dict (#365). The model's own call is
            # stripped in agent._ability_runner, which reads the same messages.
            arguments = (
                call.arguments
                if call.ability == "linker/size-hint"
                else with_tool_lang(call.ability, call.arguments, language) or {}
            )
            payload, gathered = client.record(
                call.ability, arguments, request.user.context, language
            )
            return arguments, payload, gathered

    calls = prepared.route.calls if calls is None else calls
    if not calls:
        return
    with timing.phase(clock, timing.CALLS):
        with ThreadPoolExecutor(max_workers=len(calls)) as pool:
            futures = [pool.submit(one, call) for call in calls]
    parts: list[TurnFacts] = [prepared.facts]
    failures: list[dict[str, str]] = []
    for call, future in zip(calls, futures, strict=True):
        try:
            arguments, payload, gathered = future.result()
        except (EmbeddingError, knowledge.KnowledgeUnavailable) as error:
            recorded = note(error, prefix=call.ability)
            failures.append(recorded.dump())
            prepared.knowledge_error = recorded.text
            logger.error("genie document search failed: %s", error)
            continue
        except page.PageUnavailable as error:
            # The answer goes on without the page; the hint tells the model to say
            # it could not read it (routing.page_context.PAGE_HINT), and the log keeps the cause.
            # A page outage has no fatal class (#410).
            failures.append(note(error, prefix=call.ability).dump())
            prepared.log["page_error"] = str(error)
            logger.warning("genie page read failed: %s", error)
            continue
        except AbilityError as error:
            failures.append(note(error, prefix=call.ability).dump())
            logger.warning("genie route call failed: %s: %s", call.ability, error)
            continue
        parts.append(gathered)
        if call.from_reading:
            # The call's words came from a file's reading: the turn log purges
            # them with the reading when the conversation is deleted (#236).
            for entry in gathered.tool_calls:
                entry["from_reading"] = call.from_reading
        prepared.results.append(
            {"name": call.ability, "arguments": arguments, "result": payload}
        )
    prepared.facts = merge(parts)
    if failures:
        prepared.log.setdefault("call_failures", []).extend(failures)
