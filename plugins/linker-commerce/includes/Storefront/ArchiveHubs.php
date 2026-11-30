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
 * @phpstan-type Hub array{lang?:string,brand_slug?:string,eyebrow:string,h1:string,seo_title?:string,meta_description:string,hero_lead:string,kpi_pills:list<array{value:string,label:string}>,topology_chips:list<array{label:string,anchor_or_url:string,filter_hint:string}>,faqs:list<array{question:string,answer:string}>}
 * @phpstan-type Pair array{pair_id:string,taxonomy:string,slug_en:string,slug_de:string,en:Hub,de:Hub}
 */
final class ArchiveHubs {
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

	/** Product chips resolved through their native WooCommerce translation pairs. */
	private const CHIP_PRODUCTS = array(
		'goodwe-gw125-261-esa-lcn-g10'            => 6321,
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
		return ! in_array( 'product-page', $keys, true ) && ! PageIndexing::has_archive_facets( $keys ) && (int) get_query_var( 'paged', 1 ) <= 1;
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
		$hub['lang']             = $lang;
		$hub['brand_slug']       = 'product_brand' === $term->taxonomy ? $pair['slug_en'] : '';
		return $hub;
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
				'url'      => $local_id ? (string) get_permalink( $local_id ) : '',
				'nofollow' => false,
			);
		}

		return array(
			'url'      => PageUrls::root() . ltrim( str_replace( '?power_band=ci', '?kw_min=50', $raw ), '/' ),
			'nofollow' => str_contains( $raw, '?' ),
		);
	}
}
