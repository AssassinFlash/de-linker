"""Only the matching rated-voltage line may supply voltage pairs."""

from __future__ import annotations

import pytest
from test_seal import _scoped_hit

from linker_genie.cycle import run
from linker_genie.facts import TurnFacts, merge
from linker_genie.rendering.seal import seal
from linker_genie.routing.contract import Route
from linker_genie.schema import (
    DocumentBlock,
    TextBlock,
    TurnMessage,
    TurnOutput,
    TurnRequest,
)

SOURCE = "Backup Rated Output Voltage [Vac] : 3L/N/PE, 220/380, 230/400"


def checked(
    facts: TurnFacts, answer: str, *, lang: str = "en", ref: str = "a", pid: int = 1
) -> str:
    output = TurnOutput(
        language="de" if lang == "de" else "en",
        blocks=[TextBlock(text=answer, refs=[str(pid), ref]), DocumentBlock(ref=ref)],
    )
    verified = seal(output, facts, Route("documents"), "Output?", None)
    assert any(isinstance(b, DocumentBlock) and b.ref == ref for b in verified.blocks)
    return "\n".join(
        block.text for block in verified.blocks if isinstance(block, TextBlock)
    )


@pytest.mark.parametrize(
    "lang,source,claim,expected",
    [
        (
            "en",
            SOURCE,
            "- **Rated output voltage** (certificate): 10 / 30 V and 11 / 30 V, 3L/N/PE",
            "Backup",
        ),
        (
            "de",
            "Nennausgangsspannung [V] : 3L/N/PE, 220/380, 230/400",
            "Nennausgangsspannung: 6/17 V",
            "Nennausgangsspannung",
        ),
    ],
)
def test_reconstruct_from_matched_voltage_tags_only(
    lang: str, source: str, claim: str, expected: str
) -> None:
    facts = _scoped_hit("a", 1, "Rated output power [kW]: 10) 30, 11) 30\n" + source)
    result = checked(facts, "Power 5 kW\n" + claim, lang=lang)
    assert "Power 5 kW" in result and expected in result
    assert "3L/N/PE" in result and "220/380 V" in result and "230/400 V" in result
    assert "10 / 30 V" not in result and "6/17 V" not in result


def test_values_are_read_from_the_actual_anchored_row() -> None:
    source = "Rated Output Volt. [Va.c.] : 3L/N/PE, 120/208"
    facts = _scoped_hit("a", 1, source)
    good = "Rated output voltage: 3L/N/PE, 120/208 V"
    assert checked(facts, good) == good
    assert "120/208 V" in checked(facts, "Rated output voltage: 9/17 V")
    assert "220/380" not in checked(facts, "Rated output voltage: 9/17 V")


@pytest.mark.parametrize("change", ["foreign", "missing", "conflict"])
def test_no_new_value_without_one_current_unconditional_voltage_source(
    change: str,
) -> None:
    source = SOURCE
    if change == "conflict":
        source += "\nRated Output Voltage [Vac] : 3L/N/PE, 120/208"
    facts = _scoped_hit("a", 1, source)
    if change == "missing":
        facts.facts.pop("a.n1")
    result = checked(
        facts, "Rated output voltage: 10/11 V", pid=2 if change == "foreign" else 1
    )
    for pair in ("10/11", "220/380", "120/208"):
        assert pair not in result


def test_a_second_source_and_other_properties_do_not_lose_their_figures() -> None:
    facts = merge(
        [
            _scoped_hit("a", 1, SOURCE),
            _scoped_hit("b", 2, "Rated Output Voltage [Vac] : 3L/N/PE, 120/208"),
        ]
    )
    result = checked(facts, "Rated output voltage: 11/30 V\nInput voltage: 120/208 V")
    assert "Input voltage: 120/208 V" in result
    assert "220/380 V" in result and "11/30 V" not in result


def test_the_backup_rating_cannot_become_an_unqualified_output_rating() -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    result = checked(facts, "Rated output voltage: 220/380 V")
    assert "Backup" in result and "220/380 V" in result


@pytest.mark.parametrize("change", ["mismatched product", "missing figure", "footnote"])
def test_even_correct_digits_do_not_override_current_authority(change: str) -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    if change == "missing figure":
        facts.facts.pop("a.n1")
    elif change == "footnote":
        facts = _scoped_hit("a", 1, SOURCE + " *3")
    result = checked(
        facts,
        "Rated output voltage: 220/380 V",
        pid=2 if change == "mismatched product" else 1,
    )
    assert "220/380 V" not in result


