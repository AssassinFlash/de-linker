"""Country-specific rule identities and recorded results. English and formal German."""

RULES = {
    "country_rule_gb_plug_in_scope": (
        "Plug-in equipment has separate G98 requirements. Confirm the specific unit and connection route with the DNO.",
        "Für steckerfertige Geräte gelten besondere G98-Anforderungen. Klären Sie Gerät und Anschlussverfahren mit dem Verteilnetzbetreiber.",
    ),
    "country_rule_it_lv_generation_spi": (
        "Italy · LV generator interface protection",
        "Italien · Schnittstellenschutz am Niederspannungsnetz",
    ),
    "country_rule_es_self_consumption": (
        "Spain · self-consumption connection permits",
        "Spanien · Netzanschlussgenehmigungen für Eigenverbrauch",
    ),
    "country_rule_gb_lv_microgeneration": (
        "Great Britain · LV generation connection route",
        "Großbritannien · Verfahren für Erzeugungsanlagen am Niederspannungsnetz",
    ),
    "country_rule_pl_renewable_electric_installation": (
        "Poland · renewable electricity microinstallation",
        "Polen · Mikroanlage zur Stromerzeugung aus erneuerbaren Energien",
    ),
    "country_rule_be_small_plant_limits": (
        "Belgium · small generating plant power limits",
        "Belgien · Leistungsgrenzen für kleine Erzeugungsanlagen",
    ),
    "country_rule_ch_lv_generation_control": (
        "Switzerland · LV generation control interface",
        "Schweiz · Steuerschnittstelle am Niederspannungsnetz",
    ),
    "country_rule_it_interface_protection": (
        "Interface protection at the LV connection",
        "Schnittstellenschutz am Niederspannungsanschluss",
    ),
    "country_rule_es_generation_access": (
        "Access and connection permits for generation",
        "Zugangs- und Anschlussgenehmigungen für die Erzeugung",
    ),
    "country_rule_gb_connection_route": (
        "Application to the distribution network operator",
        "Anmeldung beim Verteilnetzbetreiber",
    ),
    "country_rule_pl_microinstallation_scope": (
        "Statutory electrical microinstallation category",
        "Gesetzliche Einstufung als elektrische Mikroanlage",
    ),
    "country_rule_be_small_plant_power": (
        "Power criterion for a small generating plant",
        "Leistungskriterium für eine kleine Erzeugungsanlage",
    ),
    "country_rule_ch_dso_interface": (
        "Power control by the network operator",
        "Leistungssteuerung durch den Netzbetreiber",
    ),
    "country_rule_outside_lv_scope": (
        "This reading covers connections to the low-voltage network. Ask the operator for the procedure at your connection voltage.",
        "Diese Auswertung gilt für Anschlüsse an das Niederspannungsnetz. Fragen Sie Ihren Netzbetreiber nach dem Verfahren für Ihre Anschlussspannung.",
    ),
    "country_rule_it_integrated_or_dedicated": (
        "Up to 11.08 kW total generating power, CEI permits interface protection integrated in the converter or a dedicated protection relay. Confirm device conformity and the TICA connection procedure with your operator.",
        "Bis einschließlich 11,08 kW Gesamterzeugungsleistung erlaubt CEI einen im Umrichter integrierten Schnittstellenschutz oder ein separates Schutzrelais. Klären Sie Gerätekonformität und TICA-Anschlussverfahren mit Ihrem Netzbetreiber.",
    ),
    "country_rule_it_dedicated_relay": (
        "Above 11.08 kW total generating power, a dedicated interface protection relay is required. Confirm the relay and the TICA connection procedure with your operator.",
        "Oberhalb von 11,08 kW Gesamterzeugungsleistung ist ein separates Schnittstellenschutzrelais erforderlich. Klären Sie das Relais und das TICA-Anschlussverfahren mit Ihrem Netzbetreiber.",
    ),
    "country_rule_es_generation_permit_exempt": (
        "The declared generation is exempt from access and connection permits under Article 7. Check permits for the consumption connection and other local requirements separately.",
        "Die angegebene Erzeugungsanlage ist nach Artikel 7 von der Zugangs- und Anschlussgenehmigung befreit. Prüfen Sie die Genehmigungen für den Verbrauchsanschluss und weitere örtliche Anforderungen gesondert.",
    ),
    "country_rule_es_generation_permits": (
        "This surplus generation requires access and connection permits. Check the consumption connection separately.",
        "Für diese Erzeugungsanlage mit Überschusseinspeisung sind Zugangs- und Anschlussgenehmigungen erforderlich. Prüfen Sie den Verbrauchsanschluss gesondert.",
    ),
    "country_rule_gb_single_g98_notice": (
        "For this fully type-tested single-premises installation within the G98 current limit, notify the DNO within 28 days of commissioning. Confirm the installation and documentation requirements.",
        "Melden Sie diese vollständig typgeprüfte Anlage an einem einzelnen Standort innerhalb der G98-Stromgrenze spätestens 28 Tage nach Inbetriebnahme beim Verteilnetzbetreiber. Prüfen Sie die Installations- und Dokumentationsanforderungen.",
    ),
    "country_rule_gb_cluster_agreement": (
        "For installations at multiple premises in a close geographic region, obtain prior agreement from the DNO.",
        "Holen Sie vor dem Anschluss mehrerer Anlagen an räumlich nahe beieinanderliegenden Standorten die Zustimmung des Verteilnetzbetreibers ein.",
    ),
    "country_rule_gb_g99_application": (
        "The aggregate current exceeds the G98 limit. Apply to the DNO under G99 before connection.",
        "Der Gesamtstrom übersteigt die G98-Grenze. Stellen Sie vor dem Anschluss einen G99-Antrag beim Verteilnetzbetreiber.",
    ),
    "country_rule_gb_confirm_non_type_tested": (
        "The G98 route requires fully type-tested equipment. Agree the applicable procedure and tests with the DNO before connection.",
        "Das G98-Verfahren setzt vollständig typgeprüfte Geräte voraus. Klären Sie Verfahren und Prüfungen vor dem Anschluss mit dem Verteilnetzbetreiber.",
    ),
    "country_rule_gb_other_territory": (
        "This edition covers England, Scotland and Wales. Confirm the rules for the site with its network operator.",
        "Diese Ausgabe gilt für England, Schottland und Wales. Klären Sie die Vorschriften am Standort mit dem zuständigen Netzbetreiber.",
    ),
    "country_rule_pl_microinstallation": (
        "The renewable electricity installation meets the statutory microinstallation limits. Ask your operator to confirm the notification route and equipment evidence.",
        "Die Anlage zur Stromerzeugung aus erneuerbaren Energien erfüllt die gesetzlichen Grenzen für eine Mikroanlage. Lassen Sie Meldeverfahren und Gerätenachweise vom Netzbetreiber bestätigen.",
    ),
    "country_rule_pl_outside_microinstallation": (
        "This electrical installation is outside the microinstallation limits. Request the connection conditions from your network operator.",
        "Diese elektrische Anlage liegt außerhalb der Grenzen für Mikroanlagen. Fordern Sie die Anschlussbedingungen beim Netzbetreiber an.",
    ),
    "country_rule_be_within_power_limits": (
        "Both AC power totals are within the standard small-plant limits. Check separation protection, storage controls, special cases and regional DSO requirements before selecting the connection procedure.",
        "Beide AC-Leistungssummen liegen innerhalb der regulären Grenzen für Kleinanlagen. Prüfen Sie Entkupplungsschutz, Speichersteuerung, Sonderfälle und regionale Netzbetreibervorgaben, bevor Sie das Anschlussverfahren wählen.",
    ),
    "country_rule_be_above_power_limits": (
        "At least one AC power total exceeds the three-phase small-plant limit. Ask the DSO for the applicable connection procedure.",
        "Mindestens eine AC-Leistungssumme übersteigt die dreiphasige Kleinanlagengrenze. Erfragen Sie das Anschlussverfahren beim Netzbetreiber.",
    ),
    "country_rule_be_check_local_single_phase_limit": (
        "At least one AC power total exceeds 5 kVA. Check whether the regional DSO publishes a higher single-phase limit.",
        "Mindestens eine AC-Leistungssumme übersteigt 5 kVA. Prüfen Sie, ob Ihr regionaler Netzbetreiber eine höhere einphasige Grenze veröffentlicht hat.",
    ),
    "country_rule_be_no_generating_units": (
        "Enter the generating or storage equipment present at this connection.",
        "Geben Sie die am Anschluss vorhandenen Erzeugungs- oder Speichereinheiten an.",
    ),
    "country_rule_ch_remote_disconnect": (
        "For this new LV installation, provide the emergency interface for reducing feed-in to zero. Agree the implementation with the DSO.",
        "Sehen Sie bei dieser neuen Niederspannungsanlage eine Schnittstelle zur Notabsenkung der Einspeisung auf null vor. Stimmen Sie die Ausführung mit dem Netzbetreiber ab.",
    ),
    "country_rule_ch_power_reduction": (
        "In addition to emergency reduction to zero, provide a technical interface for the DSO to reduce active feed-in at any time.",
        "Sehen Sie neben der Notabsenkung auf null eine technische Schnittstelle vor, mit der der Netzbetreiber die Wirkleistungseinspeisung jederzeit reduzieren kann.",
    ),
    "country_rule_ch_above_interface_scope": (
        "Above 250 kW, confirm the interface under section 6.5.2 with the DSO.",
        "Stimmen Sie die Schnittstelle oberhalb von 250 kW nach Abschnitt 6.5.2 mit Ihrem Netzbetreiber ab.",
    ),
    "country_rule_ch_existing": (
        "For an existing installation, ask your DSO whether the new-installation provisions apply to the planned change.",
        "Klären Sie bei einer Bestandsanlage mit dem Netzbetreiber, ob die Anforderungen an Neuanlagen für Ihre Änderung gelten.",
    ),
    "country_rule_title": (
        "Dated national rule reading",
        "Landesregel zum gewählten Datum",
    ),
    "country_rule_scope": (
        "This is a conditional reference for the selected rule date and declared project scope and values. Verify whether the cited rules apply today and on the project's grid connection date. The grid operator, connection voltage, local requirements, equipment compliance and grid permission need separate verification.",
        "Diese bedingte Orientierung bezieht sich auf das gewählte Regelungsdatum und die angegebenen Projektbedingungen und Werte. Prüfen Sie, ob die zitierten Regeln aktuell und zum Netzanschlussdatum des Projekts gelten. Netzbetreiber, Anschlussspannung, örtliche Anforderungen, Gerätekonformität und Anschlussgenehmigung müssen gesondert geprüft werden.",
    ),
    "country_rule_date": ("Rule date", "Regelungsdatum"),
    "country_rule_basis": ("Power basis", "Leistungsbezug"),
    "country_rule_fr_generation_pmax": (
        "French generation-unit Pmax",
        "Pmax der französischen Erzeugungseinheit",
    ),
    "country_rule_nl_storage_max_active": (
        "Dutch storage-unit maximum deliverable active power",
        "Maximal abgebbare Wirkleistung der niederländischen Speichereinheit",
    ),
    "country_rule_de_pv_installed": (
        "Installed solar power under EEG § 9",
        "Installierte PV-Leistung nach EEG § 9",
    ),
    "country_rule_at_tor_typ_a_max_capacity": (
        "Austrian maximum capacity Pmax under TOR Erzeuger Typ A",
        "Maximalkapazität Pmax nach TOR Erzeuger Typ A (Österreich)",
    ),
    "country_rule_power": ("Declared power", "Angegebene Leistung"),
    "country_rule_voltage": (
        "Connection-point voltage",
        "Spannung am Netzanschlusspunkt",
    ),
    "country_rule_before_test": (
        "Meter or control equipment missing, or first successful control test pending",
        "Messsystem oder Steuerungseinrichtung fehlt oder erste erfolgreiche Ansteuerungsprüfung steht aus",
    ),
    "country_rule_remuneration": ("EEG remuneration", "EEG-Vergütungsform"),
    "country_rule_feed_in_or_tenant": (
        "Feed-in tariff or tenant-electricity supplement",
        "Einspeisevergütung oder Mieterstromzuschlag",
    ),
    "country_rule_other": ("Other or none", "Andere oder keine"),
    "country_rule_plug_in": (
        "Complete plug-in solar exception",
        "Vollständige Steckersolar-Ausnahme",
    ),
    "country_rule_full_self_consumption": (
        "Full self-consumption without public-grid injection",
        "Vollständiger Eigenverbrauch ohne Einspeisung ins öffentliche Netz",
    ),
    "country_rule_yes": ("Yes", "Ja"),
    "country_rule_no": ("No", "Nein"),
    "country_rule_unknown": ("Not stated", "Nicht angegeben"),
    "country_rule_conditional": ("Conditional", "Bedingt"),
    "country_rule_unresolved": ("Unresolved", "Offen"),
    "country_rule_result": ("Result", "Ergebnis"),
    "country_rule_missing": ("Information still missing", "Noch fehlende Angaben"),
    "country_rule_source": ("Source", "Quelle"),
    "country_rule_snapshot": ("Evidence snapshot date", "Stand der Quellenprüfung"),
    "country_rule_hash": ("Source text SHA-256", "SHA-256 des Quellentextes"),
    "country_rule_fr_generation_type": (
        "French generation-unit category",
        "Kategorie der französischen Erzeugungseinheit",
    ),
    "country_rule_nl_storage_type": (
        "Dutch storage-unit corresponding requirements",
        "Entsprechende Anforderungen für die niederländische Speichereinheit",
    ),
    "country_rule_nl_storage_lfsm": (
        "Dutch storage-unit LFSM-U droop",
        "LFSM-U / Statik bei Unterfrequenz der niederländischen Speichereinheit",
    ),
    "country_rule_de_eeg_control": (
        "EEG pre-test remote control",
        "EEG-Fernsteuerung vor erfolgreicher Prüfung",
    ),
    "country_rule_de_eeg_export": (
        "EEG pre-test export limitation",
        "EEG-Einspeisebegrenzung vor erfolgreicher Prüfung",
    ),
    "country_rule_fr_enedis_declaration": (
        "Enedis declaration and agreement",
        "Enedis-Anmeldung und Vereinbarung",
    ),
    "country_rule_fr_enedis_certification": (
        "Enedis supporting documentation",
        "Enedis-Unterlagen",
    ),
    "country_rule_at_tor_scope": (
        "Scope of TOR Erzeuger Typ A",
        "Anwendungsbereich der TOR Erzeuger Typ A",
    ),
    "country_rule_at_kleinsterzeugungsanlage": (
        "Kleinsterzeugungsanlage status",
        "Einstufung als Kleinsterzeugungsanlage",
    ),
    "country_rule_at_network_disconnection_protection": (
        "Network disconnection protection",
        "Netzentkupplungsschutz",
    ),
    "country_rule_at_substantial_change": (
        "Substantial change of an existing installation",
        "Wesentliche Änderung einer bestehenden Anlage",
    ),
    "country_rule_in_scope_below_250_kw_and_110_kv": (
        "Inside this TOR part: maximum capacity below 250 kW and connection voltage below 110 kV",
        "Im Anwendungsbereich dieses TOR-Teils: Maximalkapazität unter 250 kW und Anschlussspannung unter 110 kV",
    ),
    "country_rule_outside_scope": (
        "Outside the scope of this TOR part; the cited provisions give no reading for this project",
        "Außerhalb des Anwendungsbereichs dieses TOR-Teils; die zitierten Bestimmungen ergeben für dieses Projekt keine Aussage",
    ),
    "country_rule_kleinsterzeugungsanlage_two_weeks_notice": (
        "Kleinsterzeugungsanlage at up to 0.8 kW maximum capacity: written notice to the network operator at least two weeks before commissioning, and the residual requirements listed in § 2.1",
        "Kleinsterzeugungsanlage bis 0,8 kW Maximalkapazität: schriftliche Verständigung des Netzbetreibers spätestens zwei Wochen vor Inbetriebnahme und die in § 2.1 genannten Restanforderungen",
    ),
    "country_rule_not_kleinsterzeugungsanlage": (
        "Not a Kleinsterzeugungsanlage: the exemption of § 2.1 does not apply",
        "Keine Kleinsterzeugungsanlage: die Ausnahme nach § 2.1 gilt nicht",
    ),
    "country_rule_external_network_disconnection_protection": (
        "External network disconnection protection required above 30 kVA",
        "Externer Netzentkupplungsschutz über 30 kVA erforderlich",
    ),
    "country_rule_automatic_disconnection_device_r25": (
        "Automatic disconnection device under OVE-Richtlinie R 25 permitted up to 30 kVA",
        "Selbsttätig wirkende Freischaltstelle nach OVE-Richtlinie R 25 bis 30 kVA zulässig",
    ),
    "country_rule_new_installation": (
        "New installation; the substantial-change provisions do not apply",
        "Neuanlage; die Bestimmungen zur wesentlichen Änderung greifen nicht",
    ),
    "country_rule_substantial_change_power_increase_above_15_percent": (
        "Maximum capacity increases by more than 15%: the cited example of a substantial change is met",
        "Die Maximalkapazität steigt um mehr als 15 %: das zitierte Beispiel einer wesentlichen Änderung ist erfüllt",
    ),
    "country_rule_power_criterion_not_exceeded_other_criteria_open": (
        "The 15% example is not met; other substantial-change criteria stay open",
        "Das 15-%-Beispiel ist nicht erfüllt; weitere Kriterien einer wesentlichen Änderung bleiben offen",
    ),
    "country_rule_at_connection_route": (
        "Connection route",
        "Anschlussweg",
    ),
    "country_rule_at_conformity_evidence": (
        "Conformity evidence path",
        "Weg des Konformitätsnachweises",
    ),
    "country_rule_notification_route_up_to_20_kw_net_active_power": (
        "Up to 20 kW net active power: notification to the distribution system operator, connection on confirmation or after four weeks without a decision",
        "Bis 20 kW netzwirksame Leistung: Anzeige an den Verteilernetzbetreiber, Anschluss mit Bestätigung oder nach vier Wochen ohne Entscheidung",
    ),
    "country_rule_network_access_contract_required_above_20_kw": (
        "Above 20 kW net active power: a network access contract with the operator is required",
        "Über 20 kW netzwirksame Leistung: ein Netzzugangsvertrag mit dem Netzbetreiber ist erforderlich",
    ),
    "country_rule_declared_austrian_inverter_list": (
        "Declared: entry in the Austrian inverter list. The listing, device and software version still need verification.",
        "Angegeben: Eintrag in der österreichischen Wechselrichterliste. Listeneintrag, Gerät und Softwarestand sind noch zu prüfen.",
    ),
    "country_rule_declared_accredited_r25_report": (
        "Declared: accredited test report under OVE-Richtlinie R 25 including the Austrian settings. The report scope and device version still need verification.",
        "Angegeben: Prüfbericht einer akkreditierten Stelle nach OVE-Richtlinie R 25 einschließlich der österreichischen Einstellungen. Prüfumfang und Gerätestand sind noch zu prüfen.",
    ),
    "country_rule_declared_vde_4105_with_r25_properties": (
        "Declared: VDE-AR-N 4105 report with the additional R 25 properties and Austrian parameters. The report scope and device version still need verification.",
        "Angegeben: Prüfbericht nach VDE-AR-N 4105 mit den zusätzlichen R-25-Eigenschaften und österreichischen Parametern. Prüfumfang und Gerätestand sind noch zu prüfen.",
    ),
    "country_rule_type_a": ("Type A", "Typ A"),
    "country_rule_type_b": ("Type B", "Typ B"),
    "country_rule_type_c": ("Type C", "Typ C"),
    "country_rule_type_d": ("Type D", "Typ D"),
    "country_rule_below_range": (
        "Below the range covered by this rule reading",
        "Unterhalb des Bereichs dieser Regelbetrachtung",
    ),
    "country_rule_missing_inputs": (
        "More project information is needed",
        "Weitere Projektangaben sind erforderlich",
    ),
    "country_rule_outside_version": (
        "The chosen date is outside the documented version",
        "Das gewählte Datum liegt außerhalb der dokumentierten Fassung",
    ),
    "country_rule_statism_2_percent": (
        "2% in storage and generation modes",
        "2 % im Speicher- und Erzeugungsbetrieb",
    ),
    "country_rule_statism_1_percent": (
        "1% in storage and generation modes",
        "1 % im Speicher- und Erzeugungsbetrieb",
    ),
    "country_rule_boundary_not_established": (
        "The 0.8 kW boundary is not established by this clause",
        "Die Grenze von 0,8 kW ist durch diese Vorschrift nicht geklärt",
    ),
    "country_rule_fetch_and_reduce": (
        "Actual export retrieval and remote reduction",
        "Abruf der Ist-Einspeisung und ferngesteuerte Reduzierung",
    ),
    "country_rule_reduce": ("Remote reduction", "Ferngesteuerte Reduzierung"),
    "country_rule_no_requirement_in_9_2_1_2": (
        "No requirement under § 9(2) sentence 1 nos. 1–2 for this power",
        "Für diese Leistung ergibt sich keine Anforderung aus § 9 Absatz 2 Satz 1 Nummer 1 bis 2",
    ),
    "country_rule_not_this_phase": (
        "The declared project is beyond the pre-test phase; other requirements remain open",
        "Das angegebene Projekt befindet sich nach der Phase vor der Prüfung; weitere Anforderungen bleiben offen",
    ),
    "country_rule_sixty_percent_conditionally": (
        "60% of installed power at the grid connection point, under the stated conditions",
        "60 % der installierten Leistung am Netzverknüpfungspunkt unter den angegebenen Bedingungen",
    ),
    "country_rule_not_in_tariff": (
        "The declared remuneration is outside this 60% provision",
        "Die angegebene Vergütungsform fällt nicht unter diese 60-%-Vorschrift",
    ),
    "country_rule_no_60_percent_in_9_2_2b_3": (
        "No 60% limit from § 9(2) sentence 1 nos. 2(b)–3 for this power",
        "Für diese Leistung ergibt sich keine 60-%-Grenze aus § 9 Absatz 2 Satz 1 Nummer 2 Buchstabe b bis Nummer 3",
    ),
    "country_rule_exempt_plug_in": (
        "The declared plug-in solar exception applies to this provision",
        "Die angegebene Steckersolar-Ausnahme gilt für diese Vorschrift",
    ),
    "country_rule_enedis_declare_cacsi": (
        "Declare the installation through Enedis-Connect and accept the CACSI no-injection agreement",
        "Melden Sie die Anlage über Enedis-Connect an und akzeptieren Sie die CACSI-Vereinbarung ohne Netzeinspeisung",
    ),
    "country_rule_enedis_consuel_or_attestation": (
        "Provide a Consuel certificate or declaration on honour. The source requires Consuel when modifying existing electrical circuits or adding a battery, with a possible plug-and-play exception subject to its stated conditions.",
        "Legen Sie eine Consuel-Bescheinigung oder eine Erklärung auf Ehrenwort vor. Laut Quelle ist bei Änderungen bestehender Stromkreise oder beim Hinzufügen einer Batterie eine Consuel-Bescheinigung erforderlich; für Plug-and-play-Geräte kann unter den dort genannten Bedingungen eine Ausnahme gelten.",
    ),
    "country_rule_se_rfg_maximum_capacity": (
        "Swedish maximum capacity under RfG Article 5",
        "Schwedische Maximalkapazität nach RfG Artikel 5",
    ),
    "country_rule_se_eifs_2018_2": (
        "EIFS 2018:2",
        "EIFS 2018:2",
    ),
    "country_rule_se_rfg_2016_631": (
        "Commission Regulation (EU) 2016/631 (RfG)",
        "Verordnung (EU) 2016/631 (RfG)",
    ),
    "country_rule_se_ellagen_1997_857": (
        "Ellagen (1997:857)",
        "Ellagen (1997:857)",
    ),
    "country_rule_se_module_type": (
        "RfG module type under the Swedish thresholds",
        "RfG-Modultyp nach den schwedischen Schwellenwerten",
    ),
    "country_rule_se_frequency_range": (
        "Frequency range and operating times",
        "Frequenzbereich und Betriebszeiten",
    ),
    "country_rule_se_lfsm_o": (
        "Overfrequency active-power response",
        "Wirkleistungsreaktion bei Überfrequenz",
    ),
    "country_rule_se_voltage_range": (
        "Active-power output over the voltage range",
        "Wirkleistungsabgabe im Spannungsbereich",
    ),
    "country_rule_se_automatic_reconnection": (
        "Conditions for automatic connection",
        "Bedingungen für die automatische Zuschaltung",
    ),
    "country_rule_se_existing_change": (
        "Change to an existing module",
        "Änderung eines bestehenden Moduls",
    ),
    "country_rule_se_connection_duty": (
        "Connection duty and the 43.5 kW notice rule",
        "Anschlusspflicht und die 43,5-kW-Mitteilungsregel",
    ),
    "country_rule_significant_under_article_5_2": (
        "The declared capacity and voltage put the module in one of the RfG Article 5(2) categories",
        "Leistung und Spannung ordnen das Modul einer Kategorie nach RfG Artikel 5 Absatz 2 zu",
    ),
    "country_rule_four_band_range_47_5_to_51_5_hz": (
        "Four bands: 47.5–48.5 Hz for 30 minutes, 48.5–49.0 Hz for 30 minutes, 49.0–51.0 Hz unlimited, 51.0–51.5 Hz for 30 minutes",
        "Vier Bänder: 47,5–48,5 Hz für 30 Minuten, 48,5–49,0 Hz für 30 Minuten, 49,0–51,0 Hz unbegrenzt, 51,0–51,5 Hz für 30 Minuten",
    ),
    "country_rule_lfsm_o_50_5_hz_droop_8_percent": (
        "Reduce active power from a threshold of 50.5 Hz with a primary droop setting of 8%. Disconnection is not an alternative to that reduction.",
        "Reduzierung der Wirkleistung ab einer Schwelle von 50,5 Hz mit einer primären Statik von 8 %. Die Abschaltung ist keine Alternative zu dieser Reduzierung.",
    ),
    "country_rule_voltage_range_90_to_105_percent": (
        "Maintain active-power output between 90% and 105% of the connection-point voltage",
        "Wirkleistungsabgabe zwischen 90 % und 105 % der Spannung am Netzanschlusspunkt beibehalten",
    ),
    "country_rule_automatic_reconnection_47_5_to_50_1_hz_after_3_minutes": (
        "Automatic connection is permitted only after the frequency stayed within 47.5–50.1 Hz for three consecutive minutes; the power increase stays unconstrained below 49.9 Hz, at most 10% of nominal active power per minute between 49.9 and 50.1 Hz, and is not permitted above 50.1 Hz",
        "Eine automatische Zuschaltung ist erst zulässig, nachdem die Frequenz drei zusammenhängende Minuten innerhalb von 47,5–50,1 Hz lag; unterhalb von 49,9 Hz ist der Leistungsanstieg unbegrenzt, zwischen 49,9 und 50,1 Hz höchstens 10 % der Nennwirkleistung je Minute und oberhalb von 50,1 Hz nicht zulässig",
    ),
    "country_rule_modification_notification_type_c_or_d": (
        "A modified type C or type D module: notify the system operator in advance, and the authority decides whether the connection agreement is revised",
        "Geändertes Modul des Typs C oder D: vorherige Mitteilung an den Netzbetreiber; die Behörde entscheidet über die Anpassung des Netzanschlussvertrags",
    ),
    "country_rule_modification_outside_4_1_a_other_rules_open": (
        "Article 4(1)(a) names type C and type D only; for this type the cited article gives no reading and other rules stay open",
        "Artikel 4 Absatz 1 Buchstabe a nennt nur Typ C und Typ D; für diesen Typ ergibt die zitierte Bestimmung keine Aussage, weitere Regeln bleiben offen",
    ),
    "country_rule_not_applicable_type_a": (
        "The cited clause names types B, C and D only, so it states nothing for type A",
        "Die zitierte Vorschrift nennt nur Typ B, C und D und sagt daher nichts über Typ A aus",
    ),
    "country_rule_not_applicable_type_d": (
        "The cited clause names types A, B and C only, so it states nothing for type D",
        "Die zitierte Vorschrift nennt nur Typ A, B und C und sagt daher nichts über Typ D aus",
    ),
    "country_rule_deviation_notice_within_one_month_up_to_43_5_kw": (
        "Up to 43.5 kW of possible feed-in power: a distribution system operator may deviate from the connection duty only after notifying the applicant, and that notice must arrive within one month of the request. The connection duty itself continues to apply.",
        "Bis 43,5 kW möglicher Einspeiseleistung: Ein Verteilnetzbetreiber darf von der Anschlusspflicht nur nach Mitteilung an den Antragsteller abweichen, und diese Mitteilung muss innerhalb eines Monats nach dem Antrag erfolgen. Die Anschlusspflicht selbst bleibt bestehen.",
    ),
    "country_rule_deviation_on_general_grounds_above_43_5_kw": (
        "Above 43.5 kW of possible feed-in power: the one-month notice rule does not apply, while the general grounds for a deviation and the connection duty itself are unchanged",
        "Über 43,5 kW möglicher Einspeiseleistung: Die Mitteilungsfrist von einem Monat gilt nicht; die allgemeinen Gründe für eine Abweichung und die Anschlusspflicht selbst bleiben unverändert",
    ),
}
