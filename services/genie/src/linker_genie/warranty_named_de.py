"""German customer wording for a verified English explicit-model warranty.

The mapping is used only after the complete original policy, scope, and the
individual source exclusion have been validated. A changed paragraph is not
translated by this module until its wording has been reviewed again.
"""

from __future__ import annotations

import re
from collections.abc import Sequence
from typing import Any

from linker_genie.warranty_exclusions import EXCLUSIONS, exclusion_category

_GEO = (
    "The GOODWE Limited warranty terms and conditions only apply for the devices which are originally "
    "purchased from channels authorized by GOODWE and installed in the destination defined within "
    "the European Union countries, Norway and Switzerland, unless there are specially stipulated "
    "warranty terms and conditions between GOODWE and the direct purchaser. For any units sold for "
    "installation in one country/region but installed in another country/region, the warranty will "
    "become invalid if GOODWE does not provide written confirmation/approval prior to the installation."
)
_COVERAGE = (
    "Unless a special/unique agreement exists between GOODWE and the customer, the GOODWE limited warranty "
    "covers only the cost of hardware material required to get the device functioning again."
)


def _body(note: Any) -> str:
    quote = getattr(note, "quote", "")
    return (
        quote.split(":", 1)[1].strip()
        if isinstance(quote, str) and ":" in quote
        else ""
    )


def _one_placeholder(value: str, chunk_id: str) -> str | None:
    pattern = r"\{fact:" + re.escape(chunk_id) + r"\.n[1-9]\d*\}"
    found = re.findall(pattern, value)
    return found[0] if len(found) == 1 else None


def german_named_answers(
    chunk_id: str,
    original: Sequence[str],
    notes: Sequence[Any],
    period_id: str,
) -> dict[str, str] | None:
    """Translate only the exact reviewed conditions and one original exclusion."""
    if (
        len(original) != 11
        or len(notes) != 11
        or not re.fullmatch(r"[1-9]\d*", period_id)
    ):
        return None
    source = [_body(note) for note in notes]
    if (
        source[0] != "6 months"
        or source[1] != "channels authorized by GOODWE"
        or source[2]
        != "starting from the earlier one of following two dates: The date on which the product was first installed. 6 months after the date of production."
        or source[3] != "sold and installed after November 2022"
        or source[4] != _GEO
        or source[5] != _COVERAGE
        or source[7] != "For Europe, excluding UK"
        or source[8]
        != "However, this limited warranty shall neither exclude nor limit any of your legal (statutory) rights under the applicable national laws."
        or source[9]
        != "In some countries/districts, end users may receive an additional warranty promise (should be at least equivalent to the manufacturer's warranty) which is provided by GOODWE's local distributor; should any claims arise in this respect, please direct them to the local distributor."
        or source[10]
        != "this GOODWE limited warranty statement may NOT be the latest version"
    ):
        return None
    translated = EXCLUSIONS.get(source[6])
    months = _one_placeholder(original[0], chunk_id)
    year = _one_placeholder(original[3], chunk_id)
    if translated is None or months is None or year is None:
        return None
    if "{deadline}" in translated:
        deadline = _one_placeholder(original[6], chunk_id)
        if deadline is None:
            return None
        translated = translated.replace("{deadline}", deadline)
    period = f"{{fact:{chunk_id}.n{period_id}}}"
    buyer = (
        "Voraussetzung ist der Kauf bei einem von GoodWe autorisierten Vertriebspartner und die "
        "Installation in der EU, Norwegen oder der Schweiz, sofern mit dem direkten Käufer "
        "keine besonderen Garantiebedingungen vereinbart wurden."
    )
    start = (
        "Die Garantie beginnt am Tag der ersten Installation oder "
        f"{months} nach dem Herstellungsdatum, je nachdem, welcher Zeitpunkt früher liegt."
    )
    geography = (
        "Diese Regelung gilt für Europa mit Ausnahme des Vereinigten Königreichs. "
        + buyer
        + " "
        "Wird ein Gerät in einem anderen Land oder Gebiet installiert als dem, für das "
        "es verkauft wurde, ist vor der Installation eine schriftliche Bestätigung oder "
        "Genehmigung von GoodWe erforderlich. Andernfalls erlischt die Garantie. "
        "Die gesetzlichen Rechte nach nationalem Recht bleiben unberührt. In manchen "
        "Ländern oder Gebieten kann der örtliche Vertriebspartner zusätzliche, mindestens "
        "gleichwertige Garantien anbieten. Ansprüche daraus richten Sie an diesen Partner. "
        "GoodWe weist darauf hin, dass inzwischen eine neuere Fassung vorliegen kann. "
        "Prüfen Sie die aktuelle Fassung auf der internationalen GoodWe-Website."
    )
    coverage = (
        "Sofern keine besondere Vereinbarung besteht, deckt die eingeschränkte Garantie "
        "nur die für die Wiederherstellung der Gerätefunktion erforderlichen Materialkosten. "
        "GoodWe nennt außerdem folgenden Ausschluss: " + translated
    )
    result = {
        "period": f"Die eingeschränkte Herstellergarantie gilt für {period}. {start}",
        "production": start,
        "overview": buyer,
        "start": start,
        "effective": f"Die Bedingungen gelten für Produkte, die nach November {year} verkauft und installiert wurden.",
        "geography": geography,
        "coverage": coverage,
    }
    category = exclusion_category(source[6])
    if source[6].startswith("Product failure is not reported to GOODWE"):
        category = "reporting"
    if category:
        result[category] = coverage
    result["general"] = "\n".join(
        result[key] for key in ("period", "effective", "geography", "coverage")
    )
    return result
