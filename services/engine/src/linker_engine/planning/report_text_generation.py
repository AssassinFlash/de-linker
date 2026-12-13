"""PV generation, weather and reference profiles. English and formal German."""

GENERATION = {
    "pvgis_known_title": (
        "PVGIS AC reference from declared PV details",
        "PVGIS-AC-Referenz aus Projektangaben",
    ),
    "pvgis_known_scope": (
        "Customer-declared location, PV power and orientation; JRC PVGIS modelled AC generation including the stated system losses. Device-specific performance and equipment approval require separate assessment.",
        "Standort, PV-Leistung und Ausrichtung beruhen auf Kundenangaben. JRC PVGIS modelliert die AC-Erzeugung einschließlich der angegebenen Systemverluste. Gerätespezifische Leistung und Gerätefreigabe erfordern eine gesonderte Prüfung.",
    ),
    "pvgis_known_site": ("Project location", "Projektstandort"),
    "pvgis_known_power": ("Declared PV power", "Angegebene PV-Leistung"),
    "pvgis_known_tilt": ("Tilt", "Neigung"),
    "pvgis_known_azimuth": (
        "Azimuth from true north",
        "Azimut bezogen auf geografisch Nord",
    ),
    "pvgis_known_note": (
        "Source of declared PV details",
        "Quelle der angegebenen PV-Daten",
    ),
    "geometric_pv_series_tracker": (
        "Tracker / input / modules",
        "Tracker / Eingang / Module",
    ),
    "geometric_pv_series_window": (
        "Cited tracker window / maximum current",
        "Belegter Tracker-Spannungsbereich / maximaler Strom",
    ),
    "geometric_pv_series_peak": (
        "Scenario peak string current / DC power",
        "Höchster Strangstrom / DC-Leistung im Szenario",
    ),
    "geometric_pv_title_series": (
        "PV reference with geometric shading and series I–V",
        "PV-Referenz mit geometrischer Verschattung und String-I–V",
    ),
    "geometric_pv_scope_series": (
        "The declared geometry and weather determine each module's irradiance and temperature. A fitted whole-module single-diode curve combines the assigned modules at a common string current; one string per tracker is evaluated within the cited voltage and current limits, followed by the declared PVWatts converter scenario. This is not a validated manufacturer performance curve. Partial-cell shading, bypass diodes, reverse breakdown, parallel strings on one tracker, real MPPT dynamics and equipment or country approval remain unassessed.",
        "Die angegebene Geometrie und Wetterquelle bestimmen Einstrahlung und Temperatur jedes Moduls. Eine angepasste Eindiodenkennlinie für das gesamte Modul verbindet die zugeordneten Module über einen gemeinsamen Stringstrom. Je Tracker wird ein String innerhalb der belegten Spannungs- und Stromgrenzen berechnet; anschließend folgt das angegebene PVWatts-Wechselrichterszenario. Dies ist keine validierte Herstellerkennlinie. Teilzellverschattung, Bypassdioden, Rückwärtsdurchbruch, parallele Strings an einem Tracker, das tatsächliche MPPT-Verhalten sowie Geräte- und Länderfreigaben bleiben ungeprüft.",
    ),
    "geometric_pv_title": (
        "PV reference with geometric direct-beam shading",
        "PV-Referenz: geometrische Verschattung der Direktstrahlung",
    ),
    "geometric_pv_title_perez": (
        "PV reference with geometric direct and Perez diffuse shading",
        "PV-Referenz: geometrische Verschattung der Direktstrahlung und der diffusen Perez-Anteile",
    ),
    "geometric_pv_scope": (
        "The declared opaque geometry reduces only direct irradiance. Sky and ground diffuse irradiance retain an unobstructed reference. Each module is treated as uniformly irradiated, and its temperature uses the mean plane-of-array irradiance. Partial-cell shading, bypass diodes, string I–V and real MPPT behavior are not modelled. This scenario does not establish actual device performance or equipment or country approval.",
        "Die angegebene undurchsichtige Geometrie verringert ausschließlich die direkte Einstrahlung. Diffuse Himmels- und Bodenstrahlung bleiben als unverschattete Referenz erhalten. Für Leistung und Zelltemperatur wird die über das jeweilige Modul gemittelte Einstrahlung angesetzt. Teilzellverschattung, Bypassdioden, die I–V-Kennlinie der Strings und das reale MPPT-Verhalten werden nicht modelliert. Dieses Szenario belegt weder die tatsächliche Geräteleistung noch eine Geräte- oder Länderfreigabe.",
    ),
    "geometric_pv_scope_perez": (
        "The declared opaque geometry reduces direct irradiance, the Perez isotropic and circumsolar components, a positive horizon term, and ground-reflected irradiance, by cosine-weighted visible fractions. Circumsolar light uses the same direct-beam visibility. A negative Perez horizon term is a signed correction from the pinned coefficient set and is retained unchanged. Isotropic sky, the horizon ring and ground are sampled once for each module. Rays into the module back are excluded, including downward rays that would otherwise be treated as ground light. A recomposed sky below zero is set to zero, and the removed amount is recorded. Each module is treated as uniformly irradiated, and its temperature uses the mean plane-of-array irradiance. Partial-cell shading, bypass diodes, string I–V and real MPPT behavior are not modelled. This scenario does not establish complete shading accuracy, a sampling error bound, actual device performance, or equipment or country approval.",
        "Die angegebene undurchsichtige Geometrie verringert die direkte Einstrahlung, die isotropen und zirkumsolaren Perez-Anteile, einen positiven horizontnahen Anteil und die vom Boden reflektierte Einstrahlung, jeweils mit dem kosinusgewichteten sichtbaren Anteil. Zirkumsolares Licht verwendet dieselbe Sichtbarkeit wie die Direktstrahlung. Ein negativer Perez-Horizontterm ist eine vorzeichenbehaftete Korrektur aus dem festgelegten Koeffizientensatz und bleibt unverändert erhalten. Der isotrope Himmel, der Horizontkreis und der Boden werden je Modul einmal abgetastet. Strahlen auf die Modulrückseite zählen nicht, auch nicht abwärts gerichtete Strahlen, die sonst als Bodenlicht gewertet würden. Eine neu zusammengesetzte Himmelstrahlung unter null wird auf null gesetzt, und der abgezogene Betrag wird festgehalten. Für Leistung und Zelltemperatur wird die über das jeweilige Modul gemittelte Einstrahlung angesetzt. Teilzellverschattung, Bypassdioden, die I–V-Kennlinie der Strings und das reale MPPT-Verhalten werden nicht modelliert. Dieses Szenario belegt weder eine vollständige Verschattungsgenauigkeit, eine Fehlerschranke der Abtastung, die tatsächliche Geräteleistung noch eine Geräte- oder Länderfreigabe.",
    ),
    "geometric_pv_axes": (
        "All rows of the retained weather source are used. Interval boundaries belong to the synthetic energy year; solar position retains the original source-month irradiance instants. Calculated point outputs are assigned to those intervals under the stated reconstruction policy. The difference between coarse and fine sampling is not an error bound.",
        "Alle Zeilen der gespeicherten Wetterquelle werden verwendet. Die Intervallgrenzen gehören zum synthetischen Energiejahr; für den Sonnenstand gelten die Strahlungszeitpunkte der ursprünglichen Quellenmonate. Die berechneten Punktwerte werden den Intervallen nach der angegebenen Rekonstruktionsregel zugeordnet. Die Differenz zwischen grobem und feinem Raster ist keine Fehlerschranke.",
    ),
    "geometric_pv_notes_scope_perez": (
        "Notes on coefficients and mounting are preserved verbatim from the reference inputs. Their descriptions of the original unshaded reference are source context. This calculation applies the geometric Perez component-visibility model and the diffuse, thermal and electrical assumptions stated above. Displayed numbers are rounded; the frozen source retains full precision.",
        "Hinweise zu Koeffizienten und Montage werden im ursprünglichen Wortlaut der Referenzeingaben wiedergegeben. Aussagen darin zur ursprünglichen unverschatteten Referenz dienen als Quellenkontext. Für diese Berechnung gelten das geometrische Perez-Komponentenmodell und die oben angegebenen Annahmen zu diffuser Einstrahlung, Temperatur und elektrischem Verhalten. Zahlen sind für die Anzeige gerundet; die gespeicherte Quelle enthält die volle Genauigkeit.",
    ),
    "geometric_pv_notes_scope": (
        "Notes on coefficients and mounting are preserved verbatim from the reference inputs. Their descriptions of the original unshaded reference are source context. This calculation applies the geometric direct-beam model and the diffuse, thermal and electrical assumptions stated above. Displayed numbers are rounded; the frozen source retains full precision.",
        "Hinweise zu Koeffizienten und Montage werden im ursprünglichen Wortlaut der Referenzeingaben wiedergegeben. Aussagen darin zur ursprünglichen unverschatteten Referenz dienen als Quellenkontext. Für diese Berechnung gelten das oben erläuterte geometrische Direktstrahlungsmodell und die angegebenen Annahmen zu diffuser Einstrahlung, Temperatur und elektrischem Verhalten. Zahlen sind für die Anzeige gerundet; die gespeicherte Quelle enthält die volle Genauigkeit.",
    ),
    "geometric_pv_original_note": (
        "Original coefficient or mounting note (verbatim; current method above)",
        "Ursprünglicher Hinweis zu Koeffizienten oder Montage (Wortlaut; aktuelle Methode oben)",
    ),
    "geometric_pv_model": ("Reference model", "Referenzmodell"),
    "geometric_pv_period": (
        "Complete PV calculation period (UTC)",
        "Vollständiger PV-Berechnungszeitraum (UTC)",
    ),
    "geometric_pv_rows": (
        "Retained source intervals",
        "Gespeicherte Quellenintervalle",
    ),
    "geometric_pv_energy": ("Scenario AC energy", "AC-Energie des Szenarios"),
    "geometric_pv_sampling": (
        "Cells per module edge: coarse / fine",
        "Zellen je Modulkante: grob / fein",
    ),
    "geometric_pv_weather": (
        "TMY source years / radiation / weather database",
        "TMY-Quellenjahre / Strahlungs- / Wetterdatenbank",
    ),
    "geometric_pv_year": ("Synthetic interval year", "Synthetisches Intervalljahr"),
    "geometric_pv_used_by": (
        "Used by saved run / revision",
        "Verwendet von Berechnung / Revision",
    ),
    "direct_beam_title": (
        "Geometric direct-beam visibility",
        "Geometrische Sichtbarkeit direkter Sonnenstrahlung",
    ),
    "direct_beam_scope": (
        "This witness covers only the selected weather rows and declared opaque roof surfaces, obstacle extrusions and included modules. Fractions describe geometric visibility of direct sunlight. They are not power or energy losses and do not establish annual yield, diffuse light, reflections, electrical behavior, complete shading assessment or equipment or country approval. The difference between the two sampling grids is an observed resolution difference, not an error bound.",
        "Dieser Nachweis umfasst nur die ausgewählten Wetterzeilen und die angegebenen undurchsichtigen Dachflächen, extrudierten Hindernisse und einbezogenen Module. Die Anteile beschreiben die geometrische Sichtbarkeit direkter Sonnenstrahlung. Sie sind keine Leistungs- oder Energieverluste und belegen weder Jahresertrag, diffuses Licht, Reflexionen, elektrisches Verhalten, eine vollständige Verschattungsbewertung noch eine Geräte- oder Länderfreigabe. Die Differenz zwischen den beiden Abtastgittern ist ein beobachteter Auflösungsunterschied und keine Fehlerschranke.",
    ),
    "direct_beam_axes": (
        "The interval belongs to the synthetic weather time axis. Source labels retain the original selected-month date; solar position uses the irradiance instant including the original reported offset. Module counts are total / sampled / night / back-facing or tangent. The fraction range covers sampled modules only. Resource limits are operational policies, not engineering standards.",
        "Das Intervall gehört zur synthetischen Wetterzeitachse. Quellenzeitstempel behalten das ursprüngliche Datum des ausgewählten Monats bei; für den Sonnenstand gilt der Strahlungszeitpunkt einschließlich des ursprünglich angegebenen Versatzes. Die Modulanzahlen bedeuten gesamt / abgetastet / Nacht / abgewandt oder tangential. Der Anteilsbereich umfasst nur abgetastete Module. Die Ressourcengrenzen sind betriebliche Vorgaben und keine technischen Normen.",
    ),
    "direct_beam_source": (
        "Saved witness / revision",
        "Gespeicherter Nachweis / Revision",
    ),
    "direct_beam_method": (
        "Geometric method / pvlib version",
        "Geometrisches Verfahren / pvlib-Version",
    ),
    "direct_beam_sampling": (
        "Cells per module edge: coarse / fine grid",
        "Zellen je Modulkante: grobes / feines Raster",
    ),
    "direct_beam_counters": (
        "Samples / face intersection checks / bounds checks",
        "Abtastpunkte / Flächenschnittprüfungen / Hüllkörperprüfungen",
    ),
    "direct_beam_limits": (
        "Limits: rows / samples / face checks / bounds checks / BVH leaf size",
        "Grenzen: Zeilen / Abtastpunkte / Flächenprüfungen / Hüllkörperprüfungen / BVH-Blattgröße",
    ),
    "direct_beam_result_hash": (
        "Witness result SHA-256",
        "SHA-256 des Nachweisergebnisses",
    ),
    "direct_beam_manifest_hash": (
        "Witness manifest SHA-256",
        "SHA-256 des Nachweismanifests",
    ),
    "direct_beam_interval": (
        "Synthetic interval (UTC)",
        "Synthetisches Intervall (UTC)",
    ),
    "direct_beam_row": ("Selected source row", "Ausgewählte Quellenzeile"),
    "direct_beam_source_time": (
        "Original source label (UTC)",
        "Ursprünglicher Quellenzeitstempel (UTC)",
    ),
    "direct_beam_irradiance_time": (
        "Irradiance instant (UTC)",
        "Strahlungszeitpunkt (UTC)",
    ),
    "direct_beam_modules": ("Module counts", "Modulanzahlen"),
    "direct_beam_range": (
        "Visible fraction, fine grid: min – max",
        "Sichtbarer Anteil im feinen Raster: Min. – Max.",
    ),
    "direct_beam_delta": (
        "Maximum observed grid difference",
        "Größter beobachteter Gitterunterschied",
    ),
    "pvlib_selected_dc_group": (
        "Selected DC converter group",
        "Ausgewählte DC-Umwandlungsgruppe",
    ),
    "pvlib_dc_energy": (
        "Modelled DC generation of the selected group",
        "Modellierte DC-Erzeugung der ausgewählten Gruppe",
    ),
    "pvlib_dc_scope": (
        "This section covers only the selected converter group's arrays and retained DC output after the declared DC factors, before reference AC conversion. The reference AC conversion parameters are source context and are not applied to this DC output. The source period and synthetic time axis retain their original meaning; the separate energy calculation has its own operating period. Nearby and inter-row shading, real MPPT limits and equipment or country approval are not assessed. Array azimuth is measured clockwise from north.",
        "Dieser Abschnitt umfasst nur die Modulfelder der ausgewählten Umwandlungsgruppe und deren gespeicherte DC-Erzeugung nach Anwendung der angegebenen DC-Faktoren, vor der Referenzumwandlung in AC. Die AC-Umwandlungsparameter dienen als Quellenkontext und werden auf diese DC-Erzeugung nicht angewendet. Quellzeitraum und synthetische Zeitachse behalten ihre ursprüngliche Bedeutung; die gesonderte Energieberechnung hat ihren eigenen Betriebszeitraum. Verschattung durch nahe Objekte und zwischen Modulreihen, reale MPPT-Grenzen sowie Geräte- oder Länderfreigaben werden nicht bewertet. Der Azimut des Modulfelds wird ab Norden im Uhrzeigersinn angegeben.",
    ),
    "pvlib_reference": (
        "Weather-based PV reference: sources and assumptions",
        "Wetterbasierte PV-Referenz: Quellen und Annahmen",
    ),
    "pvlib_reference_scope": (
        "This unshaded reference uses typical weather assembled from the selected source months. Its synthetic calculation year defines only the output time axis. The calculated generation is neither measured generation nor a forecast for that year. Nearby and inter-row shading, real MPPT limits, device-specific inverter behavior and equipment or country approval are not assessed. The generic conversion model uses only the stated parameters; no additional PVGIS system-loss percentage is applied. The AC total shown covers the complete retained PV reference period. The separate energy calculation uses its own period and AC or DC input selection. Array azimuth is measured clockwise from north.",
        "Diese unverschattete Referenz verwendet ein aus den ausgewählten Quellmonaten zusammengesetztes typisches Wetterjahr. Das synthetische Berechnungsjahr legt nur die Zeitachse der Ausgabe fest. Die berechnete Erzeugung ist weder ein Messwert noch eine Prognose für dieses Jahr. Verschattung durch nahe Objekte und zwischen Modulreihen, reale MPPT-Grenzen, das gerätespezifische Verhalten eines Wechselrichters sowie Geräte- oder Länderfreigaben werden nicht bewertet. Das allgemeine Umwandlungsmodell verwendet nur die angegebenen Parameter; es wird kein zusätzlicher PVGIS-Systemverlust angesetzt. Die angegebene AC-Gesamtenergie gilt für den vollständigen Zeitraum der gespeicherten PV-Referenz. Für die gesonderte Energieberechnung gelten ihr eigener Zeitraum und die gewählte AC- oder DC-Eingangsgröße. Der Azimut des Modulfelds wird ab Norden im Uhrzeigersinn angegeben.",
    ),
    "pvlib_thermal_scope": (
        "The stated SAPM thermal coefficients are reference assumptions. Their applicability to the saved module clearance and actual ventilation has not been established. Source notes retain the original declared wording. Each source below belongs to its named calculation; different scenarios are not added together.",
        "Die angegebenen thermischen SAPM-Koeffizienten sind Referenzannahmen. Ihre Eignung für den gespeicherten Abstand der Modulunterkante zur Dachfläche und die tatsächliche Hinterlüftung ist nicht nachgewiesen. Die Quellenhinweise bleiben im ursprünglichen Wortlaut erhalten. Jede nachfolgende Quelle gehört zur genannten Berechnung; unterschiedliche Szenarien werden nicht addiert.",
    ),
    "pvlib_model": (
        "PV model / library version",
        "PV-Modell / Bibliotheksversion",
    ),
    "pvlib_weather_period": (
        "Typical-weather source selection period",
        "Auswahlzeitraum des typischen Wetterjahres",
    ),
    "pvlib_meteo_database": (
        "Meteorological database",
        "Meteorologische Datenbank",
    ),
    "pvlib_synthetic_year": (
        "Synthetic energy-axis year",
        "Synthetisches Jahr der Energiezeitachse",
    ),
    "pvlib_offset": (
        "Original irradiance time offset (hours / microseconds)",
        "Ursprünglicher Strahlungszeitversatz (Stunden / Mikrosekunden)",
    ),
    "pvlib_selected_months": (
        "Selected source month: year (January to December)",
        "Ausgewählter Quellmonat: Jahr (Januar bis Dezember)",
    ),
    "pvlib_temporal": (
        "PV interval reconstruction policy",
        "Rekonstruktionsverfahren der PV-Zeitintervalle",
    ),
    "pvlib_solar_dates": (
        "Solar-position date basis",
        "Datumsgrundlage der Sonnenposition",
    ),
    "pvlib_radiation_semantics": (
        "Native radiation time semantics",
        "Ursprüngliche zeitliche Bedeutung der Strahlungswerte",
    ),
    "pvlib_original_request": (
        "Original official JRC weather request",
        "Ursprüngliche offizielle JRC-Wetteranfrage",
    ),
    "pvlib_capture_time": (
        "Original response received (UTC)",
        "Ursprüngliche Antwort empfangen (UTC)",
    ),
    "pvlib_note": (
        "Original reference assumption or applicability note",
        "Ursprünglicher Hinweis zu Referenzannahmen oder Anwendbarkeit",
    ),
    "pvlib_module": (
        "Included modules: quantity × model / module STC; document SHA-256 / page",
        "Enthaltene Module: Anzahl × Modell / Modul-STC; Dokument-SHA-256 / Seite",
    ),
    "pvlib_array": (
        "Array identity",
        "Kennung des Modulfelds",
    ),
    "pvlib_array_geometry": (
        "Array: module count / STC / tilt / azimuth clockwise from north / ENU normal",
        "Modulfeld: Module / STC / Neigung / Azimut / ENU-Normale",
    ),
    "pvlib_clearance": (
        "Saved module lower-edge clearance",
        "Gespeicherter Abstand der Modulunterkante zur Dachfläche",
    ),
    "pvlib_gamma": (
        "Module power temperature coefficient",
        "Temperaturkoeffizient der Modulleistung",
    ),
    "pvlib_transposition": (
        "Transposition model / albedo",
        "Transpositionsmodell / Albedo",
    ),
    "pvlib_iam": (
        "Incidence modifier: model / beam b0 / sky diffuse / ground diffuse",
        "Einfallswinkelkorrektur: Modell / direkt b0 / Himmel diffus / Boden diffus",
    ),
    "pvlib_retention": (
        "Retained fractions: spectral / soiling / DC wiring / DC mismatch",
        "Verbleibende Anteile: Spektrum / Verschmutzung / DC-Verkabelung / DC-Mismatch",
    ),
    "pvlib_thermal": (
        "Thermal model: a / b (s/m) / delta T (°C)",
        "Temperaturmodell: a / b (s/m) / delta T (°C)",
    ),
    "pvlib_converter": (
        "Generic converter identity / assigned arrays",
        "Kennung des allgemeinen Umwandlungsmodells / zugeordnete Modulfelder",
    ),
    "pvlib_conversion": (
        "Conversion model / DC input assumption",
        "Umwandlungsmodell / Annahme zum DC-Eingang",
    ),
    "pvlib_conversion_power": (
        "Converter reference DC power / modelled AC cap",
        "DC-Referenzleistung des Umwandlungsmodells / modellierte AC-Obergrenze",
    ),
    "pvlib_conversion_eta": (
        "Conversion efficiency: nominal / reference",
        "Umwandlungswirkungsgrad: nominal / Referenz",
    ),
    "pvlib_evidence": (
        "Frozen source artifact / SHA-256",
        "Eingefrorener Quellnachweis / SHA-256",
    ),
    "pvgis_roof_reference": (
        "PVGIS roof AC reference",
        "PVGIS-Referenz der AC-PV-Erzeugung",
    ),
    "pvgis_roof_reference_scope": (
        "PVGIS models AC generation for the saved roof in the stated calendar year, using the stated reference technology, mounting type and system loss setting. Device-specific inverter behavior, nearby obstacles and shading between module rows are outside this model. Electrical design and grid acceptance require separate assessment.",
        "Die AC-Erzeugung der gespeicherten Dachbelegung wird mit PVGIS für das angegebene Kalenderjahr berechnet. Es gelten die angegebene Referenztechnologie, Montageart und Verlustannahme. Das gerätespezifische Verhalten eines Wechselrichters, nahe Hindernisse und die Verschattung zwischen Modulreihen bildet dieses Modell nicht ab. Elektrische Auslegung und Netzfreigabe sind gesondert zu prüfen.",
    ),
    "pvgis_calendar_year": ("Calendar year", "Kalenderjahr"),
    "pvgis_radiation_database": ("Radiation database", "Strahlungsdatenbank"),
    "pvgis_reference_technology": ("PV reference technology", "PV-Referenztechnologie"),
    "pvgis_mounting_type": ("PVGIS mounting type", "PVGIS-Montageart"),
    "pvgis_mounting_free": ("Free-standing (free)", "Freistehend (free)"),
    "pvgis_mounting_building": (
        "Building-integrated (building)",
        "Gebäudeintegriert (building)",
    ),
    "pvgis_system_loss": ("PVGIS system loss setting", "PVGIS-Systemverlustannahme"),
    "pvgis_terrain_horizon": ("Terrain horizon", "Geländehorizont"),
    "pvgis_horizon_included": ("Included", "Berücksichtigt"),
    "pvgis_horizon_omitted": ("Omitted", "Nicht berücksichtigt"),
    "pvgis_reference_note": (
        "Reference model assumption note",
        "Annahmen zum Referenzmodell",
    ),
    "pvgis_ac_energy": ("Modelled AC generation", "Modellierte AC-Erzeugung"),
    "pvgis_source_run": (
        "Source calculation / input revision",
        "Quellberechnung / Eingabeversion",
    ),
    "pvgis_array_source": ("PVGIS source for array", "PVGIS-Quelle der Modulfläche"),
    "pv_components_title": (
        "Solar panel layout",
        "PV-Modulbelegung",
    ),
    "pv_components_scope": (
        "Module counts come from the saved layout of the selected generation result. The listed modules are design references; electrical and mounting suitability require project-specific assessment.",
        "Die Stückzahlen stammen aus der gespeicherten Belegung des ausgewählten Ergebnisses zur PV-Erzeugung. Die aufgeführten Module dienen als Auslegungsreferenz; ihre elektrische Eignung und ihre Eignung für die Montage müssen projektspezifisch geprüft werden.",
    ),
    "pv_components_dc_scope": (
        "This list includes only the PV conversion group used by the selected DC calculation.",
        "Diese Liste enthält nur die PV-Gruppe, die für die ausgewählte DC-Berechnung verwendet wurde.",
    ),
    "pv_components_no_saved_layout": (
        "The selected generation data has no saved layout from which to determine a module count.",
        "Zu den ausgewählten Erzeugungsdaten ist keine Belegung gespeichert, aus der sich eine Modulanzahl ermitteln lässt.",
    ),
    "pv_components_no_woo_module_proof": (
        "The saved module specifications could not be linked to the product record and its source document.",
        "Die gespeicherten Modulangaben konnten dem Produktdatensatz und dem zugehörigen Quelldokument nicht eindeutig zugeordnet werden.",
    ),
    "pv_components_declared_reference_module": (
        "The roof uses a planning reference module: an unverified planning assumption for size and power, not a manufacturer datasheet value. The customer supplies the modules actually installed, so no product record or component list is claimed here.",
        "Für das Dach ist ein Planungs-Referenzmodul angesetzt: eine unbestätigte Planungsannahme zu Größe und Leistung, kein Wert aus einem Herstellerdatenblatt. Die tatsächlich installierten Module stellt der Kunde bereit; ein Produktdatensatz oder eine Stückliste wird hier daher nicht zugesagt.",
    ),
    "pv_components_module_power": ("Module power (STC)", "Modulleistung (STC)"),
    "pv_components_capacity": ("PV nameplate power", "PV-Nennleistung"),
    "pv_components_roof_scope": (
        "Module counts come from the saved roof layout retained for this report. The modules are design references; electrical and mounting suitability require project-specific assessment.",
        "Die Stückzahlen stammen aus der für diesen Bericht gespeicherten Dachbelegung. Die Module dienen als Auslegungsreferenz; ihre elektrische Eignung und ihre Eignung für die Montage müssen projektspezifisch geprüft werden.",
    ),
}
