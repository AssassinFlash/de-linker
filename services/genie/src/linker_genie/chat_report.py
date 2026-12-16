"""Project only the requested display fields from a signed saved project into chat."""

from __future__ import annotations

import re
from typing import Any
from urllib.parse import parse_qs, urlsplit

from linker_genie import planning
from linker_genie.chat_cards import public_url
from linker_genie.schema import Locale, PageContext

type Json = dict[str, Any]

_BATTERY = re.compile(
    r"\b(?:batter(?:y|ies)|\w*batterie\w*|storage|"
    r"\w*speicher(?:s|bedarf|größe|groesse|kapazit(?:ät|aet)(?:en)?|system(?:e|en|s)?|lösung(?:en)?|modul(?:e|en)?)?)\b",
    re.I,
)
_LOAD = re.compile(r"annual (?:load|consumption)|jahres(?:strom)?verbrauch", re.I)
_PANELS = re.compile(r"\b(?:panels?|(?:pv|solar)[ -]?modul\w*)\b", re.I)
_EQUIPMENT = re.compile(
    r"\b(?:inverters?|wechselrichter\w*|(?:pv|solar)[ -]?modul\w*|panels?|modules?|modulen)\b",
    re.I,
)
_LIST = re.compile(
    r"\b(?:boms?|bills?[ -]of[ -]materials?|material[ -]?lists?|parts?[ -]lists?|"
    r"st(?:ü|ue)cklisten?|materiallisten?)\b",
    re.I,
)
_PV_CAPACITY = re.compile(r"kWp|PV[ -]?(?:capacity|leistung)", re.I)
_SYSTEM_PREFIX = r"\bsystem(?:s|e)?(?=\b|[0-9])\s*(?:[-–]\s*)?"
_NUMBER_WORD = r"(?:no|nr|number|nummer)(?=\b|[0-9])"
_NUMBER_MARKER = rf"(?:#|{_NUMBER_WORD}\.?:?)\s*"
_NUMBER = rf"(?:{_NUMBER_MARKER})?[1-9][0-9]*(?!\w|[.-][0-9])"
_JOIN = r"\s*(?:,|and|und|&)\s*"
_SYSTEM = re.compile(rf"{_SYSTEM_PREFIX}{_NUMBER}(?:{_JOIN}{_NUMBER})*", re.I)
# Singular compact aliases such as SystemB are unknown. The plain plural
# nouns 'systems' and 'Systeme' are not references to a particular system.
# After an explicit system, a new clause can ask for a "number of"
# items or mention "no PV". Do not treat those words as a new label.
_UNKNOWN_SYSTEM = re.compile(
    rf"\bsystem(?![se]\b)[a-z][0-9]*\b"
    rf"|{_SYSTEM_PREFIX}(?:{_NUMBER_MARKER}|[a-z][0-9]*\b|[0-9])"
    rf"|<system>{_JOIN}(?!number\s+of\b|no\s+pv\b)(?:{_NUMBER_MARKER}|[0-9])",
    re.I,
)


def _quantity(value: str, unit: str, *, german: bool, target_de: bool) -> str | None:
    """Keep the exact digits from the report. Never guess malformed separators."""
    shown, _, suffix = value.partition(" ")
    if suffix != unit:
        return None
    group, decimal = (r"\.", ",") if german else (",", r"\.")
    whole = rf"(?:0|[1-9][0-9]*|[1-9][0-9]{{0,2}}(?:{group}[0-9]{{3}})+)"
    if not re.fullmatch(rf"{whole}(?:{decimal}[0-9]+)?", shown):
        return None
    if german != target_de:
        shown = shown.translate(str.maketrans(".,", ",."))
    return f"{shown} {unit}"


