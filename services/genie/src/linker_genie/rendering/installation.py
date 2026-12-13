"""Answer cabinet installation and torque questions from verified manual evidence."""

from __future__ import annotations

import re

from linker_genie.facts import TurnFacts
from linker_genie.figures import tag
from linker_genie.ground import check
from linker_genie.grounding.manual import (
    manual_torque_actions,
    manual_torque_source_actions,
)
from linker_genie.hydrate import hydrate
from linker_genie.manual_evidence import (
    cabinet_clearance,
    clearance_question,
    evidence_id,
)
from linker_genie.rendering.service import degraded_keeping_findings
from linker_genie.routing.contract import Route
from linker_genie.schema import Block, DocumentBlock, Locale, TextBlock, TurnOutput
from linker_genie.source_models import codes, model_pattern


def _no_released_inverter(facts: TurnFacts, product_id: int) -> bool:
    return any(
        row["product_id"] == product_id and row.get("pairings") == []
        for search in facts.tool_calls
        if search.get("name") == "linker/search-products" and search.get("ok")
        for row in search["result"].get("qualified", [])
    )


def cabinet_clearance_answer(
    facts: TurnFacts,
    route: Route,
    question: str,
    language: Locale,
    documents: list[str],
    page_product_id: int | None,
    *,
    include_pairing: bool = False,
) -> TurnOutput | None:
    """Render a cabinet's directional clearances from its current reviewed figure."""
    if route.name != "documents" or not clearance_question(question):
        return None
    names = codes(question)
    models = {code.upper() for code in names if code.upper().startswith("CB2-")}
    if not names and page_product_id is not None:
        for call in facts.tool_calls:
            if call.get("name") != "linker/get-product" or not call.get("ok"):
                continue
            product = call.get("result") or {}
            if product.get("product_id") == page_product_id and product.get("model"):
                models.add(product["model"].upper())
    if len(models) != 1:
        return None
    model = models.pop()
    if any(note.code.upper() != model for note in route.named_models):
        return None
    reviewed = cabinet_clearance(model)
    if reviewed is None:
        return None
    cid, diagram = reviewed
    source = facts.documents.get(cid)
    text = facts.facts.get(f"{cid}.text")
    tagged = tag(cid, diagram["excerpt"])
    if (
        cid not in facts.technical_chunks
        or source is None
        or source.evidence is None
        or source.page != diagram["source_page"]
        or text is None
        or text.value != tagged.text
        or any(
            ref not in facts.facts or facts.facts[ref].value != value
            for ref, value in tagged.figures.items()
        )
        or facts.knowledge_products.get(cid) != (source.evidence.product_id,)
        or any(
            source.evidence.product_id not in note.product_ids
            for note in route.named_models
        )
    ):
        return None
    if language == "de":
        sentence = (
            "Wenn Sie vor dem Schrank stehen, halten Sie für die Luftzirkulation "
            f"folgende Mindestabstände ein: vorne {{fact:{cid}.n1}}, rechts {{fact:{cid}.n2}}, "
            f"hinten {{fact:{cid}.n3}}, links {{fact:{cid}.n4}} und oben {{fact:{cid}.n5}}."
        )
    else:
        sentence = re.sub(
            r"\[n(\d+)=[^\]]+\]",
            lambda m: f"{{fact:{cid}.n{m[1]}}}",
            tagged.text,
        )
    refs = dict.fromkeys([cid, *documents])
    blocks: list[Block] = [TextBlock(text=sentence, refs=[cid])]
    if include_pairing and any(
        call.arguments.get("with_pairings") for call in route.calls
    ):
        # Use the same published product's answer when the model cannot finish
        # the second half of an installation and compatibility question.
        pid = source.evidence.product_id
        question_label = (
            f"Welche Wechselrichter arbeiten mit dem {model}?"
            if language == "de"
            else f"Which inverters work with the {model}?"
        )
        for call in facts.tool_calls:
            if call.get("name") != "linker/get-product" or not call.get("ok"):
                continue
            product = call.get("result") or {}
            if product.get("product_id") != pid:
                continue
            for faq in product.get("faq", []):
                if faq.get("question") == question_label and faq.get("answer"):
                    label = "Produkt-FAQ" if language == "de" else "Product FAQ"
                    statements = dict.fromkeys(
                        re.split(r"(?<=[.!?])\s+", faq["answer"].strip())
                    )
                    # The published CB2 FAQ also describes its C&I application.
                    # The exclusive pairing sentence answers the inverter question.
                    exclusive = next(
                        (
                            statement
                            for statement in statements
                            if "CH2" in statement
                            and (
                                "can only be used as a set with" in statement
                                or "kann nur als Set mit" in statement
                            )
                        ),
                        None,
                    )
                    answer = f"{label}: {exclusive or ' '.join(statements)}"
                    if _no_released_inverter(facts, pid):
                        answer += (
                            " Für diesen Speicher ist bei uns kein einzelnes "
                            "Wechselrichtermodell als freigegeben aufgeführt."
                            if language == "de"
                            else " For this battery, we have no confirmed pairing with a "
                            "specific inverter model."
                        )
                    blocks.append(TextBlock(text=answer, refs=[str(pid)]))
                    break
            break
    target_ref = next(
        (
            ref
            for ref, doc in facts.documents.items()
            if ref.startswith(f"p{source.evidence.product_id}.document.")
            and doc.url == source.url
        ),
        None,
    )
    if target_ref:
        refs[target_ref] = None
    blocks.extend(DocumentBlock(ref=ref) for ref in refs)
    return TurnOutput(language=language, blocks=blocks)


