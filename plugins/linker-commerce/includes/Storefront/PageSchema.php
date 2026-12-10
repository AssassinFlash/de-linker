<?php
/**
 * Localized structured data for public pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\BlogShortcodes;
use Linker\Commerce\Presentation\CompatibilityMatrixPage;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\LivingProofGuides;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\OpenDatasetRegistry;
use Linker\Commerce\Settings\Options;
use WP_Post;

/** Extend the active SEOPress nodes and supply the missing public page types. */
final class PageSchema {
	/** Register the public metadata hooks. */
	public function register(): void {
		add_filter( 'woocommerce_structured_data_type_for_page', array( $this, 'strip_online_store_type' ) );
		add_filter( 'woocommerce_structured_data_online_store', '__return_false' );
		add_filter( 'woocommerce_structured_data_product', '__return_false' );
		add_filter( 'seopress_schemas_website', array( $this, 'website' ) );
		add_filter( 'seopress_get_json_data_organization', array( $this, 'organization' ) );
		add_filter( 'seopress_schemas_auto_article_json', array( $this, 'article_schema' ) );
		add_filter( 'seopress_pro_get_json_data_author', array( $this, 'author_schema' ), 10, 2 );
		add_filter( 'seopress_schemas_auto_custom_html', array( $this, 'about_publisher' ) );
		add_action( 'wp_head', array( $this, 'print_blocks' ) );
	}

	/**
	 * Exclude Woo's retail store and product entities from the page graph.
	 *
	 * @param string[] $types Woo schema types for the current page.
	 * @return list<string>
	 */
	public function strip_online_store_type( array $types ): array {
		return array_values( array_diff( $types, array( 'onlinestore', 'product' ) ) );
	}

	/** Canonical publisher across all languages. */
	private static function organization_id(): string {
		return PageUrls::root() . '#organization';
	}

	/** Canonical author across all languages. */
	private static function chester_id(): string {
		return PageUrls::root() . '#chester-john';
	}

	/**
	 * Use the journal or homepage's public language for the site's identity.
	 *
	 * @param array<string,mixed> $node SEOPress website node.
	 * @return array<string,mixed>
	 */
	public function website( array $node ): array {
		$node['url']           = PageUrls::home();
		$node['description']   = self::site_description();
		$node['alternateName'] = 'Linker Technology GmbH';
		$node['inLanguage']    = self::is_german() ? 'de' : 'en';
		$node['publisher']     = array( '@id' => self::organization_id() );
		return $node;
	}

	/** Public site description in the current language. */
	private static function site_description(): string {
		return self::is_german()
			? 'PV- und Batteriespeichersysteme für Wohngebäude, Gewerbe und Industrie mit dokumentierter Kompatibilität und technischer Unterstützung in Europa.'
			: 'Residential and C&I solar and battery storage systems with documented compatibility and technical support for installers and EPCs across Europe.';
	}

	/**
	 * Resolve the public site identity for callers of the original filter.
	 *
	 * @param array<string,mixed> $node Site node.
	 * @return array<string,mixed>
	 */
	public function localized_home( array $node ): array {
		return $this->website( $node );
	}

	/** Current Polylang language. */
	private static function is_german(): bool {
		return function_exists( 'pll_current_language' ) && 'de' === pll_current_language();
	}

	/**
	 * Identify the article's publisher and preserve the post's byline.
	 *
	 * @param array<string,mixed> $node Automatic Article or BlogPosting node.
	 * @return array<string,mixed>
	 */
	public function article_schema( array $node ): array {
		$node['inLanguage'] ??= self::is_german() ? 'de' : 'en';
		if ( isset( $node['author'] ) && is_array( $node['author'] ) ) {
			$node['author'] = $this->author_schema( $node['author'] );
		}
		if ( isset( $node['publisher'] ) ) {
			$node['publisher'] = array( '@id' => self::organization_id() );
		}
		$post = get_queried_object();
		if ( $post instanceof WP_Post && 'post' === $post->post_type ) {
			$author = get_userdata( (int) $post->post_author );
			if ( $author && 'chester-john' === $author->user_nicename ) {
				$node['@type']        = array( 'BlogPosting', 'TechArticle' );
				$node['author']       = $this->author_schema( array( 'name' => 'Chester John' ) );
				$node['dateModified'] = BlogShortcodes::review_date( $post, 'Y-m-d' );

				$node['mainEntityOfPage']             ??= array(
					'@type' => 'WebPage',
					'@id'   => get_permalink( $post ),
				);
				$node['mainEntityOfPage']['reviewedBy'] = array( '@id' => self::chester_id() );
			}
		}
		$entry = $post instanceof WP_Post ? GuideEquipmentMesh::for_post( $post ) : array();
		if ( ! empty( $entry['technical'] ) ) {
			$node['@type']            = array( 'BlogPosting', 'TechArticle' );
			$node['proficiencyLevel'] = 'Expert';
			$node['about']            = array();
			foreach ( $entry['topics'] as $topic ) {
				$node['about'][] = array(
					'@type' => 'Thing',
					'name'  => $topic,
				);
			}
			$brand_names = array(
				'goodwe'    => 'GoodWe',
				'pylontech' => 'Pylontech',
				'saj'       => 'SAJ',
				'chint'     => 'CHINT',
			);
			foreach ( $entry['brands'] as $brand ) {
				$node['about'][] = array(
					'@type' => 'Brand',
					'name'  => $brand_names[ $brand ],
				);
			}
			$node['mentions'] = array();
			$links            = $entry['products'];
			if ( '' !== $entry['matrix'] ) {
				$links[] = array(
					'name' => __( 'Compatibility matrix', 'linker-commerce' ),
					'url'  => $entry['matrix'],
				);
			}
			foreach ( $links as $link ) {
				$node['mentions'][] = array(
					'@type' => 'WebPage',
					'@id'   => $link['url'],
					'name'  => $link['name'],
					'url'   => $link['url'],
				);
			}
		}
		return $node;
	}