def test_a_backup_claim_requires_a_backup_rating() -> None:
    facts = _scoped_hit("a", 1, SOURCE.removeprefix("Backup "))
    result = checked(facts, "Backup rated output voltage: 220/380 V")
    assert "220/380 V" not in result


def test_hydrated_power_figures_cannot_be_cited_as_voltage_on_the_same_page() -> None:
    facts = _scoped_hit("a", 1, "Rated output power [kW]: 10) 30, 11) 30\n" + SOURCE)
    request = TurnRequest(
        conversation_id="sample",
        messages=[TurnMessage(role="user", content="What is the output voltage?")],
        locale="en",
    )
    draft = TurnOutput(
        language="en",
        blocks=[
            TextBlock(
                text="Rated output voltage: {fact:a.n1} / {fact:a.n2} V", refs=["a"]
            ),
            DocumentBlock(ref="a"),
        ],
    )
    result = run(
        request,
        lambda _request, _retry: (draft, TurnFacts()),
        Route("documents"),
        facts,
    )
    assert result.grounded and not result.fallback and result.attempts == 1
    text, document = result.output.blocks
    assert isinstance(text, TextBlock) and text.refs == ["a"]
    assert "Backup" in text.text and "10 / 30" not in text.text
    assert "220/380 V" in text.text and "230/400 V" in text.text
    assert (
        isinstance(document, DocumentBlock)
        and document.url == "https://example.test/data.pdf#page=2"
    )


@pytest.mark.parametrize(
    "language,claim",
    [
        ("en", "Backup rated output voltage: 1L/N/PE, 220/380 V, 230/400 V"),
        ("en", "Backup rated output voltage: 10/30, 230/400 V"),
        ("en", "Backup rated output voltage: 10 / 30 Vac and 230/400 V"),
        ("de", "Nennausgangsspannung im Ersatzstrombetrieb: 10/30 V"),
        ("de", "Nennausgangsspannung im Ersatzstrombetrieb · 1L/N/PE, 10/30 V"),
        ("de", "Ersatzstrom-Nennausgangsspannung: 10/30, 230/400 V"),
        ("de", "**Nennausgangsspannung (Ersatzstrombetrieb)**: 10/30, 230/400 V"),
    ],
)
def test_the_entire_wiring_and_every_pair_must_come_from_the_same_field(
    language: str, claim: str
) -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    result = checked(facts, claim, lang=language)
    assert "1L/N/PE" not in result and "10" not in result
    assert "3L/N/PE" in result and "220/380 V" in result and "230/400 V" in result
    assert ("Ersatzstrom" if language == "de" else "Backup") in result
    assert checked(facts, result, lang=language) == result


@pytest.mark.parametrize(
    "claim",
    [
        "Rated output voltage: 10 / 30 V",
        "Backup rated output voltage: 10/30, 230/400 V",
        "Nennausgangsspannung im Ersatzstrombetrieb: 10/30 V",
    ],
)
def test_power_or_input_values_alone_cannot_license_any_output_pair(claim: str) -> None:
    facts = _scoped_hit(
        "a",
        1,
        "Rated output power [kW]: 10) 30, 11) 30\nRated Input Voltage [V]: 3L/N/PE, 230/400",
    )
    result = checked(facts, "Input voltage: 230/400 V\n" + claim)
    assert result.count("230/400 V") == 1 and "Input voltage: 230/400 V" in result
    assert "10" not in result


@pytest.mark.parametrize(
    "claim",
    [
        "Grid rated output voltage: 3L/N/PE, 220/380 V, 230/400 V",
        "Rated output voltage (on-grid): 3L/N/PE, 220/380 V, 230/400 V",
        "Nennausgangsspannung im Netzbetrieb: 3L/N/PE, 220/380 V, 230/400 V",
    ],
)
def test_an_explicit_mains_claim_must_not_take_a_backup_source(claim: str) -> None:
    result = checked(_scoped_hit("a", 1, SOURCE), claim)
    assert "220/380" not in result and "230/400" not in result


