"""Report wording shared by its immutable screen model and PDF."""

from __future__ import annotations

from linker_engine.models import ReportRow

from .eu_connection_rules import CHECKS as EU_CHECK_IDS
from .report_text_certificates import CERTIFICATES
from .report_text_energy import ENERGY
from .report_text_equipment import CHECKS as CHECKS
from .report_text_equipment import EQUIPMENT
from .report_text_generation import GENERATION
from .report_text_grid import GRID
from .report_text_materials import MATERIALS
from .report_text_rules import RULES
from .report_text_wiring import WIRING

TEXT = {
    "planned_system": ("Planned system", "Geplantes System"),
    "scope_new_pv_storage": ("Solar and storage", "Photovoltaik und Speicher"),
    "scope_storage_addition": ("Storage for existing PV", "PV-Speicher nachrüsten"),
    "scope_pv_only": ("Solar", "Photovoltaik"),
    "scope_storage_only": ("Storage", "Speicher"),
    "title": ("Project planning report", "Projektplanungsbericht"),
    "subtitle": (
        "Saved project inputs and selected calculation results",
        "Gespeicherte Projekteingaben und ausgewählte Berechnungsergebnisse",
    ),
    "status": ("Assessment status", "Prüfstatus"),
    "scope": (
        "This report presents saved project inputs and the original results of the selected calculations. Country-specific requirements, electrical design and installation checks remain open. It does not approve the complete installation.",
        "Dieser Bericht enthält gespeicherte Projekteingaben und die ursprünglichen Ergebnisse der ausgewählten Berechnungen. Landesspezifische Anforderungen sowie die elektrische Auslegung und die Installation müssen noch geprüft werden. Der Bericht erteilt keine Freigabe für die Gesamtanlage.",
    ),
    "project": ("Project", "Projekt"),
    "project_id": ("Project reference", "Projektreferenz"),
    "revision": ("Input revision", "Eingabeversion"),
    "site": ("Site and project inputs", "Standort und Projekteingaben"),
    "location": ("Location", "Standort"),
    "country": ("Country", "Land"),
    "timezone": ("Time zone", "Zeitzone"),
    "note": ("Project note", "Projektnotiz"),
    "equipment": ("Equipment checks", "Prüfung der Geräteauswahl"),
    "satisfied": ("Checked requirements met", "Geprüfte Anforderungen erfüllt"),
    "violated": ("Requirements not met", "Anforderungen nicht erfüllt"),
    "unresolved": ("Further checks required", "Weitere Prüfung erforderlich"),
    "actual": ("Result", "Ergebnis"),
    "required": ("Requirement", "Anforderung"),
    "data_source": ("Data source", "Datenquelle"),
    "source": ("Source document", "Quelldokument"),
    "page": ("Page", "Seite"),
    "conditions": (
        "Components and manufacturer conditions",
        "Komponenten und Herstellervorgaben",
    ),
    "country_open": (
        "Country requirements are not assessed by the selected calculations.",
        "Landesspezifische Anforderungen werden in den ausgewählten Berechnungen nicht bewertet.",
    ),
    "quantity": ("Quantity", "Menge"),
    "inquiry_quantity": ("Requested quantity", "Anfragemenge"),
    "product": ("Product", "Produkt"),
    "model": ("Model", "Modell"),
    "reference": ("Reference", "Referenz"),
    "check": ("Check", "Prüfung"),
    "pv": ("PV generation scenario", "PV-Erzeugungsszenario"),
    "period": ("Calculation period (UTC)", "Berechnungszeitraum (UTC)"),
    "intervals": ("Calculated intervals", "Berechnete Intervalle"),
    "generation": ("PV generation", "PV-Erzeugung"),
    "generation_dc": ("PV generation (DC)", "PV-Erzeugung (DC)"),
    "curtailed_dc": ("PV curtailment (DC)", "PV-Abregelung (DC)"),
    "load": ("Simulated load demand", "Simulierter Strombedarf"),
    "import": ("Grid import", "Netzbezug"),
    "export": ("PV export", "PV-Einspeisung"),
    "curtailed": ("PV curtailment", "PV-Abregelung"),
    "unserved": ("Unserved simulated load", "Ungedeckter simulierter Strombedarf"),
    "autarky": (
        "Solar share of gross demand",
        "Solarer Deckungsanteil am Gesamtbedarf",
    ),
    "self_use": (
        "PV used or stored on site",
        "PV-Energie für Verbrauch und Speicherung vor Ort",
    ),
    "not_defined": (
        "Not defined for this calculation",
        "Für diese Berechnung nicht definiert",
    ),
    "basis": (
        "Saved calculation references",
        "Referenzen der gespeicherten Berechnungen",
    ),
    "run": ("Calculation reference", "Berechnungsreferenz"),
    "credits": (
        "Sources and methods are identified in this report.",
        "Quellen und Methoden sind in diesem Bericht angegeben.",
    ),
    **CERTIFICATES,
    **ENERGY,
    **EQUIPMENT,
    **GENERATION,
    **GRID,
    **MATERIALS,
    **RULES,
    **WIRING,
}

