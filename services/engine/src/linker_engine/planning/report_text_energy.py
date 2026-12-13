"""Energy flows, storage parameters and comparison results. English and formal German."""

ENERGY = {
    "retained_energy_baseline": (
        "Energy use without new storage",
        "Energieverbrauch ohne neuen Speicher",
    ),
    "retained_profile_period": ("Profile period (UTC)", "Profilzeitraum (UTC)"),
    "retained_profile_load": ("Electricity use", "Stromverbrauch"),
    "retained_profile_direct_pv": ("Direct solar use", "Direkt genutzter Solarstrom"),
    "retained_profile_import": (
        "Grid import without storage",
        "Netzbezug ohne Speicher",
    ),
    "retained_profile_peak": (
        "Grid import peak without storage",
        "Netzbezugsspitze ohne Speicher",
    ),
    "self_use_comparison": (
        "Solar self-consumption comparison",
        "Vergleich zum PV-Eigenverbrauch",
    ),
    "self_use_upper": (
        "Additional solar use, upper bound",
        "Zusätzlicher Eigenverbrauch, Obergrenze",
    ),
    "self_use_bound_basis": (
        "Only surplus solar energy stored during this period counts towards the upper bound. The calculation assumes lossless storage.",
        "Nur in diesem Zeitraum gespeicherte PV-Überschüsse zählen zur Obergrenze. Die Berechnung setzt eine verlustfreie Speicherung voraus.",
    ),
    "peak_comparison": ("Peak shaving comparison", "Vergleich zur Spitzenlastsenkung"),
    "peak_target": ("Target grid import limit", "Gewünschte Netzbezugsgrenze"),
    "peak_optimistic_bound": (
        "Grid import peak, optimistic lower bound",
        "Optimistische Untergrenze der Netzbezugsspitze",
    ),
    "peak_result": ("Peak shaving assessment", "Bewertung der Spitzenlastsenkung"),
    "peak_bound_basis": (
        "The lower bound assumes a full battery at the start and lossless storage. Confirm the achievable peak with a simulation using the actual operating settings.",
        "Die Untergrenze setzt einen zu Beginn voll geladenen Speicher ohne Speicherverluste voraus. Prüfen Sie die erreichbare Netzbezugsspitze mit einer Simulation anhand der tatsächlichen Betriebseinstellungen.",
    ),
    "capacity_reference_title": (
        "Reference scenario using the manufacturer’s usable energy",
        "Referenzszenario mit nutzbarer Energie laut Hersteller",
    ),
    "capacity_reference_published": (
        "Manufacturer’s stated usable energy",
        "Nutzbare Energie laut Hersteller",
    ),
    "capacity_reference_scope": (
        "This reference calculation uses the selected product’s published usable energy as a fixed model window. The manufacturer’s test conditions are shown with the source. Choosing this mode does not establish that they are met. Ageing and changes in usable energy with temperature or charge/discharge rate are not modelled. Conversion and storage losses follow the separate scenario assumptions. Actual deliverable energy is not established.",
        "Diese Referenzberechnung verwendet die vom Hersteller angegebene nutzbare Energie des ausgewählten Produkts als festes Energiefenster im Modell. Die Prüfbedingungen des Herstellers sind beim Quellennachweis angegeben. Die Auswahl dieses Modus bestätigt nicht, dass diese Bedingungen erfüllt sind. Alterung sowie Änderungen der nutzbaren Energie durch Temperatur oder Lade- und Entladerate werden nicht modelliert. Umwandlungs- und Speicherverluste werden nach den gesonderten Szenarioannahmen berechnet. Die tatsächlich abgebbare Energie wird damit nicht nachgewiesen.",
    ),
    "comparison_capacity_basis": (
        "Capacity model differs",
        "Unterschiedliches Kapazitätsmodell",
    ),
    "plant_unit_reserve": (
        "Reserved stored energy",
        "Energiereserve im Speicher",
    ),
    "plant_unit_terminal": (
        "Minimum final stored energy",
        "Gespeicherte Mindestenergie am Ende",
    ),
    "plant_no_terminal_minimum": (
        "No minimum required",
        "Kein Mindestwert erforderlich",
    ),
    "plant_parameter_sources": (
        "Storage assumptions and product data sources",
        "Speicherannahmen und Quellen der Produktdaten",
    ),
    "plant_loss_eta_bus_to_battery": (
        "DC converter: charging efficiency",
        "DC-Wandler: Ladewirkungsgrad",
    ),
    "plant_loss_eta_battery_to_bus": (
        "DC converter: discharging efficiency",
        "DC-Wandler: Entladewirkungsgrad",
    ),
    "plant_loss_eta_store_charge": (
        "Storage: charging efficiency",
        "Speicher: Ladewirkungsgrad",
    ),
    "plant_loss_eta_store_discharge": (
        "Storage: discharging efficiency",
        "Speicher: Entladewirkungsgrad",
    ),
    "plant_loss_eta_inverter_forward": (
        "Inverter: DC to AC efficiency",
        "Wechselrichter: Wirkungsgrad DC zu AC",
    ),
    "plant_loss_eta_inverter_reverse": (
        "Inverter: AC to DC efficiency",
        "Wechselrichter: Wirkungsgrad AC zu DC",
    ),
    "plant_loss_internal_aux_kw": (
        "Internal auxiliary power",
        "Interner Hilfsverbrauch",
    ),
    "plant_loss_standing_loss_rate_per_hour": (
        "Standing-loss coefficient",
        "Koeffizient der zeitabhängigen Speicherverluste",
    ),
    "plant_common_ac_generation": (
        "PV generation at the common AC bus",
        "PV-Erzeugung an der gemeinsamen AC-Sammelschiene",
    ),
    "plant_dc_generation": (
        "DC PV generation after curtailment",
        "DC-PV-Erzeugung nach Abregelung",
    ),
    "plant_dc_stages": (
        "PV generation is shown separately at each DC bus and at the common AC bus. No combined PV self-consumption rate is calculated across these stages.",
        "Die PV-Erzeugung wird für jede DC-Sammelschiene und die gemeinsame AC-Sammelschiene getrennt ausgewiesen. Über diese Stufen hinweg wird keine gemeinsame Eigenverbrauchsquote berechnet.",
    ),
    "scenario_plant_limits": (
        "These results describe the declared scenario. Joint operating capability, continuous equipment performance, backup transfer and country-specific grid compliance are not established by this calculation.",
        "Die Ergebnisse beschreiben das angegebene Szenario. Der gemeinsame Betrieb der Geräte, ihre Dauerleistung, die Notstromumschaltung und die Erfüllung länderspezifischer Netzanforderungen sind durch diese Berechnung nicht nachgewiesen.",
    ),
    "plant_ac_charge_policy": (
        "Charging from the common AC bus",
        "Laden über die gemeinsame AC-Sammelschiene",
    ),
    "plant_ac_charge_on": (
        "Enabled (requires documented AC-to-DC charging)",
        "Aktiviert (AC-Ladung muss dokumentiert sein)",
    ),
    "plant_ac_charge_off": ("Disabled", "Deaktiviert"),
    "plant_pv_group": ("PV conversion group", "PV-Gruppe am Wechselrichter"),
    "plant_pv_unused": ("DC PV inputs unused", "DC-PV-Eingänge ungenutzt"),
    "scenario_dc_plant_scope": (
        "In each interval, each converter supplies its own DC auxiliary demand and its allocated share of AC demand before charging from local DC PV. AC demand is shared in proportion to each unit’s available power. Charging from the AC bus must be enabled and supported by the equipment documentation. It uses remaining AC surplus; grid charging is requested only when separately permitted and within the remaining import limit. This time-step calculation uses no forecast and does not reproduce a manufacturer EMS or an optimal dispatch schedule.",
        "In jedem Zeitintervall versorgt jeder Umrichter zunächst seinen DC-Eigenbedarf und seinen zugeteilten Anteil am AC-Bedarf. Erst danach lädt er den Speicher aus lokaler DC-PV-Erzeugung. Der AC-Bedarf wird im Verhältnis zur verfügbaren Leistung der einzelnen Geräte aufgeteilt. Die AC-Ladung muss aktiviert und durch die Geräteunterlagen belegt sein. Dafür wird der verbleibende AC-Überschuss genutzt. Netzladung wird nur bei gesonderter Freigabe und innerhalb der verbleibenden Netzbezugsgrenze angefordert. Die Berechnung erfolgt schrittweise ohne Prognose und bildet weder ein Hersteller-EMS noch eine optimale Einsatzplanung nach.",
    ),
    "scenario_pv_only_plant_scope": (
        "This calculation uses available AC PV generation and load at the common metering point. The declared scenario contains no battery storage.",
        "Die Berechnung verwendet die verfügbare AC-PV-Erzeugung und die Last am gemeinsamen Messpunkt. Das angegebene Szenario enthält keinen Batteriespeicher.",
    ),
    "scenario_plant_scope": (
        "This scenario models separate AC PV generation and individual storage units at one shared AC metering point, with the storage converters' DC PV inputs unused. AC PV during outages requires separately established island-operation topology; the availability setting alone is insufficient. Each unit retains its own stored energy by origin, power limits, reserve and loss assumptions; usable storage capacity is held fixed for the stated conditions. Power is allocated proportionally within each unit's power and energy limits for the current interval, without forecasting or optimal dispatch. The calculation does not reproduce a manufacturer EMS or establish joint operating capability, continuous equipment performance, backup transfer or country-specific grid compliance.",
        "Dieses Szenario berechnet die separate AC-PV-Erzeugung und die einzelnen Speichereinheiten an einem gemeinsamen AC-Messpunkt. Die DC-PV-Eingänge der Speicherumrichter sind ungenutzt. AC-PV-Erzeugung bei einem Netzausfall erfordert eine gesondert nachgewiesene Inselbetriebstopologie; die Verfügbarkeitseinstellung allein reicht dafür nicht aus. Für jede Einheit werden gespeicherte Energie nach Herkunft, Leistungsgrenzen, Reserve und Verlustannahmen getrennt geführt; die nutzbare Speicherkapazität wird für die angegebenen Bedingungen als konstant angesetzt. Die Leistung wird für das aktuelle Zeitintervall proportional innerhalb der jeweiligen Leistungs- und Energiegrenzen verteilt, ohne Prognose oder optimale Einsatzplanung. Ein Hersteller-EMS wird damit nicht nachgebildet. Der gemeinsame Betrieb der Geräte, ihre Dauerleistung, die Notstromumschaltung und die Erfüllung länderspezifischer Netzanforderungen sind nicht nachgewiesen.",
    ),
    "plant_unit_window": (
        "Usable storage capacity in this scenario",
        "Nutzbare Speicherkapazität in diesem Szenario",
    ),
    "plant_unit_start": (
        "Initial stored energy",
        "Gespeicherte Energie zu Beginn",
    ),
    "plant_unit_finish": ("Stored energy at end", "Gespeicherte Energie am Ende"),
    "plant_unit_finish_pv_kwh": (
        "Stored PV energy at end",
        "Gespeicherte PV-Energie am Ende",
    ),
    "plant_unit_finish_grid_kwh": (
        "Stored grid energy at end",
        "Gespeicherte Netzenergie am Ende",
    ),
    "plant_unit_finish_initial_unknown_kwh": (
        "Initial energy of unknown origin remaining at end",
        "Am Ende verbleibende Anfangsenergie unbekannter Herkunft",
    ),
    "comparison_title": (
        "Saved calculation comparison",
        "Vergleich gespeicherter Berechnungen",
    ),
    "comparison_scope": (
        "Matching comparison conditions do not establish manufacturer performance or installation approval.",
        "Übereinstimmende Vergleichsbedingungen belegen weder die Leistungsfähigkeit der Geräte noch eine Freigabe für die Installation.",
    ),
    "comparison_definition": (
        "Difference = comparison minus baseline. Differences in ratios are shown in percentage points. PV differences also require the same AC/DC boundary.",
        "Differenz = Vergleichsberechnung minus Referenzberechnung. Unterschiede bei Anteilen werden in Prozentpunkten angegeben. Bei PV-Werten wird eine Differenz nur angezeigt, wenn beide Werte sich auf dieselbe AC- oder DC-Seite beziehen.",
    ),
    "comparison_blocked": (
        "No differences are shown because the comparison conditions differ or are incomplete.",
        "Es werden keine Differenzen angezeigt, da die Vergleichsbedingungen abweichen oder unvollständig sind.",
    ),
    "comparison_baseline": ("Baseline calculation", "Referenzberechnung"),
    "comparison_candidate": ("Comparison calculation", "Vergleichsberechnung"),
    "comparison_difference": ("Difference", "Differenz"),
    "comparison_basis": ("Comparison basis", "Vergleichsgrundlage"),
    "comparison_changes": (
        "Design and assumption changes",
        "Änderungen an Auslegung und Annahmen",
    ),
    "comparison_changed": ("Changed", "Geändert"),
    "comparison_unchanged": ("Unchanged", "Unverändert"),
    "comparison_site": ("Site and time zone", "Standort und Zeitzone"),
    "comparison_periods": ("Calculated periods", "Berechnungszeiträume"),
    "comparison_demand_sources": (
        "Load and auxiliary sources",
        "Quellen für Last und Hilfsverbrauch",
    ),
    "comparison_pv_weather": (
        "PV weather or identical generation input",
        "PV-Wetterdaten oder identische Erzeugungsdaten",
    ),
    "comparison_time_resolution": ("Time resolution", "Zeitliche Auflösung"),
    "comparison_operating_requirements": (
        "Operating requirements",
        "Betriebsanforderungen",
    ),
    "comparison_starting_inventory": (
        "Starting stored energy",
        "Gespeicherte Energie zu Beginn",
    ),
    "comparison_terminal_requirement": (
        "Required final stored energy",
        "Geforderte Mindestenergie am Ende",
    ),
    "comparison_load_scope": ("Load measurement scope", "Bilanzgrenze der Last"),
    "comparison_calculation_method": ("Calculation method", "Berechnungsmethode"),
    "comparison_scenario_constraints": (
        "Scenario requirements",
        "Szenarioanforderungen",
    ),
    "comparison_battery_temperature": ("Battery temperature", "Batterietemperatur"),
    "comparison_storage_parameters": ("Storage parameters", "Speicherparameter"),
    "comparison_equipment_selection": ("Equipment selection", "Geräteauswahl"),
    "comparison_pv_design": (
        "PV layout and generation settings",
        "PV-Belegung und Erzeugungsparameter",
    ),
    "comparison_dc_auxiliary": ("DC auxiliary demand", "DC-Hilfsverbrauch"),
    "comparison_load_demand": ("Simulated load demand", "Simulierter Strombedarf"),
    "comparison_solar_supply": (
        "Solar supplied to load",
        "Solarenergie zur Lastversorgung",
    ),
    "comparison_grid_import": ("Grid import", "Netzbezug"),
    "comparison_unserved_load": (
        "Unserved simulated load",
        "Ungedeckter simulierter Strombedarf",
    ),
    "comparison_pv_export": ("PV export", "PV-Einspeisung"),
    "comparison_stored_final": ("Stored energy at end", "Gespeicherte Energie am Ende"),
    "comparison_pv_generation": ("PV generation", "PV-Erzeugung"),
    "comparison_solar_share": (
        "Solar share of gross demand",
        "Solarer Deckungsanteil am Gesamtbedarf",
    ),
    "comparison_pv_use": (
        "PV used or stored on site",
        "PV-Energie für Verbrauch und Speicherung vor Ort",
    ),
    "comparison_matched": ("Match", "Übereinstimmend"),
    "comparison_different": ("Differ", "Abweichend"),
    "comparison_unavailable": ("Not established", "Nicht belegt"),
    "comparison_no_minimum": ("No minimum required", "Kein Mindestwert erforderlich"),
    "dc_battery_port": ("Connected battery port", "Verwendeter Batterieanschluss"),
    "requested_load_scope_is_not_whole_site_gross": (
        "This calculation includes critical-load periods. A whole-site gross-demand percentage is therefore undefined.",
        "Diese Berechnung enthält Zeiträume mit kritischer Last. Ein solarer Deckungsanteil für den Gesamtbedarf des Standorts ist deshalb nicht definiert.",
    ),
    "gross_load_is_zero": (
        "The solar share is undefined when gross demand is zero.",
        "Bei einem Gesamtbedarf von null ist der solare Deckungsanteil nicht definiert.",
    ),
    "pv_generation_is_zero": (
        "The PV-use percentage is undefined when generated PV energy is zero.",
        "Wenn keine PV-Energie erzeugt wird, ist der Anteil der vor Ort genutzten oder gespeicherten PV-Energie nicht definiert.",
    ),
    "dc_battery_temperature": (
        "Battery temperature for this scenario",
        "Batterietemperatur im Szenario",
    ),
    "dc_temperature_scope": (
        "Battery temperature is a fixed scenario condition used to check the documented charging and discharging temperature ranges. It is not inferred from outdoor weather. This model uses fixed loss assumptions and does not simulate temperature changes.",
        "Die angegebene Batterietemperatur gilt für das gesamte Szenario als konstant und wird mit den dokumentierten Temperaturbereichen für Laden und Entladen abgeglichen. Sie wird nicht aus Wetterdaten abgeleitet. Das Modell verwendet feste Verlustannahmen und bildet keine Temperaturänderungen ab.",
    ),
    "energy": ("Energy scenario", "Energieszenario"),
    "energy_equipment": (
        "Energy scenario and selected equipment",
        "Energieszenario und ausgewählte Geräte",
    ),
    "energy_equipment_scope": (
        "These checks compare the saved scenario parameters with the equipment selected for this calculation. They do not establish manufacturer performance.",
        "Diese Prüfung vergleicht die gespeicherten Szenarioparameter mit den für die Berechnung ausgewählten Geräten. Die Leistungsfähigkeit der Geräte wird dadurch nicht nachgewiesen.",
    ),
    "energy_controller": ("Control strategy", "Regelstrategie"),
    "peak_shaving_with_reserve_v1": (
        "Peak shaving with reserve",
        "Lastspitzenkappung mit Reserve",
    ),
    "self_consumption_with_reserve_v1": (
        "Self-consumption with reserve",
        "Eigenverbrauch mit Reserve",
    ),
    "proportional_peak_shaving_v1": (
        "Proportional peak shaving",
        "Proportionale Lastspitzenkappung",
    ),
    "proportional_available_power_self_consumption_v1": (
        "Self-consumption with proportional power allocation",
        "Eigenverbrauch mit proportionaler Leistungsverteilung",
    ),
    "energy_pv_source": ("PV input source", "Quelle der PV-Eingangsdaten"),
    "energy_no_pv": (
        "No PV source; PV generation is zero",
        "Keine PV-Quelle; PV-Erzeugung ist null",
    ),
    "energy_constant_aux": (
        "Declared constant AC auxiliary demand",
        "Angegebener konstanter AC-Hilfsverbrauch",
    ),
    "scenario_storage_plant_scope": (
        "This scenario models storage units at one shared AC metering point without PV generation. Each unit retains its own stored energy by origin, power limits, reserve and loss assumptions. Power is allocated proportionally within each unit's power and energy limits for the current interval, without forecasting or optimal dispatch.",
        "Dieses Szenario berechnet Speichereinheiten an einem gemeinsamen AC-Messpunkt ohne PV-Erzeugung. Für jede Einheit werden gespeicherte Energie nach Herkunft, Leistungsgrenzen, Reserve und Verlustannahmen getrennt geführt. Die Leistung wird im aktuellen Zeitintervall proportional innerhalb der jeweiligen Leistungs- und Energiegrenzen verteilt, ohne Prognose oder optimierte Einsatzplanung.",
    ),
    "scenario_scope": (
        "These values come from the selected saved energy result and reflect its original scenario parameters. The general energy-flow model does not establish the performance of the selected equipment.",
        "Die Werte stammen aus dem gespeicherten Ergebnis der ausgewählten Energieberechnung und beruhen auf den damaligen Szenarioparametern. Das allgemeine Energiemodell belegt nicht die Leistungsfähigkeit der ausgewählten Geräte.",
    ),
    "scenario_dc_scope": (
        "PV generation and curtailment are calculated at the DC bus; load supply and grid flows are calculated on the AC side. Storage results use the saved loss assumptions.",
        "Die PV-Werte für Erzeugung und Abregelung beziehen sich auf den DC-Zwischenkreis. Die Versorgung der Verbraucher sowie Netzbezug und Einspeisung werden auf der AC-Seite berechnet; die Speicherwerte beruhen auf den gespeicherten Verlustannahmen.",
    ),
}
