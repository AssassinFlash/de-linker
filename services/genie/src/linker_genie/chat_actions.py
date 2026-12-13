"""Resolve a supported customer request into a direct sequence of calls and introductions."""

from __future__ import annotations

import asyncio
from collections.abc import AsyncIterator, Callable

from pydantic_ai.ui.vercel_ai import response_types as ui

from linker_genie import (
    chat_conditions,
    contact,
    inquiry,
)
from linker_genie.chat_catalogue import catalogue_request
from linker_genie.chat_documents import (
    LIBRARY_PROMPTS,
    request_for,
    requested_sku,
    title,
)
from linker_genie.chat_tools import BRANDS, FOLLOW_UPS, Desk, Json


def shortcuts(desk: Desk) -> list[tuple[Callable[..., Json], Json]]:
    """Direct structured requests use the very same tools as the agent."""
    question = desk.question.strip().casefold()
    if desk.fresh:
        return [(desk.match_bom_or_nameplate, {})]
    if question in BRANDS or desk.brand_products is not None:
        return [(desk.search_ci_products, {"query": question})]
    if condition := chat_conditions.request(desk.question, desk.permission):
        desk.condition_request = condition
        return [
            (
                desk.check_compatibility_and_docs,
                {"query": condition.query(desk.lang), "product_ids": [condition.pid]},
            )
        ]
    library = (
        len(desk.history) >= 2
        and desk.history[-2].get("role") == "user"
        and any(
            part.get("type") == "text"
            and part["text"].strip().casefold() in LIBRARY_PROMPTS
            for part in desk.history[-2].get("parts", [])
        )
    )
    resolved_sku = None
    if sku := requested_sku(desk.question, library):
        rows = desk.read("search-products", text=sku, limit=3).get("qualified", [])
        matches = {
            pid
            for item in rows
            if str(item.get("sku", "")).upper() == sku
            and (pid := desk.permission.canonical(item.get("product_id")))
        }
        if len(matches) == 1:
            resolved_sku = (sku, matches.pop())
    recent: set[int] = set()
    if desk.history and desk.history[-1].get("role") == "assistant":
        for part in desk.history[-1].get("parts", []):
            if part.get("type") == "tool-check_compatibility_and_docs":
                recent.update((part.get("input") or {}).get("product_ids") or [])
            if part.get("type") in (
                "tool-search_ci_products",
                "tool-match_bom_or_nameplate",
                "tool-compare_ci_products",
            ):
                output = part.get("output") or {}
                recent.update(
                    item["product_id"]
                    for item in output.get("items") or output.get("models") or []
                )
    previous = next(iter(recent)) if len(recent) == 1 else None
    if files := request_for(
        desk.question,
        desk.permission,
        from_library=library,
        previous_pid=previous,
        resolved_sku=resolved_sku,
    ):
        desk.file_request = files
        return [
            (
                desk.check_compatibility_and_docs,
                {"query": files.query(desk.lang), "product_ids": [files.pid]},
            )
        ]
    for pid, product in desk.permission.products.items():
        if question and question in (
            str(product.get("model", "")).casefold(),
            str(product.get("sku", "")).casefold(),
        ):
            return [(desk.search_ci_products, {"product_id": pid})]
    if question in {
        FOLLOW_UPS[locale][-1].casefold() for locale in FOLLOW_UPS
    } or contact.asks_for_person(question):
        return [(desk.open_b2b_handoff_or_draft_inquiry, {"kind": "handoff"})]
    if inquiry.requests_inquiry(question):
        return [(desk.open_b2b_handoff_or_draft_inquiry, {"kind": "inquiry"})]
    backup = desk.backup_followup()
    if backup or question in {opts[1].casefold() for opts in FOLLOW_UPS.values()}:
        ids = desk.previous_ids()
        if len(ids) >= 2:
            models = [
                desk.permission.products[desk.permission.canonical(pid) or pid]["model"]
                for pid in ids
            ]
            topic = (
                FOLLOW_UPS[desk.lang][0] + " backup STS Ersatzstrom"
                if backup
                else desk.question
            )
            docs = (
                desk.check_compatibility_and_docs,
                {"query": " ".join([topic, *models]), "product_ids": ids},
            )
            if backup == "why":
                return [docs]
            return [(desk.compare_ci_products, {"product_ids": ids}), docs]
    if catalogue_request(desk):
        return [(desk.match_bom_or_nameplate, {})]
    if desk.correction and desk.correction.calls:
        lookup = desk.correction.calls[0].arguments
        return [(desk.search_ci_products, {"query": str(lookup.get("text", ""))})]
    return []


def page_actions(desk: Desk) -> list[tuple[Callable[..., Json], Json]]:
    """Resolve the signed page only after classifying free-form customer questions."""
    if desk.page.product_id:
        return [
            (desk.search_ci_products, {"product_id": desk.page.product_id}),
            (
                desk.check_compatibility_and_docs,
                {"query": desk.question, "product_ids": [desk.page.product_id]},
            ),
        ]
    if desk.page.solution_id or desk.page.planning_project_id:
        return [(desk.build_configurator_prefill, {})]
    if desk.page.draft_ids:
        return [
            (
                desk.check_compatibility_and_docs,
                {"query": desk.question, "product_ids": desk.page.draft_ids},
            )
        ]
    return []


