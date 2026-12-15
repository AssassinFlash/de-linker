<?php
/**
 * Published engineering tables and the pages that describe them.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\CompatibilityMatrixPage;
use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\OpenDatasetRegistry;
use WP_Post;

/** Match visible engineering templates to their datasets, questions and product selections. */
final class EngineeringPageSchema {
	public const COMPLIANCE_PUBLISHED_AT = '2026-11-29T00:00:00+00:00';

	/**
	 * The compatibility matrix owns its dataset and its visible buyer questions.
	 *
	 * @param PageEntities $page Localized matrix page.
	 * @return list<array<string,mixed>>
	 */
	public static function matrix( PageEntities $page ): array {
		$node               = $page->webpage();
		$node['inLanguage'] = $page->publisher()->lang;
		$node['mainEntity'] = array(
			'@type'               => 'Dataset',
			'@id'                 => $page->url . '#dataset',
			'name'                => $page->title,
			'url'                 => $page->url,
			'description'         => $node['description'],
			'inLanguage'          => $node['inLanguage'],
			'isAccessibleForFree' => true,
			'license'             => OpenDatasetRegistry::LICENSE_URL,
			'spatialCoverage'     => OpenDatasetRegistry::SPATIAL_COVERAGE,
			'keywords'            => array( 'Inverter-Battery Compatibility', 'C&I BESS', 'GoodWe', 'SAJ', 'Pylontech', 'VDE-AR-N 4105', 'VDE-AR-N 4110', 'ZEREZ-ID' ),
			'dateModified'        => OpenDatasetRegistry::modified_date( $page->post ),
			'creator'             => self::creator( $page ),
			'variableMeasured'    => array( 'Inverter-Battery Compatibility', 'Required Control Modules and Accessories', 'Smart Meter and Backup Switch Rules', 'Grid connection standard named in the manufacturer certificate' ),
			'distribution'        => array( OpenDatasetRegistry::distribution( OpenDatasetRegistry::COMPATIBILITY_CSV ) ),
		);
		$faq                = PageFaq::editorial( $page->post, $page->url . '#faq', $page->publisher()->lang, CompatibilityMatrixPage::faqs() );
		return array( $faq, $node, $page->trail() );
	}