def _battery_lines(
    rows: list[Json], items: list[Json], expected: int, german: bool, target_de: bool
) -> dict[str, str | None]:
    """An anonymous system number must identify exactly one pending battery row.

    Keep the recorded document's language separate from the reader's language.
    Only a numeric energy requirement from that same system can cross to chat.
    """
    product = "Produkt" if german else "Product"
    suffix = "Batterie" if german else "Battery"
    scope = "Lieferumfang" if german else "Supply scope"
    quantity = "Menge" if german else "Quantity"
    requirement = (
        "Erforderliche nutzbare Speicherkapazität"
        if german
        else "Required usable storage"
    )
    pending = (
        "Bestätigen Sie die Batteriekompatibilität und Stückzahl."
        if german
        else "Confirm battery compatibility and quantity."
    )
    fields: dict[str, list[Any]] = {}
    for row in rows:
        key = row.get("label")
        if isinstance(key, str):
            fields.setdefault(key, []).append(row.get("value"))
    result: dict[str, str | None] = {}
    for item in items:
        if item.get(scope) != pending:
            continue
        name = item.get(product)
        match = (
            re.fullmatch(rf"System ([1-9][0-9]*) · {suffix}", name)
            if isinstance(name, str)
            else None
        )
        if (
            item.get(quantity)
            != ("Menge zu bestätigen" if german else "Quantity to confirm")
            or item.get("Referenz" if german else "Reference") != ""
        ):
            return {}
        # Single-system reports may not have an alias. Never invent one or
        # borrow the first unit's energy requirement in that case.
        if expected == 1 and name == suffix and "" not in result:
            result[""] = None
            continue
        if not match or match[1] in result:
            return {}
        number = match[1]
        values = fields.get(f"System {number}: {requirement}", [])
        result[number] = (
            _quantity(values[0], "kWh", german=german, target_de=target_de)
            if len(values) == 1 and isinstance(values[0], str)
            else None
        )
    return result if len(result) == expected else {}


def _material_answer(
    raw: Json, page: PageContext, lang: Locale, wanted: set[str], *, battery: bool
) -> str | None:
    """Use only the exact report already verified by planning.view."""
    de = lang == "de"
    if len(raw["runs"]) != 1:
        return None
    run = raw["runs"][0]
    materials = run.get("materials")
    rows = run.get("rows")
    if (
        run.get("kind") != "planning_report_v1"
        or run.get("state") != "succeeded"
        or run.get("revision") != page.planning_revision
        or run.get("is_current") is not True
        or run.get("matches_view_revision") is not True
        or run.get("details_available") is not True
        or run.get("truncated")
        or not isinstance(materials, dict)
        or materials.get("model") != "project_materials_v3"
        or not isinstance(rows, list)
        or not all(isinstance(r, dict) for r in rows)
    ):
        return None
    german = raw.get("locale") == "de"
    # Reports with PV design inputs or retained packages split the equipment
    # and site tables. Select the same frozen rows in either layout.
    labels = (
        (
            "Vorläufige Stückliste",
            "Geräte von Linker",
            "Materialien für Standort und Montage",
        )
        if german
        else (
            "Provisional bill of materials",
            "Equipment from Linker",
            "Site and installation materials",
        )
    )
    items = [
        r["value"]
        for r in rows
        if r.get("label") in labels and isinstance(r.get("value"), dict)
    ]
    if not items or (
        all(r.get("label") not in labels[1:] for r in rows)
        and len(items) != materials["line_count"]
    ):
        return None
    counts = materials["handling_counts"]
    unresolved = materials["unresolved_quantity_count"]
    pending = counts.get("pending_battery_selection", 0)
    if pending:
        if unresolved < pending:
            return None
        systems = _battery_lines(rows, items, pending, german, de)
        return _storage_answer(systems, wanted, de)
    if battery or wanted:
        return None
    return _list_summary(materials, de)


def _storage_answer(
    systems: dict[str, str | None], wanted: set[str], de: bool
) -> str | None:
    if not systems or not wanted.issubset(systems):
        return None
    lines = []
    for number, demand in systems.items():
        if not number or (wanted and number not in wanted):
            continue
        if demand:
            lines.append(
                f"Für System {number} ist ein Bedarf von {demand} nutzbarer Speicherkapazität angegeben."
                if de
                else f"Your saved report lists a usable storage requirement of {demand} for System {number}."
            )
        else:
            lines.append(
                f"Für System {number} ist die Batterieauswahl offen."
                if de
                else f"Battery selection is pending for System {number}."
            )
    lines.append(
        "Batteriemodell, Kompatibilität und Stückzahl müssen noch bestätigt werden."
        if de
        else "Battery model, compatibility and quantity still need confirmation."
    )
    return " ".join(lines)


