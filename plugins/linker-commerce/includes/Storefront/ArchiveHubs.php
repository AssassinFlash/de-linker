<?php
/**
 * Bilingual engineering context for the public product archives.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;

/**
 * The verified archive pack, indexed by Woo taxonomy and localized term slug.
 *
 * @phpstan-type Hub array{pair_id?:string,lang?:string,brand_slug?:string,eyebrow:string,h1:string,seo_title?:string,meta_description:string,hero_lead:string,kpi_pills:list<array{value:string,label:string}>,topology_chips:list<array{label:string,anchor_or_url:string,filter_hint:string}>,faqs:list<array{question:string,answer:string}>}
 * @phpstan-type Pair array{pair_id:string,taxonomy:string,slug_en:string,slug_de:string,en:Hub,de:Hub}
 */
final class ArchiveHubs {

	/**
	 * Identify native and workbench selections by their public parameter names.
	 *
	 * @param array<int,int|string> $keys Request keys.
	 */
	public static function has_archive_facets( array $keys ): bool {
		$facets = array( 'application', 'anwendung', 'brand', 'phase', 'power', 'kw_min', 'kw_max', 'kwh_min', 'kwh_max', 'sort', 'q', 'orderby' );
		return array() !== array_intersect( $facets, $keys ) || (bool) preg_grep( '/^(?:filter_|query_type_)/', $keys );
	}
	private const DESCRIPTIONS = array(
		'cat-commercial-storage:en' => '17 commercial battery cabinets and all-in-one C&I storage systems from GoodWe, SAJ, and Pylontech (51.5–261.25 kWh) for peak shaving, PV, and backup.',
		'cat-commercial-storage:de' => '17 gewerbliche Batterieschränke und Komplettsysteme von GoodWe, SAJ und Pylontech (51,5–261,25 kWh) für Lastspitzenkappung, Eigenverbrauch und Ersatzstrom.',
		'cat-ems-monitoring:en'     => '5 GoodWe and SAJ energy managers and gateways (SEC3000C, EzManager3000, eManager-C1 Pro, eManager, eSolar AIO3) for parallel storage and EnWG §14a.',
		'cat-ems-monitoring:de'     => '5 GoodWe- und SAJ-Energiemanager und Gateways (SEC3000C, EzManager3000, eManager-C1 Pro, eManager, eSolar AIO3) für Parallelanlagen und § 14a EnWG.',
		'cat-ev-chargers:en'        => 'GoodWe HCA G2 Mode 3 AC wallboxes (7 kW single-phase, 11 kW and 22 kW three-phase) with IEC 61851-1, EN 303 645, and EN 18031 for PV-surplus charging.',
		'cat-accessories:de'        => '7 Systemzubehör-Komponenten für Messtechnik und dreiphasigen Ersatzstrom: GoodWe GM330/GMK330, Chint DTSU666, GW30K/60K/125K-STS-G10 und SAJ ATS1-T63-A.',
		'cat-meters-cts:en'         => 'Three-phase DIN-rail smart energy meters and CT kits (GoodWe GM330, GMK330, Chint DTSU666) for inverter export control, peak shaving, and EMS telemetry.',
		'cat-backup-power:en'       => 'Three-phase IP54 backup transfer cabinets: GoodWe GW30K-STS-G10, GW60K-STS-G10 (30 kW/63 A inverter limit), GW125K-STS-G10 (210 A), and SAJ ATS1-T63-A.',
		'cat-backup-power:de'       => 'Dreiphasige IP54-Ersatzstrom-Umschaltboxen: GoodWe GW30K-STS-G10, GW60K-STS-G10 (30 kW/63 A WR-Limit), GW125K-STS-G10 (210 A) und SAJ ATS1-T63-A (50 ms).',
		'brand-goodwe:en'           => '55 active GoodWe solar storage models (3–125 kW inverters, 5–261 kWh LFP storage, STS boxes, HCA G2, EMS) with 132 hosted OEM datasheets and VDE certs.',
		'brand-goodwe:de'           => '55 aktive GoodWe-Modelle (3–125 kW Wechselrichter, 5–261 kWh LFP-Speicher, STS-Boxen, HCA G2, EMS) mit 132 hinterlegten Original-Datenblättern und VDE-PDFs.',
		'brand-saj:en'              => '34 active three-phase SAJ storage models (5–50 kW): H2, HS2, and HS3 home storage, CHS2/CB2 57.3–100.3 kWh C&I cabinets, eManager-C1 Pro, and ATS1-T63-A.',
		'brand-saj:de'              => '34 aktive dreiphasige SAJ-Modelle (5–50 kW): H2-, HS2- und HS3-Heimspeicher, CHS2/CB2-Gewerbeschränke (57,3–100,3 kWh), eManager-C1 Pro und ATS1-T63-A.',
		'brand-chint:en'            => 'Chint DTSU666 three-phase 3P4W DIN-rail smart energy meter (0.25–5(80) A, RS485 Modbus) for SAJ hybrid inverters, zero-export control, and EMS telemetry.',
		'brand-chint:de'            => 'Chint DTSU666 dreiphasiger 3P4W-Hutschienen-Energiezähler (0,25–5(80) A, RS485 Modbus) für SAJ-Hybrid-Wechselrichter, Nulleinspeisung und Eigenverbrauch.',
	);

