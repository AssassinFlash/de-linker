"""Render an actual compatibility verdict together with its conditions and documents."""

from __future__ import annotations

from linker_genie.facts import (
    RELEASED_VERDICTS,
    Fact,
    TurnFacts,
    checked_backup_refs,
    checked_condition_refs,
    pairing_card_sets,
    single_released_check,
)
from linker_genie.hydrate import hydrate
from linker_genie.rendering.catalog import range_sentence
from linker_genie.routing.contract import Route
from linker_genie.routing.lookups import lookup_models
from linker_genie.schema import (
    Block,
    CardsBlock,
    DocumentBlock,
    Locale,
    TextBlock,
    TurnOutput,
)

# A service backstop, not a sentence the model is told to copy. Appended only
# when a released pairing condition names a hyphenated model code the text
# omitted and a card shows that partner. Comma-joined, so the German line
# stays free of "and".
PARTNER_CODES = {
    "en": "Compatible models: {codes}.",
    "de": "Passende Modelle: {codes}.",
}


def _pair_document_refs(facts: TurnFacts) -> list[str]:
    """Document facts of the pair check, in the tool's order.

    `compat.document.0` is that check. `compat.document.3612.0` is a battery
    on a search-products pairing row and is a different answer.
    """
    found: list[tuple[int, str]] = []
    for fact_id in facts.documents:
        head, _, tail = fact_id.rpartition(".")
        if head == "compat.document" and tail.isdigit():
            found.append((int(tail), fact_id))
    return [fact_id for _, fact_id in sorted(found)]


def released_pair(facts: TurnFacts, language: Locale) -> TurnOutput | None:
    """The released pair's own conditions, when the model phrased none.

    One released set is one answer. Its conditions are contract facts
    (`compat.condition.PARTNER.N`) the tool returned this turn, so the sentence
    is the source's own text and the service adds nothing. Documents the same
    pairing returned stay the next step, and the set's cards show the products
    the conditions talk about. No condition fact means None: the older shapes
    keep their behaviour.
    """
    sets = pairing_card_sets(facts)
    if len(sets) != 1 or not sets[0]:
        return None
    partner_ids = [pid for pid in sets[0]]
    conditions: list[str] = []
    seen_conditions: set[str] = set()
    for partner_id in partner_ids:
        for fact_id in sorted(
            (
                fid
                for fid in facts.facts
                if fid.startswith(f"compat.condition.{partner_id}.")
            ),
            key=lambda fid: int(fid.rsplit(".", 1)[1]),
        ):
            fact = facts.facts[fact_id]
            verdict = facts.facts.get(f"compat.verdict.{partner_id}")
            if verdict is None or verdict.value not in RELEASED_VERDICTS:
                continue
            if fact.value and str(fact.value) not in seen_conditions:
                seen_conditions.add(str(fact.value))
                conditions.append(f"{{fact:{fact_id}}}")
    if not conditions:
        return None
    refs = [str(product_id) for product_id in sets[0]]
    text = (
        conditions[0]
        if len(conditions) == 1
        else "\n".join(f"- {item}" for item in conditions)
    )
    blocks: list[Block] = [TextBlock(text=text, refs=refs)]
    seen_documents: set[tuple[str, int | None]] = set()
    for partner_id in partner_ids:
        for fact_id in sorted(
            (
                fid
                for fid in facts.documents
                if fid.startswith(f"compat.document.{partner_id}.")
            ),
            key=lambda fid: int(fid.rsplit(".", 1)[1]),
        ):
            document = facts.documents[fact_id]
            page = (document.url, document.page)
            if page not in seen_documents:
                seen_documents.add(page)
                blocks.append(DocumentBlock(ref=fact_id))
    blocks.append(CardsBlock(product_ids=sets[0]))
    return TurnOutput(language=language, blocks=blocks)


def checked_pair_fallback(
    facts: TurnFacts, language: Locale, route: Route | None
) -> TurnOutput | None:
    """Use the exact pair check's conditions and documents in their original order."""
    verdict = facts.facts.get("compat.verdict")
    if verdict is None:
        return None
    backup = checked_backup_refs(facts, route)
    ids: list[int] = []
    if verdict.value == "not_released" or (backup and verdict.value == "unknown"):
        if pairing_card_sets(facts):
            return None
    elif (
        route is not None
        and route.name == "pairing"
        and verdict.value in RELEASED_VERDICTS
    ):
        checked = single_released_check(facts)
        if not checked:
            return None
        ids = checked
    else:
        return None
    conditions = checked_condition_refs(facts)
    if not conditions and not backup:
        return None
    sections = [f"{{fact:{ref}}}" for ref in conditions]
    if backup:
        if ids:
            verdict_text = (
                "The manufacturer lists this inverter and battery as compatible.",
                "Der Hersteller gibt diese Kombination aus Wechselrichter und Batterie frei.",
            )
        elif verdict.value == "not_released":
            verdict_text = (
                "The manufacturer has not released this inverter and battery combination.",
                "Der Hersteller hat diese Kombination aus Wechselrichter und Batterie nicht freigegeben.",
            )
        else:
            verdict_text = (
                "Compatibility for this inverter and battery is unconfirmed.",
                "Die Kompatibilität dieses Wechselrichters mit dieser Batterie ist unbestätigt.",
            )
        sections.insert(0, verdict_text[language == "de"])
        sections.extend(f"{{fact:{ref}}}" for ref in backup)
    text = "\n\n".join(sections)
    blocks: list[Block] = [TextBlock(text=text, refs=[str(pid) for pid in ids])]
    blocks.extend(DocumentBlock(ref=ref) for ref in _pair_document_refs(facts))
    if ids:
        blocks.append(CardsBlock(product_ids=ids))
    return hydrate(TurnOutput(language=language, blocks=blocks), facts, language)


