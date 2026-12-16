"""Decide which uploaded evidence can contribute to a single turn.

File identifiers and retention belong to the conversation. The model may only
use readings that answer this question under current Woo publication.
"""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, Literal

from linker_genie import attachments, facts, parts, upload_parameters, upload_references
from linker_genie.lexicon import Vocabulary
from linker_genie.publication import PublicationClient
from linker_genie.schema import AttachmentReading, TurnRequest
from linker_genie.source_models import model_pattern, unknown_models


def _scoped_pdf(item: AttachmentReading) -> bool:
    return item.kind == "document" and item.pages is not None and bool(item.model)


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
) -> dict[str, str] | None:
    """Recognize product-only rows without releasing a manual as a parts list."""
    labels = text_statuses("\n".join(row.text for row in source.parsed), authority)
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
            return None
    if "published" in rows.values():
        return labels
    return {}


def text_statuses(text: str, authority: PublicationClient) -> dict[str, str]:
    # The text oracle normalizes whitespace and accepts 16,000 UTF-8 bytes.
    # Short questions and technical columns need just one observation.
    limit, overlap = 16_000, 202
    if not text:
        return {}
    if len(text.encode()) <= limit:
        return authority.identify_text(text)
    data = " ".join(text.split()).encode()
    statuses: dict[str, str] = {}
    start = 0
    while start < len(data):
        end = min(start + limit, len(data))
        if end < len(data):
            # Do not present a model prefix as a whole word at a cut.
            space = data.rfind(b" ", end - overlap, end + 1)
            if space >= 0:
                end = space
            while data[end] & 0xC0 == 0x80:
                end -= 1
        statuses.update(authority.identify_text(data[start:end].decode()))
        if end == len(data):
            break
        # Model labels are at most 200 bytes. Retain the surrounding context.
        start = end - overlap
        space = data.rfind(b" ", start - overlap, start + 1)
        if space >= 0:
            start = space
        while data[start] & 0xC0 == 0x80:
            start -= 1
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


def requested_model(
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
    item: AttachmentReading,
    authority: PublicationClient,
    vocabulary: Vocabulary | None,
    message: str,
    typed_statuses: dict[str, str],
) -> tuple[str, int | None]:
    """Only this file's own model and current Woo status can release its text."""
    if not item.text.strip():
        return "unknown", None
    statuses = text_statuses(item.text, authority)
    if any(
        status == "unavailable" and model_pattern(label).search(item.text)
        for label, status in statuses.items()
    ):
        return "unavailable", None
    if vocabulary is None or set(statuses.values()) != {"published"}:
        return "unknown", None
    labels = set(statuses)
    if item.kind == "document" and item.model and item.model.casefold() not in labels:
        # The answer writer quotes the saved model alongside the selected row.
        return "unknown", None
    ids: set[int] = set()
    for label in labels:
        matches = [m for m in vocabulary.match(label) if m.kind == "model"]
        if not model_pattern(label).search(item.text) or not matches:
            return "unknown", None
        ids.update(pid for m in matches for pid in m.product_ids)
    if len(ids) != 1 or unknown_models(item.text, labels, set(), section=True):
        return "unknown", None
    if item.kind == "document" and (
        not set(typed_statuses) <= labels
        or unknown_models(message, labels, set(), section=True)
    ):
        return "unrelated", None
    return "published", next(iter(ids))


@dataclass
class Projection:
    payload: dict[str, Any] | None
    facts: facts.TurnFacts


@dataclass
class Uploads:
    """The fresh readings the proxy retains and the material usable this turn."""

    fresh: list[AttachmentReading]
    earlier: list[AttachmentReading]
    source: parts.Source | None
    reference: upload_references.Reference
    unavailable_rows: set[str] = field(default_factory=set)
    refusal: (
        Literal["supplied_model_unavailable", "upload_identification_only"] | None
    ) = None
    withdrawn: bool = False
    ambiguous_model: bool = False
    selected_document: AttachmentReading | None = None
    projections: dict[str, Projection] = field(default_factory=dict)

    def project_parameters(self, language: str) -> None:
        if not self.reference.measurements:
            return
        new = {r.id for r in self.fresh}
        for item in self.evidence():
            allowed = self.reference.measurements.get(item.id)
            if allowed is None:
                continue
            raw, original = attachments.record(item, language)
            payload = upload_parameters.view(raw, allowed)
            visible = (
                facts.collect(attachments.NAME, payload, language)
                if payload
                else facts.TurnFacts()
            )
            # The log stores the original once. Replays must reproduce the
            # turn's permission, without replacing the proxy's reading.
            if payload or item.id in new:
                call = (
                    original.tool_calls[0]
                    if item.id in new
                    else attachments.recorded(item.id)
                )
                visible.tool_calls.append(
                    upload_parameters.scoped_call(call, allowed, payload)
                )
            self.projections[item.id] = Projection(payload, visible)

    @property
    def ambiguous_file(self) -> bool:
        if self.reference.action == "ambiguous":
            return True
        if self.reference.action != "specified":
            return False
        return not self.reference.ids <= {r.id for r in self.evidence()}

    @property
    def asks_about_column(self) -> bool:
        if self.selected_document is None or not _scoped_pdf(self.selected_document):
            return False
        projection = self.projections.get(self.selected_document.id)
        return projection is None or projection.payload is not None

    def evidence(self) -> list[AttachmentReading]:
        if self.selected_document is not None:
            return [self.selected_document]
        previous = self.earlier
        if self.source is None:
            # A saved list can resolve a parts question but cannot serve as a manual.
            previous = [
                r for r in previous if not (r.kind == "list" and r.pages is not None)
            ]
        return self.reference.permitted([*previous, *self.fresh])


