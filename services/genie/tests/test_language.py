"""Answer language follows the customer's last message, in both directions (#374).

The page locale is the fallback for a language-neutral message and for a
message that mixes English and German. A model that answers in the other
language is asked once; a second miss is not shipped.
"""

import json
from pathlib import Path

import pytest

from linker_genie.agent import _user_prompt, instructions
from linker_genie.cycle import run
from linker_genie.facts import Fact, TurnFacts, collect
from linker_genie.fixed_answers import LOGIN_PLACEHOLDER, LOGIN_REQUIRED
from linker_genie.language import (
    _ENGLISH,
    _GERMAN,
    _HYPHEN_SKIP,
    _WORD,
    answer_language,
    clear_language,
    language_failure,
    visible_text,
)
from linker_genie.rendering.service import (
    DEGRADED,
    HANDOFF_PLACEHOLDER,
    german_is_clean,
)
from linker_genie.schema import (
    CardsBlock,
    HandoffBlock,
    TextBlock,
    TurnMessage,
    TurnOutput,
    TurnRequest,
)

ENGLISH_QUESTION = "Which batteries work with the SAJ H2-10K-T3?"
GERMAN_QUESTION = "Welche Batterien passen zum SAJ H2-10K-T3?"
ENGLISH_ANSWER = "These batteries work with the H2-10K-T3."
GERMAN_ANSWER = "Diese Batterien passen zum H2-10K-T3."
# Dossier §1.13: one sentence in both languages has no public precedent.
MIXED_QUESTION = "Welche battery für den H2-10K-T3?"


@pytest.mark.parametrize(
    "text",
    [
        "Die Kommunikation erfolgt über CAN und RS485.",
        "Die CAN-Kommunikation erfolgt über den Anschluss.",
        "Das CAN-Protokoll ist im Handbuch beschrieben.",
    ],
)
def test_uppercase_can_is_a_communication_protocol(text: str) -> None:
    assert clear_language(text) == "de"
    assert language_failure(_output("de", text), "de") is None


@pytest.mark.parametrize(
    "text",
    [
        "CAN YOU show the battery?",
        "CAN you die Batterie zeigen?",
        "Die Batterie can über RS485 kommunizieren.",
        "Die Kommunikation erfolgt über CAN and RS485.",
        "Die Batterie THE ist verfügbar.",
    ],
)
def test_protocol_exception_does_not_hide_english_prose(text: str) -> None:
    assert language_failure(_output("de", text), "de") is not None


def test_can_protocol_prose_passes_the_real_cycle_without_a_language_retry() -> None:
    text = "Die Kommunikation erfolgt über CAN und RS485."
    facts = collect(
        "linker/search-knowledge",
        {
            "hits": [
                {
                    "chunk_id": "cCAN",
                    "text": text,
                }
            ]
        },
        "de",
    )
    output = TurnOutput(language="de", blocks=[TextBlock(text=text, refs=["cCAN"])])
    result = run(
        _request("Welche Schnittstellen hat die Batterie?", "de"),
        lambda _r, _x: (output, facts),
    )
    assert result.grounded and not result.fallback
    assert result.attempts == 1


def _request(content: str, locale: str) -> TurnRequest:
    return TurnRequest(
        conversation_id="c374",
        messages=[TurnMessage(role="user", content=content)],
        locale=locale,  # type: ignore[arg-type]
    )


def _output(language: str, text: str) -> TurnOutput:
    return TurnOutput(
        language=language,  # type: ignore[arg-type]
        blocks=[TextBlock(text=text)],
    )


def _paragraphs(locale: str) -> list[str]:
    return [part.strip() for part in instructions(locale).split("\n\n") if part.strip()]


def test_the_word_lists_do_not_share_a_word() -> None:
    assert not (_ENGLISH & _GERMAN)


