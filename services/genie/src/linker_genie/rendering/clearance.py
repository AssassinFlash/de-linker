"""Bind each installation clearance to its physical direction and original measurement."""

from __future__ import annotations

import re

from linker_genie.facts import Fact, TurnFacts
from linker_genie.figures import chunk_of
from linker_genie.grounding import numbers as number_filter
from linker_genie.hydrate import PLACEHOLDER, hydrate
from linker_genie.rendering.document_text import append_sentence, prose, source_segments
from linker_genie.schema import Block, HandoffBlock, TextBlock, TurnOutput

_CLEARANCE_LABEL = (
    r"(?:(?:minimum|minimum\s+required|minimaler|minimale|minimalen)\s+)?"
    r"(?:clearances?|mindestabstand|mindestabstände|abstand|abstände)"
)
_CLEARANCE_ATOM = r"(?:≥|>=)?\s*\[n[1-9]\d*=[^\[\]]+\]"
_CLEARANCE_LIST = (
    rf"{_CLEARANCE_ATOM}(?:\s*(?:(?:/|,|\band\b|\bund\b)\s*|(?=≥|>=))"
    rf"{_CLEARANCE_ATOM})*"
)
_CLEARANCE_TOKEN = re.compile(r"\[n([1-9]\d*)=([^\[\]]+)\]")