def name_released_partners(output: TurnOutput, facts: TurnFacts) -> TurnOutput:
    """Show a released card's published sales unit alongside its assembly conditions."""
    sets = pairing_card_sets(facts, search_only=True)
    if len(sets) != 1:
        return output
    shown = {
        pid
        for block in output.blocks
        if isinstance(block, CardsBlock)
        for pid in block.product_ids
    }
    products = {
        call["result"].get("product_id"): call["result"]
        for call in facts.tool_calls
        if call["name"] == "linker/get-product" and call.get("ok")
    }
    systems: list[str] = []
    modules: list[str] = []
    inverters: list[str] = []
    for pid in sets[0][1:]:
        if pid not in shown:
            continue
        product = products.get(pid)
        if not product or not (model := product.get("model")):
            # An incomplete card lookup cannot name the set. Keep its signed conditions.
            return output
        kind = product.get("figures", {}).get("sales_unit_kind", {}).get("value")
        if kind == "battery_system":
            systems.append(model)
        elif kind == "battery_module":
            modules.append(model)
        elif product.get("facts", {}).get("device_class") == "inverters":
            inverters.append(model)

    german = output.language == "de"
    statements = []
    if systems:
        names = ", ".join(dict.fromkeys(systems))
        statements.append(
            f"Unter den folgenden Bedingungen sind die Batteriesysteme {names} aufgeführt."
            if german
            else f"The documented battery systems are {names}, subject to the conditions below."
        )
    if modules:
        names = ", ".join(dict.fromkeys(modules))
        statements.append(
            f"Beim Aufbau mit Batteriemodulen nennen die Unterlagen {names}."
            if german
            else f"The battery modules listed for assembly are {names}."
        )
    if inverters:
        statements.append(
            PARTNER_CODES[output.language].format(
                codes=", ".join(dict.fromkeys(inverters))
            )
        )
    if not statements:
        return output
    lead = "\n\n".join(statements)
    blocks = list(output.blocks)
    for index, block in enumerate(blocks):
        if isinstance(block, TextBlock):
            if block.text.startswith(lead):
                return output
            blocks[index] = block.model_copy(update={"text": f"{lead}\n\n{block.text}"})
            return output.model_copy(update={"blocks": blocks})
    return output


def prepared_pairing(
    facts: TurnFacts, route: Route, language: Locale, page_product_id: int | None
) -> TurnOutput | None:
    """Distinguish an absent code from a pair checked without a released partner."""
    if any(note.unknown for note in route.named_models):
        return _pair_with_unknown_model(facts, route, language)
    released = released_pair(facts, language)
    if released is not None:
        return released
    for call in facts.tool_calls:
        if call["name"] != "linker/search-products" or not call["arguments"].get(
            "with_pairings"
        ):
            continue
        rows = call["result"].get("qualified", [])
        if len(rows) == 1 and rows[0].get("pairings") == []:
            pid = rows[0]["product_id"]
            sentence = (
                "Für diesen Wechselrichter ist keine Batterie als freigegeben aufgeführt. Welches Batteriemodell möchten Sie prüfen?"
                if language == "de"
                else "No battery is listed as approved for this inverter. Which battery model would you like to check?"
            )
            if call["arguments"].get("device_class") in (
                "home-storage",
                "battery-systems",
            ):
                if pid == page_product_id:
                    # The battery's own datasheet can still identify the inverter series.
                    return None
                sentence = (
                    "Für diese Batterie ist kein Wechselrichter als freigegeben aufgeführt. Welches Wechselrichtermodell möchten Sie prüfen?"
                    if language == "de"
                    else "No inverter is listed as approved for this battery. Which inverter model would you like to check?"
                )
            return TurnOutput(
                language=language,
                blocks=[
                    TextBlock(text=sentence, refs=[str(pid)]),
                    CardsBlock(product_ids=[pid]),
                ],
            )
    return None


def _pair_with_unknown_model(
    facts: TurnFacts, route: Route, language: Locale
) -> TurnOutput | None:
    """Only the missing model's own successful, empty search licenses absence."""
    looked = lookup_models(route.named_models, facts.tool_calls, facts.qualified_ids)
    missing = [
        item.note.code
        for item in looked
        if item.note.unknown and item.outcome == "empty"
    ]
    verified_empty = {
        call["arguments"].get("text")
        for call in facts.tool_calls
        if call["name"] == "linker/search-products"
        and call.get("ok") is True
        and call["result"].get("qualified") == []
    }
    if (
        missing
        and set(missing) <= verified_empty
        and all(item.outcome in ("empty", "products") for item in looked)
    ):
        known_ids = sorted(facts.qualified_ids)
        sentence = range_sentence(missing, language)
        sentence += (
            " Für diese Kombination liegt keine Freigabe vor."
            if language == "de"
            else " There is no documented pairing for this combination."
        )
        refs = [str(pid) for pid in known_ids]
        for code in missing:
            ref = f"catalog.absent.{code}"
            facts.add(
                Fact(
                    id=ref,
                    value=f"Published product search for {code}: no qualified product. "
                    "No released pairing with this model.",
                    source="search-products",
                )
            )
            refs.append(ref)
        blocks: list[Block] = [TextBlock(text=sentence, refs=refs)]
        if known_ids:
            blocks.append(CardsBlock(product_ids=known_ids))
        return TurnOutput(language=language, blocks=blocks)
    return None
