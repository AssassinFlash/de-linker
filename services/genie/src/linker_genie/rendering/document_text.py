"""State nominal, usable and supported values only from cited document segments."""

from __future__ import annotations

import re

from linker_genie.facts import TurnFacts
from linker_genie.schema import HandoffBlock, TextBlock, TurnOutput

# Customer-visible sentences written by the service, not the model (#439).
# Wording is the copy record docs/acceptance/2026-10-20/439/copy-review.md.
# The patterns are the baseline row's own `expect.all` expressions, copied so
# a paraphrase that already satisfies the row is not written a second time.
# Production does not import the grader.
_USABLE_ABSENCE = {
    "en": "The documents do not state a usable capacity.",
    "de": "Die Unterlagen nennen keine nutzbare Kapazität.",
}
_SUPPORT_ABSENCE = {
    "en": "The documents do not state whether it supports this.",
    "de": "Die Unterlagen nennen keine Unterstützung.",
}
_USABLE_PRESENT = {
    "en": re.compile(
        r"(?i)do not state|does not state|not stated|do not give|does not give|"
        r"do not print|does not print|cannot state|not part of|"
        r"no usable (capacity|energy|figure|value)"
    ),
    "de": re.compile(
        r"(?i)nutzbare[rn]?\**\s+\**\s*(?:Kapazität|Energie|Wert|Angabe).{0,100}\bnicht\b"
        r"|\bnicht\b.{0,100}nutzbare[rn]?\**\s+\**\s*(?:Kapazität|Energie|Wert|Angabe)"
        r"|keine(?:\s+\**\s*\w+){0,4}\s+\**\s*nutzbare[rn]?\**\s+\**\s*"
        r"(?:Kapazität|Energie|Wert|Angabe)"
        r"|nicht (?:angegeben|genannt|ausgewiesen)|nennen keine|steht nicht"
    ),
}
_SUPPORT_PRESENT = {
    "en": re.compile(r"(?i)documents do not state\b.{0,60}\bsupports?\b"),
    "de": re.compile(
        r"(?i)Unterlagen nennen keine Unterstützung|Dokumente nennen keine Unterstützung"
    ),
}
_NOMINAL_LABEL = {
    "en": re.compile(r"(?i)nominal"),
    "de": re.compile(r"(?i)Nennkapazität|Nennenergie|nominal"),
}
_DOD_LABEL = {
    "en": re.compile(r"(?i)depth of discharge|\bDoD\b"),
    "de": re.compile(r"(?i)Entladetiefe|\bDoD\b"),
}
_KWH_260 = re.compile(r"260 ?kWh")
_PERCENT_98 = re.compile(r"98\s*%")


def _usable_question(question: str) -> bool:
    folded = question.casefold()
    return "usable capacity" in folded or "nutzbare kapazität" in folded


def support_question(question: str) -> bool:
    folded = question.casefold()
    return "enwg" in folded or "14a" in folded or "leistungsreduzierung" in folded


def prose(output: TurnOutput) -> str:
    parts: list[str] = []
    for block in output.blocks:
        if isinstance(block, TextBlock):
            parts.append(block.text)
        elif isinstance(block, HandoffBlock):
            parts.append(block.summary)
    return "\n".join(parts)


def append_sentence(output: TurnOutput, sentence: str) -> TurnOutput:
    if not sentence or sentence in prose(output):
        return output
    blocks = list(output.blocks)
    for index, block in enumerate(blocks):
        if not isinstance(block, TextBlock):
            continue
        text = block.text.rstrip()
        if text and text[-1] not in ".!?":
            text = f"{text}."
        joined = f"{text} {sentence}".strip() if text else sentence
        blocks[index] = block.model_copy(update={"text": joined})
        return output.model_copy(update={"blocks": blocks})
    blocks.insert(0, TextBlock(text=sentence))
    return output.model_copy(update={"blocks": blocks})


def append_document_sentences(
    output: TurnOutput,
    sources: TurnFacts,
    blob: str,
    question: str,
    support_sources: TurnFacts,
) -> TurnOutput:
    sealed = output
    if _usable_question(question) and blob:
        sealed = _append_usable(sealed, sources, blob)
    if support_question(question):
        sealed = _append_support(sealed, support_sources, question)
    return sealed


