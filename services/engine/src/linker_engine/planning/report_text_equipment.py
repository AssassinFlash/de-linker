"""Equipment requirements and operating limits. English and formal German."""

EQUIPMENT = {
    "customer_selected_equipment": ("Your equipment selection", "Ihre Geräteauswahl"),
    "customer_selected_equipment_scope": (
        "You selected the equipment listed below. System compatibility still needs to be checked. Include any outstanding quantities in your inquiry message.",
        "Sie haben die unten aufgeführten Geräte ausgewählt. Die Systemkompatibilität muss noch geprüft werden. Geben Sie offene Mengen in Ihrer Anfrage an.",
    ),
    "plant_backup_runtime": (
        "Whole-site backup",
        "Ersatzstrom für den gesamten Standort",
    ),
    "plant_backup_load": ("Backup load", "Ersatzstromlast"),
    "plant_backup_duration": ("Required duration", "Erforderliche Dauer"),
    "plant_backup_load_energy": (
        "Backup load energy before losses",
        "Energiebedarf für Ersatzstrom vor Verlusten",
    ),
    "plant_backup_power_ceiling": (
        "Backup power upper bound",
        "Obergrenze der Ersatzstromleistung",
    ),
    "plant_backup_storage": ("Usable battery capacity", "Nutzbare Batteriekapazität"),
    "plant_backup_open": (
        "Confirm shared backup transfer, starting charge and discharge losses.",
        "Bestätigen Sie die gemeinsame Ersatzstromumschaltung, den anfänglichen Ladezustand und die Entladeverluste.",
    ),
    "existing_system": ("Existing system", "Bestandsanlage"),
    "existing_inverter_power": (
        "Declared inverter power",
        "Angegebene Wechselrichterleistung",
    ),
    "existing_inverter_keep": (
        "Inverter to be retained",
        "Wechselrichter soll erhalten bleiben",
    ),
    "existing_inverter_open": (
        "Confirm the inverter model to check battery, grid and backup compatibility.",
        "Bestätigen Sie das Wechselrichtermodell, um die Kompatibilität mit Batterie, Netz und Notstrom zu prüfen.",
    ),
    "declared_project_requirements": (
        "Declared project requirements",
        "Angegebene Projektanforderungen",
    ),
    "declared_pv_power": ("Installed PV power", "Installierte PV-Leistung"),
    "declared_usable_storage": (
        "Required usable storage",
        "Erforderliche nutzbare Speicherkapazität",
    ),
    "declared_discharge_power": (
        "Required discharge power",
        "Erforderliche Entladeleistung",
    ),
    "declared_grid_phase": ("Grid phases", "Netzphasen"),
    "declared_operating_mode": ("Operating mode", "Betriebsart"),
    "declared_backup": ("Backup", "Ersatzstrom"),
    "pending_battery": ("Battery", "Batterie"),
    "pending_battery_compatibility": (
        "Confirm battery compatibility and quantity.",
        "Bestätigen Sie die Batteriekompatibilität und Stückzahl.",
    ),
    "existing_system_declared": ("Customer declaration", "Kundenangabe"),
    "not_specified": ("Not specified", "Nicht angegeben"),
    "control_network": (
        "Controller communication",
        "Controller-Kommunikation",
    ),
    "controller_network_max": (
        "Maximum supported",
        "Maximal unterstützte Anzahl",
    ),
    "controller_group_size": (
        "Inverters in this group",
        "Wechselrichter in dieser Gruppe",
    ),
    "controller_network_limit_comparison": (
        "The limit applies to the selected controller and network. The operating limits of the inverter group are shown separately.",
        "Die Grenze gilt für den gewählten Controller und seine Netzwerkanbindung. Die Betriebsgrenzen der Wechselrichtergruppe sind separat aufgeführt.",
    ),
    "current_cited_controller_network_limit_required": (
        "The comparison requires a network type and the manufacturer’s inverter limit for that network.",
        "Für den Vergleich sind die Netzwerkanbindung und die dafür vom Hersteller angegebene Höchstzahl der Wechselrichter erforderlich.",
    ),
    "manufacturer_requirement_matches_operating_context": (
        "The documented manufacturer requirement applies to the declared operating mode, topology and communication setup. Firmware, model combination and commissioning still require separate checks.",
        "Die dokumentierte Herstellervorgabe gilt für die angegebene Betriebsart, Topologie und Kommunikationsanbindung. Firmware, Modellkombination und Inbetriebnahme müssen weiterhin gesondert geprüft werden.",
    ),
    "parallel_count_uses_applicable_manufacturer_limit": (
        "Group size is checked only against manufacturer limits documented for the declared operating mode, topology and communication setup. If no applicable limit is documented, it remains unknown.",
        "Die Gerätezahl der Gruppe wird nur mit Herstellergrenzen abgeglichen, die für die angegebene Betriebsart, Topologie und Kommunikationsanbindung dokumentiert sind. Ist keine anwendbare Grenze dokumentiert, bleibt sie unbekannt.",
    ),
    "maximum_grid_output_is_necessary_bound_only": (
        "In grid-connected operation, the requested continuous active power from the battery cannot exceed the applicable documented maximum output of the whole inverter. Where the source gives a maximum apparent power S, |P| ≤ S is a necessary upper bound only; S is not an active-power rating. Passing this check does not establish continuous battery output.",
        "Im Netzparallelbetrieb darf die geforderte dauerhafte Wirkleistungsabgabe der Batterie die dokumentierte maximale Ausgangsleistung des gesamten Wechselrichters nicht überschreiten, sofern diese Angabe für die gewählten Bedingungen gilt. Gibt die Quelle eine maximale Scheinleistung S an, liefert |P| ≤ S lediglich eine notwendige Obergrenze; S darf nicht als Wirkleistungsangabe verwendet werden. Das Einhalten dieser Grenze weist keine Dauerentladeleistung der Batterie nach.",
    ),
    "sales_battery_system": ("Battery system", "Batteriesystem"),
    "sales_battery_module": ("Battery module", "Batteriemodul"),
    "sales_integrated_system": ("Integrated system", "Integriertes System"),
    "plant_scope": (
        "The report presents checks for each recorded system and its coordination group. Shared output, backup transfer and country-specific acceptance remain subject to the open checks.",
        "Der Bericht enthält die Prüfergebnisse für jedes erfasste System und seine Koordinationsgruppe. Die gemeinsame Leistungsabgabe, die Umschaltung auf Notstrombetrieb und die Erfüllung länderspezifischer Anforderungen sind aufgrund der offenen Prüfpunkte noch nicht bestätigt.",
    ),
    "plant_group": ("Coordination group", "Koordinationsgruppe"),
    "grid_connected": ("Grid-connected", "Netzparallelbetrieb"),
    "backup": ("Backup", "Notstrombetrieb"),
    "unit_must_match_plant_connection": (
        "Each system must match the project grid phases and operating mode.",
        "Jedes System muss die im Projekt geforderte Phasenanzahl und Betriebsart unterstützen.",
    ),
    "woo_parallel_count_requires_mode_scope": (
        "The group size is compared with the limit in the product data. Applicability to the declared operating mode and communication setup remains unconfirmed.",
        "Die Anzahl der Geräte in der Gruppe wird mit dem Grenzwert in den Produktdaten verglichen. Ob dieser Wert für die angegebene Betriebsart und Kommunikationsanbindung gilt, ist noch nicht bestätigt.",
    ),
    "mode_model_firmware_and_battery_association_require_scoped_evidence": (
        "Joint operation of this group remains unconfirmed for its operating mode, model combination, firmware versions and battery configuration.",
        "Der gemeinsame Betrieb dieser Gruppe ist hinsichtlich Betriebsart, Modellkombination, Firmwareversionen und Batteriekonfiguration noch nicht bestätigt.",
    ),
    "one_shared_controller_per_declared_group": (
        "The plan specifies one shared controller for the group. Its model and quantity must match the documented manufacturer requirements.",
        "Für die Gruppe ist ein gemeinsamer Controller vorgesehen. Modell und Stückzahl müssen den dokumentierten Herstellervorgaben entsprechen.",
    ),
    "declared_unit_demand_allocation_not_available_plant_output": (
        "These are declared project requirements allocated to individual systems. Available energy and power at the shared connection remain unconfirmed.",
        "Dies sind die den einzelnen Systemen zugewiesenen Projektanforderungen. Die verfügbare Energie und Leistung am gemeinsamen Anschlusspunkt sind noch nicht bestätigt.",
    ),
    "joint_delivery_requires_allocation_and_connection_assessment": (
        "Joint output requires assessment of the individual systems, their allocated requirements and the shared connection.",
        "Die gemeinsame Leistungsabgabe erfordert eine Prüfung der einzelnen Systeme mit ihren zugewiesenen Anforderungen sowie des gemeinsamen Anschlusspunkts.",
    ),
    "plant_unit": ("System", "System"),
}

