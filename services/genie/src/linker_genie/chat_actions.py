"""Resolve a supported customer request into a direct sequence of calls and introductions."""

from __future__ import annotations

from collections.abc import AsyncIterator, Callable

from pydantic_ai.ui.vercel_ai import response_types as ui

from linker_genie import (
    chat_conditions,
    contact,
    inquiry,
    parts,
)
from linker_genie.chat_catalogue import catalogue_request
from linker_genie.chat_documents import (
    LIBRARY_PROMPTS,
    request_for,
    requested_sku,
    title,
)
from linker_genie.chat_navigation import about_product
from linker_genie.chat_selection import comparison_columns, mentioned_product, selection
from linker_genie.chat_tools import BACKUP, BRANDS, ENGINEER, Desk, Json
from linker_genie.chat_uploads import FileReply
from linker_genie.routing.contract import Route
from linker_genie.work import blocking


def shortcuts(
    desk: Desk, upload: FileReply, comparison_ids: object = None
) -> list[tuple[Callable[..., Json], Json]]:
    """Direct structured requests use the very same tools as the agent."""
    question = desk.question.strip().casefold()
    if upload.product_id is not None:
        return [(desk.search_ci_products, {"product_id": upload.product_id})]
    if upload.parts_list or (
        parts.table_reply(desk.question)
        and desk.history
        and any(
            part.get("type") == "tool-match_bom_or_nameplate"
            for part in desk.history[-1].get("parts", [])
        )
    ):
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
    bare_sku = question.startswith("dlk-") and not any(c.isspace() for c in question)
    if sku := requested_sku(desk.question, library or bare_sku):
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
    if bare_sku and resolved_sku:
        return [(desk.search_ci_products, {"product_id": resolved_sku[1]})]
    if question in {
        option.casefold() for option in ENGINEER.values()
    } or contact.asks_for_person(question):
        return [(desk.open_b2b_handoff_or_draft_inquiry, {"kind": "handoff"})]
    if inquiry.requests_inquiry(question):
        return [(desk.open_b2b_handoff_or_draft_inquiry, {"kind": "inquiry"})]
    if (ids := comparison_columns(desk, comparison_ids)) is not None:
        if len(ids) >= 2:
            return [(desk.compare_ci_products, {"product_ids": ids})]
        desk.correction = Route(
            "clarify",
            answer=desk.wording(
                "Which two to four models would you like to compare?",
                "Welche zwei bis vier Modelle möchten Sie vergleichen?",
            ),
        )
        return []
    if backup := desk.backup_followup():
        ids = desk.previous_ids(include_documents=True)
        if len(ids) >= 2:
            models = [
                desk.permission.products[desk.permission.canonical(pid) or pid]["model"]
                for pid in ids
            ]
            topic = BACKUP[desk.lang] + " backup STS Ersatzstrom"
            docs = (
                desk.check_compatibility_and_docs,
                {"query": " ".join([topic, *models]), "product_ids": ids},
            )
            if backup == "why":
                return [docs]
            return [(desk.compare_ci_products, {"product_ids": ids}), docs]
    if (chosen := selection(desk)) is not None:
        return chosen
    if catalogue_request(desk):
        return [(desk.match_bom_or_nameplate, {})]
    if desk.correction and desk.correction.calls:
        lookup = desk.correction.calls[0].arguments
        return [(desk.search_ci_products, {"query": str(lookup.get("text", ""))})]
    return []


def page_actions(desk: Desk) -> list[tuple[Callable[..., Json], Json]]:
    """Resolve the signed page only after classifying free-form customer questions."""
    if desk.page.product_id:
        pid = mentioned_product(desk)
        if pid is None:
            if desk.correction or not about_product(desk):
                return []
            pid = desk.page.product_id
        return [
            (desk.search_ci_products, {"product_id": pid}),
            (
                desk.check_compatibility_and_docs,
                {"query": desk.question, "product_ids": [pid]},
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


def _project_prompt(desk: Desk, item: Json) -> str:
    """Ask only for a detail missing from the product page's guided request."""
    page_id = desk.page.product_id
    if not page_id or desk.permission.canonical(page_id) != desk.permission.canonical(
        item["product_id"]
    ):
        return ""
    text = desk.question.strip().casefold()
    if not any(
        marker in text
        for marker in ("ask one question at a time", "fragen sie jeweils einzeln")
    ):
        return ""
    if text.startswith(
        ("i am planning a new system with ", "ich plane ein neues system mit ")
    ):
        return desk.wording(
            "How many units do you need for the new system?",
            "Wie viele Geräte benötigen Sie für das neue System?",
        )
    if text.startswith(
        (
            "i am extending an existing system with ",
            "ich erweitere ein bestehendes system um ",
        )
    ):
        return desk.wording(
            "Which model is already installed?",
            "Welches Modell ist bereits installiert?",
        )
    if text.startswith(
        (
            "i am replacing a unit in an existing system with ",
            "ich ersetze ein gerät in einem bestehenden system durch ",
        )
    ):
        return desk.wording(
            "Which model would you like to replace?",
            "Welches Modell möchten Sie ersetzen?",
        )
    return ""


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
        product_links = [f"[{p['model']}]({p['url']})" for p in output["items"]]
        if len(product_links) == 1:
            details = desk.wording(
                f"Here are the details for {product_links[0]}.",
                f"Hier finden Sie die Angaben zu {product_links[0]}.",
            )
            prompt = _project_prompt(desk, output["items"][0])
            return f"{details} {prompt}" if prompt else details
        product_names = (
            ", ".join(product_links[:-1])
            + desk.wording(" and ", " und ")
            + product_links[-1]
        )
        return desk.wording(
            f"I found {product_names}. Which model would you like to check?",
            f"Ich habe {product_names} gefunden. Welches Modell möchten Sie prüfen?",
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
        if not output["models"]:
            return desk.wording(
                "I couldn’t verify the comparison data for these models. Please check the model numbers or ask an engineer.",
                "Ich konnte die Vergleichsdaten für diese Modelle nicht bestätigen. Bitte prüfen Sie die Modellnummern oder fragen Sie unser Technikteam.",
            )
        # CompareUI renders all model links directly above their values.
        return ""
    # The handoff and configurator cards show their own summary. The draft
    # inquiry uses a separate native preview and still needs its introduction.
    if output.get("kind") == "handoff" or ("url" in output and "summary" in output):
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
        result = await blocking(method, **args)
        if method not in (
            desk.open_b2b_handoff_or_draft_inquiry,
            desk.check_compatibility_and_docs,
        ):
            with desk.clock.phase("authorize"):
                await blocking(desk.authority.validate, desk.permission)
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
