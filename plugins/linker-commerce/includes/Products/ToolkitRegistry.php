<?php
/**
 * Bilingual engineering toolkit files and their public metadata.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use Linker\Commerce\Presentation\PageUrls;

/** Frozen bilingual editions grouped into seven engineering tools. */
final class ToolkitRegistry {
	public const ROUTE_PREFIX = 'downloads/engineering-toolkit/';
	public const REVISION     = '2026-11';

	/** Record the UTC content change alongside each checksum. A deployment can reset filesystem times. */
	private const FILES = array(
		'linker-b2b-storage-inverter-comparison-2026-en.pdf' => array(
			'suite'       => 'comparison',
			'lang'        => 'en',
			'doc_code'    => 'DLK-REF-COMP-2026-11-EN',
			'unit_count'  => 4,
			'sha256'      => '1e858e28cdd913618fb9784e674596f557e9a216fdf5a63c53bb2b99359be107',
			'lastmod'     => '2026-12-04T09:06:34+00:00',
			'bytes'       => 1867569,
			'title'       => 'C&I & Residential Storage Comparison 2026',
			'description' => 'Side-by-side power, topology, STS backup switching, VDE 4105/4110, and CN 2026 / ADR matrix from 5 kW to 261 kWh.',
		),
		'linker-gewerbe-heimspeicher-vergleich-2026-de.pdf' => array(
			'suite'       => 'comparison',
			'lang'        => 'de',
			'doc_code'    => 'DLK-REF-COMP-2026-11-DE',
			'unit_count'  => 4,
			'sha256'      => '4c41bc2b56908ce6354513dc86c7e398b684ce00c001ab0bec61eec300bd955a',
			'lastmod'     => '2026-12-04T09:06:34+00:00',
			'bytes'       => 1871424,
			'title'       => 'Gewerbe- & Heimspeicher Vergleich 2026',
			'description' => 'Systematischer Leistungs-, Topologie-, STS-Ersatzstrom-, VDE-4105/4110- und CN-2026/ADR-Vergleich von 5 kW bis 261 kWh.',
		),
		'linker-inverter-battery-compatibility-list-2026-11-en.pdf' => array(
			'suite'       => 'compatibility',
			'lang'        => 'en',
			'doc_code'    => 'DLK-REF-COMPAT-2026-11-EN',
			'unit_count'  => 3,
			'sha256'      => '4cf17aafaca34d96b3c79d64bafbd85989ea722d149c36f9d819d00257ceceef',
			'lastmod'     => '2026-12-04T09:06:34+00:00',
			'bytes'       => 363845,
			'title'       => 'Inverter × HV Battery Compatibility & ZEREZ List',
			'description' => 'Manufacturer-released pairings, mandatory meters/EMS, firmware notes, and ZEREZ-ID certificate audit.',
		),
		'linker-speicher-freigabeliste-kompatibilitaet-2026-11-de.pdf' => array(
			'suite'       => 'compatibility',
			'lang'        => 'de',
			'doc_code'    => 'DLK-REF-COMPAT-2026-11-DE',
			'unit_count'  => 3,
			'sha256'      => '468fb3aea27aef4c31fd7d3c3973d15c51c3939cc1620892fd1021f96ab47f36',
			'lastmod'     => '2026-12-04T09:06:34+00:00',
			'bytes'       => 368495,
			'title'       => 'Wechselrichter × HV-Batterie Freigabeliste & ZEREZ',
			'description' => 'Herstellerfreigegebene Kombinationen, Pflicht-Zähler/EMS, Firmware-Hinweise und ZEREZ-ID-Zertifikatsprüfung.',
		),
		'linker-ci-storage-project-intake-sheet-en.pdf'    => array(
			'suite'       => 'intake',
			'lang'        => 'en',
			'doc_code'    => 'DLK-FORM-CI-2026-11-EN',
			'unit_count'  => 2,
			'sha256'      => 'fd89a9d23609487e6c30441350c97a89359e72cd734d096ef5f5f8a71bffa22a',
			'lastmod'     => '2026-12-04T09:06:34+00:00',
			'bytes'       => 328119,
			'title'       => 'C&I Storage Project Intake Sheet',
			'description' => 'Structured two-page field checklist for grid connection point, transformer, metering, peak shaving, and site logistics.',
		),
		'linker-projekterfassungsbogen-gewerbespeicher-de.pdf' => array(
			'suite'       => 'intake',
			'lang'        => 'de',
			'doc_code'    => 'DLK-FORM-CI-2026-11-DE',
			'unit_count'  => 2,
			'sha256'      => '46c62957f139a920ef847b18eef76880ddd2712be164b37b407003010c035275',
			'lastmod'     => '2026-12-04T09:06:34+00:00',
			'bytes'       => 335371,
			'title'       => 'Projekterfassungsbogen Gewerbespeicher',
			'description' => 'Strukturierte zweiseitige Checkliste für Netzanschlusspunkt, Transformator, Messkonzept, Peak Shaving und Aufstellungsort.',
		),
		'linker-load-profile-template-15min-en.csv'        => array(
			'suite'       => 'load-profile',
			'lang'        => 'en',
			'doc_code'    => '',
			'unit_count'  => 96,
			'sha256'      => 'ab90f6dd1d70da533780906d91cdfb01360a87a02fae05c37aa8700e3fe21d4b',
			'lastmod'     => '2026-11-28T16:25:13+00:00',
			'bytes'       => 5067,
			'title'       => '15-Minute Load Profile Template (CSV)',
			'description' => 'Ready-to-fill 15-minute RLM interval structure with 24-hour example and kWh-to-kW conversion notes.',
		),
		'linker-vorlage-lastgang-15min-de.csv'             => array(
			'suite'       => 'load-profile',
			'lang'        => 'de',
			'doc_code'    => '',
			'unit_count'  => 96,
			'sha256'      => '67fd9931c1890004c1cacf602ce7f587dafb59dc36e2a2abeec54b342314f29c',
			'lastmod'     => '2026-11-28T16:25:13+00:00',
			'bytes'       => 5226,
			'title'       => 'Vorlage 15-Minuten-Lastgang (CSV)',
			'description' => 'Excel-kompatible 15-Minuten-RLM-Vorlage (Semikolon, UTF-8 BOM) mit 24-Stunden-Beispiel und kWh-zu-kW-Hinweis.',
		),
		'linker-eu-ci-battery-cabinets-100-261-kwh-2026-en.pdf' => array(
			'suite'       => 'ci-cabinets',
			'lang'        => 'en',
			'doc_code'    => 'DLK-REF-CAB-2026-12-EN',
			'revision'    => '2026-12',
			'unit_count'  => 8,
			'sha256'      => '6e4ff22159860f3916acfd821bda060b46240f5d38bcea0d36188aaf047e60bd',
			'lastmod'     => '2026-12-13T04:30:42+00:00',
			'bytes'       => 1853745,
			'title'       => '100–261 kWh C&I Battery Cabinets Benchmark 2026',
			'description' => '8-page datasheet comparison of 9 European outdoor BESS cabinets: 4h runtime math, TA Lärm setbacks, VDE 4105/4110, and warranty clauses.',
		),
		'linker-eu-gewerbespeicher-100-261-kwh-2026-de.pdf' => array(
			'suite'       => 'ci-cabinets',
			'lang'        => 'de',
			'doc_code'    => 'DLK-REF-CAB-2026-12-DE',
			'revision'    => '2026-12',
			'unit_count'  => 8,
			'sha256'      => '346e7bfa48fe8d26c6560d92aa29f92d3987368b0ba4c92351c78393a538888e',
			'lastmod'     => '2026-12-13T04:30:42+00:00',
			'bytes'       => 1861586,
			'title'       => 'Gewerbespeicher 100–261 kWh Vergleich 2026',
			'description' => '8-seitiger Datenblatt-Vergleich von 9 Outdoor-Gewerbespeichern: 4h-Laufzeit, TA-Lärm-Abstände, VDE 4105/4110 und Garantieklauseln.',
		),
		'linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf' => array(
			'suite'       => 'zerez-nelev',
			'lang'        => 'en',
			'doc_code'    => 'DLK-REF-ZEREZ-2026-12-EN',
			'revision'    => '2026-12',
			'unit_count'  => 8,
			'sha256'      => '63e24c4156f03ce5a110e83cc794f5557a6bfeaef0194953a75d4922ee222a39',
			'lastmod'     => '2026-12-06T05:33:53+00:00',
			'bytes'       => 1676706,
			'title'       => 'ZEREZ-ID & NELEV § 4 Grid Compliance Guide 2026',
			'description' => '8-page German grid compliance guide: NELEV § 4 cutover, 4-step zerez.net verification, VDE 4105/4110 Annex E roles, and 12-series / 50-SKU matrix.',
		),
		'linker-eu-zerez-id-nelev-4-leitfaden-2026-de.pdf' => array(
			'suite'       => 'zerez-nelev',
			'lang'        => 'de',
			'doc_code'    => 'DLK-REF-ZEREZ-2026-12-DE',
			'revision'    => '2026-12',
			'unit_count'  => 8,
			'sha256'      => '02971ff0de7585ceeabdd5415758e0146e88298d94ac2838c1c672721ee8d150',
			'lastmod'     => '2026-12-06T05:33:53+00:00',
			'bytes'       => 1704289,
			'title'       => 'ZEREZ-ID & NELEV § 4 Leitfaden Netzanschluss 2026',
			'description' => '8-seitiger Praxisleitfaden für Deutschland: NELEV § 4, 4-Schritte-Prüfung auf zerez.net, VDE 4105/4110 Anhang E und 12-Serien/50-SKU-Matrix.',
		),
		'linker-eu-enwg-14a-solarspitzengesetz-guide-2026-en.pdf' => array(
			'suite'       => 'enwg-14a',
			'lang'        => 'en',
			'doc_code'    => 'DLK-REF-ENWG14A-2026-12-EN',
			'revision'    => '2026-12',
			'unit_count'  => 8,
			'sha256'      => 'cd6eea0e6ce1a9f53bb606ceb286642713d6e1432bcecbe39e60acbe23d5c9f3',
			'lastmod'     => '2026-12-08T04:49:39+00:00',
			'bytes'       => 2130027,
			'title'       => 'EnWG § 14a & Solarspitzengesetz Storage Guide 2026',
			'description' => '8-page German sizing guide: > 4.2 kW controllable loads, Module 1–3 grid fees, 60% cap, 573 negative-price hours, iMSys/Steuerbox wiring, and RLM.',
		),
		'linker-eu-enwg-14a-solarspitzengesetz-leitfaden-2026-de.pdf' => array(
			'suite'       => 'enwg-14a',
			'lang'        => 'de',
			'doc_code'    => 'DLK-REF-ENWG14A-2026-12-DE',
			'revision'    => '2026-12',
			'unit_count'  => 8,
			'sha256'      => 'f88c829047379ae76d45b47b7f438d0c4ee98c31e23b0b3fa347aff8100edad1',
			'lastmod'     => '2026-12-08T04:49:39+00:00',
			'bytes'       => 2157794,
			'title'       => 'EnWG § 14a & Solarspitzengesetz Leitfaden 2026',
			'description' => '8-seitiger Praxisleitfaden für Deutschland: SteuVE > 4,2 kW, Module 1–3, 60-%-Deckel, 573 Negativstunden, iMSys/Steuerbox und Gewerbe-RLM.',
		),
	);