def test_a_german_backup_field_with_explicit_unit_selects_only_its_own_values() -> None:
    source = (
        "Nennausgangsspannung im Ersatzstrombetrieb [V]: 3L/N/PE, 220/380, 230/400 V\n"
        "Nennausgangsspannung im Netzbetrieb [V]: 3L/N/PE, 120/208 V"
    )
    facts = _scoped_hit("a", 1, source)
    claim = "Nennausgangsspannung im Ersatzstrombetrieb: 120/208 V"
    result = checked(facts, claim, lang="de")
    assert "120/208" not in result and "Ersatzstrombetrieb" in result
    assert "220/380 V" in result and "230/400 V" in result
    ambiguous = checked(facts, "Nennausgangsspannung: 120/208 V", lang="de")
    assert "120/208" not in ambiguous and "230/400" not in ambiguous


@pytest.mark.parametrize(
    "claim",
    [
        "Backup rated output voltage: 1L/N/PE, 220/380 V, 230/400 V",
        "Backup rated output voltage: 3L/N/PE, 10/30, 220/380 V, 230/400 V",
        "Backup rated output voltage: 3L/N/PE, 220/380 V, 220/380 V, 230/400 V",
        "Backup rated output voltage: 3L/N/PE, 230/400 V",
    ],
)
def test_an_unbound_legacy_passage_cannot_repair_an_incomplete_answer(
    claim: str,
) -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    facts.knowledge_products.clear()
    result = checked(facts, claim)
    assert "220/380" not in result and "230/400" not in result


def test_a_correct_shared_unit_and_wiring_remain_verbatim() -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    valid = "Backup rated output voltage: 3L/N/PE, 220/380, 230/400 V"
    assert checked(facts, valid) == valid


@pytest.mark.parametrize(
    "claim",
    [
        "Rated output voltage: 220/380 V (on-grid)",
        "Nennausgangsspannung: 230/400 V im Netzbetrieb",
        "Backup rated output voltage: 230/400 V for GW5K-ETA-G20",
    ],
)
def test_a_trailing_qualifier_cannot_change_the_context_of_a_reading(
    claim: str,
) -> None:
    result = checked(_scoped_hit("a", 1, SOURCE), claim)
    assert "220/380" not in result and "230/400" not in result


def test_an_unrelated_pair_in_a_different_field_remains_intact() -> None:
    line = "Input voltage: 230/400 V. Rated output voltage is not specified."
    assert checked(_scoped_hit("a", 1, SOURCE), line) == line


def test_even_a_complete_transcription_cannot_restore_lost_current_model_scope() -> (
    None
):
    facts = _scoped_hit("a", 1, SOURCE)
    facts.knowledge_products.clear()
    result = checked(
        facts, "Backup rated output voltage: 3L/N/PE, 220/380 V, 230/400 V"
    )
    assert "220/380" not in result and "230/400" not in result


def test_repeated_figure_id_does_not_license_a_pair() -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    facts.facts["a.text"].value += "\nPower [kW]: [n1=220]"
    result = checked(facts, "Rated output voltage: 10/30 V")
    assert "10/30" not in result and "220/380" not in result


def test_matching_values_from_different_models_remain_separate() -> None:
    facts = merge([_scoped_hit("a", 1, SOURCE), _scoped_hit("b", 2, SOURCE)])
    output = TurnOutput(
        language="en",
        blocks=[TextBlock(text="Rated output voltage: 220/380 V", refs=["a", "b"])],
    )
    result = seal(output, facts, Route("documents"), "Output?", None)
    text = result.blocks[0]
    assert isinstance(text, TextBlock) and "220/380" not in text.text


def test_a_document_that_only_lists_power_cannot_prove_output_voltage() -> None:
    facts = _scoped_hit("a", 1, "Rated output power [kW]: 10) 30")
    result = checked(facts, "Rated output voltage: 10 / 30 V")
    assert "10 / 30" not in result and "verify" in result


def test_only_this_blocks_citations_are_eligible_for_a_correction() -> None:
    facts = _scoped_hit("a", 1, SOURCE)
    output = TurnOutput(
        language="en",
        blocks=[
            TextBlock(text="Backup rated output voltage: 10/30 V"),
            TextBlock(text="Backup rated output voltage: 11/30 V", refs=["a"]),
            DocumentBlock(ref="a"),
        ],
    )
    result = seal(output, facts, Route("documents"), "Output?", None)
    uncited, cited = result.blocks[:2]
    assert isinstance(uncited, TextBlock) and "verify" in uncited.text
    assert "10/30" not in uncited.text and "220/380" not in uncited.text
    assert isinstance(cited, TextBlock) and "220/380 V" in cited.text