def prepared_cabinet_installation(
    facts: TurnFacts,
    route: Route,
    language: Locale,
    question: str,
    page_product_id: int | None,
) -> TurnOutput | None:
    """Use checked installation instructions only for an entirely covered question."""
    remaining = question.casefold()
    for code in codes(question):
        if code.upper().startswith("CB2-"):
            remaining = remaining.replace(code.casefold(), "")
    words = set(re.findall(r"[\w]+", remaining))
    # Additional technical subjects stay with the normal multi-question answer.
    installation_words = set(
        (
            "i am installing a an the saj cabinet battery what is are how installed minimum "
            "required clearance clearances does manufacturer specify do need space for install "
            "it this around in front on right left behind above and from to please show me "
            "relevant pages page installation guide quick user manual manuals according "
            "wie wird der die das den dem des saj schrank installiert welcher welche welchen "
            "mindestabstand mindestabstände ist sind nötig erforderlich gelten für laut "
            "hersteller bitte zeigen sie mir relevanten seiten aus anleitung kurzanleitung "
            "installationsanleitung benutzerhandbuch und im handbuch"
        ).split()
    )
    asks_pairing = any(call.arguments.get("with_pairings") for call in route.calls)
    if asks_pairing:
        installation_words.update(
            "require requires need needs which inverter inverters compatible works with "
            "bei mit er wechselrichter wechselrichtern kompatibel".split()
        )
    if not words <= installation_words:
        return None
    draft = cabinet_clearance_answer(
        facts,
        route,
        question,
        language,
        [],
        page_product_id,
        include_pairing=asks_pairing,
    )
    if draft is None:
        return None
    figure = next(b.ref for b in draft.blocks if isinstance(b, DocumentBlock))
    product = facts.knowledge_products[figure]
    if asks_pairing and (
        not _no_released_inverter(facts, product[0])
        or not any(
            isinstance(b, TextBlock) and str(product[0]) in b.refs for b in draft.blocks
        )
    ):
        return None
    installation: list[Block] = []
    citations: list[Block] = []
    needs_instructions = bool({"how", "wie", "installed", "installiert"} & words)
    needs_manual = bool({"manual", "manuals", "benutzerhandbuch", "handbuch"} & words)
    for statement, en, de, required in (
        (
            "The cabinet can be installed either indoors or outdoors.",
            "The cabinet can be installed indoors or outdoors.",
            "Der Schrank kann in Innenräumen oder im Freien installiert werden.",
            needs_instructions,
        ),
        (
            "Only qualified electricians who have read and fully understood all safety regulations contained in this manual can install, maintain and repair the battery.",
            "Only qualified electricians who have read and understood the safety instructions in the user manual may install the battery.",
            "Nur qualifizierte Elektrofachkräfte, die die Sicherheitshinweise im Benutzerhandbuch gelesen und verstanden haben, dürfen die Batterie installieren.",
            needs_manual or needs_instructions,
        ),
    ):
        if not required:
            continue
        ref = next(
            (
                cid
                for cid, ids in facts.knowledge_products.items()
                if ids == product
                and cid in facts.technical_chunks
                and (doc := facts.documents.get(cid)) is not None
                and doc.evidence is not None
                and doc.page is not None
                and doc.evidence.product_id in product
                and (source := facts.facts.get(f"{cid}.text")) is not None
                and source.value.startswith(statement)
            ),
            None,
        )
        if ref is None:
            return None
        installation.append(TextBlock(text=de if language == "de" else en, refs=[ref]))
        citations.append(DocumentBlock(ref=ref))
    return draft.model_copy(
        update={
            "blocks": [*draft.blocks[:1], *installation, *draft.blocks[1:], *citations]
        }
    )


