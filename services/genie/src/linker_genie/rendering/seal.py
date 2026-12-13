"""Constrain final document and attachment figures to evidence cited in this answer."""

from __future__ import annotations

import re

from linker_genie.facts import TurnFacts
from linker_genie.figures import chunk_of
from linker_genie.grounding import numbers as number_filter
from linker_genie.hydrate import PLACEHOLDER, hydrate
from linker_genie.manual_evidence import clearance_question
from linker_genie.rendering.clearance import (
    append_clearance,
    clearance_answer,
    clearance_source_texts,
    source_clearances,
)
from linker_genie.rendering.document_text import (
    append_document_sentences,
    support_question,
)
from linker_genie.rendering.installation import (
    cabinet_clearance_answer,
    prepared_cabinet_installation,
)
from linker_genie.rendering.output_voltage import checked_line, has_voltage_pair
from linker_genie.routing.contract import Route
from linker_genie.schema import Block, DocumentBlock, TextBlock, TurnOutput

_STRIP_ROUTES = frozenset({"products", "compare", "pairing", "sizing", "model"})
_DOCUMENT_PHRASES = (
    "usable capacity",
    "nutzbare kapazität",
    "leistungsreduzierung",
    "pv input",
    "eingangsleistung",
    "datasheet",
    "datenblatt",
    "warranty",
    "garantie",
    "enwg",
    "14a",
)


def seal(
    output: TurnOutput,
    facts: TurnFacts,
    route: Route | None,
    question: str,
    page_type: str | None,
    *,
    original: TurnOutput | None = None,
    page_product_id: int | None = None,
) -> TurnOutput:
    """Drop unlicensed bare numbers and write the sentences a row requires.

    A product page is left alone: its question can require a figure the
    question itself does not print. A documents turn is not stripped down to
    the question, or a rated-power answer would lose the powers the row
    requires. A number that appears in the document text only as the tail of a
    digit-free hyphenated code is removed unless the answer keeps that code
    immediately before it. A figure fact that is only the number does not
    license it. Only a clearance question is stripped, and only against the
    installation figures in the document facts: energy, power and percent on
    the same sheet do not stay. A stock question that also asks something
    else is not stripped: that other half is a figure the question names and
    does not print (#415). The absence sentences are appended, not
    generated, and only the millimetres the facts already contain.

    A turn that read the customer's saved solution (#496) is page-like: its
    figures are licensed by the solution's own text, which the question does
    not print, exactly as a page's are. The configurator's page type is
    `other`, so the generic strip below would cut the answer's figures back to
    the question's own digits. The clearance and document branches keep their
    own allowances and still run. A text block citing a customer attachment
    keeps the reading's figure facts as well as the question's figures. This
    happens after grounding and hydration: a filename or an unrelated file
    must not license numbers, nor may another block borrow that citation.
    """
    if route is None:
        return output
    if route.name == "documents":
        output = _check_voltage_pairs(output, original or output, facts, route)
    clearance = clearance_question(question)
    cabinet = (
        cabinet_clearance_answer(
            facts, route, question, output.language, [], page_product_id
        )
        if clearance
        else None
    )
    if cabinet is not None and any(
        call.arguments.get("with_pairings") for call in route.calls
    ):
        covered = prepared_cabinet_installation(
            facts, route, output.language, question, page_product_id
        )
        if covered is not None:
            return hydrate(covered, facts, output.language)
    if page_type not in (None, "other") and cabinet is None:
        return output

    scoped = _seal_sources(original or output, facts, route)
    source_texts = {
        fact_id: fact
        for fact_id, fact in scoped.facts.items()
        if fact_id.endswith(".text")
    }
    blob = "\n".join(fact.value for fact in source_texts.values())
    if clearance:
        clearances = source_clearances(scoped)
        checked_sources = _seal_sources(
            original or output, facts, route, include_qualified=True
        )
        allowed = number_filter.clearance_allowance(
            clearance_source_texts(scoped), question
        )
        for _, value, _ in clearances:
            allowed.update(number_filter.question_allowance(str(value)))
        checked, other_figures = clearance_answer(
            output,
            original,
            facts,
            checked_sources,
            source_clearances(checked_sources),
        )
        for figure_id in other_figures:
            allowed.update(
                number_filter.question_allowance(facts.facts[figure_id].value)
            )
        stripped = number_filter.strip_unlicensed_numbers(
            checked,
            allowed,
        )
        if cabinet is not None:
            # The original can also answer a separate installation question and
            # carry a product card or another manual. Keep these checked blocks.
            cabinet = hydrate(cabinet, facts, output.language)
            existing = [
                block
                for block in stripped.blocks
                if not isinstance(block, TextBlock) or block.text.strip()
            ]
            shown = {b.url for b in existing if isinstance(b, DocumentBlock)}
            links = [
                b
                for b in cabinet.blocks
                if isinstance(b, DocumentBlock) and b.url not in shown
            ]
            text = [b for b in cabinet.blocks if isinstance(b, TextBlock)]
            return output.model_copy(update={"blocks": [*text, *existing, *links]})
        return append_clearance(stripped, scoped)
    if _document_like(route, question):
        stripped = number_filter.strip_detached_code_tails(
            output, number_filter.code_tail_blob(facts)
        )
        support_sources = (
            _seal_sources(original or output, facts, route, include_qualified=True)
            if support_question(question)
            else scoped
        )
        return append_document_sentences(
            stripped, scoped, blob, question, support_sources
        )
    if (
        route.name in _STRIP_ROUTES
        and not route.stock_beside
        and "solution" not in facts.facts
    ):
        return _seal_attachment_figures(output, facts, question, original)
    return output