	/**
	 * Always-open two-column generation handoff cards (Variant C) for the two
	 * shelves receiving retired-series 301 traffic (inverters and home storage).
	 */
	private const REPLACEMENT_BANNERS = array(
		'cat-inverters:de'    => array(
			'aria_label' => 'B2B-Ersatzleitfaden für abgekündigte Wechselrichterserien',
			'cards'      => array(
				array(
					'theme'       => 'dark',
					'status'      => 'Herstellerseitig abgelöst',
					'legacy'      => 'SAJ Elekeeper CH3-75K–125K-T6/T8',
					'active_name' => 'GoodWe GW100K-ETR-G10 (100 kW) / SAJ CHS2-50K-T6-X (50 kW)',
					'active_spec' => 'Dreiphasiger Gewerbe-Hybridwechselrichter · ZEREZ-Prototypenbestätigung nach VDE-AR-N 4110 für GoodWe ETR-G10',
					'pdp_path'    => 'de/produkt/goodwe-gw100k-etr-g10-100-kw-dreiphasiger-hybridwechselrichter/',
					'pdp_text'    => 'Zum GW100K-ETR Nachfolger →',
					'doc_path'    => 'downloads/engineering-toolkit/linker-eu-gewerbespeicher-100-261-kwh-2026-de.pdf',
					'doc_text'    => '100–261 kWh C&I-Leitfaden (PDF)',
				),
				array(
					'theme'       => 'light',
					'status'      => 'Nicht mehr im Linker-B2B-Sortiment',
					'legacy'      => 'EcoFlow PowerOcean / Ocean 2 (HD-P1 / HD-P3)',
					'active_name' => 'GoodWe ESA GW29.999K-ETA-G20 (5–30 kW) / SAJ HS3-8K-T2-W-P',
					'active_spec' => '5–30 kW 3-Phasen Hybrid + § 14a EnWG / EMS-Steuerung',
					'pdp_path'    => 'de/produkt/goodwe-esa-gw29-999k-eta-g20-29-999-kw-dreiphasiges-leistungsmodul/',
					'pdp_text'    => 'Zum GoodWe ESA G20 System →',
					'doc_path'    => 'de/ecoflow-goodwe-saj-pylontech-speicherrouten-europa-2026/',
					'doc_text'    => 'Systemvergleich 2026 lesen',
				),
			),
		),
		'cat-inverters:en'    => array(
			'aria_label' => 'B2B replacement guide for discontinued inverter series',
			'cards'      => array(
				array(
					'theme'       => 'dark',
					'status'      => 'Superseded C&I series',
					'legacy'      => 'SAJ Elekeeper CH3-75K–125K-T6/T8',
					'active_name' => 'GoodWe GW100K-ETR-G10 (100 kW) / SAJ CHS2-50K-T6-X (50 kW)',
					'active_spec' => 'Three-phase C&I hybrid · ZEREZ prototype confirmation under VDE-AR-N 4110 for GoodWe ETR-G10',
					'pdp_path'    => 'product/goodwe-gw100k-etr-g10-100-kw-three-phase-hybrid-inverter/',
					'pdp_text'    => 'Open GW100K-ETR Successor →',
					'doc_path'    => 'downloads/engineering-toolkit/linker-eu-ci-battery-cabinets-100-261-kwh-2026-en.pdf',
					'doc_text'    => '100–261 kWh C&I Guide (PDF)',
				),
				array(
					'theme'       => 'light',
					'status'      => 'Retired from Linker B2B range',
					'legacy'      => 'EcoFlow PowerOcean / Ocean 2 (HD-P1 / HD-P3)',
					'active_name' => 'GoodWe ESA GW29.999K-ETA-G20 (5–30 kW) / SAJ HS3-8K-T2-W-P',
					'active_spec' => '5–30 kW 3-phase hybrid + EnWG § 14a / EMS ready',
					'pdp_path'    => 'product/goodwe-esa-gw29-999k-eta-g20-29-999-kw-three-phase-power-module/',
					'pdp_text'    => 'Open GoodWe ESA G20 Series →',
					'doc_path'    => 'ecoflow-goodwe-saj-pylontech-europe-storage-2026/',
					'doc_text'    => 'Read 2026 Route Benchmark',
				),
			),
		),
		'cat-home-storage:de' => array(
			'aria_label' => 'B2B-Ersatzleitfaden für abgekündigte Hochvolt-Heimspeicher',
			'cards'      => array(
				array(
					'theme'       => 'dark',
					'status'      => 'Nicht mehr im Linker-B2B-Sortiment',
					'legacy'      => 'EcoFlow Ocean 2 Batterie (EF-BD-8-S2 8,0 kWh / EF-BD-5-S2 5,0 kWh)',
					'active_name' => 'GoodWe ESA 8,32 kWh (GW8.3-BAT-D-G21) / SAJ B2-25.0-HV1',
					'active_spec' => 'GoodWe GW8.3-BAT-D-G21 · 8,32 kWh nominal, 8,0 kWh nutzbar · stapelbares LFP-HV-Modul, IP66',
					'pdp_path'    => 'de/produkt/goodwe-gw8-3-bat-d-g21-esa-batteriemodul-8-32-kwh/',
					'pdp_text'    => 'Zum 8,32 kWh GoodWe ESA Modul →',
					'doc_path'    => 'de/wechselrichter-speicher-kompatibilitaet/',
					'doc_text'    => 'HV-Kompatibilitätsmatrix öffnen',
				),
				array(
					'theme'       => 'light',
					'status'      => 'Vorserie durch ESA G20/G21 abgelöst',
					'legacy'      => 'GoodWe Lynx Home F / F Plus+ (LX-F6.6-H–LX-F16.4-H)',
					'active_name' => 'GoodWe GW8.3-BAT-D-G21 (5,1–49,9 kWh) / SAJ HS2-10K-T2-X',
					'active_spec' => 'Direkte modulare GoodWe-HV-Nachfolgegeneration mit schnellerer Montage',
					'pdp_path'    => 'de/produkt/goodwe-gw8-3-bat-d-g21-esa-batteriemodul-8-32-kwh/',
					'pdp_text'    => 'Zum GoodWe G21 Nachfolger →',
					'doc_path'    => 'de/wechselrichter-speicher-kompatibilitaet/goodwe/',
					'doc_text'    => 'GoodWe Freigabeliste prüfen',
				),
			),
		),
		'cat-home-storage:en' => array(
			'aria_label' => 'B2B replacement guide for discontinued high-voltage home batteries',
			'cards'      => array(
				array(
					'theme'       => 'dark',
					'status'      => 'Retired from Linker B2B range',
					'legacy'      => 'EcoFlow Ocean 2 Battery (EF-BD-8-S2 8.0 kWh / EF-BD-5-S2 5.0 kWh)',
					'active_name' => 'GoodWe ESA 8.32 kWh (GW8.3-BAT-D-G21) / SAJ B2-25.0-HV1',
					'active_spec' => 'GoodWe GW8.3-BAT-D-G21 · 8.32 kWh nominal, 8.0 kWh usable · stackable LFP HV module, IP66',
					'pdp_path'    => 'product/goodwe-gw8-3-bat-d-g21-esa-battery-module-8-32-kwh/',
					'pdp_text'    => 'Open 8.32 kWh GoodWe ESA Module →',
					'doc_path'    => 'inverter-battery-compatibility/',
					'doc_text'    => 'Open HV Compatibility Matrix',
				),
				array(
					'theme'       => 'light',
					'status'      => 'Superseded by GoodWe ESA G20/G21',
					'legacy'      => 'GoodWe Lynx Home F / F Plus+ (LX-F6.6-H–LX-F16.4-H)',
					'active_name' => 'GoodWe GW8.3-BAT-D-G21 (5.1–49.9 kWh) / SAJ HS2-10K-T2-X',
					'active_spec' => 'Next-generation modular GoodWe HV architecture with pre-wired stack',
					'pdp_path'    => 'product/goodwe-gw8-3-bat-d-g21-esa-battery-module-8-32-kwh/',
					'pdp_text'    => 'Open GoodWe G21 Successor →',
					'doc_path'    => 'inverter-battery-compatibility/goodwe/',
					'doc_text'    => 'Check GoodWe Pairing Table',
				),
			),
		),
	);