	/** All approved editions in suite order.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function all(): array {
		$items = array();
		foreach ( array_keys( self::FILES ) as $filename ) {
			$items[] = self::item( $filename );
		}
		return $items;
	}

	/** PDF editions included in the public document sitemap.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function pdfs(): array {
		return array_values( array_filter( self::all(), static fn( array $item ): bool => 'pdf' === $item['format'] ) );
	}

	/** Primary language download and its counterpart for each suite.
	 *
	 * @param string $lang Language of the download centre.
	 * @return list<array<string,mixed>>
	 */
	public static function cards_for_locale( string $lang ): array {
		$groups = array();
		foreach ( self::all() as $asset ) {
			$groups[ $asset['suite'] ][ $asset['lang'] ] = $asset;
		}
		$cards = array();
		foreach ( $groups as $editions ) {
			$primary = $editions[ 'de' === $lang ? 'de' : 'en' ];
			$alt     = $editions[ 'de' === $lang ? 'en' : 'de' ];
			$cards[] = $primary + array(
				'alt_url'      => $alt['url'],
				'alt_lang'     => $alt['lang'],
				'alt_filename' => $alt['filename'],
			);
		}
		return $cards;
	}

	/** Resolve an exact approved public filename.
	 *
	 * @param string $filename Requested basename.
	 * @return array<string,mixed>|null
	 */
	public static function find_by_filename( string $filename ): ?array {
		return isset( self::FILES[ $filename ] ) ? self::item( $filename ) : null;
	}

	/** Complete the edition record with its download path and canonical site URL.
	 *
	 * @param string $filename Approved filename.
	 * @phpstan-param key-of<self::FILES> $filename
	 * @return array<string,mixed>
	 */
	private static function item( string $filename ): array {
		$edition = self::FILES[ $filename ];
		$path    = dirname( __DIR__, 2 ) . '/data/engineering-toolkit/' . $filename;
		$pdf     = str_ends_with( $filename, '.pdf' );
		return $edition + array(
			'filename'         => $filename,
			'path'             => $path,
			'url'              => PageUrls::root() . self::ROUTE_PREFIX . $filename,
			'format'           => $pdf ? 'pdf' : 'csv',
			'mime'             => $pdf ? 'application/pdf' : 'text/csv; charset=utf-8',
			'content_language' => 'de' === $edition['lang'] ? 'de-DE' : 'en',
			'revision'         => self::REVISION,
		);
	}
}
