"""Render only warranty terms backed by the applicable policy."""

from __future__ import annotations

import re

from linker_genie.facts import TurnFacts
from linker_genie.ground import check
from linker_genie.hydrate import PLACEHOLDER, hydrate
from linker_genie.routing.contract import Route
from linker_genie.schema import Block, DocumentBlock, Locale, TextBlock, TurnOutput
from linker_genie.source_models import codes, model_pattern


def warranty_period_question(question: str) -> bool:
    """Identify a request for a warranty's duration or starting point."""
    return bool(
        re.search(
            r"\b(?:warrant\w*|guarantee\w*|\w*garantie\w*|\w*gewährleist\w*)\b",
            question,
            re.I,
        )
        and re.search(
            r"\b(?:how long|how many (?:years?|months?)|when (?:does|will|did|is)|"
            r"from what date|warranty (?:period|duration|start)|guarantee period|"
            r"start of (?:the )?warranty|wie lange|wie\s*viele (?:jahre|monate)|"
            r"wann (?:beginnt|startet|gilt|fängt)|ab wann|ab welchem (?:zeitpunkt|datum)|"
            r"garantiebeginn|garantiedauer|garantiezeit(?:raum)?)\b",
            question,
            re.I,
        )
    )


def warranty_period_fallback(
    facts: TurnFacts,
    language: Locale,
    route: Route,
    question: str,
    page_product_id: int | None,
) -> TurnOutput | None:
    """Use an already verified policy answer for one clearly named model."""
    if (
        route.name != "documents"
        or facts.technical_chunks
        or not warranty_period_question(question)
    ):
        return None
    candidates = [
        cid
        for cid in facts.documents
        if cid in facts.warranty_chunks
        and len(facts.warranty_models.get(cid, ())) == 1
        and len(facts.knowledge_products.get(cid, ())) == 1
        and facts.warranty_answers.get(cid, {}).get("period")
        and facts.warranty_answers.get(cid, {}).get("start")
    ]
    identities = {
        (facts.knowledge_products[cid][0], facts.warranty_models[cid][0])
        for cid in candidates
    }

    named = {
        (pid, model)
        for pid, model in identities
        if model_pattern(model).search(question)
    }
    if named:
        identities = named
        candidates = [
            cid
            for cid in candidates
            if (facts.knowledge_products[cid][0], facts.warranty_models[cid][0])
            in named
        ]
    if len(identities) != 1:
        return None
    pid, model = next(iter(identities))
    if route.named_models and any(
        note.unknown or set(note.product_ids) != {pid} for note in route.named_models
    ):
        return None
    if not named and (
        page_product_id != pid or any("-" in code for code in codes(question))
    ):
        return None
    if len({facts.documents[cid].url for cid in candidates}) != 1:
        return None

    def resolved(cid: str, value: str) -> str | None:
        figures = PLACEHOLDER.findall(value)
        if any(figure not in facts.facts for figure in figures):
            return None
        return PLACEHOLDER.sub(lambda match: facts.facts[match.group(1)].value, value)

    statements = {
        (
            resolved(cid, facts.warranty_answers[cid]["period"]),
            resolved(cid, facts.warranty_answers[cid]["start"]),
        )
        for cid in candidates
    }
    if len(statements) != 1 or any(value is None for value in next(iter(statements))):
        return None
    cid = candidates[0]
    answers = facts.warranty_answers[cid]
    period, start = answers["period"], answers["start"]
    answer = period if start in period else answers.get("general", "")
    if not answer:
        return None
    draft = TurnOutput(language=language, blocks=[TextBlock(text=answer, refs=[cid])])
    # Run the same model, source and condition checks used for model answers.
    # The import is local because ground also uses this module's constants.

    if not check(
        draft, facts, route, question=question, page_product_id=page_product_id
    ).ok:
        return None
    return hydrate(draft, facts, language)


def warranty_document_fallback(
    facts: TurnFacts, language: Locale, route: Route, question: str
) -> TurnOutput | None:
    """Link the named product's current policy when its period is unverified."""
    if not warranty_period_question(question) or len(route.named_models) != 1:
        return None
    name = route.named_models[0]
    if (
        not name.searched_known
        or name.is_conflict
        or len(name.product_ids) != 1
        or not model_pattern(name.code).search(question)
    ):
        return None
    pid = name.product_ids[0]
    product = next(
        (
            c["result"]
            for c in facts.tool_calls
            if c.get("name") == "linker/get-product"
            and c.get("ok")
            and c["result"].get("product_id") == pid
            and str(c["result"].get("model", "")).casefold() == name.code.casefold()
        ),
        None,
    )
    if product is None:
        return None
    refs = [
        ref
        for ref, doc in facts.documents.items()
        if ref.startswith(f"p{pid}.document.")
        and doc.evidence
        and doc.warranty_language == language
    ]
    if refs:
        text = (
            f"Prüfen Sie in den verlinkten Garantiebedingungen, welche Garantiedauer und welcher Fristbeginn für das Modell {name.code} gelten. "
            "Berücksichtigen Sie dabei Herstellungsdatum und Installationsort Ihres Geräts."
            if language == "de"
            else f"Consult the linked manufacturer warranty to verify the period and start date for your {name.code}. "
            "Use the unit’s manufacture date and installation location to find the relevant terms."
        )
    else:
        text = (
            f"Die Garantiedauer und der Beginn der Frist für {name.code} lassen sich anhand der vorliegenden Unterlagen nicht bestätigen."
            if language == "de"
            else f"The available documents do not confirm the applicable warranty period or start date for the {name.code}."
        )
    blocks: list[Block] = [TextBlock(text=text, refs=[str(pid), *refs])]
    blocks.extend(DocumentBlock(ref=ref) for ref in refs)
    return hydrate(TurnOutput(language=language, blocks=blocks), facts, language)


def warranty_fallback(
    facts: TurnFacts,
    language: Locale,
    route: Route,
    question: str,
    page_product_id: int | None,
) -> TurnOutput | None:
    """Ask for a complete model when a duration would conflate different policies."""
    warranty = warranty_period_fallback(
        facts, language, route, question, page_product_id
    )
    if warranty is not None:
        return warranty
    policy = warranty_document_fallback(facts, language, route, question)
    if policy is not None:
        return policy
    if (
        warranty_period_question(question)
        and not facts.technical_chunks
        and any(
            cid in facts.warranty_chunks and facts.warranty_answers.get(cid)
            for cid in facts.documents
        )
    ):
        text = (
            "Ich kann die passende Garantie noch nicht eindeutig zuordnen. "
            "Bitte nennen Sie die vollständige Modellbezeichnung vom Typenschild, "
            "einschließlich aller Zusätze."
            if language == "de"
            else "I cannot yet determine which warranty applies. Please provide "
            "the complete model designation from the nameplate, including all suffixes."
        )
        return TurnOutput(language=language, blocks=[TextBlock(text=text)])
    return None