	/**
	 * Visible FAQ questions for an opt-in guide without an existing FAQ schema.
	 *
	 * @param WP_Post $post Current journal post.
	 * @return array<string,mixed>
	 * @phpstan-impure Reads the current SEOPress manual schema.
	 */
	public function guide_faq( WP_Post $post ): array {
		$xpath = str_contains( $post->post_content, 'lk-faq-list' ) ? $this->faq_xpath( $post ) : null;
		if ( null === $xpath ) {
			return array();
		}
		$questions = array();
		$headings  = $xpath->query( '//*[contains(concat(" ",normalize-space(@class)," "), " lk-faq-list ")]/h3' );
		foreach ( false !== $headings ? $headings : array() as $heading ) {
			/** Question heading.
			 *
			 * @var \DOMElement $heading
			 */
			$answer   = $xpath->evaluate( 'string(following-sibling::*[1][self::p])', $heading );
			$question = trim( $xpath->evaluate( 'string(.)', $heading ) );
			if ( '' !== $question && is_string( $answer ) && '' !== trim( $answer ) ) {
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => $question,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => trim( $answer ),
					),
				);
			}
		}
		if ( ! $questions ) {
			return array();
		}
		return array(
			'@type'      => 'FAQPage',
			'mainEntity' => $questions,
		);
	}

	/**
	 * Parse the page's visible text unless another FAQ schema already owns it.
	 *
	 * @param WP_Post $post Current page or guide.
	 */
	private function faq_xpath( WP_Post $post ): ?\DOMXPath {
		$content = $post->post_content;
		foreach ( (array) get_post_meta( $post->ID, '_seopress_pro_schemas_manual', true ) as $schema ) {
			if ( 'faq' === ( $schema['_seopress_pro_rich_snippets_type'] ?? '' ) ) {
				return null;
			}
		}
		if ( str_contains( $content, '"FAQPage"' ) || has_block( 'wpseopress/faq-block', $post ) || has_block( 'wpseopress/faq-block-v2', $post ) ) {
			return null;
		}
		$document = new \DOMDocument();
		$document->loadHTML( '<meta charset="utf-8"><body>' . $content . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new \DOMXPath( $document );
		// Remove hidden branches before reading question or answer text.
		$hidden = $xpath->query( '//*[@hidden or @aria-hidden="true" or contains(concat(" ",normalize-space(@class)," "), " d-none ") or contains(translate(@style," ",""),"display:none") or contains(translate(@style," ",""),"visibility:hidden")]' );
		foreach ( $hidden ? iterator_to_array( $hidden ) : array() as $element ) {
			/** Matching HTML element.
			 *
			 * @var \DOMElement $element
			 */
			$element->parentNode?->removeChild( $element ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM property.
		}
		return $xpath;
	}

	/**
	 * Read only the questions in the solution page's own FAQ section.
	 *
	 * @param WP_Post $post Current solution page.
	 * @return array<string,mixed>
	 */
	public function solution_faq( WP_Post $post ): array {
		if ( ! preg_match( '/\bid\s*=\s*(["\'])faq\1/i', $post->post_content ) ) {
			return array();
		}
		$xpath = $this->faq_xpath( $post );
		if ( null === $xpath ) {
			return array();
		}
		$decorations = $xpath->query( '//*[@id="faq"]//span[contains(concat(" ",normalize-space(@class)," "), " app-disclosure ") or contains(concat(" ",normalize-space(@class)," "), " lk-faq-toggle ")]' );
		foreach ( false !== $decorations ? iterator_to_array( $decorations ) : array() as $element ) {
			/** Matched span.
			 *
			 * @var \DOMElement $element
			 */
			$element->parentNode?->removeChild( $element ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		$rows      = $xpath->query( '//*[@id="faq"]//details' );
		$questions = array();
		foreach ( false !== $rows ? $rows : array() as $details ) {
			/** Matched details element.
			 *
			 * @var \DOMElement $details
			 */
			$head    = $xpath->query( './summary', $details );
			$summary = false !== $head ? $head->item( 0 ) : null;
			if ( ! $summary instanceof \DOMElement ) {
				continue;
			}
			$name = trim( (string) preg_replace( '/\s+/u', ' ', $summary->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			$details->removeChild( $summary );
			$text = trim( (string) preg_replace( '/\s+/u', ' ', $details->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( '' !== $name && '' !== $text ) {
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => $name,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $text,
					),
				);
			}
		}
		return $questions ? array(
			'@type'      => 'FAQPage',
			'@id'        => (string) get_permalink( $post ) . '#faq',
			'inLanguage' => self::is_german() ? 'de' : 'en',
			'mainEntity' => $questions,
		) : array();
	}

	/**
	 * Chester's public profile in SEOPress's resolved article or Person template.
	 *
	 * @param array<string,mixed>      $node Author node.
	 * @param array<string,mixed>|null $context SEOPress template context.
	 * @return array<string,mixed>
	 */
	public function author_schema( array $node, ?array $context = null ): array {
		$name = $node['name'] ?? '';
		if ( '[[name]]' === $name ) {
			$post = $context['post'] ?? get_post();
			$user = $post instanceof WP_Post ? get_userdata( (int) $post->post_author ) : false;
			if ( ! $user || 'chester-john' !== $user->user_nicename ) {
				return $node;
			}
		} elseif ( 'Chester John' !== $name ) {
			return $node;
		}
		$profile = PageUrls::page( 'about/chester-john' );
		return array_merge(
			$node,
			array(
				'@type'      => 'Person',
				'@id'        => self::chester_id(),
				'name'       => 'Chester John',
				'url'        => $profile,
				'image'      => plugins_url( 'assets/chester-john.webp', dirname( __DIR__, 2 ) . '/linker-commerce.php' ),
				'knowsAbout' => array( 'Battery Energy Storage Systems (BESS)', 'Inverter-Battery Pairing', 'Commercial and Industrial Energy Storage', 'VDE-AR-N 4105', 'VDE-AR-N 4110', 'ZEREZ-ID (NELEV § 4)', 'PV System Sizing' ),
				'jobTitle'   => self::is_german() ? 'Spezialist für Speicherlösungen' : 'Storage Solutions Specialist',
				'worksFor'   => array(
					'@type' => 'Organization',
					'@id'   => self::organization_id(),
					'name'  => 'Linker Technology GmbH',
					'url'   => PageUrls::root(),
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
			}
		}
		$sales   = ( new Options() )->team_mailbox();
		$germany = str_replace( ' ', '-', ContactChannels::GERMANY_PHONE );
		$direct  = str_replace( ' ', '-', ContactChannels::DIRECT_PHONE );
		return array_merge(
			$node,
			array(
				'@id'           => self::organization_id(),
				'url'           => PageUrls::root(),
				'name'          => 'Linker',
				'description'   => self::site_description(),
				'alternateName' => array( 'Linker Technology GmbH', 'de-linker.com' ),
				'foundingDate'  => '2024-01-24',
				'areaServed'    => array( 'DE', 'AT', 'CH', 'EU' ),
				'knowsAbout'    => array( 'Battery Energy Storage Systems (BESS)', 'Hybrid Solar Inverters', 'Residential Battery Storage', 'Commercial and Industrial Energy Storage', 'Utility-Scale Battery Storage', 'LFP Battery Technology', 'VDE-AR-N 4105', 'VDE-AR-N 4110' ),
				'legalName'     => 'Linker Technology GmbH',
				'sameAs'        => ContactChannels::company_same_as(),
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

	/**
	 * Connect the English AboutPage and ContactPage schemas to the identified publisher.
	 *
	 * @param string $html A resolved SEOPress automatic custom schema.
	 */
	public function about_publisher( string $html ): string {
		if ( ! is_page( array( 'about', 'contact', 'faq-download' ) ) || ! preg_match( '~^\s*<script\b[^>]*>(.*?)</script>\s*$~is', $html, $script ) ) {
			return $html;
		}
		$node  = json_decode( $script[1], true );
		$types = (array) ( $node['@type'] ?? array() );
		if ( is_page( 'about' ) && in_array( 'AboutPage', $types, true ) ) {
			$node['about']    = array( '@id' => self::organization_id() );
			$node['mentions'] = array( array( '@id' => self::chester_id() ) );
		} elseif ( is_page( 'contact' ) && in_array( 'ContactPage', $types, true ) ) {
			$node['mainEntity'] = array( '@id' => self::organization_id() );
		} elseif ( is_page( 'faq-download' ) && in_array( 'CollectionPage', $types, true ) ) {
			$node['@id'] = get_permalink() . '#webpage';
		} else {
			return $html;
		}
		$node['isPartOf']  = array( '@id' => PageUrls::home() . '#website' );
		$node['publisher'] = array( '@id' => self::organization_id() );
		return '<script type="application/ld+json">' . wp_json_encode( $node, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}

	/** Print breadcrumbs and page identities for the visible public page. */
	public function print_blocks(): void {
		$post = get_queried_object();
		if ( is_home() ) {
			$blog  = PageUrls::page( 'blog' );
			$home  = PageUrls::home();
			$paged = (int) get_query_var( 'paged' );
			$url   = $paged > 1 ? (string) get_pagenum_link( $paged ) : $blog;
			$title = $post instanceof WP_Post ? wp_strip_all_tags( get_the_title( $post ) ) : 'Blog';
			$this->print_node(
				array(
					'@type'       => array( 'CollectionPage', 'WebPage' ),
					'@id'         => $url . '#collectionpage',
					'name'        => 'Linker Journal',
					'url'         => $url,
					'inLanguage'  => self::is_german() ? 'de' : 'en',
					'description' => self::is_german()
						? 'Praxiswissen für Installationsbetriebe und EPCs bei der Planung und Inbetriebnahme von Photovoltaik- und Speichersystemen.'
						: 'Technical guides on system sizing, inverter-battery pairing, commissioning and monitoring for installers, EPCs and energy partners working with photovoltaic and energy-storage solutions.',
					'isPartOf'    => array( '@id' => $home . '#website' ),
					'publisher'   => array( '@id' => self::organization_id() ),
				)
			);
			$this->print_trail(
				array(
					array(
						'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
						'url'   => $home,
					),
					array(
						'label' => $title,
						'url'   => $blog,
					),
				),
				$url
			);
			return;
		}
		if ( is_front_page() ) {
			$this->front_page( $post instanceof WP_Post ? $post : null );
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$url   = (string) get_permalink( $post );
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$home  = PageUrls::home();
		$trail = array();
		if ( 'page' === $post->post_type && 'chester-john' === $post->post_name && in_array( (string) get_post_field( 'post_name', $post->post_parent ), array( 'about', 'ueber-uns' ), true ) ) {
			$this->print_node(
				array(
					'@type'        => array( 'ProfilePage', 'WebPage' ),
					'@id'          => $url . '#webpage',
					'url'          => $url,
					'name'         => $title,
					'description'  => (string) get_post_meta( $post->ID, '_seopress_titles_desc', true ),
					'inLanguage'   => self::is_german() ? 'de' : 'en',
					'dateModified' => get_post_modified_time( 'c', true, $post ),
					'isPartOf'     => array( '@id' => $home . '#website' ),
					'mainEntity'   => $this->author_schema( array( 'name' => 'Chester John' ) ),
				)
			);
			$this->print_trail(
				array(
					array(
						'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
						'url'   => $home,
					),
					array(
						'label' => __( 'About', 'linker-commerce' ),
						'url'   => PageUrls::page( 'about' ),
					),
					array(
						'label' => $title,
						'url'   => $url,
					),
				),
				$url
			);
			return;
		}
		if ( str_contains( (string) $post->post_content, '[linker_eu_grid_compliance_hub' ) && 'page' === $post->post_type ) {
			$lang = self::is_german() ? 'de' : 'en';
			foreach ( ComplianceHubs::definitions() as $id => $pair ) {
				if ( $post->post_name === $pair[ $lang ]['slug'] && str_contains( $post->post_content, $pair[ $lang ]['content'] ) ) {
					$hub = ComplianceHubs::copy( $id, $lang );
					if ( null !== $hub ) {
						$this->compliance_guide( $id, $lang, $url, $title, $pair[ $lang ]['seo_desc'], $hub );
					}
					return;
				}
			}
		}

		if ( is_singular( 'product' ) ) {
			$this->print_node(
				array(
					'@type'      => array( 'ItemPage', 'WebPage' ),
					'@id'        => $url . '#webpage',
					'url'        => $url,
					'name'       => $title,
					'inLanguage' => self::is_german() ? 'de' : 'en',
					'isPartOf'   => array( '@id' => $home . '#website' ),
					'publisher'  => array( '@id' => self::organization_id() ),
					'mainEntity' => array( '@id' => $url . '#product' ),
				)
			);
			$trail = ProductView::crumbs( $post->ID );
		} elseif ( is_singular( 'post' ) ) {
			$faq = $this->guide_faq( $post );
			if ( $faq ) {
				$this->print_node( $faq );
			}
			$trail = array(
				array(
					'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
					'url'   => $home,
				),
				array(
					'label' => get_the_title( (int) get_option( 'page_for_posts' ) ),
					'url'   => PageUrls::page( 'blog' ),
				),
				array(
					'label' => $title,
					'url'   => $url,
				),
			);
		} elseif ( is_page( array( 'solution-configurator', 'loesungskonfigurator' ) ) ) {
			$lang        = self::is_german() ? 'de' : 'en';
			$description = (string) get_post_meta( $post->ID, '_seopress_titles_desc', true );
			$this->print_node(
				array(
					'@type'       => 'WebPage',
					'@id'         => $url . '#webpage',
					'name'        => $title,
					'url'         => $url,
					'description' => $description,
					'inLanguage'  => $lang,
					'isPartOf'    => array( '@id' => $home . '#website' ),
					'publisher'   => array( '@id' => self::organization_id() ),
					'mainEntity'  => array(
						'@type'       => 'Service',
						'@id'         => $url . '#service',
						'name'        => $title,
						'url'         => $url,
						'description' => $description,
						'provider'    => array( '@id' => self::organization_id() ),
						'areaServed'  => 'EU',
						'serviceType' => 'de' === $lang ? 'Online-Auslegung für PV- und Batteriespeichersysteme' : 'Online PV and Battery Storage System Sizing Tool',
					),
				)
			);
			$trail = array(
				array(
					'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
					'url'   => $home,
				),
				array(
					'label' => $title,
					'url'   => $url,
				),
			);
		} elseif ( BrandCompatibilityProfiles::is_child( $post ) ) {
			$lang     = self::is_german() ? 'de' : 'en';
			$profile  = BrandCompatibilityProfiles::pages()[ $post->post_name ];
			$edition  = $profile[ $lang ];
			$manifest = CompatibilityIndex::manifest();
			$node     = array(
				'@type'       => 'WebPage',
				'@id'         => $url . '#webpage',
				'url'         => $url,
				'name'        => $title,
				'description' => $edition['seo_description'],
				'inLanguage'  => $lang,
				'isPartOf'    => array( '@id' => $home . '#website' ),
				'publisher'   => array( '@id' => self::organization_id() ),
			);
			if ( CompatibilityIndex::declarations( $manifest )['available'] ) {
				$items = array();
				foreach ( BrandCompatibilityProfiles::models( $manifest, $lang, $post->post_name ) as $model ) {
					$items[] = array(
						'@type'    => 'ListItem',
						'position' => count( $items ) + 1,
						'name'     => $model['name'],
						'url'      => $model['url'],
					);
				}
				$node['mainEntity'] = array(
					'@type'           => 'ItemList',
					'@id'             => $url . '#itemlist',
					'name'            => $title,
					'numberOfItems'   => count( $items ),
					'itemListElement' => $items,
				);
				$this->print_faqs( $url . '#brand-compat-faq', $lang, $edition['faq'] );
			}
			$this->print_node( $node );
			$trail = array(
				array(
					'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
					'url'   => $home,
				),
				array(
					'label' => __( 'Compatibility matrix', 'linker-commerce' ),
					'url'   => (string) get_permalink( $post->post_parent ),
				),
				array(
					'label' => $profile['name'],
					'url'   => $url,
				),
			);
		} elseif ( is_page( array( 'compare-products', 'produkte-vergleichen', 'solution', 'loesung', 'residential-storage', 'heimspeicher', 'commercial-storage', 'gewerbespeicher', 'utility-storage', 'grossspeicher', 'about', 'ueber-uns', 'services-support', 'kundendienst', 'capability', 'leistungsfaehigkeit', 'imprint', 'impressum', 'privacy-policy', 'datenschutz', 'terms-of-sale', 'verkaufsbedingungen', 'refund-returns', 'rueckgabe-erstattung', 'for-installer', 'fuer-installateur', 'for-epc', 'fuer-epc', 'inverter-battery-compatibility', 'wechselrichter-speicher-kompatibilitaet' ) ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Match the public comparison selection policy, including empty query values.
			if ( in_array( $post->post_name, array( 'compare-products', 'produkte-vergleichen' ), true ) && ( isset( $_GET['ids'] ) || isset( $_GET['capped'] ) ) ) {
				return;
			}
			$trail = array(
				array(
					'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
					'url'   => $home,
				),
			);
			$type  = match ( $post->post_name ) {
				'solution', 'loesung'             => __( 'Solar and battery storage solutions', 'linker-commerce' ),
				'residential-storage', 'heimspeicher' => __( 'Residential Solar Battery Storage', 'linker-commerce' ),
				'commercial-storage', 'gewerbespeicher' => __( 'Commercial & Industrial Battery Storage', 'linker-commerce' ),
				'utility-storage', 'grossspeicher' => __( 'Utility-Scale Battery Energy Storage Systems', 'linker-commerce' ),
				default                           => '',
			};
			$node = array(
				'isPartOf'    => array( '@id' => $home . '#website' ),
				'publisher'   => array( '@id' => self::organization_id() ),
				'@type'       => 'ueber-uns' === $post->post_name ? array( 'AboutPage', 'WebPage' ) : 'WebPage',
				'@id'         => $url . '#webpage',
				'name'        => $title,
				'url'         => $url,
				'description' => (string) get_post_meta( $post->ID, '_seopress_titles_desc', true ),
			);
			if ( in_array( $post->post_name, array( 'compare-products', 'produkte-vergleichen' ), true ) ) {
				$lang               = self::is_german() ? 'de' : 'en';
				$items              = ComparePresets::items( ComparePresets::all( $lang ) );
				$node['inLanguage'] = $lang;
				if ( $items ) {
					$node['mainEntity'] = array(
						'@type'           => 'ItemList',
						'@id'             => $url . '#itemlist',
						'name'            => $title,
						'numberOfItems'   => count( $items ),
						'itemListElement' => $items,
					);
				}
			}
			if ( in_array( $post->post_name, array( 'inverter-battery-compatibility', 'wechselrichter-speicher-kompatibilitaet' ), true ) ) {
				$node['inLanguage'] = self::is_german() ? 'de' : 'en';
				$node['mainEntity'] = array(
					'@type'               => 'Dataset',
					'@id'                 => $url . '#dataset',
					'name'                => $title,
					'url'                 => $url,
					'description'         => $node['description'],
					'inLanguage'          => $node['inLanguage'],
					'isAccessibleForFree' => true,
					'license'             => OpenDatasetRegistry::LICENSE_URL,
					'spatialCoverage'     => OpenDatasetRegistry::SPATIAL_COVERAGE,
					'keywords'            => array( 'Inverter-Battery Compatibility', 'C&I BESS', 'GoodWe', 'SAJ', 'Pylontech', 'VDE-AR-N 4105', 'VDE-AR-N 4110', 'ZEREZ-ID' ),
					'dateModified'        => OpenDatasetRegistry::modified_date( $post ),
					'creator'             => self::dataset_creator(),
					'variableMeasured'    => array( 'Inverter-Battery Compatibility', 'Required Control Modules and Accessories', 'Smart Meter and Backup Switch Rules', 'Grid connection standard named in the manufacturer certificate' ),
					'distribution'        => array( OpenDatasetRegistry::distribution( OpenDatasetRegistry::COMPATIBILITY_CSV ) ),
				);
				$this->print_faqs( $url . '#faq', $node['inLanguage'], CompatibilityMatrixPage::faqs() );
			}
			if ( in_array( $post->post_name, array( 'about', 'ueber-uns' ), true ) ) {
				$this->print_node( $this->author_schema( array( 'name' => 'Chester John' ) ) );
			}
			if ( in_array( $post->post_name, array( 'capability', 'leistungsfaehigkeit' ), true ) ) {
				$trail[] = array(
					'label' => (string) get_the_title( $post->post_parent ),
					'url'   => PageUrls::page( 'about' ),
				);
			}
			if ( 'ueber-uns' === $post->post_name ) {
				$node['mentions'] = array( array( '@id' => self::chester_id() ) );
				$node['about']    = array( '@id' => self::organization_id() );
			}
			if ( '' !== $type ) {
				$faq = $this->solution_faq( $post );
				if ( $faq ) {
					$this->print_node( $faq );
				}
				$hub     = in_array( $post->post_name, array( 'solution', 'loesung' ), true );
				$trail[] = array(
					'label' => __( 'Solutions', 'linker-commerce' ),
					'url'   => PageUrls::page( 'solution' ),
				);
				if ( ! $hub ) {
					$trail[] = array(
						'label' => $title,
						'url'   => $url,
					);
				}
				$node['mainEntity'] = array(
					'@type'       => 'Service',
					'@id'         => $url . '#service',
					'name'        => $title,
					'url'         => $url,
					'description' => $node['description'],
					'provider'    => array( '@id' => self::organization_id() ),
					'areaServed'  => 'EU',
					'serviceType' => $type,
				);
				if ( preg_match( '/' . get_shortcode_regex( array( 'linker_solution_products' ) ) . '/s', $post->post_content, $match ) && '[' !== $match[1] && ']' !== $match[6] ) {
					$atts = shortcode_parse_atts( $match[3] );
					$rows = SolutionProducts::featured( (string) ( $atts['scope'] ?? 'hub' ) );
					if ( $rows ) {
						$items = array();
						foreach ( $rows as $index => $row ) {
							$items[] = array(
								'@type'    => 'ListItem',
								'position' => $index + 1,
								'name'     => trim( $row['name'] . ' ' . $row['rating'] ),
								'url'      => $row['url'],
							);
						}
						$node['mentions'] = array(
							'@type'           => 'ItemList',
							'itemListElement' => $items,
						);
					}
				}
			} else {
				$trail[] = array(
					'label' => $title,
					'url'   => $url,
				);
			}
			// SEOPress already supplies the English AboutPage and WebPage.
			if ( 'about' !== $post->post_name ) {
				$this->print_node( $node );
			}
		} elseif ( is_page( array( 'contact', 'kontakt', 'faq-download', 'faq-dokumente' ) ) ) {
			$contact = in_array( $post->post_name, array( 'contact', 'kontakt' ), true );
			$trail   = array(
				array(
					'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
					'url'   => $home,
				),
				array(
					'label' => $title,
					'url'   => $url,
				),
			);
			// SEOPress supplies the English ContactPage and FAQ CollectionPage.
			if ( ! in_array( $post->post_name, array( 'contact', 'faq-download' ), true ) ) {
				$node = array(
					'@type'       => array( $contact ? 'ContactPage' : 'CollectionPage', 'WebPage' ),
					'@id'         => $url . '#webpage',
					'name'        => $title,
					'url'         => $url,
					'description' => (string) get_post_meta( $post->ID, '_seopress_titles_desc', true ),
					'isPartOf'    => array( '@id' => $home . '#website' ),
					'publisher'   => array( '@id' => self::organization_id() ),
				);
				if ( $contact ) {
					$node['mainEntity'] = array( '@id' => self::organization_id() );
				}
				$this->print_node( $node );
			}
		}
		if ( $trail ) {
			$this->print_trail( $trail, $url );
		}
	}

	/**
	 * Describe the services and resources visitors can see on this homepage.
	 *
	 * @param WP_Post|null $post Localized front page.
	 */
	private function front_page( ?WP_Post $post ): void {
		$de           = self::is_german();
		$lang         = $de ? 'de' : 'en';
		$home         = PageUrls::home();
		$name         = null !== $post ? trim( wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) : '';
		$description  = null !== $post ? trim( (string) get_post_meta( $post->ID, '_seopress_titles_desc', true ) ) : '';
		$organization = array( '@id' => self::organization_id() );
		$items        = $this->front_page_items( $lang, $home );
		$page         = array(
			'@type'       => 'WebPage',
			'@id'         => $home . '#webpage',
			'url'         => $home,
			'name'        => '' !== $name ? $name : 'Linker Technology GmbH',
			'description' => '' !== $description ? $description : self::site_description(),
			'inLanguage'  => $lang,
			'isPartOf'    => array( '@id' => $home . '#website' ),
			'about'       => $organization,
			'publisher'   => $organization,
			'mainEntity'  => array( '@id' => $home . '#service' ),
		);
		if ( $items ) {
			$page['mentions'] = array( '@id' => $home . '#featured-resources' );
		}
		$this->print_node( $page );
		$this->print_node(
			array(
				'@type'       => 'Service',
				'@id'         => $home . '#service',
				'name'        => $de
					? 'PV- und Batteriespeichersysteme, Kompatibilitätsprüfung und Projektunterstützung'
					: 'Solar and Battery Energy Storage Supply, Compatibility Verification and Technical Support',
				'url'         => $home,
				'description' => self::site_description(),
				'provider'    => $organization,
				'areaServed'  => array( 'DE', 'AT', 'CH', 'EU' ),
				'serviceType' => $de
					? 'Photovoltaik- und Batteriespeichersysteme für Wohngebäude, Gewerbe und Industrie'
					: 'Residential, Commercial and Industrial Solar and Battery Energy Storage Systems',
			)
		);
		if ( $items ) {
			$this->print_node(
				array(
					'@type'           => 'ItemList',
					'@id'             => $home . '#featured-resources',
					'name'            => $de ? 'Speicherlösungen, Netzkonformität und Praxisleitfäden' : 'Energy Storage Solutions, Grid Compliance and Engineering Guides',
					'numberOfItems'   => count( $items ),
					'itemListElement' => $items,
				)
			);
		}
	}

	/**
	 * Resolved solution, engineering and spotlight links in their displayed sequence.
	 *
	 * @param string $lang Homepage edition.
	 * @param string $home Homepage URL.
	 * @return list<array{'@type':string,position:int,name:string,url:string}>
	 */
	private function front_page_items( string $lang, string $home ): array {
		$de    = 'de' === $lang;
		$hubs  = array(
			'solution/residential-storage'   => $de ? 'Heimspeichersysteme' : 'Residential Storage Systems',
			'solution/commercial-storage'    => $de ? 'Gewerbe- und Industriespeicher (30 kW – 5 MWh)' : 'Commercial and Industrial Energy Storage (30 kW – 5 MWh)',
			'solution/utility-storage'       => $de ? 'Großspeichersysteme' : 'Utility-Scale Battery Energy Storage Systems',
			'inverter-battery-compatibility' => $de ? 'Wechselrichter-Speicher-Kompatibilitätsmatrix' : 'Inverter-Battery Compatibility Matrix',
			'eu-grid-compliance'             => $de ? 'EU-Netzkonformität (VDE-AR-N 4105 / 4110, ZEREZ, EnWG § 14a)' : 'EU Grid Compliance (VDE-AR-N 4105 / 4110, ZEREZ, EnWG § 14a)',
		);
		$links = array();
		foreach ( $hubs as $slug => $name ) {
			$links[] = array(
				'name' => $name,
				'url'  => PageUrls::translated( $slug, $lang ),
			);
		}
		$items = array();
		foreach ( array_merge( $links, LivingProofGuides::spotlight_items( 'home', $lang ) ) as $link ) {
			$url = $link['url'];
			if ( '' !== $url && $home !== $url && ! isset( $items[ $url ] ) ) {
				$items[ $url ] = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'name'     => $link['name'],
					'url'      => $url,
				);
			}
		}
		return array_values( $items );
	}

	/**
	 * The localized hub identity, editorial questions and native page hierarchy.
	 *
	 * @param string              $id Topic ID.
	 * @param string              $lang Language.
	 * @param string              $url Canonical page.
	 * @param string              $title Page heading.
	 * @param string              $description Published snippet.
	 * @param array<string,mixed> $hub Localized editorial guide.
	 */
	private function compliance_guide( string $id, string $lang, string $url, string $title, string $description, array $hub ): void {
		$home  = PageUrls::home();
		$trail = array(
			array(
				'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
				'url'   => $home,
			),
		);
		$node  = array(
			'url'         => $url,
			'name'        => $title,
			'description' => $description,
			'inLanguage'  => $lang,
			'publisher'   => array( '@id' => self::organization_id() ),
			'isPartOf'    => array( '@id' => $home . '#website' ),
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
			$trail[] = array(
				'label' => 'de' === $lang ? 'EU-Netzkonformität' : 'EU Grid Compliance',
				'url'   => ComplianceHubs::url( 'overview', $lang ),
			);
			$card    = ( new SocialCards() )->resolve_card_for_request();
			$node   += array(
				'@type'            => 'TechArticle',
				'@id'              => $url . '#article',
				'headline'         => $title,
				'dateModified'     => '2026-11-29',
				'author'           => $this->author_schema( array( 'name' => 'Chester John' ) ),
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
					'reviewedBy' => array( '@id' => self::chester_id() ),
				),
			);
		}
		$trail[] = array(
			'label' => $title,
			'url'   => $url,
		);
		$this->print_node( $node );
		$this->print_trail( $trail, $url );
		$this->print_faqs( $url . '#faq', $lang, $hub['faqs'] );
		$dataset = $this->compliance_dataset( $id, $lang, $url );
		if ( $dataset ) {
			$this->print_node( $dataset );
		}
	}

	/**
	 * Publisher details embedded in each dataset.
	 *
	 * @return array<string,string>
	 */
	private static function dataset_creator(): array {
		return array(
			'@type' => 'Organization',
			'@id'   => self::organization_id(),
			'name'  => 'Linker Technology GmbH',
			'url'   => PageUrls::root(),
		);
	}

	/**
	 * Reference tables published with this grid-compliance guide.
	 *
	 * @param string $id   Compliance hub topic key.
	 * @param string $lang Page language ('en' or 'de').
	 * @param string $url  Canonical hub URL.
	 * @return array<string,mixed>
	 */
	private function compliance_dataset( string $id, string $lang, string $url ): array {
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
			'creator'             => self::dataset_creator(),
			'distribution'        => array_map( OpenDatasetRegistry::distribution( ... ), $spec['distribution'] ),
		);
		if ( isset( $spec['sameAs'] ) ) {
			$node['sameAs'] = $spec['sameAs'];
		}
		return $node;
	}

	/**
	 * Publish the questions and answers shown on this page.
	 *
	 * @param string                                          $id   Canonical FAQ section URL.
	 * @param string                                          $lang Page language.
	 * @param array<int,array{question:string,answer:string}> $faqs Visible entries.
	 */
	private function print_faqs( string $id, string $lang, array $faqs ): void {
		$questions = array();
		foreach ( $faqs as $faq ) {
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => $faq['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $faq['answer'],
				),
			);
		}
		$this->print_node(
			array(
				'@type'      => 'FAQPage',
				'@id'        => $id,
				'inLanguage' => $lang,
				'mainEntity' => $questions,
			)
		);
	}

	/** Emit the visible trail with its localized destinations.
	 *
	 * @param array<int,array{label:string,url?:string|null}> $trail Breadcrumb links.
	 * @param string                                          $url Current page.
	 */
	private function print_trail( array $trail, string $url ): void {
		$items = array();
		foreach ( $trail as $index => $crumb ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => html_entity_decode( $crumb['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'item'     => $crumb['url'] ?? $url,
			);
		}
		$this->print_node(
			array(
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $items,
			)
		);
	}

	/**
	 * Encode a public structured-data block.
	 *
	 * @param array<string,mixed> $node Schema.org entity.
	 */
	private function print_node( array $node ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG keeps JSON inside the script element.
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org' ) + $node, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}