def select(
    request: TurnRequest,
    message: str,
    fresh: list[AttachmentReading],
    typed: dict[str, str],
    vocabulary: Vocabulary | None,
    authority: PublicationClient | None,
    *,
    reference: upload_references.Reference,
    has_plate: bool,
) -> Uploads:
    previous = request.readings
    if authority is not None and previous:
        previous = [item for item in previous if _reading_applies(item, message, typed)]
    source = None
    # “List the rated AC power” requests a specification. Parsing a projected
    # datasheet as parts would turn the printed ratings into order quantities.
    rating = (
        len(fresh) == 1
        and _scoped_pdf(fresh[0])
        and upload_parameters.requested(message)
    )
    if not has_plate and vocabulary is not None and not rating:
        # List extraction also produces customer-visible answers. Apply the
        # exclusion here while retaining all files for the publication check.
        source = parts.find(
            request.messages,
            reference.whole(fresh),
            reference.whole(previous),
            vocabulary,
            tuple(typed),
        )
    result = Uploads(fresh, previous, source, reference)
    if authority is None:
        # With no publication service the original single-file selection
        # requires no inference about whether two records are revisions.
        candidates = reference.permitted(fresh or previous)
        if (
            reference.action in {"single", "specified"}
            and (reference.action == "single" or len(reference.ids) == 1)
            and len(candidates) == 1
            and candidates[0].kind == "document"
        ):
            result.selected_document = candidates[0]
        return result

    pasted = (
        source is not None
        and source.kind == "text"
        and source.since == len(request.messages) - 1
    )
    if "unavailable" in typed.values() and not (
        pasted and "published" in typed.values()
    ):
        return Uploads(
            [],
            [],
            None,
            reference,
            refusal="supplied_model_unavailable",
            withdrawn=True,
        )
    if source and source.kind in {"text", "table"}:
        labels = (
            typed
            if pasted
            else text_statuses("\n".join(row.text for row in source.parsed), authority)
        )
        result.unavailable_rows = _withdrawn_rows(source, labels)
    if previous or fresh:
        _check_readings(result, message, typed, vocabulary, authority)
    return result


def _as_list(item: AttachmentReading, source: parts.Source) -> AttachmentReading:
    # Retain the matched rows only. Raw technical text must not be restored
    # by a later request continuing this parts list.
    table, truncated = attachments.list_text(
        [(str(row.quantity), row.text) for row in source.parsed], source.truncated
    )
    return item.model_copy(
        update={"kind": "list", "text": table, "truncated": truncated}
    )


def _check_readings(
    result: Uploads,
    message: str,
    typed: dict[str, str],
    vocabulary: Vocabulary | None,
    authority: PublicationClient,
) -> None:
    readings = [*result.earlier, *result.fresh]
    statuses = authority.identify([r.model for r in readings if r.model])
    source = result.source
    blocked: dict[str, str] = {}
    unrelated: set[str] = set()
    # Per-turn only. Identical copies keep distinct file IDs and tool records.
    checked: dict[tuple[str, str | None, str], tuple[str, int | None]] = {}
    owners: dict[str, int] = {}
    for item in readings:
        if item.model and statuses.get(item.model.casefold()) != "published":
            blocked[item.id] = statuses.get(item.model.casefold(), "unknown")
            continue
        is_source = source is not None and source.reading_id == item.id
        if item.kind != "document" and not (item.kind == "photo" and is_source):
            continue
        if is_source and source and vocabulary:
            row_statuses = _model_list_rows(source, authority, vocabulary)
            if row_statuses:
                result.unavailable_rows = _withdrawn_rows(source, row_statuses)
                result.fresh = [
                    _as_list(r, source) if r.id == item.id else r for r in result.fresh
                ]
                continue
            if item.kind == "document" and row_statuses is None:
                # Finding a word like "list" only proposes a candidate.
                # A technical manual must not generate draft quantities.
                result.source = None
        key = (item.kind, item.model, item.text)
        if key not in checked:
            checked[key] = _document_status(item, authority, vocabulary, message, typed)
        status, owner = checked[key]
        if owner is not None and item.kind == "document":
            owners[item.id] = owner
        if status == "unrelated" and item in result.earlier:
            unrelated.add(item.id)
        elif status != "published":
            blocked[item.id] = status
    if unrelated:
        result.earlier = [r for r in result.earlier if r.id not in unrelated]
    if blocked:
        result.withdrawn = "unavailable" in blocked.values()
        # Unusable text stays redacted. An excluded, unverified PDF cannot
        # block a separate catalogue lookup. A withdrawal still takes priority.
        if result.withdrawn or result.reference.ids.intersection(blocked):
            result.refusal = "upload_identification_only"
        result.fresh = [
            r.model_copy(update={"text": "", "ratings": [], "product_type": None})
            if r.id in blocked
            else r
            for r in result.fresh
        ]
    if result.refusal or result.source is not None:
        return
    if result.reference.action == "specified" and len(result.reference.ids) == 1:
        candidates = result.reference.permitted([*result.earlier, *result.fresh])
        if candidates and candidates[0].id in owners:
            result.selected_document = candidates[0]
    elif result.reference.action == "single":
        # Fresh files take precedence. The proxy appends revisions in order.
        applicable = result.reference.permitted(
            result.fresh
        ) or result.reference.permitted(result.earlier)
        candidates = [r for r in applicable if r.id in owners]
        if len({owners[r.id] for r in candidates}) > 1:
            result.ambiguous_model = True
        elif candidates:
            result.selected_document = candidates[-1]