	/** Product chips resolved through their native WooCommerce translation pairs. */
	private const CHIP_PRODUCTS = array(
		'goodwe-gw125-261-esa-lcn-g10'            => 6321,
		'goodwe-gw100k-ht'                        => 9338,
		'goodwe-gw11k-hca-20'                     => 3557,
		'goodwe-gw22k-hca-20'                     => 3587,
		'goodwe-gw80k-et-g10'                     => 1946,
		'goodwe-gw50k-et-10'                      => 1945,
		'saj-hs3-6k-t2-w-p'                       => 1186,
		'saj-hs3-12k-t2-w-p'                      => 1185,
		'goodwe-gw7k-hca-20'                      => 3586,
		'goodwe-sec3000c-smart-energy-controller' => 2409,
		'goodwe-ezmanager3000-hems-gateway'       => 2415,
	);

	/** Model limits from the OEM sheet and project-level grid requirements. */
	private const REVISED_COPY = array(
		'cat-inverters:en'          => array(
			'faqs' => array( 1 => array( 'answer' => 'The connection voltage, total installed active power and agreed export limit determine the grid requirements and whether a plant certificate is needed. Eligible German projects with up to 500 kW installed capacity and up to 270 kW agreed export can use a simplified procedure. Hosted documents include VDE-AR-N 4110 certificates for GoodWe GW50K-ET-10, ET-G10 and HT 1100 V. The ETR-G10 series has a ZEREZ prototype confirmation valid until August 2028.' ) ),
		),
		'cat-inverters:de'          => array(
			'faqs' => array( 1 => array( 'answer' => 'Anschlussspannung, installierte Gesamtwirkleistung und vereinbarte Einspeiseleistung bestimmen die Anschlussregel und den erforderlichen Nachweis. Für Anlagen mit bis zu 500 kW installierter Leistung und höchstens 270 kW vereinbarter Einspeiseleistung kommt unter den geltenden Voraussetzungen ein vereinfachter Nachweis infrage. Für GoodWe GW50K-ET-10, ET-G10 und HT 1100 V sind 4110-Zertifikate hinterlegt. Für ETR-G10 liegt im ZEREZ eine Prototypenbestätigung bis August 2028 vor.' ) ),
		),
		'cat-all-in-one-systems:en' => array(
			'hero_lead' => 'Deploy pre-wired outdoor commercial storage cabinets combining power conversion, LFP battery packs, thermal management, and fire protection in one footprint across five active GoodWe, SAJ, and Pylontech SKUs. For DC-coupled rooftop projects from 57.3 to 100.3 kWh nominal (51.5–90.2 kWh usable), SAJ CHS2 integrates 4–6 MPPT channels up to 100 kWp PV with 29.999, 30, or 50 kW AC output and supports 2–10 parallel cabinets via eManager-C1 Pro. For high-capacity AC-coupled peak shaving and industrial load shifting, GoodWe GW125/261-ESA-LCN-G10 pairs a 125 kW PCS (137.5 kVA max) with 261.25 kWh liquid-cooled LFP storage, full VDE-AR-N 4105/4110/4120/4130 and IEC 62619 certificates on site, and parallel operation of up to 20 cabinets (2.5 MW / 5.22 MWh). Pylontech L260-OMNI offers 125 kW / 260 kWh liquid-cooled IP55 storage up to six parallel cabinets, with certification status transparently documented per project.',
			'faqs'      => array( 1 => array( 'answer' => 'The PCS is rated at 125 kW (180.4 A). At 400 V, GoodWe also specifies 137.5 kW maximum active power and 137.5 kVA maximum apparent power. For a German project, the connection voltage, total installed active power and agreed export limit determine the required grid documents. The hosted unit certificates cover VDE-AR-N 4105 and 4110/4120/4130.' ) ),
		),
		'cat-all-in-one-systems:de' => array(
			'hero_lead' => 'Setzen Sie werkseitig vorverdrahtete Außen-Komplettschränke ein, die Leistungselektronik, LFP-Batteriemodule, Thermomanagement und Brandschutz auf kompakter Stellfläche über fünf aktive GoodWe-, SAJ- und Pylontech-Modelle für schnelle Gewerbeprojekte vereinen. Für DC-gekoppelte Gewerbedächer von 57,3 bis 100,3 kWh nominal (51,5–90,2 kWh nutzbar) integriert SAJ CHS2 vier bis sechs MPPT-Eingänge bis 100 kWp mit 29,999, 30 oder 50 kW AC-Leistung und erlaubt über den IP65-Controller eManager-C1 Pro den Parallelbetrieb von 2 bis 10 Schränken. Für AC-gekoppelte Lastspitzenkappung und Industriepuffer bietet GoodWe GW125/261-ESA-LCN-G10 ein 125-kW-PCS (137,5 kVA max.) mit 261,25 kWh flüssigkeitsgekühltem LFP-Speicher, hinterlegten VDE-AR-N-4105-/4110-/4120-/4130- sowie IEC-62619-Zertifikaten und Parallelbetrieb von bis zu 20 Schränken (2,5 MW / 5,22 MWh). Pylontech L260-OMNI ergänzt das Segment mit 125 kW / 260 kWh Flüssigkeitskühlung bis sechs Schränke bei transparenter Projekt-Zertifikatsprüfung vor jeder deutschen Netzanmeldung.',
			'faqs'      => array( 1 => array( 'answer' => 'Das PCS hat eine Nennleistung von 125 kW (180,4 A). Bei 400 V nennt GoodWe außerdem 137,5 kW maximale Wirkleistung und 137,5 kVA maximale Scheinleistung. Welche Nachweise das Projekt in Deutschland benötigt, richtet sich nach Anschlussspannung, installierter Gesamtwirkleistung und vereinbarter Einspeiseleistung. Die hinterlegten Einheitenzertifikate decken VDE-AR-N 4105 sowie 4110/4120/4130 ab.' ) ),
		),
		'brand-saj:en'              => array(
			'faqs' => array( 3 => array( 'answer' => 'Yes. Up to 10 CHS2 cabinets can operate in parallel using the wall-mounted IP65 SAJ eManager-C1 Pro controller, reaching up to 500 kW and 1,003 kWh nominal. In Germany, the connection voltage, total installed active power and agreed export limit determine the evidence required for the site.' ) ),
		),
		'brand-saj:de'              => array(
			'faqs' => array( 3 => array( 'answer' => 'Ja. Mit dem wandmontierten IP65-Controller SAJ eManager-C1 Pro lassen sich zwei bis zehn CHS2-Schränke parallel betreiben, mit bis zu 500 kW und 1.003 kWh Nennkapazität. In Deutschland richten sich die Nachweise für den Standort nach Anschlussspannung, installierter Gesamtwirkleistung und vereinbarter Einspeiseleistung.' ) ),
		),
		'brand-pylontech:en'        => array(
			'faqs' => array( 1 => array( 'answer' => 'Up to six L260-OMNI cabinets can operate in parallel, reaching 750 kW rated power and 1,560 kWh nominal energy. For German sites, check the available unit certificates with the network operator against the connection voltage, total installed active power and agreed export limit.' ) ),
		),
		'brand-pylontech:de'        => array(
			'faqs' => array( 1 => array( 'answer' => 'Bis zu sechs L260-OMNI-Schränke lassen sich parallel auf 750 kW Nennleistung und 1.560 kWh Nennkapazität kombinieren. Für deutsche Standorte klären Sie mit dem Netzbetreiber, welche Einheitenzertifikate für die Anschlussspannung, installierte Gesamtwirkleistung und vereinbarte Einspeiseleistung erforderlich sind.' ) ),
		),
	);