def clearance_answer(
    output: TurnOutput,
    original: TurnOutput | None,
    facts: TurnFacts,
    sources: TurnFacts,
    clearances: list[tuple[str, int, bool]],
) -> tuple[TurnOutput, set[str]]:
    """Remove unsupported figure occurrences before a numeric allowance is applied.

    Equal numbers do not make different figure IDs interchangeable. Rehydrate
    the authored text with unsupported occurrences marked, then remove only
    affected sentences. Existing qualified placeholders retain their opaque
    seal markers and their source conditions.
    """
    if original is None:
        return output, set()
    minimum_by_id = {figure_id: minimum for figure_id, _, minimum in clearances}
    eligible_chunks = {chunk_of(figure_id) for figure_id in minimum_by_id}
    other_measurements: set[tuple[str, str, bool]] = set()
    for fact_id, source in sources.facts.items():
        chunk = fact_id[:-5]
        if not fact_id.endswith(".text") or (
            chunk not in eligible_chunks and chunk not in sources.qualifications
        ):
            continue
        for segment in source_segments(
            _clearance_source_content(sources, chunk, source.value)
        ):
            for clause in segment.split(";"):
                measurement = _independent_measurement(sources, chunk, clause)
                if measurement:
                    other_measurements.add(measurement)
    retained: set[str] = set()
    all_text = (
        str(original.model_dump())
        + str(output.model_dump())
        + " ".join(fact.value for fact in facts.facts.values())
    )
    marker = "\ue002R\ue003"
    while marker in all_text:
        marker = marker[:-1] + "R\ue003"
    changed = False
    blocks: list[Block] = []
    for block in original.blocks:
        if not isinstance(block, (TextBlock, HandoffBlock)):
            blocks.append(block)
            continue
        text = block.text if isinstance(block, TextBlock) else block.summary
        pieces = re.split(r"(?<=[.!?;])(?=\s)|(?=\n)", text)
        for index, piece in enumerate(pieces):
            minimum_claim = bool(
                re.search(r"(?i)\b(?:minimum|minimal\w*|mindest\w*)\b", piece)
            )
            negated = bool(
                re.search(r"(?i)\b(?:not|never|false|nicht|kein\w*)\b", piece)
            )

            def mark(
                match: re.Match[str],
                *,
                is_negated: bool = negated,
                is_minimum: bool = minimum_claim,
                authored_piece: str = piece,
            ) -> str:
                nonlocal changed
                figure_id = match.group(1)
                fact = facts.facts.get(figure_id)
                chunk = chunk_of(figure_id)
                if fact is None or fact.source != "search-knowledge" or chunk is None:
                    return match.group(0)
                if not is_negated and figure_id not in minimum_by_id:
                    token = figure_id.removeprefix(f"{chunk}.")
                    probe = (
                        authored_piece[: match.start()]
                        + f"[{token}={fact.value}]"
                        + authored_piece[match.end() :]
                    )
                    measurement = _independent_measurement(sources, chunk, probe)
                    if measurement in other_measurements:
                        retained.add(figure_id)
                        return match.group(0)
                if (
                    figure_id in minimum_by_id
                    and not is_negated
                    and (not is_minimum or minimum_by_id[figure_id])
                ):
                    return match.group(0)
                changed = True
                return marker

            pieces[index] = PLACEHOLDER.sub(mark, piece)
        field = "text" if isinstance(block, TextBlock) else "summary"
        blocks.append(block.model_copy(update={field: "".join(pieces)}))
    if not changed:
        return output, retained

    opaque: list[str] = re.findall(r"\ue000Q+\ue001", prose(output))

    def text_blocks(candidate: TurnOutput) -> list[tuple[str, str]]:
        return [
            (block.type, block.text if isinstance(block, TextBlock) else block.summary)
            for block in candidate.blocks
            if isinstance(block, (TextBlock, HandoffBlock))
        ]

    control: TurnOutput | None
    marked: TurnOutput | None
    try:
        tokens = iter(opaque)
        by_value: dict[str, list[str]] = {}

        def original_marker(value: str) -> str:
            token = next(tokens)
            by_value.setdefault(value, []).append(token)
            return token

        control = hydrate(
            original, facts, output.language, qualified_mask=original_marker
        )
        if next(tokens, None) is not None:
            raise ValueError("qualified marker count changed")

        def retained_marker(value: str) -> str:
            markers = by_value.get(value)
            if not markers:
                raise ValueError("qualified marker not found")
            return markers.pop(0)

        marked = hydrate(
            original.model_copy(update={"blocks": blocks}),
            facts,
            output.language,
            qualified_mask=retained_marker,
        )
    except (StopIteration, ValueError):
        control = marked = None
    if control is None or marked is None or text_blocks(control) != text_blocks(output):
        return number_filter.strip_unlicensed_numbers(output, None), set()

    revised = iter(text_blocks(marked))
    sealed: list[Block] = []
    for block in output.blocks:
        if not isinstance(block, (TextBlock, HandoffBlock)):
            sealed.append(block)
            continue
        _, text = next(revised)
        pieces = re.split(r"(?<=[.!?;])(?=\s)|(?=\n)", text)
        original_pieces = pieces.copy()
        for index, piece in enumerate(pieces):
            if marker not in piece:
                continue
            if re.search(r"\ue000Q+\ue001", piece):
                pieces[index] = re.sub(rf"{re.escape(marker)}(?:\s*mm\b)?", "—", piece)
            else:
                pieces[index] = ""
        for index, piece in enumerate(pieces):
            if not piece.rstrip().endswith(":"):
                continue
            first = index + 1
            while first < len(pieces) and not original_pieces[first].strip():
                first += 1
            end = first
            while (
                end < len(pieces)
                and original_pieces[end].strip()
                and not pieces[end].strip()
            ):
                end += 1
            if end > first and (end == len(pieces) or not original_pieces[end].strip()):
                pieces[index:first] = [""] * (first - index)
        field = "text" if isinstance(block, TextBlock) else "summary"
        sealed.append(block.model_copy(update={field: "".join(pieces).strip()}))
    return output.model_copy(update={"blocks": sealed}), retained


def clearance_source_texts(sources: TurnFacts) -> TurnFacts:
    """Restore independent non-length installation figures for the strip step.

    Treating figures as isolated words would turn the ``10`` in ``Φ10`` into
    an allowed installation number; the original source context prevents it.
    Dimensions are excluded: only the clearance parser may authorize those.
    """
    texts: dict[str, Fact] = {}
    for fact_id, fact in sources.facts.items():
        if not fact_id.endswith(".text") or fact.source != "search-knowledge":
            continue
        chunk = fact_id[:-5]

        def restore(match: re.Match[str], chunk_id: str = chunk) -> str:
            figure = sources.facts.get(f"{chunk_id}.n{match.group(1)}")
            if (
                figure
                and figure.source == "search-knowledge"
                and figure.value == match.group(2)
            ):
                return figure.value
            return ""

        segments = [
            segment
            for segment in source_segments(fact.value)
            if _independent_measurement(sources, chunk, segment)
            and re.search(r"(?i)\b(?:height|width|depth)\b", segment) is None
        ]
        texts[fact_id] = Fact(
            id=fact_id,
            source=fact.source,
            value=_CLEARANCE_TOKEN.sub(restore, "\n".join(segments)),
        )
    return TurnFacts(facts=texts)


