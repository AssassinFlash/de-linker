"""Verified exclusion wording and shared coverage categories for manufacturer warranties."""

from __future__ import annotations

import re

EXCLUSIONS = {
    "Normal wear and tear. (including, without limitation, appearance loss that does not affect function)": "Normale Abnutzung, einschließlich optischer Beeinträchtigungen ohne Auswirkung auf die Funktion.",
    "Any defects that occur when the limited warranty period has expired (excluding additional agreements of warranty extension).": "Mängel nach Ablauf der eingeschränkten Garantiezeit, ausgenommen zusätzlich vereinbarte Garantieverlängerungen.",
    "Product installation MUST be performed by trained installers. If it's proven that the problem was caused by faulty installation, the faults or damages are NOT covered by GOODWE's limited warranty.": "Die Installation muss durch geschulte Installateure erfolgen. Mängel oder Schäden, die nachweislich durch eine fehlerhafte Installation verursacht wurden, sind ausgeschlossen.",
    "Failure or damages due to failure to observe the product manuals or related installation and maintenance requirements.": "Ausfälle oder Schäden durch Nichtbeachtung der Produkthandbücher oder der zugehörigen Installations- und Wartungsanforderungen.",
    "Disassembly, repair or modifications performed by a third-party company/person not authorized by GOODWE. Product modifications, design changes or part replacements not approved by GOODWE.": "Demontage, Reparatur oder Änderungen durch nicht von GoodWe autorisierte Dritte sowie Produkt- oder Konstruktionsänderungen und Teileersatz ohne Genehmigung von GoodWe.",
    "Faults or damage due to unforeseen circumstances, man-made factors, or examples of force majeure including but not limited to stormy weather, flooding, overvoltage, pests, inappropriate handling, misuse, neglect, fire, water, lightning or other acts of nature.": "Mängel oder Schäden durch unvorhergesehene Umstände, menschliche Einflüsse oder höhere Gewalt, etwa Unwetter, Überschwemmung, Überspannung, Schädlinge, unsachgemäße Handhabung, Fehlgebrauch, Vernachlässigung, Feuer, Wasser, Blitzschlag oder andere Naturereignisse.",
    "For the products equipped with the SPD module, when the lightening is beyond the SPD's protection range, it won't be able to protect the EV Charger and the GOODWE limited warranty does NOT cover the EV Charger or accessory damage caused by such lightening.": "Bei Produkten mit Überspannungsschutzmodul sind Schäden an der Ladestation oder am Zubehör durch Blitzschlag außerhalb des Schutzbereichs dieses Moduls ausgeschlossen.",
    "Vandalism, engraving, labels, irreversible marking or contamination or theft.": "Vandalismus, Gravuren, Etiketten, irreversible Markierungen, Verunreinigung oder Diebstahl.",
    "Usage which does not comply with the safety regulations (VDE, IEC, etc.).": "Eine Nutzung, die den Sicherheitsvorschriften nicht entspricht, etwa denen von VDE oder IEC.",
    "Faults or damage caused by other factors not related to product quality issues.": "Mängel oder Schäden durch andere Ursachen, die nicht mit der Produktqualität zusammenhängen.",
    "Any rust that appears on the device's enclosure caused by harsh environmental conditions. Faults or damage caused by exposure to sea coasts/saltwater or other aggressive atmospheres or environmental conditions without GOODWE's written confirmation/approval prior to the installation.": "Rost am Gerätegehäuse durch raue Umweltbedingungen. Mängel oder Schäden durch Küstennähe, Salzwasser oder andere aggressive Umgebungsbedingungen ohne vorherige schriftliche Bestätigung oder Genehmigung von GoodWe.",
    "Accidents and external influences.": "Unfälle und äußere Einflüsse.",
    "Product failure is not reported to GOODWE within one month of appearance.": "Ein Produktausfall, der GoodWe nicht innerhalb von {deadline} nach Auftreten gemeldet wird.",
}


def exclusion_category(text: str) -> str:
    """Recognize explicit, complete examples in the manufacturer's exceptions."""
    if re.search(r"\b(?:disassembly|demontage)\b", text, re.I):
        return "modification"
    if re.search(r"\b(?:force majeure|höhere Gewalt)\b", text, re.I):
        return "force_majeure"
    if re.search(
        r"inverter damage.+not compatible|wechselrichterschaden.+nicht.+kompatibel",
        text,
        re.I,
    ):
        return "battery_compatibility"
    if re.search(
        r"reported.+(?:one|1) month.+first|gemeldet.+(?:eines Monats|1 Monat).+Auftreten",
        text,
        re.I,
    ):
        return "reporting"
    return ""
