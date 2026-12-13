"""Approved answer fragments shared by planning, rendering and evidence checks."""

from __future__ import annotations

# R7 unsigned-out (docs/acceptance/protocol.md §5): a guest who asks where
# the Proforma stands is asked to log in. The sentence is the service's,
# not the model's, so a German turn cannot drift into the team mailbox
# sentence (PR #96 pending-main, measured 2026-10-11). Functional UI text.
# Wording: docs/acceptance/2026-10-13/genie-facts-protocol/copy-review.md.
# The prompts and the per-turn reminder name the placeholder. The service
# fills it from this dict in the answer language (cycle.align_login,
# hydrate._render_fact). Grounding also accepts either exact sentence.
LOGIN_REQUIRED = {
    "en": "Please log in to your account to view this inquiry.",
    "de": "Bitte melden Sie sich in Ihrem Konto an, um diese Anfrage anzuzeigen.",
}
LOGIN_PLACEHOLDER = "{fact:inquiry.login}"

# Fixed sentences for the scripted route (#440). Each restates only the
# reference of its baseline row: no owner date, no mailbox address, no reply
# promise, no question mark. EN is settled first; DE is written on its own.
# The German open sentence points at the inquiry form and restates the guest
# fields. It does not say "Preise" (the remit says the answer text never
# states a price) and it does not say "nur", which would deny the reference's
# price half. It also leaves out the account and list clause: a live cascade
# read that clause as an account process outside the remit, while still
# scoring the form facts as supported. The record is
# docs/acceptance/2026-10-20/440/copy-review.md.
SCRIPTED = {
    "open": {
        "en": (
            "Inquiries are open to everyone. A guest fills in an email, a name "
            "and an optional company on the inquiry form. An account is only "
            "needed to see prices and the inquiry list."
        ),
        "de": (
            "Eine Anfrage stellen Sie über das Anfrageformular. Ein Gast gibt "
            "dort E-Mail, Name und optional die Firma an."
        ),
    },
    "remit": {
        "en": (
            "Product selection is what I can do: finding products, "
            "compatibility, documents and a battery size through the Solution "
            "Configurator. Planning the whole project, installation and "
            "company services go to the team mailbox."
        ),
        "de": (
            "Die Produktauswahl ist meine Aufgabe: Produkte finden, "
            "Kompatibilität, Dokumente und die Speichergröße im "
            "Lösungskonfigurator. Gesamtplanung, Montage und "
            "Unternehmensdienstleistungen gehen an das Teampostfach."
        ),
    },
    "weather": {
        # The capability clause uses the same words as TALK. A wording change
        # of that clause starts in TALK and has to be carried here.
        "en": (
            "I have no weather data. I can help with products, compatibility, "
            "documents and sizing."
        ),
        "de": (
            "Wetterdaten habe ich nicht. Ich unterstütze Sie bei Produkten, "
            "Kompatibilität, Dokumenten und der Auslegung."
        ),
    },
}
# The Roof detail step (#497): its role and the cost of skipping it. The role
# sentence is the site card's own copy (#12, docs/acceptance/2026-10-10/12/
# copy-review.md §3); the last sentence is the engine's limit.default_orientation
# verbatim (services/engine/src/linker_engine/texts.py, #479 C57). The step is
# optional, and without it the yield falls back to that orientation. EN is
# settled first; DE keeps the site's sentence and is written on its own. The
# service writes the whole turn, and the action's URL comes from size-hint.
ROOF = {
    "en": (
        "The Roof detail step adds the building's layout. It is optional and "
        "maps the roof surface and module placement. Without a roof plane, "
        "the yield assumes 35° tilt facing south (HTW Berlin calculator "
        "default)."
    ),
    "de": (
        "Der Schritt Dachdetails nimmt die Dachfläche auf. Er ist optional und "
        "zeichnet die Lage der Module ein. Ohne Dachfläche nimmt der Ertrag "
        "35° Neigung nach Süden an (Vorgabe des HTW-Rechners)."
    ),
}

# The recorded ESA battery question (#440). The model named the modules and
# then restated each power figure, which the number allowlist rejects. This
# sentence restates the released condition's two model codes and no bare
# figure, no page range. EN is settled first; DE is written on its own. The
# model still runs; finish() replaces its prose. The record is
# docs/acceptance/2026-10-20/440/copy-review.md.
ESA_BATTERY = {
    "en": (
        "The GoodWe ESA pairs with the GW5.1/8.3/6.0/9.0-BAT-D-G20 "
        "battery modules for the GW3K–10K-EHA-G20 power modules."
    ),
    "de": (
        "Zum GoodWe ESA passen die Batteriemodule "
        "GW5.1/8.3/6.0/9.0-BAT-D-G20 für die Leistungsmodule "
        "GW3K–10K-EHA-G20."
    ),
}

# Absence phrases the fallback writes. ground.py imports them, so rewording a
# sentence cannot leave the check matching the old words. EN keeps the #251
# range wording ("One line is not in our product range."). DE is written in
# Sie-form on its own. The record is
# docs/acceptance/2026-10-19/379/copy-review.md; the coordinator has not
# signed off. Dossier 2026-10-19 §1.1, §1.11 and §2 item 10: no competitor
# wording to copy.
NOT_IN_RANGE_EN = "not in our product range"
NOT_IN_RANGE_DE = "haben wir kein Produkt"