def test_an_english_question_on_a_german_page_is_answered_in_english() -> None:
    assert answer_language(ENGLISH_QUESTION, "de") == "en"
    assert clear_language(ENGLISH_QUESTION) == "en"


def test_a_german_question_on_an_english_page_is_answered_in_german() -> None:
    assert answer_language(GERMAN_QUESTION, "en") == "de"
    assert clear_language(GERMAN_QUESTION) == "de"


def test_the_two_directions_follow_the_question_not_the_page() -> None:
    """EN/DE same structure: each clear question keeps its language on either page."""
    assert answer_language(ENGLISH_QUESTION, "en") == answer_language(
        ENGLISH_QUESTION, "de"
    )
    assert answer_language(GERMAN_QUESTION, "en") == answer_language(
        GERMAN_QUESTION, "de"
    )
    assert answer_language(ENGLISH_QUESTION, "de") == "en"
    assert answer_language(GERMAN_QUESTION, "en") == "de"


@pytest.mark.parametrize("locale", ["en", "de"])
@pytest.mark.parametrize(
    "message",
    ["H2-10K-T3", "SAJ", "42", "😀", "10 kWp three-phase home"],
)
def test_a_neutral_message_follows_the_page_locale(message: str, locale: str) -> None:
    assert clear_language(message) is None
    assert answer_language(message, locale) == locale


@pytest.mark.parametrize("locale", ["en", "de"])
def test_a_mixed_message_falls_back_to_the_page_locale(locale: str) -> None:
    assert clear_language(MIXED_QUESTION) is None
    assert answer_language(MIXED_QUESTION, locale) == locale


def test_both_prompts_state_the_same_rule_and_keep_the_same_structure() -> None:
    english, german = _paragraphs("en"), _paragraphs("de")
    assert len(english) == len(german)
    english_at = [i for i, part in enumerate(english) if part.startswith("Language:")]
    german_at = [i for i, part in enumerate(german) if part.startswith("Sprache:")]
    assert english_at == german_at
    assert len(english_at) == 1
    rule_en, rule_de = english[english_at[0]], german[german_at[0]]

    assert "last message" in rule_en
    assert "clearly one language" in rule_en
    assert "language-neutral" in rule_en
    assert "bare model code" in rule_en
    assert "emoji" in rule_en
    assert "number" in rule_en
    assert "mixes English and German" in rule_en
    assert "`locale=`" in rule_en
    assert "Sie form" in rule_en
    assert 'No "not X but Y"' in rule_en
    assert 'No trademark "Linker Genie"' in rule_en
    assert not rule_en.startswith("Language: English")

    assert "letzten Nachricht" in rule_de
    assert "eindeutig eine Sprache" in rule_de
    assert "sprachneutral" in rule_de
    assert "bloßer Modellcode" in rule_de
    assert "Emoji" in rule_de
    assert "Zahl" in rule_de
    assert "Englisch und Deutsch mischt" in rule_de
    assert "`locale=`" in rule_de
    assert "Sie-Form" in rule_de
    assert "Kein „nicht … sondern …“" in rule_de
    assert "Nicht „Linker Genie“ zusammenschreiben." in rule_de
    assert "Sprache: Deutsch, Sie-Form." not in rule_de

    # The other answer rules stay, including product vocabulary.
    assert "solution draft" in instructions("en")
    assert "Never write article, catalogue" in instructions("en")
    assert "Lösungsentwurf" in instructions("de")
    assert "Schreiben Sie nie Artikel, Katalog oder Warenkorb." in instructions("de")


def test_a_language_reask_is_worded_as_a_language_reask() -> None:
    request = _request(ENGLISH_QUESTION, "de")
    prompt = _user_prompt(
        request,
        "answer in English (language=en): follow the customer's last message",
    )
    assert "The previous answer used the wrong language." in prompt
    assert "failed grounding" not in prompt
    assert "answer in English" in prompt

    grounding = _user_prompt(request, "bare number in text")
    assert "The previous answer failed grounding: bare number in text" in grounding
    assert "wrong language" not in grounding