BUNDLED_RULE_COUNTRIES: frozenset[str] = frozenset(
    {"DE", "FR", "NL", "AT", "SE", *EU_CHECK_IDS}
)

COUNTRY_NAMES: dict[str, tuple[str, str]] = {
    "AD": ("Andorra", "Andorra"),
    "AL": ("Albania", "Albanien"),
    "AT": ("Austria", "Österreich"),
    "AX": ("Åland Islands", "Åland"),
    "BE": ("Belgium", "Belgien"),
    "BG": ("Bulgaria", "Bulgarien"),
    "BY": ("Belarus", "Belarus"),
    "CH": ("Switzerland", "Schweiz"),
    "CY": ("Cyprus", "Zypern"),
    "CZ": ("Czechia", "Tschechien"),
    "DE": ("Germany", "Deutschland"),
    "DK": ("Denmark", "Dänemark"),
    "EE": ("Estonia", "Estland"),
    "ES": ("Spain", "Spanien"),
    "FI": ("Finland", "Finnland"),
    "FO": ("Faroe Islands", "Färöer"),
    "FR": ("France", "Frankreich"),
    "GB": ("United Kingdom", "Vereinigtes Königreich"),
    "GG": ("Guernsey", "Guernsey"),
    "GI": ("Gibraltar", "Gibraltar"),
    "GR": ("Greece", "Griechenland"),
    "HR": ("Croatia", "Kroatien"),
    "HU": ("Hungary", "Ungarn"),
    "IE": ("Ireland", "Irland"),
    "IM": ("Isle of Man", "Isle of Man"),
    "IS": ("Iceland", "Island"),
    "IT": ("Italy", "Italien"),
    "JE": ("Jersey", "Jersey"),
    "LI": ("Liechtenstein", "Liechtenstein"),
    "LT": ("Lithuania", "Litauen"),
    "LU": ("Luxembourg", "Luxemburg"),
    "LV": ("Latvia", "Lettland"),
    "MC": ("Monaco", "Monaco"),
    "MD": ("Moldova", "Republik Moldau"),
    "MK": ("North Macedonia", "Nordmazedonien"),
    "MT": ("Malta", "Malta"),
    "NL": ("Netherlands", "Niederlande"),
    "NO": ("Norway", "Norwegen"),
    "PL": ("Poland", "Polen"),
    "PT": ("Portugal", "Portugal"),
    "RO": ("Romania", "Rumänien"),
    "RS": ("Serbia", "Serbien"),
    "RU": ("Russia", "Russland"),
    "SE": ("Sweden", "Schweden"),
    "SI": ("Slovenia", "Slowenien"),
    "SJ": ("Svalbard and Jan Mayen", "Spitzbergen und Jan Mayen"),
    "SK": ("Slovakia", "Slowakei"),
    "SM": ("San Marino", "San Marino"),
    "UA": ("Ukraine", "Ukraine"),
    "VA": ("Vatican City", "Vatikanstadt"),
}

