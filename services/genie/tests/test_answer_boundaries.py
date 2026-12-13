"""The order of evidence failures and the exact language of the answer are observable."""

import pytest

from linker_genie.facts import Fact, TurnFacts
from linker_genie.ground import check
from linker_genie.grounding.citations import Citation, cites_outside_turn
from linker_genie.grounding.numbers import (
    strip_detached_code_tails,
    strip_unlicensed_numbers,
)
from linker_genie.rendering.seal import seal
from linker_genie.routing.contract import Route
from linker_genie.schema import (
    DocumentBlock,
    HandoffBlock,
    Locale,
    TextBlock,
    TurnOutput,
)
from linker_genie.template import fallback


@pytest.mark.parametrize(
    ("language", "refusal", "login"),
    [
        (
            "en",
            "I could not answer this time. Please try again in a moment, or write to our team.",
            "Please log in to your account to view this inquiry.",
        ),
        (
            "de",
            "Ich konnte Ihre Frage diesmal nicht beantworten. Bitte versuchen Sie es gleich "
            "noch einmal, oder wenden Sie sich an unser Team.",
            "Bitte melden Sie sich in Ihrem Konto an, um diese Anfrage anzuzeigen.",
        ),
    ],
)
def test_missing_document_outranks_number_cleanup_and_login_outranks_both(
    language: Locale, refusal: str, login: str
) -> None:
    facts = TurnFacts()
    draft = TurnOutput(
        language=language,
        blocks=[
            TextBlock(text="See {fact:x.text} 18 kW", refs=["c9", "p4107"]),
            DocumentBlock(ref="c9"),
        ],
    )
    verdict = check(draft, facts, Route("documents"))
    assert not verdict.ok and not verdict.unbound_only
    assert verdict.failures == (
        "placeholder 'x.text' is not in this turn's tools",
        "ref 'c9' is not in this turn's tools",
        "ref 'p4107' is not in this turn's tools",
        "model text contains numbers ['18']",
        "document 'c9' is not in this turn's tools",
    )
    assert verdict.citations == (
        Citation("placeholder", "x.text"),
        Citation("ref", "c9"),
        Citation("product", "p4107"),
        Citation("number", "18"),
        Citation("document", "c9"),
    )
    assert not cites_outside_turn(verdict.citations[:-1])
    missing = cites_outside_turn(verdict.citations)
    assert missing
    assert fallback(
        facts, language, Route("documents"), invented_citation=missing
    ) == TurnOutput(language=language, blocks=[HandoffBlock(summary=refusal)])
    facts.add(Fact(id="inquiry.login_required", value="login", source="inquiry-status"))
    assert fallback(
        facts, language, Route("inquiry"), exhausted=True, invented_citation=missing
    ) == TurnOutput(language=language, blocks=[TextBlock(text=login)])


@pytest.mark.parametrize(
    ("language", "question", "expected"),
    [
        (
            "en",
            "What is the usable capacity?",
            "SAJ H2. The documents do not state a usable capacity.",
        ),
        (
            "de",
            "Wie hoch ist die nutzbare Kapazität?",
            "SAJ H2. Die Unterlagen nennen keine nutzbare Kapazität.",
        ),
    ],
)
def test_only_the_cited_source_can_authorize_a_localized_absence_sentence(
    language: Locale, question: str, expected: str
) -> None:

    facts = TurnFacts()
    facts.add(
        Fact(
            id="c1.text", value="Usable capacity not stated.", source="search-knowledge"
        )
    )
    facts.knowledge_products["c1"] = (4107,)
    facts.product_ids = {4107}
    facts.qualified_ids = {4107}
    route = Route("documents")
    cited = TurnOutput(
        language=language, blocks=[TextBlock(text="SAJ H2.", refs=["c1"])]
    )
    unrelated = TurnOutput(
        language=language, blocks=[TextBlock(text="SAJ H2.", refs=["c2"])]
    )
    answer = seal(cited, facts, route, question, None)
    assert answer == TurnOutput(
        language=language, blocks=[TextBlock(text=expected, refs=["c1"])]
    )
    assert seal(answer, facts, route, question, None) == answer
    assert seal(unrelated, facts, route, question, None) == unrelated


def test_number_cleanup_keeps_the_regulation_model_and_link_intact() -> None:
    text = "VDE-AR-N 4105\n4105 kW\nH2-10K-T3"
    kept = "VDE-AR-N 4105\nH2-10K-T3"
    draft = TurnOutput(
        language="de",
        blocks=[
            TextBlock(text=text, refs=["c1"]),
            HandoffBlock(summary=text),
            DocumentBlock(ref="c1"),
        ],
    )
    for answer in (
        strip_unlicensed_numbers(draft, None),
        strip_detached_code_tails(draft, "VDE-AR-N 4105"),
    ):
        assert answer.blocks == [
            TextBlock(text=kept, refs=["c1"]),
            HandoffBlock(summary=kept),
            draft.blocks[2],
        ]
        assert strip_unlicensed_numbers(answer, None) is answer
        assert strip_detached_code_tails(answer, "VDE-AR-N 4105") is answer
    assert draft.blocks[0] == TextBlock(text=text, refs=["c1"])