	/**
	 * Manufacturer models and FAQ require the same live release as the visible page.
	 *
	 * @param PageEntities $page Localized child of the matrix.
	 * @return list<array<string,mixed>>
	 */
	public static function manufacturer( PageEntities $page ): array {
		$post     = $page->post;
		$lang     = $page->publisher()->lang;
		$profile  = BrandCompatibilityProfiles::pages()[ $post->post_name ];
		$edition  = $profile[ $lang ];
		$manifest = CompatibilityIndex::manifest();
		$node     = array(
			'@type'       => 'WebPage',
			'@id'         => $page->url . '#webpage',
			'url'         => $page->url,
			'name'        => $page->title,
			'description' => $edition['seo_description'],
			'inLanguage'  => $lang,
			'isPartOf'    => array( '@id' => $page->home . '#website' ),
			'publisher'   => array( '@id' => $page->publisher()->id ),
		);
		$faq      = array();
		if ( CompatibilityIndex::declarations( $manifest )['available'] ) {
			$by_url = array();
			foreach ( BrandCompatibilityProfiles::models( $manifest, $lang, $post->post_name ) as $model ) {
				$item_url = (string) $model['url'];
				if ( '' === $item_url ) {
					continue;
				}
				if ( ! isset( $by_url[ $item_url ] ) || CanonicalProductFamilies::is_canonical_product( (int) $model['id'] ) ) {
					$by_url[ $item_url ] = (string) $model['name'];
				}
			}
			$items = array();
			foreach ( $by_url as $item_url => $item_name ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'name'     => $item_name,
					'url'      => $item_url,
				);
			}
			$node['mainEntity'] = $page->item_list( $items );
			$faq                = PageFaq::editorial( $post, $page->url . '#brand-compat-faq', $lang, $edition['faq'] );
		}
		$parent = array(
			'label' => __( 'Compatibility matrix', 'linker-commerce' ),
			'url'   => (string) get_permalink( $post->post_parent ),
		);
		return array( $faq, $node, $page->trail( $parent, $profile['name'] ) );
	}

	/**
	 * Both the slug and the localized shortcode identify the public guide.
	 *
	 * @param WP_Post $post Current page.
	 * @return list<array<string,mixed>>
	 */
	public static function compliance( WP_Post $post ): array {
		$lang = SchemaPublisher::language();
		foreach ( ComplianceHubs::definitions() as $id => $pair ) {
			$edition = $pair[ $lang ];
			if ( $post->post_name !== $edition['slug'] || ! str_contains( $post->post_content, $edition['content'] ) ) {
				continue;
			}
			$hub = ComplianceHubs::copy( $id, $lang );
			return null === $hub ? array() : self::guide( new PageEntities( $post ), $id, $edition, $hub['faqs'] );
		}
		return array();
	}

	/**
	 * The localized guide, its native hierarchy and the reference tables it publishes.
	 *
	 * @param PageEntities                                    $page    Current page.
	 * @param string                                          $id      Topic ID.
	 * @param array<string,string>                            $edition Published page fields.
	 * @param array<int,array{question:string,answer:string}> $faqs    Visible questions.
	 * @return list<array<string,mixed>>
	 */
	private static function guide( PageEntities $page, string $id, array $edition, array $faqs ): array {
		$lang   = $page->publisher()->lang;
		$url    = $page->url;
		$parent = null;
		$node   = array(
			'url'         => $url,
			'name'        => $page->title,
			'description' => $edition['seo_desc'],
			'inLanguage'  => $lang,
			'publisher'   => array( '@id' => $page->publisher()->id ),
			'isPartOf'    => array( '@id' => $page->home . '#website' ),
		);
		if ( 'overview' === $id ) {
			$items = array();
			foreach ( ComplianceHubs::all( $lang ) as $card ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'url'      => $card['url'],
					'name'     => $card['title'],
				);
			}
			$node += array(
				'@type'      => array( 'CollectionPage', 'WebPage' ),
				'@id'        => $url . '#webpage',
				'mainEntity' => array(
					'@type'           => 'ItemList',
					'itemListElement' => $items,
					'numberOfItems'   => count( $items ),
				),
			);
		} else {
			$parent = array(
				'label' => 'de' === $lang ? 'EU-Netzkonformität' : 'EU Grid Compliance',
				'url'   => ComplianceHubs::url( 'overview', $lang ),
			);
			$card   = ( new SocialCards() )->resolve_card_for_request();
			$node  += array(
				'@type'            => 'TechArticle',
				'@id'              => $url . '#article',
				'headline'         => $page->title,
				'datePublished'    => self::COMPLIANCE_PUBLISHED_AT,
				'dateModified'     => self::compliance_modified_at( $page->post ),
				'author'           => $page->publisher()->chester(),
				'image'            => array(
					'@type'  => 'ImageObject',
					'url'    => $card['url'],
					'width'  => $card['width'],
					'height' => $card['height'],
				),
				'mainEntityOfPage' => array(
					'@type'      => 'WebPage',
					'@id'        => $url . '#webpage',
					'url'        => $url,
					'reviewedBy' => array( '@id' => $page->publisher()->chester_id ),
				),
			);
		}
		return array(
			$node,
			$page->trail( $parent ),
			PageFaq::editorial( $page->post, $url . '#faq', $lang, $faqs ),
			self::compliance_dataset( $page, $id ),
		);
	}

	/**
	 * Return full ISO-8601 UTC modification timestamp floored at COMPLIANCE_PUBLISHED_AT.
	 *
	 * @param WP_Post $post Compliance guide page.
	 */
	private static function compliance_modified_at( WP_Post $post ): string {
		$floor = (int) strtotime( self::COMPLIANCE_PUBLISHED_AT );
		if ( '' !== $post->post_modified_gmt && '0000-00-00 00:00:00' !== $post->post_modified_gmt ) {
			$parsed = strtotime( $post->post_modified_gmt . ' UTC' );
			if ( false !== $parsed && $parsed > $floor ) {
				return gmdate( DATE_ATOM, $parsed );
			}
		}
		return self::COMPLIANCE_PUBLISHED_AT;
	}

	/**
	 * Publisher details embedded in each dataset.
	 *
	 * @param PageEntities $page Current page.
	 * @return array<string,string>
	 */
	private static function creator( PageEntities $page ): array {
		return array(
			'@type' => 'Organization',
			'@id'   => $page->publisher()->id,
			'name'  => 'Linker Technology GmbH',
			'url'   => $page->publisher()->root,
		);
	}

	/**
	 * Reference tables published with this grid-compliance guide.
	 *
	 * @param PageEntities $page Current page.
	 * @param string       $id   Compliance hub topic key.
	 * @return array<string,mixed>
	 */
	private static function compliance_dataset( PageEntities $page, string $id ): array {
		$lang = $page->publisher()->lang;
		$url  = $page->url;
		$de   = 'de' === $lang;
		$spec = match ( $id ) {
			'overview' => array(
				'name'         => $de ? 'EU-Netzkonformitäts-Referenzdatensatz für Gewerbespeicher (DE, AT, CH, DK)' : 'European C&I BESS Grid Compliance, Threshold & CN 2026 / ADR Reference Dataset',
				'description'  => $de ? 'Offene CC-BY-4.0-Referenztabellen zu VDE-AR-N 4105 vs. 4110 Grenzwerten (4,6 kVA / 30 kVA / 44 A / 135 kW), DE/AT/CH/DK-Netzanschlussregeln sowie EU-KN-2026- und ADR-Klassifizierungen für Gewerbespeicher (30 kW – 5 MWh).' : 'Open CC-BY-4.0 reference tables covering VDE-AR-N 4105 vs VDE-AR-N 4110 thresholds (4.6 kVA / 30 kVA / 44 A / 135 kW), DE/AT/CH/DK grid-connection frameworks, and EU CN 2026 / ADR battery classifications for commercial storage (30 kW – 5 MWh).',
				'keywords'     => array( 'VDE-AR-N 4105', 'VDE-AR-N 4110', 'ZEREZ-ID', 'NELEV', 'EnWG 14a', 'TOR Erzeuger', 'VSE NA/EEA-NE7', 'Energinet TR 3.2.1', 'EU CN 2026', 'ADR UN 3480', 'C&I BESS' ),
				'distribution' => array( OpenDatasetRegistry::VDE_THRESHOLDS_CSV, OpenDatasetRegistry::COUNTRY_RULES_CSV, OpenDatasetRegistry::CN2026_ADR_CSV ),
				'sameAs'       => OpenDatasetRegistry::ZENODO_DOI,
			),
			'vde-ar-n-4105-vs-4110' => array(
				'name'         => $de ? 'VDE-AR-N 4105 vs. VDE-AR-N 4110 Schwellenwerte für Gewerbespeicher (CSV)' : 'VDE-AR-N 4105 vs VDE-AR-N 4110 Commercial BESS Thresholds Dataset (CSV)',
				'description'  => $de ? 'Maschinenlesbare Tabelle der deutschen Netzanschluss-Schwellenwerte nach VDE-AR-N 4105, VDE-AR-N 4110, zNAS (> 30 kVA), Wandlermessung (> 44 A) und Anlagenzertifizierung (>= 135 kW / NELEV).' : 'Machine-readable table of German commercial BESS grid-connection thresholds across VDE-AR-N 4105, VDE-AR-N 4110, central zNAS (> 30 kVA), CT metering (> 44 A), and plant certification (>= 135 kW / NELEV).',
				'keywords'     => array( 'VDE-AR-N 4105', 'VDE-AR-N 4110', 'zNAS', 'Wandlermessung', 'NELEV', 'ZEREZ-ID', 'Germany C&I BESS' ),
				'distribution' => array( OpenDatasetRegistry::VDE_THRESHOLDS_CSV ),
			),
			'de-at-ch-dk-compliance-boundaries' => array(
				'name'         => $de ? 'DE / AT / CH / DK Netzanschlussregeln & EU-KN-2026 / ADR-Klassifizierung (CSV)' : 'DE / AT / CH / DK Grid Rules & EU CN 2026 / ADR BESS Classification Dataset (CSV)',
				'description'  => $de ? 'Offene CSV-Tabellen zu den nationalen Netzanschluss-Regelwerken in Deutschland, Österreich, der Schweiz und Dänemark sowie zu EU-KN-2026-Warennummern und ADR UN 3480 / 3481 für BESS-Komponenten.' : 'Open CSV tables comparing national grid-connection frameworks across Germany, Austria, Switzerland, and Denmark alongside EU CN 2026 customs codes and ADR UN 3480 / 3481 classifications for BESS hardware.',
				'keywords'     => array( 'TOR Erzeuger', 'OVE R 25', 'VSE NA/EEA-NE7', 'Energinet GPD Positivliste', 'EU CN 2026', 'ADR UN 3480', 'ADR UN 3481', 'C&I BESS' ),
				'distribution' => array( OpenDatasetRegistry::COUNTRY_RULES_CSV, OpenDatasetRegistry::CN2026_ADR_CSV ),
			),
			default => null,
		};
		if ( null === $spec ) {
			return array();
		}
		$node = array(
			'@type'               => 'Dataset',
			'@id'                 => $url . '#dataset',
			'name'                => $spec['name'],
			'url'                 => $url,
			'description'         => $spec['description'],
			'inLanguage'          => $lang,
			'isAccessibleForFree' => true,
			'license'             => OpenDatasetRegistry::LICENSE_URL,
			'spatialCoverage'     => OpenDatasetRegistry::SPATIAL_COVERAGE,
			'keywords'            => $spec['keywords'],
			'dateModified'        => OpenDatasetRegistry::LAST_MODIFIED,
			'creator'             => self::creator( $page ),
			'distribution'        => array_map( OpenDatasetRegistry::distribution( ... ), $spec['distribution'] ),
		);
		if ( isset( $spec['sameAs'] ) ) {
			$node['sameAs'] = $spec['sameAs'];
		}
		return $node;
	}
}