def _check_voltage_pairs(
    output: TurnOutput, original: TurnOutput, facts: TurnFacts, route: Route
) -> TurnOutput:
    """Validate each answer block against its own cited document, after hydration."""
    drafts = iter(b for b in original.blocks if isinstance(b, TextBlock))
    blocks = list(output.blocks)
    for pos, block in enumerate(blocks):
        if not isinstance(block, TextBlock):
            continue
        draft = next(drafts, block)
        lines = block.text.split("\n")
        if not any(has_voltage_pair(line) for line in lines):
            continue
        cited = {
            chunk_of(ref) or ref
            for ref in [*draft.refs, *PLACEHOLDER.findall(draft.text)]
            if (chunk_of(ref) or ref) in facts.chunk_ids
        }
        scoped = _seal_sources(
            original.model_copy(update={"blocks": [draft]}), facts, route
        )
        result = "\n".join(
            checked_line(line, cited, facts, scoped, output.language)
            if has_voltage_pair(line)
            else line
            for line in lines
        )
        if result != block.text:
            blocks[pos] = block.model_copy(update={"text": result})
    return (
        output
        if blocks == output.blocks
        else output.model_copy(update={"blocks": blocks})
    )


def _seal_sources(
    output: TurnOutput,
    facts: TurnFacts,
    route: Route,
    *,
    include_qualified: bool = False,
) -> TurnFacts:
    """Only the first answer's cited chunks for one current model.

    Automatic sentences are appended to the first text block. They may use
    that block's actual chunk refs and figure placeholders; when it names none,
    explicit document blocks can establish the source. Multiple chunks are
    accepted only when every chunk is bound to the same single product, and
    all chunks refer to the same PDF. A multi-model table is not a single
    product projection even when the question names one of its models.
    A condition-bound projection is never a source for bare synthesized values.
    The support-absence check may inspect it only to avoid a false absence;
    this does not synthesize a fact or remove the original qualification.
    """
    first = next(
        (block for block in output.blocks if isinstance(block, TextBlock)), None
    )
    if first is None:
        return TurnFacts()
    refs: list[str] = []
    for ref in [*first.refs, *PLACEHOLDER.findall(first.text)]:
        chunk = chunk_of(ref) or ref
        if chunk in facts.knowledge_products:
            refs.append(chunk)
    if not refs:
        refs = [
            block.ref
            for block in output.blocks
            if isinstance(block, DocumentBlock)
            and block.ref in facts.knowledge_products
        ]
        if not refs:
            return TurnFacts()
    refs = list(dict.fromkeys(refs))
    products = [set(facts.knowledge_products[ref]) for ref in refs]
    if not products or any(len(product) != 1 for product in products):
        return TurnFacts()
    common = set.intersection(*products)
    named = {pid for model in route.named_models for pid in model.product_ids}
    if named:
        common.intersection_update(named)
    named_refs = {
        int(ref.removeprefix("p"))
        for ref in first.refs
        if ref.removeprefix("p").isdigit()
    }
    if named_refs:
        common.intersection_update(named_refs)
    if len(common) != 1:
        return TurnFacts()
    if len(refs) > 1:
        urls = {facts.documents[ref].url for ref in refs if ref in facts.documents}
        if len(urls) != 1 or any(ref not in facts.documents for ref in refs):
            return TurnFacts()
    selected = {
        f"{ref}.text": facts.facts[f"{ref}.text"]
        for ref in refs
        if (include_qualified or ref not in facts.qualifications)
        and f"{ref}.text" in facts.facts
        and facts.facts[f"{ref}.text"].source == "search-knowledge"
    }
    selected.update(
        {
            fact_id: fact
            for fact_id, fact in facts.facts.items()
            if (chunk := chunk_of(fact_id)) is not None
            and f"{chunk}.text" in selected
            and fact.source == "search-knowledge"
        }
    )
    return TurnFacts(
        facts=selected,
        qualifications={
            ref: facts.qualifications[ref]
            for ref in refs
            if ref in facts.qualifications and f"{ref}.text" in selected
        },
    )