def _clearance_values(
    sources: TurnFacts, chunk: str, expression: str, *, unit_in_label: bool = False
) -> list[tuple[str, int]] | None:
    """Read only an intact list of figure facts with a supported mm unit."""
    if re.fullmatch(_CLEARANCE_LIST, expression, re.IGNORECASE) is None:
        return None
    tokens = list(_CLEARANCE_TOKEN.finditer(expression))
    values: list[tuple[str, int]] = []
    explicit_units: list[bool] = []
    for token in tokens:
        value = token.group(2)
        number = re.fullmatch(r"(\d+)(\s*mm)?", value, re.IGNORECASE)
        figure = sources.facts.get(f"{chunk}.n{token.group(1)}")
        if (
            number is None
            or figure is None
            or figure.source != "search-knowledge"
            or figure.value != value
        ):
            return None
        values.append((figure.id, int(number.group(1))))
        explicit_units.append(number.group(2) is not None)
    if not tokens or not (
        all(explicit_units)
        or unit_in_label
        or (explicit_units[-1] and not any(explicit_units[:-1]))
    ):
        return None
    return values


def _clearance_clauses(
    sources: TurnFacts, chunk: str, segment: str
) -> list[tuple[str, int, bool]] | None:
    """Bind clearance values to complete clauses, including explicit negation.

    Unknown clauses make the sentence ambiguous: they can be conditions on a
    previous value. A following correction can refer to the immediately
    preceding negated clearance, but an unrelated property cannot supply one.
    """
    result: list[tuple[str, int, bool]] = []
    negated = False
    for clause in segment.rstrip(".!").split(";"):
        clause = clause.strip()
        direct = re.fullmatch(
            rf"(?:the\s+|der\s+|die\s+)?(?P<label>{_CLEARANCE_LABEL})"
            rf"(?:\s+(?:is|are|of|ist|sind|beträgt|betragen|von))?\s*[:=]?\s*"
            rf"(?P<not>not\s+|nicht\s+)?(?P<values>{_CLEARANCE_LIST})",
            clause,
            re.IGNORECASE,
        )
        correction = re.fullmatch(
            rf"(?:use|verwenden\s+sie)\s+(?:a\s+)?(?:minimum|mindestens)\s+"
            rf"(?:of|von)?\s*(?P<values>{_CLEARANCE_LIST})",
            clause,
            re.IGNORECASE,
        )
        other = re.fullmatch(
            rf"(?:the\s+)?(?:enclosure|cabinet|device|unit)\s+(?:height|width|depth)"
            rf"(?:\s+(?:is|of))?\s*[:=]?\s*(?P<values>{_CLEARANCE_LIST})",
            clause,
            re.IGNORECASE,
        )
        if direct:
            values = _clearance_values(sources, chunk, direct.group("values"))
            if values is None:
                return None
            negated = direct.group("not") is not None
            if not negated:
                minimum = bool(re.search(r"(?i)minimum|minimal|mindest|≥|>=", clause))
                result.extend(
                    (figure_id, value, minimum) for figure_id, value in values
                )
        elif correction and negated:
            values = _clearance_values(sources, chunk, correction.group("values"))
            if values is None:
                return None
            result.extend((figure_id, value, True) for figure_id, value in values)
            negated = False
        elif other:
            if _clearance_values(sources, chunk, other.group("values")) is None:
                return None
            negated = False
        else:
            return None
    return result


def _independent_measurement(
    sources: TurnFacts, chunk: str, segment: str
) -> tuple[str, str, bool] | None:
    """Recognize a separate single-property measurement, not free context."""
    line = segment.strip().rstrip(".!")
    cells = [cell.strip() for cell in line.strip("|").split("|")]
    if line.startswith("|") and len(cells) == 2:
        line = f"{cells[0]} {cells[1]}"
    match = re.fullmatch(
        r"(?:the\s+)?(?P<label>(?:(?:rated|usable|nominal|maximum|minimum|enclosure|cabinet|device|unit)\s+)?"
        r"(?:height|width|depth|energy|power|voltage|current|weight|mass|torque|load|drill\s+bit))"
        r"(?:\s+(?:is|of))?\s*[:=]?\s*(?P<phi>Φ?)\[n(?P<id>[1-9]\d*)=(?P<value>[^\[\]]+)\]",
        line,
        re.IGNORECASE,
    )
    if match is None:
        return None
    figure = sources.facts.get(f"{chunk}.n{match.group('id')}")
    if (
        not figure
        or figure.source != "search-knowledge"
        or figure.value != match.group("value")
    ):
        return None
    label = " ".join(match.group("label").casefold().split())
    return figure.id, label, bool(match.group("phi"))