@pytest.mark.parametrize(
    ("question", "locale", "wrong", "right"),
    [
        (ENGLISH_QUESTION, "de", ("de", GERMAN_ANSWER), ("en", ENGLISH_ANSWER)),
        (GERMAN_QUESTION, "en", ("en", ENGLISH_ANSWER), ("de", GERMAN_ANSWER)),
    ],
)
def test_the_model_is_reasked_once_when_the_answer_language_is_wrong(
    question: str,
    locale: str,
    wrong: tuple[str, str],
    right: tuple[str, str],
) -> None:
    reasons: list[str | None] = []

    def generate(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        reasons.append(retry)
        language, text = wrong if retry is None else right
        return _output(language, text), TurnFacts()

    result = run(_request(question, locale), generate)

    assert reasons[0] is None
    assert reasons[1] is not None
    assert reasons[1].startswith("answer in ")
    assert len(reasons) == 2
    assert result.fallback is False
    assert result.grounded is True
    assert result.attempts == 2
    assert result.output.language == right[0]
    assert result.output.blocks[0].text == right[1]  # type: ignore[union-attr]


@pytest.mark.parametrize(
    ("question", "locale", "wrong_language", "wrong_text", "expected"),
    [
        (ENGLISH_QUESTION, "de", "de", GERMAN_ANSWER, "en"),
        (GERMAN_QUESTION, "en", "en", ENGLISH_ANSWER, "de"),
    ],
)
def test_a_second_language_violation_is_not_shipped(
    question: str,
    locale: str,
    wrong_language: str,
    wrong_text: str,
    expected: str,
) -> None:
    def generate(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        return _output(wrong_language, wrong_text), TurnFacts()

    result = run(_request(question, locale), generate)

    assert result.fallback is True
    assert result.grounded is False
    assert result.attempts == 2
    assert result.output.language == expected
    shipped = result.output.blocks[0]
    assert isinstance(shipped, HandoffBlock)
    assert shipped.summary == DEGRADED[expected]
    assert wrong_text not in shipped.summary
    assert any(failure.startswith("answer in ") for failure in result.failures)
    if expected == "de":
        assert german_is_clean(shipped.summary)


@pytest.mark.parametrize("locale", ["en", "de"])
def test_a_neutral_message_is_accepted_in_the_page_language(locale: str) -> None:
    text = ENGLISH_ANSWER if locale == "en" else GERMAN_ANSWER
    reasons: list[str | None] = []

    def generate(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        reasons.append(retry)
        return _output(locale, text), TurnFacts()

    result = run(_request("H2-10K-T3", locale), generate)

    assert reasons == [None]
    assert result.fallback is False
    assert result.output.language == locale
    assert result.output.blocks[0].text == text  # type: ignore[union-attr]


@pytest.mark.parametrize(
    ("message", "language"),
    [
        ("Price?", "en"),
        ("Datasheet?", "en"),
        ("Availability?", "en"),
        ("Preis?", "de"),
        ("Empfehlung?", "de"),
        ("Kosten?", "de"),
        ("Lieferzeit?", "de"),
        ("Verfügbarkeit?", "de"),
    ],
)
def test_one_content_word_is_that_language(message: str, language: str) -> None:
    """A bare code, emoji or number stays neutral. One clear word does not."""
    assert clear_language(message) == language
    assert answer_language(message, "en" if language == "de" else "de") == language


def test_mixed_prose_fails_even_when_the_language_field_matches() -> None:
    mixed = "Diese Batterien work with the H2-10K-T3."
    assert clear_language(mixed) is None
    assert language_failure(_output("en", mixed), "en") is not None
    assert language_failure(_output("de", mixed), "de") is not None
    # A model code beside one language is not mixed.
    assert language_failure(_output("en", ENGLISH_ANSWER), "en") is None
    assert language_failure(_output("de", GERMAN_ANSWER), "de") is None


def _closed(text: str, words: frozenset[str], *, umlauts: bool) -> list[str]:
    found: list[str] = []
    for word in _WORD.findall(text.lower()):
        if word in words or (umlauts and any(letter in word for letter in "äöüß")):
            found.append(word)
    return found


def _pairing(language: str, condition: str, price: str) -> tuple[TurnOutput, TurnFacts]:
    prose = (
        "These batteries work with the H2-10K-T3. {fact:compat.condition.0}"
        if language == "en"
        else "Diese Batterien passen zu Ihrem H2-10K-T3. {fact:compat.condition.0}"
    )
    facts = TurnFacts()
    facts.product_ids.add(4107)
    facts.qualified_ids.add(4107)
    facts.add(
        Fact(id="compat.condition.0", value=condition, source="check-compatibility")
    )
    facts.commerce[4107] = {"price_line": price, "price_reason": "pending"}
    output = TurnOutput(
        language=language,  # type: ignore[arg-type]
        blocks=[
            TextBlock(text=prose, refs=["4107"]),
            CardsBlock(product_ids=[4107]),
        ],
    )
    return output, facts


def test_the_hydrated_answer_follows_the_question_on_either_page() -> None:
    """English on a DE page, and German on an EN page.

    The first attempt's model text is already the right language, but the
    hydrated condition and the price line are the page's language. The check
    reads that final text, asks once, and ships the second attempt. The
    assertion is the hydrated answer, not the model's placeholder.
    """
    cases = (
        (
            ENGLISH_QUESTION,
            "de",
            "en",
            "Die Module stehen in einer Säule",
            "Preise nach Freigabe",
            "The modules stand in one column.",
            "Prices after approval",
            _GERMAN,
            True,
        ),
        (
            GERMAN_QUESTION,
            "en",
            "de",
            "The modules stand in one column.",
            "Prices after approval",
            "Die Module stehen in einer Säule",
            "Preise nach Freigabe",
            _ENGLISH,
            False,
        ),
    )
    for (
        question,
        locale,
        language,
        wrong_condition,
        wrong_price,
        right_condition,
        right_price,
        foreign,
        umlauts,
    ) in cases:
        reasons: list[str | None] = []

        def generate(
            _request: TurnRequest,
            retry: str | None,
            language: str = language,
            wrong_condition: str = wrong_condition,
            wrong_price: str = wrong_price,
            right_condition: str = right_condition,
            right_price: str = right_price,
            reasons: list[str | None] = reasons,
        ) -> tuple[TurnOutput, TurnFacts]:
            reasons.append(retry)
            condition, price = (
                (wrong_condition, wrong_price)
                if retry is None
                else (right_condition, right_price)
            )
            return _pairing(language, condition, price)

        result = run(_request(question, locale), generate)
        shipped = visible_text(result.output)

        assert reasons[0] is None
        assert reasons[1] is not None and reasons[1].startswith("answer in ")
        assert result.fallback is False
        assert result.attempts == 2
        assert result.output.language == language
        assert right_condition in shipped
        assert right_price in shipped
        assert wrong_condition not in shipped
        assert wrong_price not in shipped
        assert _closed(shipped, foreign, umlauts=umlauts) == []
        if language == "de":
            assert "Ihr" in shipped
            assert german_is_clean(shipped)


def test_a_page_language_handoff_placeholder_hydrates_in_the_question_language() -> (
    None
):
    english = "Please write to our team."
    german = "Bitte schreiben Sie an unser Team."
    facts = TurnFacts()
    for fact_id, value in (
        ("handoff.sentence_en", english),
        ("handoff.sentence_de", german),
        ("handoff.sentence", german),
    ):
        facts.add(Fact(id=fact_id, value=value, source="handoff-team"))

    def generate(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        return (
            TurnOutput(
                language="en",
                blocks=[HandoffBlock(summary="{fact:handoff.sentence_de}")],
            ),
            facts,
        )

    result = run(_request(ENGLISH_QUESTION, "de"), generate)
    summary = result.output.blocks[0]
    assert isinstance(summary, HandoffBlock)
    assert summary.summary == english
    assert _closed(summary.summary, _GERMAN, umlauts=True) == []
    assert result.fallback is False

    def german_turn(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        return (
            TurnOutput(
                language="de",
                blocks=[HandoffBlock(summary="{fact:handoff.sentence_en}")],
            ),
            facts,
        )

    mirrored = run(_request(GERMAN_QUESTION, "en"), german_turn)
    mirrored_summary = mirrored.output.blocks[0]
    assert isinstance(mirrored_summary, HandoffBlock)
    assert mirrored_summary.summary == german
    assert _closed(mirrored_summary.summary, _ENGLISH, umlauts=False) == []
    assert "Sie" in mirrored_summary.summary


def test_the_login_sentence_follows_the_question_not_the_page() -> None:
    facts = collect("linker/inquiry-status", {"error": "login_required"}, "de")

    def exact(_request: TurnRequest, retry: str | None) -> tuple[TurnOutput, TurnFacts]:
        return _output("de", LOGIN_REQUIRED["de"]), facts

    def placeholder(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        return _output("de", LOGIN_PLACEHOLDER), facts

    for generate in (exact, placeholder):
        result = run(_request(ENGLISH_QUESTION, "de"), generate)
        block = result.output.blocks[0]
        assert isinstance(block, TextBlock)
        assert block.text == LOGIN_REQUIRED["en"]
        assert result.output.language == "en"
        assert result.fallback is False
        assert result.attempts == 1
        assert _closed(block.text, _GERMAN, umlauts=True) == []

    english_facts = collect("linker/inquiry-status", {"error": "login_required"}, "en")

    def german_login(
        _request: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        return _output("en", LOGIN_REQUIRED["en"]), english_facts

    mirrored = run(_request(GERMAN_QUESTION, "en"), german_login)
    mirrored_block = mirrored.output.blocks[0]
    assert isinstance(mirrored_block, TextBlock)
    assert mirrored_block.text == LOGIN_REQUIRED["de"]
    assert "Sie" in mirrored_block.text
    assert mirrored.fallback is False
    assert _closed(mirrored_block.text, _ENGLISH, umlauts=False) == []


def test_mixed_prose_is_reasked_once_and_a_second_miss_uses_the_template() -> None:
    mixed = "Diese Batterien work with the H2-10K-T3."
    reasons: list[str | None] = []

    def once(_request: TurnRequest, retry: str | None) -> tuple[TurnOutput, TurnFacts]:
        reasons.append(retry)
        text = mixed if retry is None else ENGLISH_ANSWER
        return _output("en", text), TurnFacts()

    repaired = run(_request(ENGLISH_QUESTION, "de"), once)
    assert reasons[1] is not None and reasons[1].startswith("answer in ")
    assert repaired.fallback is False
    assert repaired.output.blocks[0].text == ENGLISH_ANSWER  # type: ignore[union-attr]

    def twice(_request: TurnRequest, retry: str | None) -> tuple[TurnOutput, TurnFacts]:
        return _output("de", mixed), TurnFacts()

    fallen = run(_request(GERMAN_QUESTION, "en"), twice)
    assert fallen.fallback is True
    assert fallen.output.language == "de"
    shipped = fallen.output.blocks[0]
    assert isinstance(shipped, HandoffBlock)
    assert shipped.summary == DEGRADED["de"]
    assert mixed not in shipped.summary
    assert german_is_clean(shipped.summary)
    assert "Sie" in shipped.summary
    assert "Ihre" in shipped.summary


def test_339_language_cases_hold() -> None:
    """The #374 cases registered for the #339 regression corpus."""
    path = Path(__file__).resolve().parents[1] / "eval" / "language" / "cases.json"
    manifest = json.loads(path.read_text(encoding="utf-8"))
    assert manifest["issue"] == 374
    assert manifest["corpus"] == 339
    for case in manifest["cases"]:
        if "message" in case:
            assert answer_language(case["message"], case["locale"]) == case["expected"]
        if "answer" in case:
            failure = language_failure(
                _output(case["language"], case["answer"]), case["expected"]
            )
            assert (failure is not None) is case["fails"]
    assert HANDOFF_PLACEHOLDER == "{fact:handoff.sentence}"
    assert LOGIN_PLACEHOLDER == "{fact:inquiry.login}"


# Prod b12-de, b15-de and b47-de shipped the template after `answer in German`.
# cycle.run does not store the rejected draft, so that text is not the cause
# of those rows and these strings do not prove one. They lock the detector:
# a German answer stays German, "63 A" is the unit, and a clear English
# answer still fails a German check. The live turn's meta and answer are
# the evidence for the rows.
B12_DE = (
    "Der H2-10K-T3 hat laut Datenblatt **3 MPPT-Eingänge**. "
    "Pro MPP-Tracker sind dabei jeweils zwei Strings möglich."
)
B15_DE = (
    "### Mindestabstände\n\n"
    "Um den gesamten Batterieschrank herum muss für eine gute Luftzirkulation "
    "am Aufstellort ringsum freier Raum bleiben. Die Kurzanleitung nennt dafür "
    "Mindestabstände von 1500 mm, 400 mm, 500 mm, 1000 mm und 500 mm; welche "
    "Seite welchen Abstand braucht, zeigt die Abbildung im Dokument."
)
B47_PAGE = "Aus dem Netz 14,5 kVA (interner Bypass 63 A in dieser Spalte)."
B47_SHORT = "Interner Bypass: 14,5 kVA vom Netz."
B47_AMPERE = "Der interne Bypass beträgt 63 A."
B47_EN = (
    "On this page the internal bypass is the rating for the path that feeds "
    "your backed-up loads straight from the grid"
)


def test_the_real_german_answers_stay_german() -> None:
    """German prose stays German, including a bare ampere unit.

    A bare "63 A" is the unit, not the English article. A clear English
    answer still fails a German check. These strings are detector fixtures.
    They are not the rejected drafts of b12-de, b15-de or b47-de: those
    drafts were not stored.
    """
    for prose in (B12_DE, B15_DE, B47_PAGE, B47_SHORT, B47_AMPERE):
        assert clear_language(prose) == "de", prose
        assert language_failure(_output("de", prose), "de") is None

    assert clear_language("The H2-10K-T3 has 3 MPPTs.") == "en"
    assert clear_language(B47_EN) == "en"
    assert language_failure(_output("en", B47_EN), "de") is not None
    assert language_failure(_output("de", "The internal bypass is 14.5 kVA."), "de")
    assert clear_language("Show a datasheet.") == "en"


def test_im_and_ins_do_not_make_english_mixed() -> None:
    """`im` and `ins` are English words as well as German contractions."""
    looking = "Im looking for a battery"
    outs = "the ins and outs"
    assert clear_language(looking) == "en"
    assert clear_language(outs) == "en"
    assert answer_language(looking, "de") == "en"
    assert answer_language(outs, "de") == "en"


def test_typ_a_is_a_unit_not_the_english_article() -> None:
    """'Typ A' / 'type A' is the RCD characteristic (#396)."""
    german = "Der Fehlerstromschutzschalter Typ A ist erforderlich."
    short = "Schutzart IP65, Typ A."
    assert clear_language(german) == "de"
    assert language_failure(_output("de", german), "de") is None
    assert clear_language(short) is None
    assert clear_language("A type A breaker is required.") == "en"
    # A bold model code ending in -A is not the English article (#443).
    # Emphasis is not blanked, so the hyphen form has to be.
    named = (
        "**ATS1-T63-A** als Zubehör für die Netzanbindung. Die Karten zeigen den Stand."
    )
    assert clear_language(named) == "de"
    assert language_failure(_output("de", named), "de") is None
    assert clear_language("A battery is required.") == "en"


def test_a_german_address_does_not_flip_an_english_answer() -> None:
    """A street name is data (#404), not a vote for German."""
    prose = "The page prints Linker Technology GmbH, Hauptstraße 3, 39179 Barleben."
    assert clear_language(prose) == "en"
    assert language_failure(_output("en", prose), "en") is None
    quoted = 'The postal address is "Steinfeldstraße 3, 39179 Barleben".'
    assert clear_language(quoted) == "en"
    # A capitalised umlaut name inside English prose does not vote (#404).
    # Alone, the same shape is the German content word.
    assert clear_language("The page names Geschäftsführer Müller.") == "en"
    assert clear_language("Verfügbarkeit?") == "de"
    assert clear_language("Die Firma sitzt in der Hauptstraße.") == "de"


def test_a_long_german_quotation_does_not_flip_an_english_answer() -> None:
    """A quote has no character cap. Longer than 500 still does not vote (#396)."""
    quoted = ("die und der " * 50).strip()
    prose = f'The manual says "{quoted}". The battery is here.'
    assert len(quoted) > 500
    assert clear_language(prose) == "en"


def test_the_language_retry_refuses_the_page_and_the_documents() -> None:
    reason = language_failure(_output("en", ENGLISH_ANSWER), "de")
    assert reason is not None
    assert reason.startswith("answer in German")
    assert "follow the customer's last message" in reason
    assert "Do not follow the page text, the documents, or the tool results" in reason
    prompt = _user_prompt(_request(GERMAN_QUESTION, "en"), reason)
    assert "they do not choose the answer" in prompt
    assert "Rewrite the whole answer in that language." in prompt

    english, german = instructions("en"), instructions("de")
    assert "They do not choose the answer." in english
    assert "Sie bestimmen die Antwortsprache nicht." in german
    assert "Never invent a ref" in english
    assert "Erfinden Sie keine Referenz" in german
    # b10: search-products with the battery model as the inverter text returned
    # no products (live turns 179 and 180), so the released partners never
    # entered the turn. The family-word search is what puts them there.
    assert "family word" in english
    assert "Familienwort" in german
    assert "do not call search-knowledge in its place" in english
    assert "search-knowledge nicht an ihrer Stelle" in german
    assert "{fact:compat.condition.N}" in english
    assert "{fact:compat.condition.N}" in german
    assert "show the products this turn's tools returned as cards" not in english
    assert (
        "zeigen Sie die Produkte, die die Werkzeuge dieser Runde geliefert haben, als Karten"
        not in german
    )
    assert "Cite only a ref that appears in this turn's tool results." in _user_prompt(
        _request(ENGLISH_QUESTION, "en"), None
    )


def test_a_hyphenated_menu_name_does_not_vote_english() -> None:
    """`Time-of-use` is one menu name. `of the battery` still votes (#443)."""
    plain = (
        "Öffnen Sie Time-of-use export limitation settings und speichern Sie mit SAVE."
    )
    bold = (
        "Der H2 hat **Time-of-use export limitation settings**. "
        "Speichern Sie die Einstellung mit SAVE."
    )
    assert clear_language(plain) == "de"
    assert clear_language(bold) == "de"
    assert language_failure(_output("de", plain), "de") is None
    assert language_failure(_output("de", bold), "de") is None
    mixed = "Die Batterie of the battery ist nicht gemeint."
    assert clear_language(mixed) is None
    assert language_failure(_output("de", mixed), "de") is not None
    assert language_failure(
        _output("de", "Diese Batterien work with the H2-10K-T3."), "de"
    )
    bold_english = "**Please select the type and save the setting.**"
    assert language_failure(_output("de", bold_english), "de") is not None
    assert (
        language_failure(
            _output("de", "__Please select the type and save the setting.__"), "de"
        )
        is not None
    )
    assert (
        language_failure(_output("de", f"{bold_english} Speichern Sie."), "de")
        is not None
    )
    # A capitalised German closed-class word still votes (#443).
    assert clear_language("Für the battery works.") is None
    assert language_failure(_output("en", "Für the battery works."), "en") is not None


def test_a_hyphen_does_not_hide_a_content_word_or_a_german_closed_class_word() -> None:
    """`of` in a menu name does not vote. `price`, `battery`, and `Für` do (#443)."""
    assert _HYPHEN_SKIP <= _ENGLISH
    assert _HYPHEN_SKIP.isdisjoint(
        {
            "price",
            "prices",
            "battery",
            "batteries",
            "datasheet",
            "availability",
            "work",
            "works",
        }
    )
    price = "Öffnen Sie price-list und speichern Sie die Einstellung."
    battery = "Öffnen Sie the-battery und speichern Sie die Einstellung."
    fuer = "Export-Für the battery works."
    assert clear_language(price) is None
    assert clear_language(battery) is None
    assert clear_language(fuer) is None
    assert language_failure(_output("de", price), "de") is not None
    assert language_failure(_output("de", battery), "de") is not None
    assert language_failure(_output("en", fuer), "en") is not None
    # The same join on an en dash or an em dash.
    assert (
        language_failure(
            _output("de", "Öffnen Sie price–list und speichern Sie die Einstellung."),
            "de",
        )
        is not None
    )
    assert (
        language_failure(_output("en", "Export—Für the battery works."), "en")
        is not None
    )
    # The named menu is still one label. An unhyphenated content word still votes.
    menu = (
        "Öffnen Sie Time-of-use export limitation settings und speichern Sie mit SAVE."
    )
    assert language_failure(_output("de", menu), "de") is None
    assert (
        language_failure(
            _output("de", "Öffnen Sie price list und speichern Sie die Einstellung."),
            "de",
        )
        is not None
    )


def test_a_copied_menu_label_does_not_vote_when_the_chunk_has_it() -> None:
    """A short phrase from the cited chunk is the document's, not the answer's."""
    prose = "Öffnen Sie Please select the type und speichern Sie die Einstellung."
    cited = "Export Limitation Settings. Please select the type. Total Power."
    assert language_failure(_output("de", prose), "de", cited) is None
    assert language_failure(_output("de", prose), "de") is not None
    assert language_failure(_output("de", prose), "de", "Exportlimit") is not None
    english = "Please select the type and save the setting."
    assert language_failure(_output("en", english), "de", cited) is not None
    assert language_failure(_output("de", english), "de", cited) is not None
    # One closed-class word plus one content word is not a menu label.
    bigram = "Speichern Sie the Einstellung."
    assert language_failure(_output("de", bigram), "de", "the Einstellung") is not None
    # One window, not the union. A copied paragraph still votes.
    paragraph = (
        "Öffnen Sie Please select the type and save the setting now before you "
        "continue with the battery und speichern Sie die Einstellung."
    )
    copied = (
        "Please select the type and save the setting now before you continue "
        "with the battery."
    )
    assert language_failure(_output("de", paragraph), "de", copied) is not None


def test_a_dotted_abbreviation_does_not_vote_english() -> None:
    """A pasted German parts list stays German (S.A.J.'s A is not a word)."""
    pasted = "\n".join(
        [
            "Produkt;Menge",
            "1 x S.A.J. H2-12K-T3",
            "3 Stück GoodWe GW10K-ETA-G20",
            "2 x SMA Sunny Boy 5.0",
        ]
    )
    assert answer_language(pasted, "de_DE_formal") == "de"
    # English prose asking about the dotted model still answers English.
    assert answer_language("Is the S.A.J. H2-12K-T3 available?", "de_DE_formal") == "en"