def _list_summary(materials: Json, de: bool) -> str:
    counts = materials["handling_counts"]
    unresolved = materials["unresolved_quantity_count"]
    count = materials["line_count"]
    if count == 1:
        lines = [
            "Die vorläufige Stückliste enthält eine Position."
            if de
            else "The provisional bill of materials has one row."
        ]
    else:
        lines = [
            f"Die vorläufige Stückliste enthält {count} Positionen."
            if de
            else f"The provisional bill of materials has {count} rows."
        ]
    if counts.get("customer_equipment_retained"):
        lines.append(
            "Vorhandenes Gerät bleibt in der Anlage."
            if de
            else "Existing equipment is marked as retained on site."
        )
    if unresolved == 1:
        lines.append(
            "Die Menge für eine Position ist noch zu bestätigen."
            if de
            else "Please confirm the quantity for one item."
        )
    elif unresolved:
        lines.append(
            f"Offene Mengenangaben für {unresolved} Positionen sind noch zu bestätigen."
            if de
            else f"Please confirm the quantities for {unresolved} unresolved rows."
        )
    return " ".join(lines)


def _workspace_url(value: Any, page: PageContext) -> str:
    """Use the signed site's localized link only for the selected project and runs."""
    url = public_url(value)
    query = parse_qs(urlsplit(url).query, keep_blank_values=True)
    runs = page.planning_run_ids or []
    if (
        query.get("project") != [page.planning_project_id]
        or query.get("run", []) != (runs if len(runs) == 1 else [])
        or query.get("compare", []) != ([",".join(runs)] if len(runs) == 2 else [])
    ):
        return ""
    return url


def report_card(
    raw: Json | None, page: PageContext, lang: Locale, question: str
) -> Json:
    """Project the answer and its return link from the same verified snapshot."""
    if (
        not isinstance(raw, dict)
        or not isinstance(raw.get("runs"), list)
        or not all(isinstance(r, dict) for r in raw["runs"])
    ):
        raw = None
    saved = planning.view(raw, page)
    if not raw or saved.get("status") != "available" or page.planning_unsaved:
        return {
            "url": "",
            "summary": (
                "Bitte öffnen Sie das gespeicherte Projekt erneut."
                if lang == "de"
                else "Please reopen the saved project so I can read the selected report."
            ),
        }
    return {
        "url": _workspace_url(saved.get("workspace_url"), page),
        "summary": _report_summary(raw, page, lang, question, saved["truncated"]),
    }


def _report_summary(
    raw: Json, page: PageContext, lang: Locale, question: str, truncated: bool
) -> str:
    de = lang == "de"
    storage = bool(_BATTERY.search(question))
    wanted: set[str] = set()

    def select(match: re.Match[str]) -> str:
        wanted.update(re.findall("[0-9]+", match.group()))
        return "<system>"

    normalized = _SYSTEM.sub(select, question)
    numbered = bool(wanted)
    quantity = bool(
        re.search(
            r"quantity|how many|wie viele|stückzahl|anzahl|count|number of",
            question,
            re.I,
        )
    )
    load = bool(_LOAD.search(question))
    equipment = bool(_EQUIPMENT.search(question))
    # A bare pending quantity can be resolved only from the selected material
    # rows. An arbitrary "how many" question does not identify a battery.
    bare_amount = numbered and bool(
        re.fullmatch(
            r"\s*(?:welche stückzahl ist für|stückzahl für|what quantity is planned for|quantity for)"
            r"\s+<system>(?: vorgesehen)?\s*\??\s*",
            normalized,
            re.I,
        )
    )
    battery = storage or bare_amount
    unavailable = (
        "Die angefragten Gerätedaten kann ich für diese Auswahl nicht bestätigen."
        if de
        else "I couldn’t verify the requested equipment details for this selection."
    )
    # A malformed or unresolved selector must not fall through to a
    # project-wide count, even if another selector in the question is valid.
    if _UNKNOWN_SYSTEM.search(normalized):
        return unavailable
    if not battery and (
        numbered
        or (
            quantity
            and re.search(r"\b(?:inverters?|wechselrichter\w*)\b", question, re.I)
        )
    ):
        return unavailable
    listing = bool(_LIST.search(question))
    if (
        not battery
        and (listing or re.search("material", question, re.I))
        and planning.is_material_report(raw, page)
    ):
        return planning.material_answer(raw, page, lang)
    materials = None
    if battery or listing:
        if not truncated:
            materials = _material_answer(raw, page, lang, wanted, battery=battery)
        if not materials:
            return (
                "Bitte öffnen Sie den gespeicherten Bericht. Ich kann die angefragten Angaben zur Stückliste nicht bestätigen."
                if de
                else "Please open the saved report. I couldn’t verify the requested material details."
            )
    # All other equipment fields, including the rating and fallback totals,
    # are project-wide. Do not use them for a numbered system.
    if numbered:
        scoped = [materials] if materials else []
        if equipment or _PV_CAPACITY.search(question):
            scoped.append(unavailable)
        if load and (annual := _annual_load(raw, de)):
            scoped.append(annual)
        return " ".join(scoped) or unavailable
    output = [materials] if materials else []
    if re.search(
        r"protection|schutz", question, re.I
    ) and planning.is_protection_report(raw, page):
        output.append(planning.protection_answer(raw, page, lang))
        if not materials:
            return output[0]
    # A battery question can also explicitly ask for panels or annual load.
    # "How many battery modules?" alone must never pick a PV count.
    panels = (not materials and (not load or equipment)) or bool(
        _PANELS.search(question)
    )
    count = planning.saved_panel_count(raw, page) if panels else None
    if count is not None and quantity:
        output.append(planning.panel_count_answer(count, lang))
        if not materials:
            return output[0]
    elif panels and re.search(r"panel|modul|watt|Wp\b", question, re.I):
        rating = planning.saved_panel_rating_answer(raw, page, lang)
        if rating:
            output.append(rating)
    if count is not None and not output:
        output.append(planning.panel_count_answer(count, lang))
    output.extend(
        _project_figures(raw, page, de, question, focused=bool(materials) or load)
    )
    return " ".join(output) or (
        "Die ausgewählten Werte sind im gespeicherten Projekt nicht angegeben."
        if de
        else "I couldn’t verify these figures in the saved project."
    )


