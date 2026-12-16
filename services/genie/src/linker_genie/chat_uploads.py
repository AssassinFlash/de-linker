"""Interpret a customer's document or device before routing a parts request."""

from __future__ import annotations

import re
from dataclasses import dataclass

from linker_genie import (
    attachments,
    nameplate,
    parts,
    upload_parameters,
    upload_references,
    upload_scope,
)
from linker_genie.chat_tools import Desk
from linker_genie.schema import AttachmentReading, TurnRequest, Upload
from linker_genie.source_models import unknown_models
from linker_genie.upload_answer import UploadTable
from linker_genie.vision import Vision


@dataclass(frozen=True)
class FileReply:
    answer: str = ""
    product_id: int | None = None
    parts_list: bool = False


# A requested quantity alone cannot distinguish rated AC power from max. PV
# input power. A row must also match every condition named in the question.
_CONDITIONS = [
    re.compile(pattern, re.I)
    for pattern in (
        r"\bmin(?:imum|imal\w*)?\b",
        r"\bmax(?:imum|imal\w*)?\b",
        r"\b(?:rated|nominal|nenn\w*)",
        r"\bpv\b",
        r"\bac\b",
        r"\bdc\b",
        r"\b(?:battery|batterie\w*|akku\w*)",
        r"\b(?:back[- ]?up|ersatzstrom\w*)",
        r"\b(?:input|eingang\w*)",
        r"\b(?:output|ausgang\w*)",
        r"\bmppt\b",
    )
]


def _value(desk: Desk, item: AttachmentReading) -> str:
    """Surface one figure and its page, never the document's arbitrary prose."""
    payload, _ = attachments.record(item, desk.lang)
    table = UploadTable.read(payload)
    wanted = upload_parameters.requested(desk.question)
    if len(wanted) != 1 or not table.page:
        return ""
    rows = [
        ref
        for ref, label in table.rows.items()
        if upload_parameters.requested(label) == wanted
        and all(
            not pattern.search(desk.question) or pattern.search(label)
            for pattern in _CONDITIONS
        )
    ]
    if len(rows) != 1:
        return ""
    page = payload["figures"][table.page]
    value = payload["figures"][rows[0]]
    if not page.isdecimal() or not upload_parameters.matches_unit(
        next(iter(wanted)), value
    ):
        return ""
    if desk.lang == "de":
        value = value.replace(".", ",")
    if item.model:
        return desk.wording(
            f"The uploaded datasheet lists **{value}** for {item.model} on page {page}.",
            f"Im hochgeladenen Datenblatt stehen für {item.model} auf Seite {page} **{value}**.",
        )
    return desk.wording(
        f"Page {page} of the uploaded datasheet gives **{value}** for all models in this table.",
        f"Das hochgeladene Datenblatt nennt auf Seite {page} für alle Modelle dieser Tabelle **{value}**.",
    )


def prepare(desk: Desk, uploads: list[Upload], see: Vision | None) -> FileReply:
    """Read each upload once. A stored column can answer an explicit file follow-up."""
    question = desk.question
    recent = upload_references.resolve(question, desk.prior)
    if not uploads and (
        recent.action not in ("single", "specified")
        or not upload_parameters.requested(question)
    ):
        return FileReply()
    words = desk.vocabulary.get(desk.permission)
    pdf = any(u.type == "application/pdf" for u in uploads)
    labels = (
        upload_scope.text_statuses(question, desk.authority)
        if pdf or not uploads
        else {}
    )
    model = upload_scope.requested_model(question, labels, words)
    shared = bool(
        pdf
        and not labels
        and upload_parameters.requested(question)
        and not unknown_models(question, set(), set(), section=True)
    )
    if uploads:
        desk.fresh = [
            nameplate.with_known_brand(r, words)
            for r in attachments.read(
                uploads, desk.prior, see, model=model, shared=shared
            )
        ]
    reference = upload_references.resolve(question, [*desk.prior, *desk.fresh])
    if reference.action == "excluded":
        return FileReply(
            desk.wording(
                "I left that file out. Which product should I check?",
                "Ich habe die Datei ausgelassen. Welches Produkt soll ich prüfen?",
            )
        )
    if any(r.kind == "list" for r in desk.fresh) or (
        not upload_parameters.requested(question)
        and parts.find(desk.customer_messages(), desk.fresh, [], words, tuple(labels))
    ):
        return FileReply(parts_list=True)
    selected = reference.whole(desk.fresh or desk.prior)
    if not uploads and reference.action == "single":
        selected = selected[-1:]
    if len(selected) != 1:
        return FileReply(
            desk.wording(
                "Which file should I use? Please send one document or nameplate at a time.",
                "Welche Datei soll ich verwenden? Bitte senden Sie jeweils ein Dokument oder Typenschild.",
            )
        )
    item = selected[0]
    if item.pages is None:
        plate = nameplate.identify(item, words)
        if plate and plate.grade == "exact" and len(plate.product_ids) == 1:
            pid = desk.permission.canonical(plate.product_ids[0])
            if pid in desk.permission.catalogue_for(desk.lang):
                return FileReply(product_id=pid)
        return FileReply(
            desk.wording(
                "I couldn't confirm an exact product from the photo. Please type the full model number or send a clear close-up of the nameplate.",
                "Ich konnte das Gerät nicht eindeutig zuordnen. Bitte geben Sie die vollständige Modellnummer ein oder senden Sie eine scharfe Nahaufnahme des Typenschilds.",
            )
        )
    if not shared and item.model and not item.failed:
        selected_ref = upload_references.Reference("single", frozenset([item.id]))
        scope = upload_scope.select(
            TurnRequest(
                conversation_id="chat",
                messages=desk.customer_messages(),
                readings=[] if uploads else selected,
            ),
            question,
            desk.fresh,
            labels,
            words,
            desk.authority,
            reference=selected_ref,
            has_plate=False,
        )
        if not scope.refusal and scope.selected_document and scope.asks_about_column:
            if answer := _value(desk, scope.selected_document):
                desk.authority.validate(desk.permission)
                return FileReply(answer)
    if shared and not item.failed:
        if answer := _value(desk, item):
            return FileReply(answer)
    return FileReply(
        desk.wording(
            "I couldn't verify a single value in that PDF. Please send the datasheet with the exact model number and the parameter you need.",
            "Ich konnte im PDF keinen eindeutigen Wert bestätigen. Bitte senden Sie das Datenblatt mit der genauen Modellnummer und dem gewünschten Parameter.",
        )
    )