def introduction(desk: Desk, output: Json) -> str:
    if desk.correction and desk.correction.answer:
        if not output.get("items") and not desk.correction.answer.endswith("?"):
            return desk.wording(
                "I can’t confirm that exact model number. Please check the number on the nameplate.",
                "Ich kann die angegebene Modellnummer nicht bestätigen. Bitte prüfen Sie die Nummer auf dem Typenschild.",
            )
        return desk.correction.answer
    if "items" in output and "unmatched" not in output:
        if not output["items"]:
            return desk.wording(
                "I couldn’t find a matching product. Which model do you need?",
                "Ich habe kein passendes Produkt gefunden. Welches Modell suchen Sie?",
            )
        product = output["items"][0]
        link = f"[{product['model']}]({product['url']})"
        if len(output["items"]) == 1:
            return desk.wording(
                f"Here are the details for {link}.",
                f"Hier finden Sie die Angaben zu {link}.",
            )
        return desk.wording(
            f"Start with {link}. Which backup option do you need?",
            f"Sehen Sie sich zuerst {link} an. Welche Ersatzstromlösung benötigen Sie?",
        )
    if desk.condition_request and "citations" in output:
        # The document tool renders this summary with its two current sources.
        return ""
    if desk.file_request and "citations" in output:
        files = desk.file_request
        if not output["citations"]:
            return ""
        names = [title(c["doc_type"], desk.lang) for c in output["citations"]]
        if files.kinds == ("certificate",):
            return desk.wording(
                f"Here is the {names[0]} for {files.model}.",
                f"Hier finden Sie den {names[0]} für {files.model}.",
            )
        if len(names) == 1:
            return desk.wording(
                f"Here is the {names[0]} for {files.model}.",
                f"Hier finden Sie das {names[0]} für {files.model}.",
            )
        return desk.wording(
            f"Here are the datasheet and manual for {files.model}.",
            f"Hier finden Sie das Datenblatt und das Handbuch für {files.model}.",
        )
    if "citations" in output and desk.backup_followup() == "why":
        return desk.wording(
            "A switching function alone cannot establish the pole count or confirm an inverter and battery pairing. Our engineers need the exact configuration. Which loads must stay on, and for how long?",
            "Die Umschaltfunktion allein belegt weder die Polzahl noch die Freigabe der Gerätekombination. Unser Technikteam benötigt dafür die genaue Konfiguration. Welche Lasten sollen wie lange versorgt werden?",
        )
    if "models" in output:
        if desk.backup_followup():
            return desk.wording(
                "For built-in backup, check the switching function and the equipment pairing separately. The power ratings alone cannot confirm either.",
                "Für integrierten Ersatzstrom sind die Umschaltfunktion und die Gerätekombination getrennt zu prüfen. Die Leistungswerte allein belegen beides nicht.",
            )
        links = " · ".join(
            f"[{m['model']}]({m['canonical_url']})"
            for m in output["models"]
            if m["canonical_url"]
        )
        return desk.wording(
            f"Compare the technical data for {links}.",
            f"Vergleichen Sie die technischen Daten von {links}.",
        )
    # The configurator card already contains its localised summary and action.
    if "url" in output and "summary" in output:
        return ""
    return str(output.get("summary") or "")


async def direct(
    desk: Desk, actions: list[tuple[Callable[..., Json], Json]]
) -> AsyncIterator[ui.BaseChunk]:
    yield ui.StartStepChunk()
    for index, (method, args) in enumerate(actions):
        key = str(index)
        # These general limits do not depend on the upcoming product checks.
        # Release no product claim or file until its current result is authorized.
        early = ""
        if (
            index == 0
            and len(args.get("product_ids", [])) >= 2
            and (topic := desk.backup_followup())
        ):
            early = introduction(
                desk, {"citations": []} if topic == "why" else {"models": []}
            )
            yield ui.TextStartChunk(id=key)
            yield ui.TextDeltaChunk(id=key, delta=early)
            yield ui.TextEndChunk(id=key)
        result = await asyncio.to_thread(method, **args)
        if desk.brand_products is None and method not in (
            desk.open_b2b_handoff_or_draft_inquiry,
            desk.check_compatibility_and_docs,
        ):
            with desk.clock.phase("authorize"):
                await asyncio.to_thread(desk.authority.validate, desk.permission)
        if index == 0 and not early and (text := introduction(desk, result)):
            yield ui.TextStartChunk(id=key)
            yield ui.TextDeltaChunk(id=key, delta=text)
            yield ui.TextEndChunk(id=key)
            if method == desk.match_bom_or_nameplate:
                # The parts card follows the already visible answer.
                result = {**result, "summary": ""}
        yield ui.ToolInputStartChunk(tool_call_id=key, tool_name=method.__name__)
        yield ui.ToolInputAvailableChunk(
            tool_call_id=key, tool_name=method.__name__, input=args
        )
        yield ui.ToolOutputAvailableChunk(tool_call_id=key, output=result)
    yield ui.FinishStepChunk()