_NAMED_RULE_GAPS: dict[str, tuple[str, str]] = {
    "GB": (
        "United Kingdom: ENA Engineering Recommendation G98 / G99 and DNO notification or application requirements are not bundled as an automated rule pack.",
        "Vereinigtes Königreich: ENA Engineering Recommendation G98 / G99 sowie Anmelde- und Antragsverfahren des zuständigen DNO sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "IT": (
        "Italy: CEI 0-21 / CEI 0-16 and DSO TICA connection rules are not bundled as an automated rule pack.",
        "Italien: Die Normen CEI 0-21 / CEI 0-16 sowie die TICA-Anschlussregeln des Verteilnetzbetreibers sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "ES": (
        "Spain: Royal Decrees RD 244/2019 / RD 1183/2020 and UNE 217002 connection requirements are not bundled as an automated rule pack.",
        "Spanien: Die Königlichen Dekrete RD 244/2019 / RD 1183/2020 sowie UNE 217002 sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "CH": (
        "Switzerland: VSE NA/EEA-CH and ESTI / local DSO connection rules are not bundled as an automated rule pack.",
        "Schweiz: Die Branchenempfehlungen VSE NA/EEA-CH sowie ESTI- und Verteilnetzbetreiber-Vorgaben sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "PL": (
        "Poland: EU Regulation 2016/631 (RfG) national requirements and PTPiREE IRiESD distribution network rules are not bundled as an automated rule pack.",
        "Polen: Die nationale Umsetzung der Verordnung (EU) 2016/631 (RfG) sowie die Verteilernetzregeln PTPiREE IRiESD sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "BE": (
        "Belgium: Synergrid C10/11 and regional DSO technical connection rules are not bundled as an automated rule pack.",
        "Belgien: Die technischen Anschlussregeln Synergrid C10/11 sowie regionale Vorgaben der Verteilnetzbetreiber sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "PT": (
        "Portugal: DGEG and E-Redes technical grid-connection rules are not bundled as an automated rule pack.",
        "Portugal: Die technischen Anschlussregeln von DGEG und E-Redes sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "CZ": (
        "Czechia: PPDS Annex 4 (Priloha c. 4) distribution network connection rules are not bundled as an automated rule pack.",
        "Tschechien: Die Verteilernetz-Anschlussregeln PPDS Anhang 4 (Priloha c. 4) sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "IE": (
        "Ireland: ESB Networks NC6 / NC7 procedures and the Distribution Code are not bundled as an automated rule pack.",
        "Irland: Die Verfahren ESB Networks NC6 / NC7 sowie der irische Distribution Code sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "DK": (
        "Denmark: Green Power Denmark TR 3.2.1 / TR 3.3.1 and local DSO connection rules are not bundled as an automated rule pack.",
        "Dänemark: Die technischen Vorschriften Green Power Denmark TR 3.2.1 / TR 3.3.1 sowie örtliche Netzbetreibervorgaben sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "FI": (
        "Finland: Fingrid VJV grid-code specifications and local DSO connection rules are not bundled as an automated rule pack.",
        "Finnland: Die Netzanschlussvorgaben Fingrid VJV sowie örtliche Verteilnetzbetreiber-Regeln sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
    "NO": (
        "Norway: FoL / REN technical requirements and local DSO connection rules are not bundled as an automated rule pack.",
        "Norwegen: Die Vorgaben nach FoL / REN sowie örtliche Verteilnetzbetreiber-Regeln sind nicht als automatisiertes Regelwerk hinterlegt.",
    ),
}

_EU_RFG_GAP_COUNTRIES: frozenset[str] = frozenset(
    {"BG", "CY", "EE", "GR", "HR", "HU", "LT", "LU", "LV", "MT", "RO", "SI", "SK"}
)

_GAP_CLOSING: tuple[str, str] = (
    "German TAB requirements are not assumed for this project. Local grid operator connection rules are checked during project engineering and inquiry handling.",
    "Deutsche TAB werden für dieses Projekt nicht vorausgesetzt. Die maßgeblichen Anschlussbedingungen des örtlichen Netzbetreibers werden bei der Projektierung und im Zuge der Anfrage geprüft.",
)


def country_name(country_code: str | None, locale: str) -> str:
    if not country_code:
        return text("grid_country_not_specified", locale)
    code = country_code.upper()
    entry = COUNTRY_NAMES.get(code)
    if entry is None:
        return code
    return entry[1 if locale == "de" else 0]


def country_display(country_code: str | None, locale: str) -> str:
    if not country_code:
        return text("grid_country_not_specified", locale)
    code = country_code.upper()
    entry = COUNTRY_NAMES.get(code)
    if entry is None:
        return code
    return f"{entry[1 if locale == 'de' else 0]} ({code})"


def country_gap_summary(country_code: str | None, locale: str) -> str:
    idx = 1 if locale == "de" else 0
    if not country_code:
        return text("grid_country_not_specified", locale)
    code = country_code.upper()
    if code in BUNDLED_RULE_COUNTRIES:
        return text("grid_rule_pack_bundled", locale)
    named = _NAMED_RULE_GAPS.get(code)
    if named is not None:
        return named[idx]
    name = country_name(code, locale)
    if code in _EU_RFG_GAP_COUNTRIES:
        return (
            f"{name}: Die nationale Umsetzung der Verordnung (EU) 2016/631 (RfG) sowie die technischen Anschlussbedingungen des örtlichen Verteilnetzbetreibers sind nicht als automatisiertes Regelwerk hinterlegt."
            if idx == 1
            else f"{name}: National implementation of Commission Regulation (EU) 2016/631 (RfG) and local DSO technical connection conditions are not bundled as an automated rule pack."
        )
    return (
        f"{name}: Die nationalen Netzanschlussvorschriften sowie die Anschlussbedingungen des örtlichen Netzbetreibers sind nicht als automatisiertes Regelwerk hinterlegt."
        if idx == 1
        else f"{name}: The national electricity network code and local grid operator connection conditions are not bundled as an automated rule pack."
    )


def country_gap_paragraph(country_code: str | None, locale: str) -> str:
    idx = 1 if locale == "de" else 0
    if not country_code:
        return text("grid_no_country_gap", locale)
    return f"{country_gap_summary(country_code, locale)} {_GAP_CLOSING[idx]}"


def text(key: str, locale: str) -> str:
    return TEXT[key][1 if locale == "de" else 0]


def undefined_ratio(reason: object, locale: str) -> str:
    """Translate only the stored reason, never infer one from a zero or missing value."""
    if reason == "mixed_pv_measurement_stages":
        return text("plant_dc_stages", locale)
    if isinstance(reason, str) and reason in {
        "requested_load_scope_is_not_whole_site_gross",
        "gross_load_is_zero",
        "pv_generation_is_zero",
    }:
        return text(reason, locale)
    return text("not_defined", locale)


def check_label(key: str, locale: str) -> str:
    return CHECKS.get(key.split(":")[0], TEXT["equipment"])[1 if locale == "de" else 0]


def row(locale: str, key: str, value: object, href: str | None = None) -> ReportRow:
    """Use the same localized labels and missing-value marker in every section."""
    return ReportRow(
        label=text(key, locale),
        value=str(value) if value is not None else "—",
        href=href,
    )