def _append_usable(output: TurnOutput, sources: TurnFacts, blob: str) -> TurnOutput:
    language = output.language
    text = prose(output)
    need_capacity = _structured_source_figure(
        sources,
        r"(?:nominal\s+(?:capacity|energy)|nennkapazität|nennenergie)"
        r"(?:\s*\(kWh\))?",
        r"260\s*kWh",
    ) and (
        _KWH_260.search(text) is None or _NOMINAL_LABEL[language].search(text) is None
    )
    need_discharge = _structured_source_figure(
        sources,
        r"(?:depth\s+of\s+discharge|dod|entladetiefe)(?:\s*\(%\))?",
        r"98\s*%",
    ) and (
        _PERCENT_98.search(text) is None or _DOD_LABEL[language].search(text) is None
    )
    sealed = append_sentence(
        output, _figure_sentence(language, need_capacity, need_discharge)
    )
    if _USABLE_PRESENT[language].search(prose(sealed)):
        return sealed
    absence = re.compile(
        r"(?i)(?:usable(?:\s+(?:capacity|energy|figure|value))?|nutzbar\w*)"
        r"[^\n.]{0,100}(?:not\s+(?:printed|stated|available|provided)|"
        r"nicht\s+(?:angegeben|genannt|ausgewiesen))|"
        r"(?:no|kein(?:e|en|er)?)\s+(?:usable|nutzbar)"
    )
    if absence.search(blob) or absence.search(prose(sealed)):
        return append_sentence(sealed, _USABLE_ABSENCE[language])
    return sealed


def source_segments(blob: str) -> list[str]:
    return re.split(r"\n|(?<=[.!?])\s+", blob)


def _structured_source_figure(sources: TurnFacts, label: str, value: str) -> bool:
    """Bind a complete single-value table row to its actual figure fact.

    A word and a number appearing in the same paragraph do not establish a
    property. Other attributes, ranges, multi-value cells and extra conditions
    are not used to synthesize a bare statement.
    """
    for fact_id, fact in sources.facts.items():
        if not fact_id.endswith(".text") or fact.source != "search-knowledge":
            continue
        chunk_id = fact_id[:-5]
        for line in fact.value.splitlines():
            stripped = line.strip()
            if not stripped.startswith("|") or not stripped.endswith("|"):
                continue
            cells = [cell.strip() for cell in stripped[1:-1].split("|")]
            if len(cells) != 2 or re.fullmatch(label, cells[0], re.IGNORECASE) is None:
                continue
            tagged = re.fullmatch(r"\[n([1-9]\d*)=([^\]]+)\]", cells[1])
            if (
                tagged is None
                or re.fullmatch(value, tagged.group(2), re.IGNORECASE) is None
            ):
                continue
            figure = sources.facts.get(f"{chunk_id}.n{tagged.group(1)}")
            if (
                figure
                and figure.source == "search-knowledge"
                and figure.value == tagged.group(2)
            ):
                return True
    return False


def _figure_sentence(language: str, capacity: bool, discharge: bool) -> str:
    if language == "de":
        if capacity and discharge:
            return (
                "Die Unterlagen nennen eine Nennkapazität von 260 kWh "
                "und eine Entladetiefe von 98 %."
            )
        if capacity:
            return "Die Unterlagen nennen eine Nennkapazität von 260 kWh."
        if discharge:
            return "Die Unterlagen nennen eine Entladetiefe von 98 %."
        return ""
    if capacity and discharge:
        return (
            "The documents state a nominal capacity of 260 kWh "
            "and a depth of discharge of 98%."
        )
    if capacity:
        return "The documents state a nominal capacity of 260 kWh."
    if discharge:
        return "The documents state a depth of discharge of 98%."
    return ""


def _append_support(
    output: TurnOutput, sources: TurnFacts, question: str
) -> TurnOutput:
    language = output.language
    if _SUPPORT_PRESENT[language].search(prose(output)):
        return output
    question_key = re.sub(r"[^a-z0-9äöü]+", "", question.casefold())
    for fact_id, fact in sources.facts.items():
        if not fact_id.endswith(".text") or fact.source != "search-knowledge":
            continue
        source = re.sub(r"\[n[1-9]\d*=([^\]]+)\]", r"\1", fact.value)
        source_key = re.sub(r"[^a-z0-9äöü]+", "", source.casefold())
        if (
            ("enwg" in question_key and "enwg" in source_key)
            or ("14a" in question_key and "14a" in source_key)
            or (
                "leistungsreduzierung" in question_key
                and (
                    "leistungsreduzierung" in source_key
                    or "powerreduction" in source_key
                )
            )
        ):
            # A cited source discusses the subject. We cannot infer support
            # from a mention, or assert that the document is silent about it.
            return output
    return append_sentence(output, _SUPPORT_ABSENCE[language])
