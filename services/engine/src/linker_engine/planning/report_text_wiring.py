"""PV string connections, operating points and diagnostics. English and formal German."""

WIRING = {
    "pv_fitting_method": ("Fitting method", "Anpassungsmethode"),
    "pv_refinement_method": ("Numerical refinement", "Numerische Verfeinerung"),
    "pv_translation_method": ("Temperature translation", "Temperaturumrechnung"),
    "pv_numerical_tolerance": (
        "Numerical fit tolerance",
        "Numerische Anpassungstoleranz",
    ),
    "pv_noct_irradiance": (
        "NOCT reference irradiance",
        "NOCT-Referenzbestrahlungsstärke",
    ),
    "pv_noct_cell_interval": (
        "NOCT cell-temperature interval",
        "NOCT-Zelltemperaturintervall",
    ),
    "pv_operating_title": (
        "Modeled electrical operating points",
        "Modellierte elektrische Arbeitspunkte",
    ),
    "pv_operating_scope": (
        "These estimates use a fitted single-diode model at the stated uniform module conditions. They do not include shading or establish manufacturer performance, design extremes, protection ratings or country approval.",
        "Diese Schätzwerte beruhen auf einem angepassten Eindiodenmodell bei den angegebenen einheitlichen Modulbedingungen. Sie berücksichtigen keine Verschattung und belegen weder die Leistungsangaben des Herstellers noch Auslegungsextreme, Schutzbemessungen oder eine Länderfreigabe.",
    ),
    "pv_operating_incomplete": (
        "Operating conditions and their source are incomplete.",
        "Betriebsbedingungen und deren Quelle sind noch unvollständig.",
    ),
    "pv_iv_unavailable": (
        "The maintained module data did not produce an admissible I–V model. The cold-Voc and STC checks remain available.",
        "Aus den gepflegten Moduldaten konnte kein zulässiges I–V-Modell ermittelt werden. Die Prüfungen der Leerlaufspannung bei Kälte und unter STC bleiben verfügbar.",
    ),
    "pv_effective_irradiance": ("Effective irradiance", "Effektive Bestrahlungsstärke"),
    "pv_hot_cell": (
        "Hot operating cell temperature",
        "Zelltemperatur bei heißem Betrieb",
    ),
    "pv_cold_cell": (
        "Cold operating cell temperature",
        "Zelltemperatur bei kaltem Betrieb",
    ),
    "pv_case": ("Case", "Betriebsfall"),
    "pv_hot_case": ("Hot operating case", "Heißer Betriebsfall"),
    "pv_cold_case": ("Cold operating case", "Kalter Betriebsfall"),
    "pv_model_details": (
        "Model, inputs and datasheet comparisons",
        "Modell, Eingaben und Datenblattvergleiche",
    ),
    "pv_model_scope": (
        "Batzelis initialization and De Soto fitting use the saved STC points and temperature coefficients. The fitted compound parameters do not identify the physical cell-series count. Numerical fit precision is separate from physical accuracy.",
        "Die Initialisierung nach Batzelis und die Anpassung nach De Soto verwenden die gespeicherten STC-Punkte und Temperaturkoeffizienten. Aus den angepassten zusammengesetzten Parametern lässt sich die physische Anzahl der in Reihe geschalteten Zellen nicht bestimmen. Die numerische Anpassungsgenauigkeit ist von der physikalischen Genauigkeit zu unterscheiden.",
    ),
    "pv_model_identity": ("Model reference", "Modellreferenz"),
    "pv_fitted_parameters": ("Fitted model parameters", "Angepasste Modellparameter"),
    "pv_value": ("Value", "Wert"),
    "pv_cell_technology": ("Cell technology", "Zelltechnologie"),
    "pv_eg_assumption": (
        "Silicon bandgap assumption",
        "Annahme zur Bandlücke von Silizium",
    ),
    "pv_deg_assumption": (
        "Bandgap temperature assumption",
        "Annahme zur Temperaturabhängigkeit der Bandlücke",
    ),
    "pv_numerical_residual": (
        "Relative numerical residual",
        "Relatives numerisches Residuum",
    ),
    "pv_gamma_declared": (
        "Declared power temperature coefficient",
        "Angegebener Temperaturkoeffizient der Leistung",
    ),
    "pv_gamma_model": (
        "Model power temperature coefficient",
        "Temperaturkoeffizient der Leistung im Modell",
    ),
    "pv_datasheet_comparisons": ("Datasheet comparisons", "Datenblattvergleiche"),
    "pv_diagnostics_scope": (
        "The power coefficient and NOCT values were not fitting targets. These comparisons show differences; they do not certify extrapolation accuracy.",
        "Der Leistungskoeffizient und die NOCT-Werte waren keine Zielgrößen der Anpassung. Die Vergleiche zeigen Abweichungen; sie bestätigen keine Extrapolationsgenauigkeit.",
    ),
    "pv_noct_cell": (
        "Declared NOCT cell temperature",
        "Angegebene NOCT-Zelltemperatur",
    ),
    "pv_noct_declared_power": ("Declared NOCT power", "Angegebene NOCT-Leistung"),
    "pv_noct_model_power": (
        "Model power at nominal NOCT",
        "Modellleistung bei nominaler NOCT",
    ),
    "pv_noct_model_limits": (
        "Model powers at the NOCT temperature limits",
        "Modellleistungen an den NOCT-Temperaturgrenzen",
    ),
    "derived_iv_model_with_numerical_readback": (
        "The fitted parameters reproduce the supplied STC points within the stated numerical tolerance. This is a numerical check, not a manufacturer performance validation.",
        "Die angepassten Parameter reproduzieren die vorgegebenen STC-Punkte innerhalb der angegebenen numerischen Toleranz. Dies ist eine numerische Prüfung und keine Validierung der Leistungsangaben des Herstellers.",
    ),
    "manufacturer_iv_performance_validation_required": (
        "The fit does not establish model accuracy for this exact module over its operating range. Validation against manufacturer performance data remains required.",
        "Die Anpassung belegt nicht, wie genau das Modell diesen Modultyp über seinen Betriebsbereich abbildet. Eine Validierung anhand von Leistungsdaten des Herstellers ist weiterhin erforderlich.",
    ),
    "operating_cell_conditions_required": (
        "Effective irradiance, hot and cold cell temperatures and their project basis are required for the operating-point calculation.",
        "Für die Arbeitspunktberechnung sind die effektive Bestrahlungsstärke, die heißen und kalten Zelltemperaturen und deren Projektgrundlage erforderlich.",
    ),
    "operating_cell_conditions_outside_domain": (
        "The cold cell temperature must not exceed the hot value, and both must lie within the cited module temperature range.",
        "Die kalte Zelltemperatur darf den heißen Wert nicht überschreiten. Beide Werte müssen im belegten Temperaturbereich des Moduls liegen.",
    ),
    "declared_uniform_irradiance_and_cell_conditions": (
        "The calculation applies the stated effective irradiance uniformly to the modules at each declared cell temperature.",
        "Die Berechnung verwendet die angegebene effektive Bestrahlungsstärke einheitlich für die Module bei der jeweils angegebenen Zelltemperatur.",
    ),
    "modeled_mpp_at_declared_cell_condition": (
        "This compares the modeled MPP voltage at the declared case with the documented MPPT window. Other irradiance, temperature and shading conditions require their own assessment.",
        "Verglichen wird die modellierte MPP-Spannung im angegebenen Betriebsfall mit dem dokumentierten MPPT-Bereich. Andere Bestrahlungs-, Temperatur- und Verschattungsbedingungen müssen gesondert geprüft werden.",
    ),
    "modeled_parallel_current_at_declared_conditions": (
        "Parallel currents are modeled at the declared uniform case. These points do not replace design-current or protection-rating checks.",
        "Die Parallelströme werden für den angegebenen einheitlichen Betriebsfall modelliert. Diese Arbeitspunkte ersetzen keine Prüfung des Auslegungsstroms oder der Schutzbemessung.",
    ),
    "parallel_operating_mpp_requires_matching_strings": (
        "Different parallel string lengths or orientations do not establish a common operating MPP. The operating-current sum is therefore unresolved.",
        "Unterschiedliche Längen oder Ausrichtungen paralleler Strings belegen keinen gemeinsamen MPP. Die Summe der Betriebsströme bleibt deshalb ungeklärt.",
    ),
    "module_operating_curve_not_admissible": (
        "The model did not produce a finite, physically admissible operating curve for these conditions.",
        "Das Modell lieferte für diese Bedingungen keine endliche, physikalisch zulässige Betriebskennlinie.",
    ),
    "module_iv_inputs_missing": (
        "Enter Voc, Isc, Vmpp and Impp at STC and the temperature coefficients for Voc and Isc from your panel datasheet.",
        "Tragen Sie Voc, Isc, Vmpp und Impp unter STC sowie die Temperaturkoeffizienten für Voc und Isc aus Ihrem Moduldatenblatt ein.",
    ),
    "crystalline_module_basis_missing": (
        "Choose the cell technology shown on your panel datasheet. This calculation supports monocrystalline and polycrystalline panels.",
        "Wählen Sie die Zelltechnologie aus Ihrem Moduldatenblatt. Diese Berechnung unterstützt monokristalline und polykristalline Module.",
    ),
    "module_iv_points_inconsistent": (
        "The supplied STC current or voltage points are inconsistent with a physical single-diode curve.",
        "Die angegebenen STC-Strom- oder Spannungspunkte sind mit einer physikalischen Eindiodenkennlinie nicht vereinbar.",
    ),
    "module_iv_fit_not_admissible": (
        "The fitting result failed its physical or numerical checks. It is not used for operating estimates.",
        "Das Anpassungsergebnis hat die physikalischen oder numerischen Prüfungen nicht bestanden. Es wird nicht für Betriebsschätzungen verwendet.",
    ),
    "physical_input_map_requires_evidence": (
        "The input number identifies the proposed connection. A cited manufacturer connector map is still required.",
        "Die Eingangsnummer bezeichnet den geplanten Anschluss. Ein belegter Anschlussplan des Herstellers ist noch erforderlich.",
    ),
    "pv_inverter_instance": ("Inverter", "Wechselrichter"),
    "pv_instance_not_recorded": ("Not recorded", "Nicht erfasst"),
    "pv_strings_title": ("PV wiring plan", "PV-Verschaltungsplan"),
    "pv_strings_scope": (
        "The wiring plan records the assigned roof modules. Cold open-circuit voltage uses the stated ambient temperature and the module's voltage coefficient. STC operating points do not establish hot or cold MPP performance, design currents or wiring protection.",
        "Der Verschaltungsplan enthält die zugeordneten Dachmodule. Die Leerlaufspannung bei Kälte wird mit der angegebenen Umgebungstemperatur und dem Spannungskoeffizienten des Moduls berechnet. Arbeitspunkte unter STC belegen weder das MPP-Verhalten bei Hitze oder Kälte noch die Auslegungsströme oder den Leitungsschutz.",
    ),
    "pv_string": ("String", "String"),
    "pv_input": ("Input", "Eingang"),
    "pv_count": ("Modules", "Module"),
    "pv_stc_vmpp": ("Vmpp at STC", "Vmpp unter STC"),
    "pv_cold_voc": ("Cold Voc", "Voc bei Kälte"),
    "pv_min_ambient": (
        "Lowest design ambient temperature",
        "Niedrigste Auslegungs-Umgebungstemperatur",
    ),
    "pv_temperature_source": (
        "Temperature source and location",
        "Quelle der Temperaturangabe und Standort",
    ),
    "linear_cold_voc_at_declared_ambient": (
        "Voc = modules per string × module Voc at STC × [1 + βVoc × (lowest design ambient temperature − 25 °C)]. βVoc is the relative Voc temperature coefficient in 1/°C; divide a value in %/°C by 100. The design temperature and its source are required.",
        "Voc = Module je String × Voc des Moduls unter STC × [1 + βVoc × (niedrigste Auslegungs-Umgebungstemperatur − 25 °C)]. βVoc ist der relative Temperaturkoeffizient der Leerlaufspannung in 1/°C; Werte in %/°C werden durch 100 geteilt. Die Auslegungstemperatur und ihre Quelle müssen angegeben werden.",
    ),
    "stc_operating_point_only": (
        "This comparison uses STC values: 1,000 W/m² irradiance, 25 °C cell temperature and the AM1.5 reference spectrum.",
        "Dieser Vergleich verwendet STC-Werte: 1.000 W/m² Bestrahlungsstärke, 25 °C Zelltemperatur und das AM1,5-Referenzspektrum.",
    ),
    "parallel_current_at_stc_only": (
        "Parallel-string currents are added at STC. Design irradiance, temperature and applicable rating factors require separate checks.",
        "Die Ströme paralleler Strings werden unter STC addiert. Die für die Auslegung maßgebliche Bestrahlungsstärke, Temperatur und die geltenden Bemessungsfaktoren sind gesondert zu prüfen.",
    ),
    "hot_and_cold_mpp_model_required": (
        "Hot and cold operating MPP checks require a suitable module I–V model and documented cell temperatures.",
        "Für die MPP-Prüfung bei heißem und kaltem Betrieb sind ein geeignetes I–V-Modell des Moduls und belegte Zelltemperaturen erforderlich.",
    ),
    "design_irradiance_and_rating_rules_required": (
        "Design currents require documented irradiance, temperature and applicable rating rules.",
        "Die Auslegungsströme erfordern belegte Bestrahlungs- und Temperaturbedingungen sowie die geltenden Bemessungsregeln.",
    ),
    "cables_connectors_fuses_and_isolation_require_design": (
        "Cable routes, conductor ratings, connector compatibility, fuses and isolation still require project-specific design.",
        "Leitungswege, Leiterbemessung, Steckverbinder-Kompatibilität, Sicherungen und Trenneinrichtungen müssen noch projektspezifisch ausgelegt werden.",
    ),
    "pv_scope": (
        "This section presents the selected saved PV profile and its original assumptions. Detailed shading and electrical design require separate assessment.",
        "Dieser Abschnitt zeigt das ausgewählte gespeicherte PV-Profil mit den damaligen Annahmen. Detaillierte Verschattung und elektrische Auslegung müssen gesondert geprüft werden.",
    ),
    "pv_standby_title": (
        "Manufacturer standby interval",
        "Standby-Bereich des Herstellers",
    ),
    "pv_standby_scope": (
        "The manufacturer describes standby in this input-voltage interval. These MPP estimates do not establish actual operation or annual exposure; a single point cannot determine the state or recovery at the lower boundary. The absolute voltage rating and MPPT window are checked separately.",
        "Der Hersteller beschreibt für diesen Eingangsspannungsbereich den Standby-Modus. Die geschätzten MPP-Werte belegen weder den tatsächlichen Betrieb noch die Häufigkeit über das Jahr. Ein einzelner Punkt bestimmt weder den Zustand an der unteren Grenze noch die Rückkehr zum Betrieb. Die absolute Spannungsgrenze und das MPPT-Fenster werden gesondert geprüft.",
    ),
    "pv_standby_case": ("Operating point", "Arbeitspunkt"),
    "pv_standby_case_stc": ("STC", "STC"),
    "pv_standby_case_hot": ("Modeled hot case", "Modellierter warmer Fall"),
    "pv_standby_case_cold": ("Modeled cold case", "Modellierter kalter Fall"),
    "pv_standby_value": ("MPP estimate", "Geschätzter MPP"),
    "pv_standby_observation": ("Observation", "Einordnung"),
    "pv_standby_in_interval": (
        "In standby interval · review",
        "Im Standby-Bereich · prüfen",
    ),
    "pv_standby_boundary": (
        "At the lower boundary · review",
        "An der unteren Grenze · prüfen",
    ),
    "pv_standby_outside_interval": (
        "Outside interval for this point",
        "Für diesen Punkt außerhalb des Bereichs",
    ),
    "pv_standby_unavailable": ("Estimate unavailable", "Kein Schätzwert verfügbar"),
}
