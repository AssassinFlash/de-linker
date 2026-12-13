"""Select the roof explanation or open the configurator with the customer's figures."""

from __future__ import annotations

import re
from collections.abc import Sequence

from linker_genie.fixed_answers import ROOF
from linker_genie.lexicon import Match, normalize
from linker_genie.prefill import stated_size_hint
from linker_genie.routing.backup import BACKUP_HINT, Backup
from linker_genie.routing.catalog_criteria import SIZE_WORD
from linker_genie.routing.contract import Call, Route
from linker_genie.routing.question import Question

# Roof-step questions (#497). Each entry is (marker, source stem): the marker is
# `lexicon.normalize(source)`, so spaces, case and punctuation do not matter and
# the stem stops before the inflection ("Dach weglass" covers weglasse and
# weglassen). Sources: the step's name in the site copy (#12), the ticket's two
# questions and their natural variants, and the engine's "without a roof plane"
# sentence (#479 C57). `test_every_roof_marker_is_its_sources_normalized_form`
# holds the generation rule.
_ROOF_STEP_NAMES = (
    ("roofdetail", "Roof detail"),
    ("roofstep", "Roof step"),
    ("dachdetail", "Dachdetail"),
    ("dachschritt", "Dachschritt"),
)
_ROOF_STEP_SKIPS = (
    ("skiptheroof", "skip the roof"),
    ("skiproof", "skip roof"),
    ("withouttheroof", "without the roof"),
    ("withoutaroof", "without a roof"),
    ("leavetheroofout", "leave the roof out"),
    ("leaveouttheroof", "leave out the roof"),
    ("ignoretheroof", "ignore the roof"),
    ("dontusetheroof", "don't use the roof"),
    ("donotusetheroof", "do not use the roof"),
    ("notusetheroof", "not use the roof"),
    ("dontdrawtheroof", "don't draw the roof"),
    ("fillintheroof", "fill in the roof"),
    ("dontprovidetheroof", "don't provide the roof"),
    ("roofoptional", "roof optional"),
    ("roofmatter", "roof matter"),
    ("dachweglass", "Dach weglass"),
    ("dachauslass", "Dach auslass"),
    ("dachignorier", "Dach ignorier"),
    ("dachflächeaufnehm", "Dachfläche aufnehm"),
    ("dachflaecheaufnehm", "Dachflaeche aufnehm"),
    ("dachnichtaufnehm", "Dach nicht aufnehm"),
    ("dacheinzeich", "Dach einzeich"),
    ("dachnichtangeb", "Dach nicht angeb"),
    ("dachnichtausfüll", "Dach nicht ausfüll"),
    ("dachnichtausfuell", "Dach nicht ausfuell"),
    ("dachflächenichtausfüll", "Dachfläche nicht ausfüll"),
    ("dachflaechenichtausfuell", "Dachflaeche nicht ausfuell"),
    ("dachüberspring", "Dach überspring"),
    ("dachueberspring", "Dach ueberspring"),
    ("ohnedach", "ohne Dach"),
    ("ohnedasdach", "ohne das Dach"),
    ("keinedach", "keine Dach"),
    ("keindach", "kein Dach"),
    ("dachfehlt", "Dach fehlt"),
    ("dachflächefehlt", "Dachfläche fehlt"),
    ("dachflaechefehlt", "Dachflaeche fehlt"),
)
# Roof components that are not the step: "ohne Dachmontage" and "ohne
# Dachdurchdringung" are planning constraints, "keine Dachneigung" a property of
# the building. An absence marker does not fire when one of these is named.
_ROOF_COMPONENTS = (
    ("dachmontage", "Dachmontage"),
    ("dachdurchdring", "Dachdurchdring"),
    ("dachneigung", "Dachneigung"),
    ("dachfenster", "Dachfenster"),
    ("dachrinne", "Dachrinne"),
    ("dachhaube", "Dachhaube"),
    ("dachdämm", "Dachdämm"),
    ("dachdaemm", "Dachdaemm"),
    ("dachbefestig", "Dachbefestig"),
    ("dachhaken", "Dachhaken"),
    ("dachziegel", "Dachziegel"),
    ("dachaufbau", "Dachaufbau"),
    ("dachanlage", "Dachanlage"),
    ("dachabstand", "Dachabstand"),
)


def roof_step(
    message: str,
    matches: Sequence[Match],
    intent: str | None,
    lang: str,
    reasons: list[str],
) -> Route | None:
    """The Roof detail step's role and the cost of skipping it (#497).

    Matched on `lexicon.normalize`. The step's own name answers even when Jev
    reads the question as sizing: the acceptance questions name the step. A
    skipping phrase is weaker, and a route that already has evidence keeps it:
    a named product word, a stated or asked kWp/kWh size or module count, or a
    confident company reading wins over the sentence. A named roof component
    ("ohne Dachmontage", "keine Dachneigung") is not the step, so the absence
    words do not fire on it. The sentence is signed in `fixed_answers.ROOF`;
    size-hint supplies the configurator URL with no fields. No model runs.
    """
    compact = normalize(message)
    if any(match.kind in ("brand", "series", "model") for match in matches):
        return None
    marker = next((item for item, _ in _ROOF_STEP_NAMES if item in compact), None)
    if marker is None:
        if any(item in compact for item, _ in _ROOF_COMPONENTS):
            return None
        if intent == "company_logistics_service":
            return None
        if SIZE_WORD.search(message):
            return None
        marker = next((item for item, _ in _ROOF_STEP_SKIPS if item in compact), None)
        if marker is None:
            return None
    language = "de" if lang == "de" else "en"
    return Route(
        "roof",
        (Call("linker/size-hint", {}),),
        action="open_configurator",
        no_cards=True,
        no_handoff=True,
        answer=ROOF[language],
        reasons=(*reasons, f"roof step: {marker}"),
    )


def sizing_route(q: Question, backup: Backup) -> Route | None:
    if q.intent == "sizing" or (
        backup.calls
        and SIZE_WORD.search(q.message)
        and re.search(
            r"\b(?:siz(?:e|ing)|dimensionier\w*|ausleg\w*)\b", q.message, re.I
        )
    ):
        return Route(
            "sizing",
            (
                # This dict is the only size-hint derivation. The route log
                # stores it, and understand sends the same object (#365).
                Call(
                    "linker/size-hint",
                    stated_size_hint((*q.earlier, q.message)),
                ),
                *backup.pair,
                *backup.calls,
            ),
            action="open_configurator",
            no_cards=True,
            no_handoff=True,
            hint=(
                "This is a sizing question. The Solution Configurator sizes the "
                "system from the customer's PV and consumption: say so in one or "
                "two sentences and add the open_configurator action (the service "
                "fills its URL from pv_kwp, annual_load_kwh, phase, backup and "
                "plz the customer stated in the conversation, and leaves out "
                "every field they did not state). No product cards. Call "
                "size-hint with an empty object."
            )
            + (" " + BACKUP_HINT if backup.calls else ""),
            reasons=q.reasons,
        )
    return None
