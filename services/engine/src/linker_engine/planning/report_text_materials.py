"""Supplied equipment, installation and reference materials. English and formal German."""

MATERIALS = {
    "material_customer_equipment_pending": (
        "Confirm the required quantity in your inquiry",
        "Benötigte Menge in der Anfrage angeben",
    ),
    "material_customer_equipment_retained": (
        "Existing equipment retained on site",
        "Vorhandenes Gerät bleibt in der Anlage",
    ),
    "bom": ("Provisional bill of materials", "Vorläufige Stückliste"),
    "terminal_material_scope": (
        "These entries record the terminals checked on each circuit. They have no purchase quantity.",
        "Diese Einträge zeigen die geprüften Klemmen je Stromkreis. Dafür ist keine Bestellmenge angegeben.",
    ),
    "bom_scope": (
        "This table lists selected equipment, saved roof modules, manufacturer-included components, customer-supplied requirements and site-engineering obligations. Quantities are shown only where established. It is not a complete balance-of-system take-off; mounting, cabling, protection and other installation materials still require project-specific design.",
        "Diese Tabelle führt ausgewählte Geräte, Module der gespeicherten Dachbelegung, herstellerseitig mitgelieferte Komponenten, kundenseitig bereitzustellende Anforderungen und projektseitig zu prüfende Pflichten auf. Mengen werden nur angezeigt, wenn sie feststehen. Die Tabelle ist keine vollständige Materialaufnahme des restlichen Systems; Montagesystem, Leitungen, Schutzmaßnahmen und weitere Installationsmaterialien müssen weiterhin projektspezifisch ausgelegt werden.",
    ),
    "material_handling": ("Supply scope", "Lieferumfang"),
    "material_source": ("Quantity basis and sources", "Mengengrundlage und Quellen"),
    "material_assessment": ("Planning status", "Planungsstand"),
    "material_unit": ("Unit", "Einheit"),
    "material_unit_piece": ("pc", "St."),
    "material_unit_pair": ("pair", "Paar"),
    "material_unit_m": ("m", "m"),
    "material_included_documented": (
        "Included with the equipment",
        "Mit dem Gerät mitgeliefert",
    ),
    "material_package_source": (
        "Manufacturer package contents",
        "Herstellerseitiger Lieferumfang",
    ),
    "material_installation_source": (
        "Installation requirement source",
        "Quelle der Installationsanforderung",
    ),
    "material_installation_requirement": (
        "Installation requirement · specification pending",
        "Installationsbedarf · Spezifikation offen",
    ),
    "material_installation_declared": (
        "Installation requirement · cross-section as declared",
        "Installationsbedarf · Querschnitt gemäß Projektangabe",
    ),
    "installation": ("Installation routing", "Leitungswege der Installation"),
    "installation_scope": (
        "Each listed cable or conductor is one physical run. Lengths use the saved three-dimensional path and explicitly declared extra length. A declared cross-section is the project's own statement about that run; it is not a sizing result. Cable sizing, connector matching, protection, earthing, mounting and country requirements have not been assessed by this route calculation.",
        "Jede Zeile steht für eine einzelne Leitung oder einen separat geführten Leiter. Die Länge ergibt sich aus dem gespeicherten dreidimensionalen Leitungsweg zuzüglich der ausdrücklich angegebenen Zusatzlänge. Ein angegebener Querschnitt ist eine Projektangabe zu dieser Leitung und kein Ergebnis einer Auslegung. Die Auslegung der Leitungen, die Kompatibilität der Steckverbinder, Schutzmaßnahmen, Erdung, Montage und länderspezifische Anforderungen werden durch diese Längenberechnung nicht geprüft.",
    ),
    "installation_instances": (
        "Physical devices and site connections",
        "Geräte und Anschlüsse am Standort",
    ),
    "installation_instance_scope": (
        "Connection point names and positions are project inputs. They do not establish manufacturer terminal ratings or approve the circuit design.",
        "Namen und Positionen der Anschlusspunkte sind Projektangaben. Die Bemessungswerte der Herstelleranschlüsse und die Auslegung des Stromkreises werden damit nicht geprüft.",
    ),
    "installation_instance": (
        "Device or site connection",
        "Gerät oder Anschluss am Standort",
    ),
    "installation_ports": ("Connection points", "Anschlusspunkte"),
    "installation_site_point": ("Site connection", "Anschluss am Standort"),
    "installation_product_unavailable": (
        "Selected product is unavailable",
        "Ausgewähltes Produkt nicht verfügbar",
    ),
    "installation_product_revision_changed": (
        "Selected product revision has changed",
        "Stand des ausgewählten Produkts hat sich geändert",
    ),
    "installation_product_details_unavailable": (
        "Saved product details are unavailable",
        "Angaben zum gespeicherten Produkt nicht verfügbar",
    ),
    "installation_circuit": ("Circuit / route", "Stromkreis / Leitungsweg"),
    "installation_pending": ("Quantity not confirmed", "Menge nicht bestätigt"),
    "installation_conductor": ("Conductor", "Leiter"),
    "installation_conductor_open": (
        "Cross-section not declared",
        "Querschnitt nicht angegeben",
    ),
    "installation_conductor_declared": (
        "One cross-section declared",
        "Ein Querschnitt angegeben",
    ),
    "installation_conductor_unconfirmed": (
        "Cross-section missing for a recorded run",
        "Querschnitt für eine erfasste Leitung fehlt",
    ),
    "installation_conductor_conflicting": (
        "Recorded runs declare different cross-sections",
        "Erfasste Leitungen haben unterschiedliche Querschnitte",
    ),
    "installation_conductor_not_recorded": (
        "No run recorded",
        "Keine Leitung erfasst",
    ),
    "installation_closure": (
        "Conductor and quantities",
        "Leiter und Mengen",
    ),
    "installation_closure_recorded": (
        "Cross-section and all quantities recorded",
        "Querschnitt und alle Mengen erfasst",
    ),
    "installation_closure_open": (
        "Cross-section or quantity still open",
        "Querschnitt oder Menge weiterhin offen",
    ),
    # A report saved before the closure existed keeps the fact it recorded
    # nothing, instead of being read as an open or a recorded closure today.
    "installation_closure_not_recorded": (
        "Not recorded in this saved report",
        "In diesem gespeicherten Bericht nicht erfasst",
    ),
    "installation_string_recorded_count": (
        "Strings with cross-section and quantities recorded",
        "Strings mit erfasstem Querschnitt und erfassten Mengen",
    ),
    "installation_string_open_count": (
        "Strings with an open cross-section or quantity",
        "Strings mit offenem Querschnitt oder offener Menge",
    ),
    "installation_length": (
        "Route length + extra length",
        "Leitungsweglänge + Zusatzlänge",
    ),
    "installation_layout_confirmation_required": (
        "Confirm against the current layout",
        "Mit der aktuellen Planung abgleichen",
    ),
    "installation_source_missing": (
        "Measurement or drawing source missing",
        "Quelle für Messung oder Zeichnung fehlt",
    ),
    "installation_source_export_unconfirmed": (
        "Source export permission unconfirmed",
        "Berechtigung zum Export der Quelldaten nicht bestätigt",
    ),
    "installation_route_endpoints_differ": (
        "Route endpoints differ from the saved connection points",
        "Endpunkte des Leitungswegs weichen von den gespeicherten Anschlusspunkten ab",
    ),
    "installation_height_missing": ("Elevation missing", "Höhenangabe fehlt"),
    "installation_extra_length_unconfirmed": (
        "Extra length or its basis is missing",
        "Zusatzlänge oder deren Grundlage fehlt",
    ),
    "installation_route_length_not_positive": (
        "A positive route length is required",
        "Die Leitungsweglänge muss größer als null sein",
    ),
    "installation_string_links": (
        "PV string and circuit links",
        "Zuordnung von PV-Strings und Stromkreisen",
    ),
    "installation_string_link_scope": (
        "These links record the project's declared string and circuit identities together with the cross-section and measured length of each recorded run. Conductor sizing, voltage drop, connector counts, protection, manufacturer terminal allocation and electrical approval remain unassessed.",
        "Diese Zuordnungen halten die im Projekt angegebenen PV-Strings und Stromkreise zusammen mit dem Querschnitt und der ermittelten Länge jeder erfassten Leitung fest. Leiterauslegung, Spannungsfall, Steckverbinderzahlen, Schutzmaßnahmen, herstellerseitige Anschlussbelegung und elektrische Freigabe bleiben ungeprüft.",
    ),
    "installation_string": ("PV string ID", "PV-String-Kennung"),
    "installation_link_circuit": ("Circuit ID", "Stromkreis-Kennung"),
    "installation_link_cables": (
        "Recorded cable runs",
        "Erfasste Leitungen und Leiter",
    ),
    "installation_string_link_linked": (
        "Project identities linked",
        "Projektangaben zugeordnet",
    ),
    "installation_string_link_unlinked": (
        "No circuit link declared",
        "Keine Stromkreiszuordnung angegeben",
    ),
    "installation_string_link_stale_string": (
        "Referenced PV string is missing",
        "Referenzierter PV-String fehlt",
    ),
    "installation_string_link_stale_circuit": (
        "Referenced circuit is missing",
        "Referenzierter Stromkreis fehlt",
    ),
    "installation_string_link_wrong_circuit_kind": (
        "Referenced circuit is not PV DC",
        "Referenzierter Stromkreis ist kein PV-DC-Stromkreis",
    ),
    "installation_string_link_inverter_endpoint_unresolved": (
        "Exactly one selected-inverter endpoint has not been established",
        "Im Stromkreis ist nicht genau ein Anschlusspunkt des ausgewählten Wechselrichters angegeben.",
    ),
    "installation_string_cable_runs_missing": (
        "No cable runs recorded",
        "Keine Leitungen oder Leiter erfasst",
    ),
    "installation_string_plan_missing": (
        "No saved PV string plan is available for this review.",
        "Für diese Prüfung liegt kein gespeicherter PV-Stringplan vor.",
    ),
    "installation_string_plan_empty": (
        "The saved PV string plan contains no strings.",
        "Der gespeicherte PV-Stringplan enthält keine Strings.",
    ),
    "installation_string_plan_hash": (
        "Saved PV string plan SHA-256",
        "SHA-256 des gespeicherten PV-Stringplans",
    ),
    "installation_input_hash": (
        "Installation input SHA-256",
        "SHA-256 der Installationseingaben",
    ),
    "installation_geometry_hash": (
        "Saved geometry SHA-256",
        "SHA-256 der gespeicherten Geometrie",
    ),
    "installation_string_link_review": (
        "PV string/circuit link review",
        "Prüfung der PV-String-/Stromkreiszuordnung",
    ),
    "installation_string_link_material_scope": (
        "Project identity review · no material quantity",
        "Prüfung der Projektzuordnung · keine Materialmenge",
    ),
    "installation_string_linked_count": (
        "Linked project identities",
        "Zugeordnete Projektangaben",
    ),
    "installation_string_unresolved_count": (
        "Unresolved string or circuit identities",
        "Ungeklärte String- oder Stromkreiszuordnungen",
    ),
    "installation_string_cable_gaps": (
        "Referenced circuits without recorded cable runs",
        "Referenzierte Stromkreise ohne erfasste Leitungen oder Leiter",
    ),
    "material_snapshot": ("Materials snapshot SHA-256", "SHA-256 des Materialstands"),
    "material_woo_product": ("Selected equipment", "Ausgewählte Geräte"),
    "material_retained_full": (
        "Existing device · retained on site, not purchased",
        "Vorhandenes Gerät · bleibt am Standort, keine Beschaffung",
    ),
    "material_retention_unresolved": (
        "retained quantity unresolved",
        "Menge vorhandener Geräte noch offen",
    ),
    "material_replacements": (
        "purchase {quantity} as replacements",
        "{quantity} als Ersatz beschaffen",
    ),
    "material_replacements_unresolved": (
        "replacement quantity unresolved",
        "Menge der Ersatzgeräte noch offen",
    ),
    "material_pv_reference": (
        "Placed on the project roof",
        "In der Dachbelegung platziert",
    ),
    "material_pv_declared": (
        "Customer-entered panel data",
        "Vom Kunden angegebene Moduldaten",
    ),
    "panel_parameters": ("Panel parameters", "Moduldaten"),
    "panel_reference_power": (
        "Generic {power} W PV module (reference only — not supplied by Linker)",
        "Generisches {power}-W-PV-Modul (nur Referenz — nicht im Lieferumfang von Linker)",
    ),
    "panel_reference_only": (
        "Generic PV module (reference only — not supplied by Linker)",
        "Generisches PV-Modul (nur Referenz — nicht im Lieferumfang von Linker)",
    ),
    "equipment_list": ("Equipment from Linker", "Geräte von Linker"),
    "site_material_list": (
        "Site and installation materials",
        "Materialien für Standort und Montage",
    ),
    "material_list": ("List", "Liste"),
    "panel_design_only": (
        "Design parameters for the customer's panels.",
        "Planungsdaten für die kundenseitigen PV-Module.",
    ),
    "material_manufacturer_included": (
        "Included according to manufacturer · quantity unconfirmed",
        "Laut Hersteller mitgeliefert · Menge unbestätigt",
    ),
    "material_customer_supplied_required": (
        "Customer supplies after project-specific selection",
        "Kundenseitige Bereitstellung nach projektspezifischer Auswahl",
    ),
    "material_site_engineering_required": (
        "Site engineering assessment required",
        "Projektspezifische Planungsprüfung erforderlich",
    ),
    "material_meter": ("Energy meter", "Energiezähler"),
    "material_backup": ("Backup components", "Notstromkomponenten"),
    "material_parallel_controller": ("Parallel controller", "Parallelsteuerung"),
    "material_installation_open": (
        "Installation materials require project-specific design",
        "Installationsmaterialien müssen projektspezifisch ausgelegt werden",
    ),
}
