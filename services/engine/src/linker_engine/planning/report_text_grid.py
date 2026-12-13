"""Grid declarations and network-operator inputs. English and formal German."""

GRID = {
    "eu_rule_field_gb_permanently_wired": (
        "Is all generation at the premises permanently wired?",
        "Sind alle Erzeugungseinheiten am Standort fest angeschlossen?",
    ),
    "country_rule_input_gb_permanently_wired": (
        "Is all generation at the premises permanently wired?",
        "Sind alle Erzeugungseinheiten am Standort fest angeschlossen?",
    ),
    "grid_bundled_scope_IT": (
        "Compare the total generating power at the low-voltage grid connection with the CEI interface protection requirement.",
        "Vergleichen Sie die Gesamterzeugungsleistung am Niederspannungsanschluss mit der CEI-Vorgabe zum Schnittstellenschutz.",
    ),
    "grid_bundled_scope_ES": (
        "Check the permit route for generation supplying on-site consumption under Article 7 of RD 244/2019. For PV, use the installed power defined in Article 3(h).",
        "Prüfen Sie das Genehmigungsverfahren für Erzeugungsanlagen zum Eigenverbrauch nach Artikel 7 des RD 244/2019. Verwenden Sie bei PV die installierte Leistung nach Artikel 3(h).",
    ),
    "grid_bundled_scope_GB": (
        "Check the low-voltage connection route under ENA G98 for England, Scotland and Wales. Use the aggregate registered current per phase at nominal 230 V.",
        "Prüfen Sie das Niederspannungs-Anschlussverfahren nach ENA G98 für England, Schottland und Wales. Verwenden Sie den registrierten Gesamtstrom je Phase bei 230 V Nennspannung.",
    ),
    "grid_bundled_scope_PL": (
        "Check the statutory power and voltage limits for a renewable electricity microinstallation.",
        "Prüfen Sie die gesetzlichen Leistungs- und Spannungsgrenzen für eine Mikroanlage zur Stromerzeugung aus erneuerbaren Energien.",
    ),
    "grid_bundled_scope_BE": (
        "Check the standard AC power limits in Synergrid C10/11 for a small plant at a low-voltage connection. Count hybrid equipment under generation and separate storage under storage.",
        "Prüfen Sie die regulären AC-Leistungsgrenzen aus Synergrid C10/11 für Kleinanlagen am Niederspannungsanschluss. Zählen Sie Hybridgeräte zur Erzeugung und separate Speicher zur Speicherleistung.",
    ),
    "grid_bundled_scope_CH": (
        "Check the control interface for new generating installations up to 250 kW on the Swiss low-voltage network (NE7).",
        "Prüfen Sie die Steuerschnittstelle für neue Erzeugungsanlagen bis 250 kW im Schweizer Niederspannungsnetz (NE7).",
    ),
    "eu_rule_field_power_kw": (
        "Total installed generating power",
        "Installierte Gesamterzeugungsleistung",
    ),
    "eu_rule_field_connection_voltage_kv": (
        "Nominal network voltage at the connection point",
        "Netznennspannung am Anschlusspunkt",
    ),
    "eu_rule_field_apparent_power_kva": (
        "Installed apparent power",
        "Installierte Scheinleistung",
    ),
    "eu_rule_field_gb_in_great_britain": (
        "Is the site in England, Scotland or Wales?",
        "Liegt der Standort in England, Schottland oder Wales?",
    ),
    "eu_rule_field_current_per_phase_a": (
        "Total registered generating current on the most heavily loaded phase",
        "Registrierter Gesamterzeugungsstrom auf der am stärksten belasteten Phase",
    ),
    "eu_rule_field_gb_type_tested": (
        "Is all generating equipment fully type-tested to G98?",
        "Sind alle Erzeugungseinheiten vollständig nach G98 typgeprüft?",
    ),
    "eu_rule_field_gb_multiple_premises": (
        "Does this project cover multiple premises in a close geographic region?",
        "Umfasst dieses Projekt mehrere räumlich nahe beieinanderliegende Standorte?",
    ),
    "eu_rule_field_es_export_surplus": (
        "Will this self-consumption installation export surplus electricity?",
        "Wird diese Eigenverbrauchsanlage überschüssigen Strom einspeisen?",
    ),
    "eu_rule_field_es_serviced_urban_land": (
        "Is the site on urbanised land with all legally required infrastructure and services?",
        "Liegt die Anlage auf städtebaulich erschlossenem Land mit der gesetzlich erforderlichen Infrastruktur und Versorgung?",
    ),
    "eu_rule_field_be_three_phase": (
        "Is this a three-phase connection?",
        "Ist der Netzanschluss dreiphasig?",
    ),
    "eu_rule_field_be_generation_kva": (
        "Maximum AC power of generating units including hybrids (enter 0 if none)",
        "Maximale AC-Scheinleistung der Erzeugungseinheiten einschließlich Hybridgeräten (0, falls keine vorhanden)",
    ),
    "eu_rule_field_be_storage_kva": (
        "Maximum AC power of separate storage units (enter 0 if none)",
        "Maximale AC-Scheinleistung der separaten Speichereinheiten (0, falls keine vorhanden)",
    ),
    "eu_rule_field_ch_new_installation": (
        "Is this a new generating installation?",
        "Handelt es sich um eine neue Erzeugungsanlage?",
    ),
    "eu_rule_field_voltage_level": (
        "Network voltage level at the site connection",
        "Netzebene am Standortanschluss",
    ),
    "country_rule_input_gb_in_great_britain": (
        "Is the site in England, Scotland or Wales?",
        "Liegt der Standort in England, Schottland oder Wales?",
    ),
    "country_rule_input_current_per_phase_a": (
        "Total registered generating current on the most heavily loaded phase",
        "Registrierter Gesamterzeugungsstrom auf der am stärksten belasteten Phase",
    ),
    "country_rule_input_gb_type_tested": (
        "Is all generating equipment fully type-tested to G98?",
        "Sind alle Erzeugungseinheiten vollständig nach G98 typgeprüft?",
    ),
    "country_rule_input_gb_multiple_premises": (
        "Does this project cover multiple premises in a close geographic region?",
        "Umfasst dieses Projekt mehrere räumlich nahe beieinanderliegende Standorte?",
    ),
    "country_rule_input_es_export_surplus": (
        "Will this self-consumption installation export surplus electricity?",
        "Wird diese Eigenverbrauchsanlage überschüssigen Strom einspeisen?",
    ),
    "country_rule_input_es_serviced_urban_land": (
        "Is the site on urbanised land with all legally required infrastructure and services?",
        "Liegt die Anlage auf städtebaulich erschlossenem Land mit der gesetzlich erforderlichen Infrastruktur und Versorgung?",
    ),
    "country_rule_input_be_three_phase": (
        "Is this a three-phase connection?",
        "Ist der Netzanschluss dreiphasig?",
    ),
    "country_rule_input_be_generation_kva": (
        "Maximum AC power of generating units including hybrids (enter 0 if none)",
        "Maximale AC-Scheinleistung der Erzeugungseinheiten einschließlich Hybridgeräten (0, falls keine vorhanden)",
    ),
    "country_rule_input_be_storage_kva": (
        "Maximum AC power of separate storage units (enter 0 if none)",
        "Maximale AC-Scheinleistung der separaten Speichereinheiten (0, falls keine vorhanden)",
    ),
    "country_rule_input_ch_new_installation": (
        "Is this a new generating installation?",
        "Handelt es sich um eine neue Erzeugungsanlage?",
    ),
    "country_rule_input_voltage_level": (
        "Network voltage level at the site connection",
        "Netzebene am Standortanschluss",
    ),
    "grid_declarations": (
        "Grid connection details entered for this project",
        "Angaben zum Netzanschluss dieses Projekts",
    ),
    "grid_declaration_basis": (
        "These details were entered for this project. Confirm them with the responsible grid operator.",
        "Diese Angaben stammen aus dem Projekt. Bitte bestätigen Sie sie mit dem zuständigen Netzbetreiber.",
    ),
    "grid_dso": ("Grid operator", "Netzbetreiber"),
    "grid_dso_source": ("Grid operator source", "Quelle zum Netzbetreiber"),
    "grid_voltage": (
        "Voltage at the grid connection point",
        "Spannungsebene am Netzanschlusspunkt",
    ),
    "grid_low": ("Low voltage", "Niederspannung"),
    "grid_medium": ("Medium voltage", "Mittelspannung"),
    "grid_high": ("High voltage", "Hochspannung"),
    "grid_tab_title": ("Connection conditions", "Anschlussbedingungen"),
    "grid_tab_source": (
        "Source of the connection conditions",
        "Quelle der Anschlussbedingungen",
    ),
    "grid_edition": ("Document edition", "Dokumentausgabe"),
    "grid_tab_date": ("Document date", "Dokumentdatum"),
    "grid_evidence": ("Grid connection review", "Prüfung des Netzanschlusses"),
    "grid_de_scope": (
        "Check the local connection conditions for the voltage level at the grid connection point. Electrical evidence for a generating unit is a separate part of this review.",
        "Prüfen Sie die örtlichen Anschlussbedingungen für die Spannungsebene am Netzanschlusspunkt. Die elektrischen Nachweise der Erzeugungseinheit sind gesondert zu prüfen.",
    ),
    "grid_no_rule": (
        "No verified grid-connection rule pack is bundled for this country. German TAB requirements are not assumed, and the local grid operator's published connection rules are checked during project engineering and inquiry handling.",
        "Für dieses Land ist kein geprüftes Regelwerk zum Netzanschluss als automatisierte Prüfung hinterlegt. Deutsche TAB werden nicht vorausgesetzt; die veröffentlichten Anschlussbedingungen des örtlichen Netzbetreibers werden bei der Projektierung und im Zuge der Anfrage geprüft.",
    ),
    "grid_rule_pack_status": ("National rule pack", "Nationales Regelwerk"),
    "grid_rule_pack_bundled": (
        "Bundled versioned reading available; local operator verification remains open",
        "Versionierte Einordnung hinterlegt; örtliche Netzbetreiberprüfung bleibt offen",
    ),
    "grid_rule_pack_missing": (
        "Not bundled as an automated rule pack",
        "Kein automatisiertes Regelwerk hinterlegt",
    ),
    "grid_bundled_scope_DE": (
        "Linker bundles a dated statutory and technical rule reading for Germany (EnWG §19, VDE-AR-N 4110:2023-09 scope, and EEG 2023 § 9(2), (3)). Check the local grid operator's technical connection conditions (TAB) for the voltage level at the grid connection point. Electrical evidence for a generating unit, operator territory verification, and connection permission remain separate checks.",
        "Für Deutschland enthält Linker eine datierte Einordnung einschlägiger Vorschriften (EnWG §19, Anwendungsbereich der VDE-AR-N 4110:2023-09 sowie EEG 2023 § 9 Absatz 2 und 3). Prüfen Sie die örtlichen Technischen Anschlussbedingungen (TAB) des zuständigen Netzbetreibers für die Spannungsebene am Netzanschlusspunkt. Die elektrischen Nachweise der Erzeugungseinheit, die Prüfung des Netzgebiets und die Anschlusszusage des Netzbetreibers sind gesondert zu führen.",
    ),
    "grid_bundled_scope_FR": (
        "Linker bundles a dated national rule reading for France (Arrêté du 9 juin 2020, Article 35, and Enedis total self-consumption / CACSI guidance where selected). Local distribution operator conditions, operator territory verification, and grid connection permission still require project-specific verification.",
        "Für Frankreich enthält Linker eine datierte Einordnung der nationalen Anschlussregeln (Arrêté du 9 juin 2020, Article 35 sowie bei vollständiger Eigenversorgung die Enedis-Hinweise zu CACSI). Die örtlichen Vorgaben des Verteilnetzbetreibers, das Netzgebiet und die Anschlusszusage sind weiterhin projektspezifisch zu prüfen.",
    ),
    "grid_bundled_scope_NL": (
        "Linker bundles a dated national rule reading for the Netherlands (Systeemcode elektriciteit 2026, Article 2.9(3)(a), (g)). Local grid operator conditions, operator territory verification, and grid connection permission still require project-specific verification.",
        "Für die Niederlande enthält Linker eine datierte Einordnung der nationalen Netzregeln (Systeemcode elektriciteit 2026, Artikel 2.9 Absatz 3 Buchstaben a und g). Die örtlichen Vorgaben des Netzbetreibers, das Netzgebiet und die Anschlusszusage sind weiterhin projektspezifisch zu prüfen.",
    ),
    "grid_bundled_scope_AT": (
        "Linker bundles a dated national rule reading for Austria (TOR Stromerzeugungsanlagen Typ A Version 1.4, BGBl. II Nr. 301/2026, and Elektrizitätswirtschaftsgesetz ElWG). Local grid operator conditions, operator territory verification, and grid connection permission still require project-specific verification.",
        "Für Österreich enthält Linker eine datierte Einordnung der nationalen Anschlussregeln (TOR Stromerzeugungsanlagen Typ A Version 1.4, BGBl. II Nr. 301/2026 sowie Elektrizitätswirtschaftsgesetz ElWG). Die örtlichen Vorgaben des Verteilernetzbetreibers, das Netzgebiet und die Anschlusszusage sind weiterhin projektspezifisch zu prüfen.",
    ),
    "grid_bundled_scope_SE": (
        "Linker bundles a dated national rule reading for Sweden (EIFS 2018:2, Commission Regulation (EU) 2016/631 RfG, and Ellagen 1997:857). Local grid operator conditions, operator territory verification, and grid connection permission still require project-specific verification.",
        "Für Schweden enthält Linker eine datierte Einordnung der nationalen Anschlussregeln (EIFS 2018:2, Verordnung (EU) 2016/631 RfG sowie Ellagen 1997:857). Die örtlichen Vorgaben des Netzbetreibers, das Netzgebiet und die Anschlusszusage sind weiterhin projektspezifisch zu prüfen.",
    ),
    "grid_bundled_unfilled_DE": (
        "Linker bundles a dated rule reading for Germany (EnWG §19, VDE-AR-N 4110:2023-09, and EEG 2023 § 9(2), (3)), while local grid-operator TAB conditions and operator permission remain unassessed because no grid-connection details were entered. Provide the responsible grid operator, connection voltage level, applicable TAB document, and German rule inputs (rule date, installed power, control-test stage, and EEG remuneration) to evaluate these checks.",
        "Für Deutschland enthält Linker eine datierte Regelwerks-Einordnung (EnWG §19, VDE-AR-N 4110:2023-09 und EEG 2023 § 9 Absatz 2 und 3). Da keine Netzanschlussangaben hinterlegt sind, bleiben die örtlichen TAB des Netzbetreibers und die Anschlusszusage hier ungeprüft. Geben Sie den zuständigen Netzbetreiber, die Spannungsebene am Netzanschlusspunkt, das maßgebliche TAB-Dokument sowie die deutschen Regelungseingaben (Regelungsdatum, installierte Leistung, Stand der Ansteuerungsprüfung und EEG-Vergütungsform) an, um diese Prüfung auszuführen.",
    ),
    "grid_bundled_unfilled_FR": (
        "Linker bundles a dated rule reading for France (Arrêté du 9 juin 2020, Article 35, and Enedis total self-consumption / CACSI guidance), while local connection conditions remain unassessed because no grid-connection details were entered. Provide the responsible grid operator, connection voltage level, applicable connection conditions, and French rule inputs (rule date, declared Pmax, connection-point voltage in kV, and Enedis self-consumption status) to evaluate these checks.",
        "Für Frankreich enthält Linker eine datierte Einordnung der nationalen Anschlussregeln (Arrêté du 9 juin 2020, Article 35 sowie Enedis-Hinweise zur vollständigen Eigenversorgung / CACSI). Da keine Netzanschlussangaben hinterlegt sind, bleiben die örtlichen Anschlussbedingungen hier ungeprüft. Geben Sie den zuständigen Netzbetreiber, die Spannungsebene am Netzanschlusspunkt, die geltenden Anschlussbedingungen sowie die französischen Regelungseingaben (Regelungsdatum, Pmax, Anschlussspannung in kV und Enedis-Eigenverbrauchsstatus) an, um diese Prüfung auszuführen.",
    ),
    "grid_bundled_unfilled_NL": (
        "Linker bundles a dated rule reading for the Netherlands (Systeemcode elektriciteit 2026, Article 2.9(3)(a), (g)), while local connection conditions remain unassessed because no grid-connection details were entered. Provide the responsible grid operator, connection voltage level, applicable connection conditions, and Dutch rule inputs (rule date and maximum active storage power) to evaluate these checks.",
        "Für die Niederlande enthält Linker eine datierte Einordnung der nationalen Netzregeln (Systeemcode elektriciteit 2026, Artikel 2.9 Absatz 3 Buchstaben a und g). Da keine Netzanschlussangaben hinterlegt sind, bleiben die örtlichen Anschlussbedingungen hier ungeprüft. Geben Sie den zuständigen Netzbetreiber, die Spannungsebene am Netzanschlusspunkt, die geltenden Anschlussbedingungen sowie die niederländischen Regelungseingaben (Regelungsdatum und maximale Wirkleistung des Speichers) an, um diese Prüfung auszuführen.",
    ),
    "grid_bundled_unfilled_AT": (
        "Linker bundles a dated rule reading for Austria (TOR Stromerzeugungsanlagen Typ A Version 1.4, BGBl. II Nr. 301/2026, and Elektrizitätswirtschaftsgesetz ElWG), while local connection conditions remain unassessed because no grid-connection details were entered. Provide the responsible grid operator, connection voltage level, applicable connection conditions, and Austrian rule inputs (rule date, maximum capacity, apparent power in kVA, net active power in kW, voltage in kV, change status, and conformity path) to evaluate these checks.",
        "Für Österreich enthält Linker eine datierte Einordnung der nationalen Anschlussregeln (TOR Stromerzeugungsanlagen Typ A Version 1.4, BGBl. II Nr. 301/2026 sowie Elektrizitätswirtschaftsgesetz ElWG). Da keine Netzanschlussangaben hinterlegt sind, bleiben die örtlichen Anschlussbedingungen hier ungeprüft. Geben Sie den zuständigen Netzbetreiber, die Spannungsebene am Netzanschlusspunkt, die geltenden Anschlussbedingungen sowie die österreichischen Regelungseingaben (Regelungsdatum, Maximalkapazität, Scheinleistung in kVA, netzwirksame Leistung in kW, Spannung in kV, Änderungsstatus und Konformitätsnachweis) an, um diese Prüfung auszuführen.",
    ),
    "grid_bundled_unfilled_SE": (
        "Linker bundles a dated rule reading for Sweden (EIFS 2018:2, Commission Regulation (EU) 2016/631 RfG, and Ellagen 1997:857), while local connection conditions remain unassessed because no grid-connection details were entered. Provide the responsible grid operator, connection voltage level, applicable connection conditions, and Swedish rule inputs (rule date, RfG maximum capacity, connection voltage in kV, feed-in power in kW, and modification status) to evaluate these checks.",
        "Für Schweden enthält Linker eine datierte Einordnung der nationalen Anschlussregeln (EIFS 2018:2, Verordnung (EU) 2016/631 RfG sowie Ellagen 1997:857). Da keine Netzanschlussangaben hinterlegt sind, bleiben die örtlichen Anschlussbedingungen hier ungeprüft. Geben Sie den zuständigen Netzbetreiber, die Spannungsebene am Netzanschlusspunkt, die geltenden Anschlussbedingungen sowie die schwedischen Regelungseingaben (Regelungsdatum, RfG-Maximalkapazität, Anschlussspannung in kV, Einspeiseleistung in kW und Änderungsstatus) an, um diese Prüfung auszuführen.",
    ),
    "grid_missing_country_rule_inputs": (
        "national rule inputs",
        "nationale Regelungseingaben",
    ),
    "grid_country_not_specified": (
        "Not specified",
        "Nicht angegeben",
    ),
    "grid_no_country_gap": (
        "No site country was specified for this project, so neither a national rule pack nor local grid-operator connection conditions could be evaluated. German TAB requirements are not assumed. Specify the site country and local grid operator details so connection rules can be reviewed during project engineering and inquiry handling.",
        "Für dieses Projekt wurde kein Standortland angegeben, sodass weder ein nationales Regelwerk noch örtliche Netzbetreiberbedingungen ausgewertet werden konnten. Deutsche TAB werden nicht vorausgesetzt. Geben Sie das Standortland und den zuständigen Netzbetreiber an, damit die Anschlussregeln bei der Projektierung und im Zuge der Anfrage geprüft werden können.",
    ),
    "grid_to_supply": ("Project details still needed", "Noch benötigte Projektangaben"),
    "grid_missing_country_code": ("site country", "Land des Standorts"),
    "grid_missing_dso_name": ("grid operator", "Netzbetreiber"),
    "grid_missing_dso_source_url": (
        "source for the grid operator",
        "Quelle zum zuständigen Netzbetreiber",
    ),
    "grid_missing_voltage_level": (
        "connection voltage level",
        "Spannungsebene am Netzanschlusspunkt",
    ),
    "grid_missing_tab.source_url": (
        "source of the connection conditions",
        "Quelle der Anschlussbedingungen",
    ),
    "grid_missing_tab.edition_or_date": (
        "document edition or date",
        "Ausgabe oder Datum des Dokuments",
    ),
    "grid_all_entered": (
        "All requested details entered",
        "Alle angeforderten Angaben vorhanden",
    ),
    "grid_territory_tab": (
        "Operator territory and applicable conditions",
        "Netzgebiet und geltende Anschlussbedingungen",
    ),
    "grid_unverified": (
        "Independent verification pending",
        "Unabhängige Prüfung ausstehend",
    ),
    "grid_permission": ("Permission to connect", "Zustimmung zum Netzanschluss"),
    "grid_no_permission": (
        "No approval evidenced in this assessment",
        "In dieser Prüfung ist keine Zustimmung nachgewiesen",
    ),
    "grid_source_read": ("Source reviewed", "Quelle geprüft am"),
    "country_rule_input_rule_date": ("rule date", "Regelungsdatum"),
    "country_rule_input_power_kw": ("declared power", "angegebene Leistung"),
    "country_rule_input_connection_voltage_kv": (
        "connection-point voltage",
        "Spannung am Netzanschlusspunkt",
    ),
    "country_rule_input_de_before_control_test": (
        "meter and control-test stage",
        "Stand von Messsystem und Ansteuerungsprüfung",
    ),
    "country_rule_input_de_remuneration": ("EEG remuneration", "EEG-Vergütungsform"),
    "country_rule_input_de_plug_in_exception": (
        "complete plug-in solar exception",
        "vollständige Steckersolar-Ausnahme",
    ),
    "country_rule_input_apparent_power_kva": (
        "apparent power at the connection point",
        "Scheinleistung am Netzanschlusspunkt",
    ),
    "country_rule_input_at_existing_installation_change": (
        "existing installation being changed",
        "Änderung einer bestehenden Anlage",
    ),
    "country_rule_input_at_change_previous_power_kw": (
        "maximum capacity before the change",
        "Maximalkapazität vor der Änderung",
    ),
    "country_rule_input_net_active_power_kw": (
        "agreed net active power",
        "vereinbarte netzwirksame Leistung",
    ),
    "country_rule_input_at_conformity_basis": (
        "declared conformity path",
        "angegebener Konformitätsnachweis",
    ),
    "country_rule_input_se_export_power_kw": (
        "possible feed-in power",
        "mögliche Einspeiseleistung",
    ),
    "country_rule_input_se_existing_installation_change": (
        "existing module being changed",
        "Änderung eines bestehenden Moduls",
    ),
}