	/**
	 * Archive pairs by taxonomy and either localized slug.
	 *
	 * @var array<string,array<string,Pair>>|null
	 */
	private static ?array $terms = null;

	/** Public archive context shared by the workbench and the head graph. */
	public static function is_first_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the known keys of the read-only archive controls are inspected.
		$keys = array_keys( $_GET );
		return ! in_array( 'product-page', $keys, true ) && ! self::has_archive_facets( $keys ) && (int) get_query_var( 'paged', 1 ) <= 1;
	}

	/**
	 * Resolve either localized term slug, including Polylang's translated twin.
	 *
	 * @param \WP_Term|null $term Queried term.
	 * @param string        $lang Requested copy language.
	 * @return Hub|null
	 */
	public static function for_term( ?\WP_Term $term, string $lang = '' ): ?array {
		if ( ! $term || ! in_array( $term->taxonomy, array( 'product_cat', 'product_brand' ), true ) ) {
			return null;
		}
		if ( null === self::$terms ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled, immutable archive copy.
			$pack        = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/archive-hubs-28-en-de.json' ), true, 512, JSON_THROW_ON_ERROR );
			self::$terms = array();
			foreach ( array_merge( $pack['categories'], $pack['brands'] ) as $pair ) {
				self::$terms[ $pair['taxonomy'] ][ $pair['slug_en'] ] = $pair;
				self::$terms[ $pair['taxonomy'] ][ $pair['slug_de'] ] = $pair;
			}
		}
		$terms = self::$terms[ $term->taxonomy ];
		$pair  = $terms[ $term->slug ] ?? null;
		if ( null === $pair && function_exists( 'pll_get_term' ) ) {
			$twin = (int) pll_get_term( $term->term_id, 'en' );
			if ( $twin && $twin !== $term->term_id ) {
				$english = get_term( $twin, $term->taxonomy );
				$pair    = $english instanceof \WP_Term ? $terms[ $english->slug ] ?? null : null;
			}
		}
		if ( null === $pair ) {
			return null;
		}
		if ( '' === $lang ) {
			$lang = function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
		}
		$key              = $pair['pair_id'] . ':' . $lang;
		$hub              = 'de' === $lang ? $pair['de'] : $pair['en'];
		$changes          = self::REVISED_COPY[ $key ] ?? array();
		$hub['hero_lead'] = $changes['hero_lead'] ?? $hub['hero_lead'];
		foreach ( $changes['faqs'] ?? array() as $index => $faq ) {
			$hub['faqs'][ $index ]['answer'] = $faq['answer'];
		}
		$hub['meta_description'] = self::DESCRIPTIONS[ $key ] ?? $hub['meta_description'];
		$hub['pair_id']          = $pair['pair_id'];
		$hub['lang']             = $lang;
		$hub['brand_slug']       = 'product_brand' === $term->taxonomy ? $pair['slug_en'] : '';
		return $hub;
	}

	/**
	 * Resolve the localized Variant C two-column replacement banner for shelves
	 * carrying discontinued-series traffic, or null for all other hubs.
	 *
	 * @param array<string,mixed> $hub Localized hub record from for_term().
	 * @return array{aria_label:string,cards:list<array{theme:string,status:string,legacy:string,active_name:string,active_spec:string,pdp_url:string,pdp_text:string,doc_url:string,doc_text:string}>}|null
	 */
	public static function replacement_banner( array $hub ): ?array {
		$pair_id = (string) ( $hub['pair_id'] ?? '' );
		$lang    = (string) ( $hub['lang'] ?? 'en' );
		$spec    = self::REPLACEMENT_BANNERS[ $pair_id . ':' . $lang ] ?? null;
		if ( null === $spec ) {
			return null;
		}
		$root  = PageUrls::root();
		$cards = array();
		foreach ( $spec['cards'] as $card ) {
			$cards[] = array(
				'theme'       => $card['theme'],
				'status'      => $card['status'],
				'legacy'      => $card['legacy'],
				'active_name' => $card['active_name'],
				'active_spec' => $card['active_spec'],
				'pdp_url'     => $root . ltrim( $card['pdp_path'], '/' ),
				'pdp_text'    => $card['pdp_text'],
				'doc_url'     => $root . ltrim( $card['doc_path'], '/' ),
				'doc_text'    => $card['doc_text'],
			);
		}
		return array(
			'aria_label' => $spec['aria_label'],
			'cards'      => $cards,
		);
	}

	/**
	 * Curated search title for a category hub.
	 *
	 * @param array<string,mixed> $hub Localized hub record.
	 * @phpstan-param Hub $hub
	 */
	public static function seo_title( array $hub ): string {
		return trim( (string) ( $hub['seo_title'] ?? '' ) );
	}

	/**
	 * Return a complete search snippet within the site's character budget.
	 *
	 * @param array<string,mixed> $hub Localized archive facts.
	 * @phpstan-param Hub $hub
	 */
	public static function meta_description( array $hub ): string {
		$text = $hub['meta_description'];
		if ( mb_strlen( $text ) <= 160 ) {
			return $text;
		}
		return (string) preg_replace( '/\s+\S*$/u', '', mb_substr( $text, 0, 157 ) );
	}

	/**
	 * Split the engineering introduction between complete sentences nearest its midpoint.
	 *
	 * @param string $lead Introduction from the archive pack.
	 * @return list<string>
	 */
	public static function hero_paragraphs( string $lead ): array {
		$sentences = preg_split( '/(?<!Abs\.)(?<!Art\.)(?<!Nr\.)(?<=[.!?])\s+(?=[A-ZÄÖÜ0-9§])/u', $lead );
		if ( ! $sentences || count( $sentences ) < 2 ) {
			return array( $lead );
		}
		$midpoint = mb_strlen( $lead ) / 2;
		$best     = 1;
		$length   = 0;
		$distance = INF;
		$last     = count( $sentences ) - 1;
		for ( $i = 0; $i < $last; ++$i ) {
			$length += mb_strlen( $sentences[ $i ] ) + 1;
			$delta   = abs( $length - $midpoint );
			if ( $delta < $distance ) {
				$distance = $delta;
				$best     = $i + 1;
			}
		}
		return array( implode( ' ', array_slice( $sentences, 0, $best ) ), implode( ' ', array_slice( $sentences, $best ) ) );
	}

	/**
	 * Resolve a pack link to the current site and its supported filter contract.
	 *
	 * @param string $raw  Path from the localized chip.
	 * @param string $lang Archive language.
	 * @return array{url:string,nofollow:bool}
	 */
	public static function resolve_chip_url( string $raw, string $lang ): array {
		if ( in_array( $raw, array( '/compatibility-matrix/', '/de/kompatibilitaetsmatrix/' ), true ) ) {
			return array(
				'url'      => PageUrls::translated( 'inverter-battery-compatibility', $lang ),
				'nofollow' => false,
			);
		}
		if ( preg_match( '#^/(?:product|de/produkt)/([^/]+)/$#D', $raw, $matches ) && isset( self::CHIP_PRODUCTS[ $matches[1] ] ) ) {
			$product_id = self::CHIP_PRODUCTS[ $matches[1] ];
			$local_id   = 'de' === $lang ? PageUrls::twin( $product_id, 'de' ) : $product_id;
			return array(
				'url'      => $local_id ? CanonicalProductFamilies::canonical_url( $local_id ) : '',
				'nofollow' => false,
			);
		}

		return array(
			'url'      => PageUrls::root() . ltrim( str_replace( '?power_band=ci', '?kw_min=50', $raw ), '/' ),
			'nofollow' => str_contains( $raw, '?' ),
		);
	}
}
