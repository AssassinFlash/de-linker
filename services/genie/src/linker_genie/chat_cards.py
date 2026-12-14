"""Project authorized Woo rows into public, localized Genie cards."""

from __future__ import annotations

import math
from typing import Any
from urllib.parse import unquote, urljoin, urlsplit

from linker_genie.prefill import BACKUP_CHOICES
from linker_genie.publication import Snapshot
from linker_genie.schema import Locale
from linker_genie.site_config import environment

type Json = dict[str, Any]
ORIGIN = "https://de-linker.com"


def public_url(value: Any) -> str:
    """Only site links returned by current Woo or the permitted index."""
    if not isinstance(value, str) or not value or "\\" in value:
        return ""
    origin = environment().get("GENIE_CHAT_ORIGIN", ORIGIN)
    url = urljoin(origin, value)
    parsed = urlsplit(url)
    path = unquote(parsed.path).lower()
    if f"{parsed.scheme}://{parsed.netloc}" not in {origin, ORIGIN} or any(
        part in path
        for part in (
            "/commercial-energy-storage",
            "/de/gewerbespeicher-systeme",
            "/wp-admin",
            "/wp-json",
        )
    ):
        return ""
    return url


def visible_part(part: Json) -> bool:
    """The browser needs readable text or a populated card, even on a clean stream."""
    kind = part["type"]
    if kind == "text":
        return bool(part["text"].strip())
    output = part.get("output") or {}
    if kind == "tool-search_ci_products":
        return any(
            item.get("model") or item.get("title") for item in output.get("items", [])
        )
    if kind == "tool-compare_ci_products":
        return len(output.get("models", [])) >= 2 and bool(output.get("rows"))
    if kind == "tool-open_b2b_handoff_or_draft_inquiry":
        return output.get("kind") in ("handoff", "inquiry")
    summary = bool((output.get("summary") or "").strip())
    if kind == "tool-build_configurator_prefill":
        return summary or bool(public_url(output.get("url")))
    if kind == "tool-check_compatibility_and_docs":
        return summary or any(
            public_url(doc.get("page_url")) and doc.get("page", 0) > 0
            for doc in output.get("citations", [])
        )
    if kind == "tool-match_bom_or_nameplate":
        return summary or bool(output.get("unmatched") or output.get("items"))
    return False


def display_value(value: Any, lang: Locale) -> str:
    """Woo sends raw comparison values, including ranges and the unknown sentinel."""
    if isinstance(value, bool):
        if lang == "de":
            return "Ja" if value else "Nein"
        return "Yes" if value else "No"
    if isinstance(value, (int, float)) and math.isfinite(value):
        number = str(value).removesuffix(".0")
        return number.replace(".", ",") if lang == "de" else number
    if isinstance(value, dict) and all(
        type(value.get(k)) in (float, int) and math.isfinite(value[k])
        for k in ("min", "max")
    ):
        return "–".join(display_value(value[k], lang) for k in ("min", "max"))
    if isinstance(value, str) and value.strip().lower() not in {"", "unknown", "null"}:
        return value
    return "—"


def prefill_summary(fields: Json, lang: Locale) -> str:
    """Show the stated sizing inputs once. The button already names the configurator."""
    de = lang == "de"
    parts: list[str] = []
    for key, label, unit in (
        ("pv_kwp", "PV-Leistung" if de else "PV capacity", "kWp"),
        ("annual_load_kwh", "Jahresverbrauch" if de else "Annual consumption", "kWh"),
    ):
        if key in fields:
            parts.append(f"{label} {display_value(fields[key], lang)} {unit}")
    phase = fields.get("phase")
    if phase == 1:
        parts.append("Einphasig" if de else "Single-phase")
    elif phase == 3:
        parts.append("Dreiphasig" if de else "Three-phase")
    backup = fields.get("backup", "")
    if backup == "needed":
        # The same value also represents a generic request with no switch specified.
        parts.append("Ersatzstrom erforderlich" if de else "Backup required")
    elif backup in BACKUP_CHOICES[lang]:
        parts.append(BACKUP_CHOICES[lang][backup])
    if fields.get("plz"):
        parts.append(("PLZ " if de else "Postcode ") + fields["plz"])
    return " · ".join(parts)


def product_specs(facts: Json, lang: Locale) -> list[Json]:
    labels = [
        ("ac_power_kw", "AC-Leistung", "AC output", "kW"),
        ("usable_kwh", "Nutzbare Kapazität", "Usable capacity", "kWh"),
        ("nominal_kwh", "Nennkapazität", "Nominal capacity", "kWh"),
        ("pv_input_kw", "PV-Eingangsleistung", "PV input", "kW"),
        ("phase", "Phasen", "Phases", ""),
    ]
    return [
        {
            "label": de if lang == "de" else en,
            "value": f"{display_value(value, lang)} {unit}".rstrip(),
        }
        for key, de, en, unit in labels
        if type(value := facts.get(key)) in (int, float)
    ][:4]


_APPLICATIONS = {
    "commercial": ("Commercial", "Gewerbe"),
    "home": ("Residential", "Wohngebäude"),
}
_CLASSES = {
    "inverters": ("Inverters", "Wechselrichter"),
    "home-storage": ("Home storage", "Heimspeicher"),
    "battery-systems": ("Battery systems", "Batteriesysteme"),
    "all-in-one-systems": ("All-in-one systems", "All-in-One-Systeme"),
    "ems-monitoring": ("EMS and monitoring", "EMS und Überwachung"),
    "ev-chargers": ("EV chargers", "Ladestationen"),
    "accessories": ("Accessories", "Zubehör"),
}


def _value(field: str, value: Any, lang: Locale) -> str:
    if field in {"device_class", "application"}:
        glossary = _CLASSES if field == "device_class" else _APPLICATIONS
        label = glossary.get(value) if isinstance(value, str) else None
        return label[lang == "de"] if label else "—"
    return display_value(value, lang)


def comparison_table(
    result: Json,
    ids: list[int],
    permission: Snapshot,
    lang: Locale,
) -> Json:
    """Never substitute a partial comparison, shift values or collapse equal headers."""
    empty: Json = {"models": [], "rows": []}
    products = result.get("products") or []
    if len(products) != len(ids):
        return empty
    by_id = {row["product_id"]: row for row in products}
    if set(by_id) != set(ids):
        return empty
    models = []
    names = set()
    for pid in ids:
        row = by_id[pid]
        native = permission.products[permission.canonical(pid) or pid]
        model = (
            native.get("model") or row.get("model") or row.get("title") or ""
        ).strip()
        link = public_url(row.get("url"))
        if not model or model.casefold() in names or not link:
            return empty
        names.add(model.casefold())
        models.append(
            {
                "product_id": pid,
                "model": model,
                "brand": native.get("brand") or row.get("brand") or "",
                "canonical_url": link,
            }
        )
    rows = []
    for row in result.get("rows") or []:
        cells = row.get("values")
        if not row.get("label") or not isinstance(cells, dict):
            continue
        values = {
            entry["model"]: _value(
                row.get("field", ""), cells.get(str(entry["product_id"])), lang
            )
            for entry in models
        }
        if any(v != "—" for v in values.values()):
            rows.append({"parameter": row["label"], "values": values})
    return {"models": models, "rows": rows} if rows else empty
