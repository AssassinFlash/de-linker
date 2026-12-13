"""Verify per-passage figures and source conditions before exposing any claim."""

from __future__ import annotations

import re
from typing import Any

from linker_genie.figures import tag
from linker_genie.hs3_evidence import (
    CERTIFICATE,
    DATA_MODELS,
    MANUAL_MODEL,
    conditional_answers,
    evidence_id,
    source_text,
)
from linker_genie.turn_facts import (
    Document,
    DocumentEvidence,
    Fact,
    Qualification,
    TurnFacts,
)
from linker_genie.warranty_answer import answers as warranty_answers

_FIGURE = re.compile(r"\[n([1-9]\d*)=([^\[\]\n]+)\]")
_SOURCE_FIGURE = re.compile(r"\[n([1-9]\d*)=([^\[\]]+)\]")
_PROJECTION_NOTE = re.compile(r"\*\d+:\s+\S.* \(p\. [1-9]\d*\)")


def knowledge_qualifications(hit: dict[str, Any]) -> tuple[Qualification, ...] | None:
    """Validate the conditions accompanying a verified table projection.

    None means malformed or missing metadata; an empty tuple is an ordinary
    hit. A projection renders each source quote with its page on a line of
    its own. Requiring the same lines here prevents an omitted or changed
    condition from turning that projection into unqualified figures.
    """
    required = hit.get("qualification_required", False)
    raw = hit.get("qualifications", [])
    text = hit.get("text")
    if type(required) is not bool or not isinstance(raw, (list, tuple)):
        return None
    figures = hit.get("figures")
    if not isinstance(text, str):
        return () if not required and not raw and not figures else None
    # Only this passage's exact, visible tags may supply its numbers. A wrong
    # key can otherwise replace a different product's value during hydration.
    if figures is not None:
        if not isinstance(figures, dict):
            return None
        tagged = (_FIGURE if required else _SOURCE_FIGURE).findall(text)
        if any("\n" in value for _, value in tagged):
            # PDF line wraps can split a date or a duration. Only accept a
            # multiline tag if the original tokenizer produces exactly that tag.
            original = _SOURCE_FIGURE.sub(r"\2", text)
            if tag(str(hit.get("chunk_id")), original).text != text:
                return None
        if (
            len(tagged) != len(figures)
            or {f"{hit.get('chunk_id')}.n{number}": value for number, value in tagged}
            != figures
        ):
            return None
    annotations = [
        line for line in text.splitlines() if _PROJECTION_NOTE.fullmatch(line)
    ]
    if not required:
        return None if raw or annotations else ()
    if not raw or not isinstance(hit.get("doc_url"), str) or not hit["doc_url"]:
        return None
    notes: list[Qualification] = []
    for item in raw:
        if not isinstance(item, dict):
            return None
        quote, page, chunk_id, lang = (
            item.get("quote"),
            item.get("page"),
            item.get("chunk_id"),
            item.get("lang"),
        )
        if (
            not isinstance(quote, str)
            or re.fullmatch(r"\*\d+:\s+\S[^\n]*", quote) is None
            or type(page) is not int
            or page < 1
            or not isinstance(chunk_id, str)
            or not chunk_id
            or lang not in ("en", "de")
        ):
            return None
        notes.append(Qualification(quote, page, chunk_id, lang))
    if hit.get("compatibility_iot") is True and (
        [note.page for note in notes] != [7, 9]
        or notes[0].chunk_id == notes[1].chunk_id
    ):
        return None
    expected = [f"{note.quote} (p. {note.page})" for note in notes]
    # Reconstruct the original annotations only after checking the entire map.
    if figures is None and any(_FIGURE.search(line) for line in annotations):
        return None
    annotations = [_FIGURE.sub(r"\2", line) for line in annotations]
    if len(set(expected)) != len(expected) or sorted(annotations) != sorted(expected):
        return None
    return tuple(notes)