CHECKS = {
    "plant_grid_phase": (
        "Plant grid phases",
        "Phasenanzahl am Netzanschluss der Gesamtanlage",
    ),
    "plant_operating_mode": ("Plant operating mode", "Betriebsart der Gesamtanlage"),
    "plant_parallel_count": (
        "Converters in the group",
        "Anzahl der Umrichter in der Gruppe",
    ),
    "plant_joint_operation": ("Joint operation", "Gemeinsamer Betrieb"),
    "plant_operating_scope": (
        "Manufacturer requirement applicability",
        "Anwendbarkeit der Herstellervorgabe",
    ),
    "plant_controller_network_count": (
        "Inverters on the controller network",
        "Wechselrichter am Controller",
    ),
    "plant_controller": ("Shared controller", "Gemeinsamer Controller"),
    "plant_pv_allocation": (
        "Allocated PV nameplate rating",
        "Zugewiesene PV-Nennleistung",
    ),
    "plant_energy_allocation": (
        "Allocated usable energy target",
        "Zugewiesener Zielwert für die nutzbare Energie",
    ),
    "plant_discharge_allocation": (
        "Allocated continuous discharge power target",
        "Zugewiesener Zielwert für die Dauerentladeleistung",
    ),
    "plant_joint_energy": (
        "Usable energy at the shared connection",
        "Nutzbare Energie am gemeinsamen Anschlusspunkt",
    ),
    "plant_joint_discharge": (
        "Continuous discharge power at the shared connection",
        "Dauerentladeleistung am gemeinsamen Anschlusspunkt",
    ),
    "pv_iv_model": ("Single-diode model fit", "Anpassung des Eindiodenmodells"),
    "pv_model_applicability": (
        "Model applicability to this module",
        "Anwendbarkeit des Modells auf dieses Modul",
    ),
    "pv_operating_conditions": (
        "Operating-condition domain",
        "Bereich der Betriebsbedingungen",
    ),
    "pv_operating_curve": ("Operating curve", "Betriebskennlinie"),
    "pv_hot_mppt": (
        "Modeled MPP voltage: hot case",
        "Modellierte MPP-Spannung: heißer Betriebsfall",
    ),
    "pv_cold_mppt": (
        "Modeled MPP voltage: cold case",
        "Modellierte MPP-Spannung: kalter Betriebsfall",
    ),
    "pv_hot_current": (
        "Modeled MPPT current: hot case",
        "Modellierter MPPT-Strom: heißer Betriebsfall",
    ),
    "pv_cold_current": (
        "Modeled MPPT current: cold case",
        "Modellierter MPPT-Strom: kalter Betriebsfall",
    ),
    "pv_hot_isc": (
        "Modeled short-circuit current: hot case",
        "Modellierter Kurzschlussstrom: heißer Betriebsfall",
    ),
    "pv_cold_isc": (
        "Modeled short-circuit current: cold case",
        "Modellierter Kurzschlussstrom: kalter Betriebsfall",
    ),
    "pv_parallel_count": ("Strings per MPPT", "Strings je MPPT"),
    "pv_layout_coverage": ("Roof module assignment", "Zuordnung der Dachmodule"),
    "pv_tracker": ("MPPT assignment", "MPPT-Zuordnung"),
    "pv_input": ("Inverter input assignment", "Zuordnung der Wechselrichtereingänge"),
    "pv_cold_voc": ("Cold open-circuit voltage", "Leerlaufspannung bei Kälte"),
    "pv_module_voltage": (
        "Module system voltage (IEC rating)",
        "Systemspannung des Moduls (IEC-Bemessung)",
    ),
    "pv_stc_mppt": ("MPP voltage at STC", "MPP-Spannung unter STC"),
    "pv_nameplate_layout": ("Wired PV nameplate power", "Verschaltete PV-Nennleistung"),
    "pv_stc_current": ("MPPT operating current at STC", "MPPT-Betriebsstrom unter STC"),
    "pv_stc_isc": (
        "MPPT short-circuit current at STC",
        "MPPT-Kurzschlussstrom unter STC",
    ),
    "pv_parallel_match": (
        "Parallel string lengths and orientations",
        "Länge und Ausrichtung paralleler Strings",
    ),
    "pv_operating_temperatures": (
        "Hot and cold operating MPP",
        "MPP bei heißem und kaltem Betrieb",
    ),
    "pv_design_current": ("Design current", "Auslegungsstrom"),
    "pv_wiring_protection": ("Wiring and protection", "Leitungen und Schutz"),
    "grid_output_ceiling": (
        "Inverter output limit in grid-connected operation",
        "Leistungsgrenze des Wechselrichters im Netzparallelbetrieb",
    ),
    "converter_identity": ("Converter output", "Ausgang des Umrichters"),
    "grid_phase": ("Grid phases", "Netzphasen"),
    "pv_dc_input": ("PV input power", "PV-Eingangsleistung"),
    "pv_electrical_topology": ("PV strings and inputs", "PV-Strings und Eingänge"),
    "manufacturer_pair": ("Manufacturer pairing", "Herstellerangaben zur Kombination"),
    "modules_per_stack": ("Module count", "Anzahl der Module"),
    "parallel_stacks": ("Parallel arrangement", "Parallelschaltung"),
    "required_accessory": ("Required accessory", "Erforderliches Zubehör"),
    "battery_voltage": ("Battery voltage", "Batteriespannung"),
    "battery_sales_unit": ("Sales unit", "Verkaufseinheit"),
    "usable_energy": ("Usable energy", "Nutzbare Speicherenergie"),
    "continuous_battery_ac_output": (
        "Continuous AC discharge power",
        "AC-Dauerleistung bei Entladung",
    ),
    "continuous_battery_ac_charge": (
        "Continuous AC charge power",
        "AC-Dauerleistung bei Ladung",
    ),
    "scenario_operating_mode": ("Scenario operating mode", "Betriebsart im Szenario"),
    "scenario_parameter_basis": (
        "Storage losses and operating conditions",
        "Speicherverluste und Betriebsbedingungen",
    ),
    "scenario_model_domain": (
        "Converter ports and system topology",
        "Umrichteranschlüsse und Systemtopologie",
    ),
    "battery_discharge_path": ("Battery discharge path", "Entladepfad der Batterie"),
    "backup_mode": ("Backup transfer", "Umschaltung auf Ersatzstrom"),
    "integrated_sales_unit": (
        "Integrated storage system",
        "Integriertes Speichersystem",
    ),
    "accessory_quantity": ("Accessory quantity", "Menge des Zubehörs"),
}
