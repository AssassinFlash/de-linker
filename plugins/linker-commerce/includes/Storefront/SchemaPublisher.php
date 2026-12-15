<?php
/**
 * Public publisher and reviewer identities for the current language.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\ExternalAuthorityProof;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Settings\Options;

/** Use one canonical site root for every reference in the current node. */
final readonly class SchemaPublisher {
	/**
	 * Canonical, language-independent site URL.
	 *
	 * @var string
	 */
	public string $root;

	/**
	 * Canonical organization identifier.
	 *
	 * @var string
	 */
	public string $id;

	/**
	 * Canonical reviewer identifier.
	 *
	 * @var string
	 */
	public string $chester_id;

	/**
	 * Language of this render.
	 *
	 * @var string
	 */
	public string $lang;

	/** Resolve values for one callback, never across pages. */
	public function __construct() {
		$this->root       = PageUrls::root();
		$this->id         = $this->root . '#organization';
		$this->chester_id = $this->root . '#chester-john';
		$this->lang       = self::language();
	}

	/** Current public edition. */
	public static function language(): string {
		return function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
	}

	/** Public site description in the current language. */
	public function description(): string {
		return 'de' === $this->lang
			? 'PV- und Batteriespeichersysteme für Wohngebäude, Gewerbe und Industrie mit dokumentierter Kompatibilität und technischer Unterstützung in Europa.'
			: 'Residential and C&I solar and battery storage systems with documented compatibility and technical support for installers and EPCs across Europe.';
	}

	/**
	 * Enrich an existing person or supply the identified reviewer.
	 *
	 * @param array<string,mixed> $node Existing template fields.
	 * @return array<string,mixed>
	 */
	public function chester( array $node = array( 'name' => 'Chester John' ) ): array {
		$profile = PageUrls::page( 'about/chester-john' );
		return array_merge(
			$node,
			array(
				'@type'      => 'Person',
				'@id'        => $this->chester_id,
				'name'       => 'Chester John',
				'url'        => $profile,
				'image'      => plugins_url( 'assets/chester-john.webp', dirname( __DIR__, 2 ) . '/linker-commerce.php' ),
				'knowsAbout' => array( 'Battery Energy Storage Systems (BESS)', 'Inverter-Battery Pairing', 'Commercial and Industrial Energy Storage', 'VDE-AR-N 4105', 'VDE-AR-N 4110', 'ZEREZ-ID (NELEV § 4)', 'PV System Sizing' ),
				'jobTitle'   => 'de' === $this->lang ? 'Spezialist für Speicherlösungen' : 'Storage Solutions Specialist',
				'worksFor'   => array(
					'@type' => 'Organization',
					'@id'   => $this->id,
					'name'  => 'Linker Technology GmbH',
					'url'   => $this->root,
				),
				'sameAs'     => ContactChannels::chester_same_as(),
			)
		);
	}

	/**
	 * Enrich the site's publisher without changing product manufacturers.
	 *
	 * @param array<string,mixed> $node Existing SEOPress graph node.
	 * @return array<string,mixed>
	 */
	public function organization( array $node ): array {
		unset( $node['taxID'] );
		$social = get_option( 'seopress_social_option_name', array() );
		$logo   = $social['seopress_social_knowledge_img'] ?? ( $node['logo'] ?? '' );
		if ( is_string( $logo ) && '' !== $logo ) {
			$metadata     = wp_get_attachment_metadata( attachment_url_to_postid( $logo ) );
			$node['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $logo,
			);
			if ( ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
				$node['logo']['width']  = $metadata['width'];
				$node['logo']['height'] = $metadata['height'];
			} elseif ( str_ends_with( $logo, '/2026/07/linker-logo-full.png' ) ) {
				$node['logo']['width']  = 717;
				$node['logo']['height'] = 354;
			} elseif ( str_ends_with( $logo, '/2026/07/de-linker-logo-1.webp' ) ) {
				$node['logo']['width']  = 712;
				$node['logo']['height'] = 355;
			}
		}
		$sales   = ( new Options() )->team_mailbox();
		$germany = str_replace( ' ', '-', ContactChannels::GERMANY_PHONE );
		$direct  = str_replace( ' ', '-', ContactChannels::DIRECT_PHONE );
		return array_merge(
			$node,
			array(
				'@id'           => $this->id,
				'url'           => $this->root,
				'name'          => 'Linker',
				'description'   => $this->description(),
				'alternateName' => array( 'Linker Technology GmbH', 'de-linker.com' ),
				'foundingDate'  => '2024-01-24',
				'areaServed'    => array( 'DE', 'AT', 'CH', 'EU' ),
				'knowsAbout'    => array( 'Battery Energy Storage Systems (BESS)', 'Hybrid Solar Inverters', 'Residential Battery Storage', 'Commercial and Industrial Energy Storage', 'Utility-Scale Battery Storage', 'LFP Battery Technology', 'VDE-AR-N 4105', 'VDE-AR-N 4110' ),
				'legalName'     => 'Linker Technology GmbH',
				'sameAs'        => ContactChannels::company_same_as(),
				'subjectOf'     => ExternalAuthorityProof::organization_subject_of(),
				'vatID'         => 'DE367367711',
				'identifier'    => array(
					'@type'      => 'PropertyValue',
					'name'       => 'Handelsregister',
					'propertyID' => 'DE-HRB',
					'value'      => 'Amtsgericht Stendal HRB 33824',
				),
				'address'       => array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => 'Steinfeldstraße 3',
					'postalCode'      => '39179',
					'addressLocality' => 'Barleben',
					'addressRegion'   => 'Sachsen-Anhalt',
					'addressCountry'  => 'DE',
				),
				'email'         => $sales,
				'telephone'     => $germany,
				'contactPoint'  => array(
					array(
						'@type'             => 'ContactPoint',
						'contactType'       => 'sales',
						'telephone'         => $germany,
						'email'             => $sales,
						'areaServed'        => 'EU',
						'availableLanguage' => array( 'en', 'de' ),
					),
					array(
						'@type'             => 'ContactPoint',
						'contactType'       => 'customer support',
						'telephone'         => $direct,
						'email'             => ContactChannels::DIRECT_EMAIL,
						'url'               => ContactChannels::WHATSAPP_BASE,
						'availableLanguage' => array( 'en', 'de', 'zh' ),
					),
				),
			)
		);
	}
}