def collect_knowledge(
    payload: dict[str, Any], locale: str
) -> tuple[dict[str, Any], TurnFacts]:
    """Give the model, log and hydration the same verified hits in retrieval order."""
    checked, gathered = _collect(payload, locale)
    hits = checked.get("hits")
    if not isinstance(hits, list):
        return checked, gathered
    # Two individually valid records can disagree when a tool call is replayed.
    # Neither source can own the shared fact keys. Rebuild only on conflict.
    seen: dict[str, dict[str, Any]] = {}
    disputed = {
        hit["chunk_id"] for hit in hits if seen.setdefault(hit["chunk_id"], hit) != hit
    }
    if not disputed:
        return checked, gathered
    safe = [hit for hit in hits if hit["chunk_id"] not in disputed]
    return _collect({**payload, "hits": safe}, locale)


def _collect(payload: dict[str, Any], locale: str) -> tuple[dict[str, Any], TurnFacts]:
    gathered = TurnFacts()
    hits = payload.get("hits")
    if not isinstance(hits, list):
        return payload, gathered
    accepted = []
    for hit in hits:
        if not isinstance(hit, dict):
            continue
        chunk_id = hit.get("chunk_id")
        if not isinstance(chunk_id, str) or not chunk_id:
            continue
        if chunk_id.startswith(f"{CERTIFICATE[:12]}-p1-hs3-conditional-") and (
            hit.get("conditional_certificate") is not True
        ):
            continue
        notes = knowledge_qualifications(hit)
        if notes is None:
            continue
        if hit.get("conditional_certificate") is True:
            models = hit.get("product_models")
            products = hit.get("product_ids")
            support = hit.get("supporting_documents")
            if (
                hit.get("doc_type") != "certificate"
                or not isinstance(hit.get("title"), str)
                or not hit["title"].strip()
                or hit.get("page") != 1
                or not isinstance(hit.get("doc_url"), str)
                or not hit["doc_url"]
                or not isinstance(hit.get("document_id"), str)
                or not hit["document_id"]
                or not isinstance(products, list)
                or len(products) != 1
                or type(products[0]) is not int
                or products[0] < 1
                or not isinstance(models, list)
                or len(models) != 1
                or not isinstance(models[0], str)
                or not isinstance(support, list)
                or len(support) != 2
                or not all(isinstance(item, dict) for item in support)
                or not all(
                    isinstance(item.get("chunk_id"), str)
                    and type(item.get("page")) is int
                    for item in support
                )
                or {(item.get("chunk_id"), item.get("page")) for item in support}
                != {(DATA_MODELS, 2), (MANUAL_MODEL, 18)}
                or not all(
                    isinstance(item.get("doc_url"), str)
                    and item["doc_url"]
                    and isinstance(item.get("document_id"), str)
                    and item["document_id"]
                    and isinstance(item.get("document_revision"), str)
                    and item["document_revision"]
                    for item in support
                )
            ):
                continue
            model = models[0]
            original = source_text(model)
            answers = conditional_answers(chunk_id, model)
            if original is None or not answers:
                continue
            tagged = tag(chunk_id, original)
            if (
                chunk_id != evidence_id(model, hit["document_id"], original)
                or hit.get("text") != tagged.text
                or hit.get("figures") != tagged.figures
                or tagged.figures != {f"{chunk_id}.n{i}": str(i) for i in range(1, 9)}
                or hit.get("conditional_certificate_answers") != answers
            ):
                continue
            gathered.conditional_certificate_answers[chunk_id] = answers
        if (
            hit.get("doc_type") in {"manual", "datasheet"}
            and isinstance(hit.get("doc_url"), str)
            and hit["doc_url"]
            and hit.get("warranty_terms") is not True
            and hit.get("warranty_procedure") is not True
        ):
            gathered.technical_chunks.add(chunk_id)
        if hit.get("warranty_terms") is True or hit.get("warranty_procedure") is True:
            models = hit.get("product_models")
            products = hit.get("product_ids")
            if (
                (hit.get("warranty_terms") is True and not notes)
                or (
                    hit.get("warranty_terms") is True
                    and hit.get("qualification_required") is not True
                )
                or not isinstance(models, list)
                or not models
                or not isinstance(products, list)
                or len(models) != len(products)
                or not all(isinstance(m, str) and m for m in models)
                or not all(type(pid) is int and pid > 0 for pid in products)
            ):
                continue
            if hit.get("warranty_terms") is True:
                rendered = warranty_answers(hit, notes)
                if not rendered or hit.get("warranty_answers") != rendered:
                    continue
                gathered.warranty_chunks.add(chunk_id)
                gathered.warranty_answers[chunk_id] = rendered
                if (
                    locale == "de"
                    and hit.get("answer_language") == "de"
                    and "| Model / Modell |" in str(hit.get("text", ""))
                    and len(notes) == 11
                    and all(note.lang == "en" for note in notes)
                ):
                    # The named renderer accepts only reviewed full original
                    # source conditions and verifies every translated exclusion.
                    gathered.warranty_translated_de.add(chunk_id)
                if (
                    locale == "de"
                    and hit.get("answer_language") == "de"
                    and chunk_id.startswith("be0569b4602a-p1-hs3-warranty-terms-")
                    and len(notes) == 7
                    and all(note.lang == "en" for note in notes)
                ):
                    # The HS3 renderer above verifies every original condition
                    # and its localized answer before this flag is granted.
                    gathered.warranty_translated_de.add(chunk_id)
            else:
                gathered.warranty_procedures.add(chunk_id)
            gathered.warranty_models[chunk_id] = tuple(models)
        accepted.append(hit)
        gathered.chunk_ids.add(chunk_id)
        products = hit.get("product_ids")
        scope = (
            tuple(sorted(set(products)))
            if (
                isinstance(products, list)
                and products
                and all(type(product) is int and product > 0 for product in products)
            )
            else ()
        )
        previous = gathered.knowledge_products.get(chunk_id)
        gathered.knowledge_products[chunk_id] = (
            scope if previous is None or previous == scope else ()
        )
        page = hit.get("page")
        title = hit.get("title") or ""
        if isinstance(page, int):
            gathered.add(
                Fact(
                    id=chunk_id,
                    value=f"{title} · p.{page}" if title else f"p.{page}",
                    source="search-knowledge",
                )
            )
        text = hit.get("text")
        if isinstance(text, str) and text:
            gathered.add(
                Fact(id=f"{chunk_id}.text", value=text, source="search-knowledge")
            )
        url = hit.get("doc_url")
        if isinstance(url, str) and url:
            evidence = DocumentEvidence.read(hit, hit.get("evidence_product_id"))
            gathered.documents[chunk_id] = Document(
                url=url,
                title=str(title) or Document.file_title(url),
                page=page if isinstance(page, int) else None,
                evidence=evidence,
            )
            support_ids: list[str] = []
            for support in hit.get("supporting_documents", []):
                if not isinstance(support, dict):
                    continue
                ref, support_url, support_page = (
                    support.get("chunk_id"),
                    support.get("doc_url"),
                    support.get("page"),
                )
                if (
                    not isinstance(ref, str)
                    or not ref
                    or not isinstance(support_url, str)
                    or not support_url
                    or type(support_page) is not int
                    or support_page < 1
                ):
                    continue
                gathered.documents[ref] = Document(
                    url=support_url,
                    title=str(support.get("title") or Document.file_title(support_url)),
                    page=support_page,
                    evidence=DocumentEvidence.read(
                        support, support.get("evidence_product_id")
                    ),
                )
                gathered.chunk_ids.add(ref)
                support_ids.append(ref)
            if support_ids:
                gathered.supporting_documents[chunk_id] = tuple(
                    dict.fromkeys(support_ids)
                )
            if notes:
                gathered.qualifications[chunk_id] = notes
                for note in notes:
                    # This registers only the verified note's page as a link;
                    # it does not add that chunk's text or figures to the turn.
                    # A supporting document can be a different PDF and has
                    # already supplied its own authorized URL and page.
                    if note.chunk_id in support_ids:
                        continue
                    gathered.documents[note.chunk_id] = Document(
                        url=url,
                        title=str(title) or Document.file_title(url),
                        page=note.page,
                        evidence=evidence,
                    )
        figures = hit.get("figures")
        for figure, value in (figures if isinstance(figures, dict) else {}).items():
            if isinstance(figure, str) and isinstance(value, str) and value:
                gathered.add(Fact(id=figure, value=value, source="search-knowledge"))

    return {**payload, "hits": accepted}, gathered