def _clearance_source_content(sources: TurnFacts, chunk: str, text: str) -> str:
    notes = sources.qualifications.get(chunk, ())
    note_lines = {f"{note.quote} (p. {note.page})" for note in notes}
    content = "\n".join(
        line for line in text.splitlines() if line.strip() not in note_lines
    )
    for note in notes:
        marker = note.quote.split(":", 1)[0]
        content = re.sub(rf"{re.escape(marker)}(?!\d)", "", content)
    return content


def source_clearances(sources: TurnFacts) -> list[tuple[str, int, bool]]:
    values: list[tuple[str, int, bool]] = []
    for fact_id, fact in sources.facts.items():
        if not fact_id.endswith(".text") or fact.source != "search-knowledge":
            continue
        chunk = fact_id[:-5]
        chunk_values: list[tuple[str, int, bool]] = []
        source_text = _clearance_source_content(sources, chunk, fact.value)
        for segment in source_segments(source_text):
            if not segment.strip():
                continue
            cells = [cell.strip() for cell in segment.strip().strip("|").split("|")]
            if segment.strip().startswith("|") and len(cells) == 2:
                label = re.fullmatch(
                    rf"(?P<label>{_CLEARANCE_LABEL})\s*(?:\(mm\)|\[mm\])?",
                    cells[0],
                    re.IGNORECASE,
                )
                if label:
                    found = _clearance_values(
                        sources,
                        chunk,
                        cells[1],
                        unit_in_label="mm" in cells[0].casefold(),
                    )
                    if found is not None:
                        minimum = bool(
                            re.search(r"(?i)minimum|minimal|mindest|≥|>=", segment)
                        )
                        chunk_values.extend(
                            (figure_id, value, minimum) for figure_id, value in found
                        )
                        continue
                elif re.fullmatch(
                    r"(?i)parameter|property|eigenschaft", cells[0]
                ) and re.fullmatch(r"(?i)value|wert", cells[1]):
                    continue
            else:
                found_clauses = _clearance_clauses(sources, chunk, segment)
                if found_clauses is not None:
                    chunk_values.extend(found_clauses)
                    continue
            if not _independent_measurement(sources, chunk, segment):
                # A surrounding heading or prose can qualify the measurement.
                # Leave it to the cited, conditioned answer path instead of
                # producing a bare automatic statement.
                break
        else:
            values.extend(chunk_values)
    return list(dict.fromkeys(values))


def append_clearance(output: TurnOutput, sources: TurnFacts) -> TurnOutput:
    for minimum in (True, False):
        missing = [
            value
            for _, value, is_minimum in source_clearances(sources)
            if is_minimum == minimum
            and not re.search(rf"(?<!\d){value}\s*mm\b", prose(output), re.IGNORECASE)
        ]
        output = append_sentence(
            output,
            _clearance_sentence(output.language, list(dict.fromkeys(missing)), minimum),
        )
    return output


def _clearance_sentence(language: str, values: list[int], minimum: bool) -> str:
    if not values:
        return ""
    if language == "de":
        if len(values) == 1:
            label = "Mindestabstand" if minimum else "Abstand"
            return f"Die Montageunterlagen nennen einen {label} von {values[0]} mm."
        label = "Mindestabstände" if minimum else "Abstände"
        return f"Die Montageunterlagen nennen {label} von {_join_mm(values, 'und')}."
    if len(values) == 1:
        label = "minimum clearance" if minimum else "clearance"
        return f"The installation documents state a {label} of {values[0]} mm."
    label = "minimum clearances" if minimum else "clearances"
    return f"The installation documents state {label} of {_join_mm(values, 'and')}."


def _join_mm(values: list[int], conjunction: str) -> str:
    parts = [f"{value} mm" for value in values]
    if len(parts) == 2:
        return f"{parts[0]} {conjunction} {parts[1]}"
    return ", ".join(parts[:-1]) + f" {conjunction} {parts[-1]}"