def _annual_load(raw: Json, de: bool) -> str | None:
    """Annual use belongs to the whole project, never to a single system."""
    loads = {
        value
        for row in raw.get("rows") or []
        if isinstance(row, dict) and row.get("label") == "annual_load.kwh"
        if (
            value := _quantity(
                str(row.get("value", "")).strip(),
                "kWh",
                german=raw.get("locale") == "de",
                target_de=de,
            )
        )
    }
    if len(loads) != 1:
        return None
    load = next(iter(loads))
    return (
        f"Für das gesamte Projekt haben Sie einen Jahresverbrauch von {load} angegeben."
        if de
        else f"For the whole project, you entered an annual consumption of {load}."
    )


def _project_figures(
    raw: Json, page: PageContext, de: bool, question: str, *, focused: bool
) -> list[str]:
    pv_requested = not focused or _PV_CAPACITY.search(question)
    load_requested = not focused or _LOAD.search(question)
    if not pv_requested and not load_requested:
        return []
    output = []
    peaks: set[str] = set()
    # Legacy display rows without a language tag used the English format.
    german = raw.get("locale") == "de"
    for owner in (raw, *raw["runs"]):
        if owner is not raw and (
            owner.get("state") != "succeeded"
            or owner.get("revision") != page.planning_revision
        ):
            continue
        for row in owner.get("rows") or []:
            if not isinstance(row, dict):
                continue
            label = str(row.get("label", ""))
            value = str(row.get("value", "")).strip()
            # Only the saved array input represents peak power in this field.
            if owner is raw and label == "equipment_setup.pv_dc_kw":
                if dc := _quantity(value, "kW", german=german, target_de=de):
                    peaks.add(dc + "p")
            if label.split(".")[-1] in {
                "peak_power_kwp",
                "pv_kwp",
                "capacity_kwp",
                "system_kwp",
                "pv_capacity_kwp",
            }:
                if peak := _quantity(value, "kWp", german=german, target_de=de):
                    peaks.add(peak)
    # Never add together array figures or guess which of two conflicting values is the total.
    if len(peaks) == 1 and pv_requested:
        pv = next(iter(peaks))
        output.append(
            f"Die gespeicherte PV-Leistung beträgt {pv}."
            if de
            else f"The saved PV capacity is {pv}."
        )
    if load_requested and (annual := _annual_load(raw, de)):
        output.append(annual)
    return output