def manual_torque_fallback(
    facts: TurnFacts,
    language: Locale,
    route: Route,
    question: str,
    page_product_id: int | None,
) -> TurnOutput | None:
    """Keep the two reviewed ETR fastening actions distinct on fallback."""
    from linker_genie.manual_diagram_records import DIAGRAMS

    actions = manual_torque_actions(question)
    sources = manual_torque_source_actions(facts)
    if (
        route.name != "documents"
        or len(actions) != 1
        or not sources
        or re.search(
            r"\b(?:and|also|und|sowie)\s+(?:what|how|when|which|was|wie|wann|welche)\b",
            question,
            re.I,
        )
    ):
        return None
    action = next(iter(actions))
    # An explicitly named GoodWe model overrides the product-page context.
    named = {
        code.casefold() for code in codes(question) if re.match(r"^GW\d", code, re.I)
    }
    matches: list[str] = []
    for cid, source_action in sources.items():
        if source_action != action:
            continue
        ids = facts.knowledge_products.get(cid, ())
        if len(ids) != 1:
            continue
        for record in DIAGRAMS:
            if record.get("torque_action") != action:
                continue
            models = [part.strip(" ()") for part in record["anchor_quote"].split("|")]
            for model in models:
                if (
                    not model
                    or (named and named != {model.casefold()})
                    or (
                        not named
                        and page_product_id != ids[0]
                        and not model_pattern(model).search(question)
                    )
                ):
                    continue
                if cid == evidence_id(
                    record["sha256"],
                    record["source_page"],
                    model,
                    record["source_id"],
                    record["excerpt"],
                ):
                    matches.append(cid)
    if len(set(matches)) != 1:
        return degraded_keeping_findings(facts, language, route)
    cid = matches[0]
    source = facts.facts[f"{cid}.text"].value
    if language == "de":
        if action == "inverter_to_bracket":
            answer = (
                "Für die Befestigung des Wechselrichters an der Montagehalterung "
                "zeigt Abbildung ETR12510INT0004 M6-Schrauben mit einem "
                f"Drehmoment von {{fact:{cid}.n1}} bis {{fact:{cid}.n2}}."
            )
        else:
            answer = (
                "Für die Befestigung der Halterung an der Wand zeigt Abbildung "
                "ETR12510INT0002 M10-Befestigungselemente mit einem "
                f"Drehmoment von {{fact:{cid}.n3}} bis {{fact:{cid}.n4}}."
            )
    else:
        answer = re.sub(
            r"\[n([1-9]\d*)=[^\[\]\n]+\]",
            lambda match: f"{{fact:{cid}.n{match.group(1)}}}",
            source,
        )
    draft = TurnOutput(language=language, blocks=[TextBlock(text=answer, refs=[cid])])
    if not check(
        draft, facts, route, question=question, page_product_id=page_product_id
    ).ok:
        return degraded_keeping_findings(facts, language, route)
    return hydrate(draft, facts, language)