def _seal_attachment_figures(
    output: TurnOutput, facts: TurnFacts, question: str, original: TurnOutput | None
) -> TurnOutput:
    """Keep question numbers and each text block's cited reading figures.

    The earlier grounding check still requires numeric placeholders and
    rejects unknown facts and attachment amounts. Planning figures use the
    same per-block citation boundary, without granting product permission.
    This final seal must not
    erase those hydrated figures simply because the question omitted them.
    A file ref licenses that file's figures; a figure ref licenses only that
    figure. Raw reading text and the filename are not numerical allowances.
    A knowledge chunk the block cites licenses that chunk's own figure facts
    the same way: grounding verified the placeholder against exactly these
    facts before hydration (turn 732, production 2026-11-04: a stacking-count
    answer on a model route lost every number because only attachment and
    planning readings were licensed). A product figure must have been used
    as a placeholder and the product cited in that same text block.
    """

    question_numbers = number_filter.question_allowance(question)
    original_text = (
        iter(block for block in original.blocks if isinstance(block, TextBlock))
        if original is not None
        else iter(())
    )
    blocks: list[Block] = []
    for block in output.blocks:
        allowed = set(question_numbers)
        if isinstance(block, TextBlock):
            draft = next(original_text, None)
            if draft is not None:
                for ref in PLACEHOLDER.findall(draft.text):
                    key = ref if ref.startswith("p") else f"p{ref}"
                    fact = facts.facts.get(key)
                    product = key.split(".", 1)[0]
                    if (
                        fact is not None
                        and fact.source == "selection-facts"
                        and {key, product, product[1:]} & set(block.refs)
                    ):
                        allowed.update(number_filter.question_allowance(fact.value))
            for fact_id, fact in facts.facts.items():
                match = re.fullmatch(
                    r"(att[1-9][0-9]{0,5}|planning)\.n[1-9][0-9]*", fact_id
                )
                if match is not None:
                    reading_id = match.group(1)
                    reading = facts.facts.get(reading_id)
                    if reading is None or reading.source != fact.source:
                        continue
                    if reading_id in block.refs or fact_id in block.refs:
                        allowed.update(number_filter.question_allowance(fact.value))
                    continue
                cited_chunk = chunk_of(fact_id)
                if (
                    cited_chunk is not None
                    and cited_chunk in block.refs
                    and fact.source in number_filter.DOCUMENT_SOURCES
                ):
                    allowed.update(number_filter.question_allowance(fact.value))
        sealed = number_filter.strip_unlicensed_numbers(
            output.model_copy(update={"blocks": [block]}), allowed
        )
        blocks.extend(sealed.blocks)
    return output.model_copy(update={"blocks": blocks})


def _document_like(route: Route, question: str) -> bool:
    """A question whose figures must not be cut back to the question text.

    "install" alone is not one: a services question uses that word. Rated
    power is not one either: that question is a documents turn, and stripping
    it would remove the powers. MPPT is a substring so "MPPTs" still counts.
    """
    if route.name == "documents":
        return True
    folded = question.casefold()
    if "mppt" in folded:
        return True
    return any(phrase in folded for phrase in _DOCUMENT_PHRASES)
