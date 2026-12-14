<?php
/**
 * Localized structured data for public pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\BlogShortcodes;
use Linker\Commerce\Presentation\LivingProofGuides;
use Linker\Commerce\Presentation\PageUrls;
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

	/**
	 * Use the journal or homepage's public language for the site's identity.
	 *
	 * @param array<string,mixed> $node SEOPress website node.
	 * @return array<string,mixed>
	 */
	public function website( array $node ): array {
		$publisher             = new SchemaPublisher();
		$node['url']           = PageUrls::home();
		$node['description']   = $publisher->description();
		$node['alternateName'] = 'Linker Technology GmbH';
		$node['inLanguage']    = $publisher->lang;
		$node['publisher']     = array( '@id' => $publisher->id );
		return $node;
	}

	/**
	 * Identify the article's publisher and preserve the post's byline.
	 *
	 * @param array<string,mixed> $node Automatic Article or BlogPosting node.
	 * @return array<string,mixed>
	 * @phpstan-impure Uses the current WordPress query and page visibility.
	 */
	public function article_schema( array $node ): array {
		$post = get_queried_object();
		if ( $post instanceof WP_Post && ! PageEntities::is_public( $post ) ) {
			return $node;
		}
		$publisher            = null;
		$node['inLanguage'] ??= SchemaPublisher::language();
		if ( isset( $node['publisher'] ) ) {
			$publisher         = new SchemaPublisher();
			$node['publisher'] = array( '@id' => $publisher->id );
		}
		$author = $post instanceof WP_Post && 'post' === $post->post_type ? get_userdata( (int) $post->post_author ) : false;
		if ( $post instanceof WP_Post && $author && 'chester-john' === $author->user_nicename ) {
			$publisher    ??= new SchemaPublisher();
			$node['@type']  = array( 'BlogPosting', 'TechArticle' );
			$node['author'] = $publisher->chester();

			$node['mainEntityOfPage']             ??= array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post ),
			);
			$node['mainEntityOfPage']['reviewedBy'] = array( '@id' => $publisher->chester_id );
		} elseif ( isset( $node['author'] ) && is_array( $node['author'] ) && '[[name]]' !== ( $node['author']['name'] ?? '' ) ) {
			$node['author'] = $this->author_schema( $node['author'] );
		}
		if ( $post instanceof WP_Post && 'post' === $post->post_type && ( ( $author && 'chester-john' === $author->user_nicename ) || isset( $node['datePublished'] ) || isset( $node['dateModified'] ) ) ) {
			$node = $this->sync_article_dates( $node, $post );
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
	 * Ensure blog article timestamps carry full ISO-8601 UTC offsets and dateModified is never earlier than datePublished.
	 *
	 * @param array<string,mixed> $node Article schema node.
	 * @param WP_Post             $post Current article.
	 * @return array<string,mixed>
	 */
	private function sync_article_dates( array $node, WP_Post $post ): array {
		$published = 0;
		if ( isset( $node['datePublished'] ) && is_string( $node['datePublished'] ) ) {
			$parsed = strtotime( $node['datePublished'] );
			if ( false !== $parsed ) {
				$published = $parsed;
			}
		}
		$post_date_gmt = $post->post_date_gmt;
		if ( $published <= 0 && '' !== $post_date_gmt && '0000-00-00 00:00:00' !== $post_date_gmt ) {
			$parsed = strtotime( $post_date_gmt . ' UTC' );
			if ( false !== $parsed ) {
				$published = $parsed;
			}
		}
		$post_date = $post->post_date;
		if ( $published <= 0 && '' !== $post_date && '0000-00-00 00:00:00' !== $post_date ) {
			$parsed = strtotime( $post_date );
			if ( false !== $parsed ) {
				$published = $parsed;
			}
		}
		$modified      = 0;
		$post_modified = $post->post_modified_gmt;
		if ( '' !== $post_modified && '0000-00-00 00:00:00' !== $post_modified ) {
			$parsed = strtotime( $post_modified . ' UTC' );
			if ( false !== $parsed ) {
				$modified = $parsed;
			}
		}
		$post_modified_local = $post->post_modified;
		if ( $modified <= 0 && '' !== $post_modified_local && '0000-00-00 00:00:00' !== $post_modified_local ) {
			$parsed = strtotime( $post_modified_local );
			if ( false !== $parsed ) {
				$modified = $parsed;
			}
		}
		if ( $published > 0 ) {
			$node['datePublished'] = gmdate( DATE_ATOM, $published );
		}
		$effective_modified = max( $modified, $published );
		if ( $effective_modified > 0 ) {
			$node['dateModified'] = gmdate( DATE_ATOM, $effective_modified );
		} else {
			$review               = BlogShortcodes::review_date( $post, DATE_ATOM );
			$parsed               = strtotime( $review );
			$node['dateModified'] = false !== $parsed ? gmdate( DATE_ATOM, $parsed ) : $review;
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
		return PageFaq::guide( $post );
	}

	/**
	 * Read only the questions in the solution page's own FAQ section.
	 *
	 * @param WP_Post     $post Current solution page.
	 * @param string|null $url Resolved canonical URL.
	 * @param string|null $lang Resolved page language.
	 * @return array<string,mixed>
	 * @phpstan-impure Uses the current WordPress query and page visibility.
	 */
	public function solution_faq( WP_Post $post, ?string $url = null, ?string $lang = null ): array {
		return PageFaq::solution( $post, $url, $lang );
	}

	/**
	 * Chester's public profile in SEOPress's resolved article or Person template.
	 *
	 * @param array<string,mixed>      $node Author node.
	 * @param array<string,mixed>|null $context SEOPress template context.
	 * @return array<string,mixed>
	 * @phpstan-impure Resolves the current query, independently of secondary WordPress loops.
	 */
	public function author_schema( array $node, ?array $context = null ): array {
		$name = $node['name'] ?? '';
		if ( ! in_array( $name, array( '[[name]]', 'Chester John' ), true ) ) {
			return $node;
		}
		$queried  = get_queried_object();
		$template = $context['post'] ?? null;
		if ( $template instanceof WP_Post && ( ! PageEntities::is_public( $template ) || ( $queried instanceof WP_Post && $queried->ID !== $template->ID ) ) ) {
			return $node;
		}
		// SEOPress can render an explicit template outside the main query.
		$post = $queried ?? $template;
		if ( $post instanceof WP_Post && ! PageEntities::is_public( $post ) ) {
			return $node;
		}
		if ( '[[name]]' === $name || ( $post instanceof WP_Post && 'post' === $post->post_type ) ) {
			$user = $post instanceof WP_Post ? get_userdata( (int) $post->post_author ) : false;
			if ( ! $user || 'chester-john' !== $user->user_nicename ) {
				return $node;
			}
		}
		return ( new SchemaPublisher() )->chester( $node );
	}

	/**
	 * Enrich the site's publisher without changing product manufacturers.
	 *
	 * @param array<string,mixed> $node Existing SEOPress graph node.
	 * @return array<string,mixed>
	 */
	public function organization( array $node ): array {
		return ( new SchemaPublisher() )->organization( $node );
	}

	/**
	 * Connect the English AboutPage and ContactPage schemas to the identified publisher.
	 *
	 * @param string $html A resolved SEOPress automatic custom schema.
	 * @phpstan-impure Uses the current WordPress query and page visibility.
	 */
	public function about_publisher( string $html ): string {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || ! PageEntities::is_public( $post ) ) {
			return $html;
		}
		if ( ! in_array( $post->post_name, array( 'about', 'contact', 'faq-download' ), true ) || ! preg_match( '~^\s*<script\b[^>]*>(.*?)</script>\s*$~is', $html, $script ) ) {
			return $html;
		}
		$publisher = new SchemaPublisher();
		$node      = json_decode( $script[1], true );
		$types     = (array) ( $node['@type'] ?? array() );
		if ( 'about' === $post->post_name && in_array( 'AboutPage', $types, true ) ) {
			$node['about']    = array( '@id' => $publisher->id );
			$node['mentions'] = array( array( '@id' => $publisher->chester_id ) );
		} elseif ( 'contact' === $post->post_name && in_array( 'ContactPage', $types, true ) ) {
			$node['mainEntity'] = array( '@id' => $publisher->id );
		} elseif ( 'faq-download' === $post->post_name && in_array( 'CollectionPage', $types, true ) ) {
			$node['@id'] = get_permalink( $post ) . '#webpage';
		} else {
			return $html;
		}
		$node['isPartOf']  = array( '@id' => PageUrls::home() . '#website' );
		$node['publisher'] = array( '@id' => $publisher->id );
		return '<script type="application/ld+json">' . wp_json_encode( $node, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}

	/** Print breadcrumbs and page identities for the visible public page. */
	public function print_blocks(): void {
		$post = get_queried_object();
		if ( $post instanceof WP_Post && ! PageEntities::is_public( $post ) ) {
			return;
		}
		if ( is_home() ) {
			$publisher = new SchemaPublisher();
			$blog      = PageUrls::page( 'blog' );
			$home      = PageUrls::home();
			$paged     = (int) get_query_var( 'paged' );
			$url       = $paged > 1 ? (string) get_pagenum_link( $paged ) : $blog;
			$title     = $post instanceof WP_Post ? wp_strip_all_tags( get_the_title( $post ) ) : 'Blog';
			$this->print_node(
				array(
					'@type'       => array( 'CollectionPage', 'WebPage' ),
					'@id'         => $url . '#collectionpage',
					'name'        => 'Linker Journal',
					'url'         => $url,
					'inLanguage'  => $publisher->lang,
					'description' => 'de' === $publisher->lang
						? 'Praxiswissen für Installationsbetriebe und EPCs bei der Planung und Inbetriebnahme von Photovoltaik- und Speichersystemen.'
						: 'Technical guides on system sizing, inverter-battery pairing, commissioning and monitoring for installers, EPCs and energy partners working with photovoltaic and energy-storage solutions.',
					'isPartOf'    => array( '@id' => $home . '#website' ),
					'publisher'   => array( '@id' => $publisher->id ),
				)
			);
			$this->print_node(
				PageEntities::breadcrumb(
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
				)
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

		foreach ( $this->singular_nodes( $post ) as $node ) {
			if ( $node ) {
				$this->print_node( $node );
			}
		}
	}

	/**
	 * Resolve only the public route that owns this page. Page titles are not unique.
	 *
	 * @param WP_Post $post Public queried post.
	 * @return list<array<string,mixed>>
	 */
	private function singular_nodes( WP_Post $post ): array {
		if ( 'product' === $post->post_type && is_singular( 'product' ) ) {
			return ( new PageEntities( $post ) )->product();
		}
		if ( 'post' === $post->post_type && is_singular( 'post' ) ) {
			return ( new PageEntities( $post ) )->article( $this->guide_faq( $post ) );
		}
		if ( 'page' !== $post->post_type ) {
			return array();
		}

		$slug = $post->post_name;
		if ( 'chester-john' === $slug && in_array( (string) get_post_field( 'post_name', $post->post_parent ), array( 'about', 'ueber-uns' ), true ) ) {
			return ( new PageEntities( $post ) )->profile();
		}
		if ( str_contains( $post->post_content, '[linker_eu_grid_compliance_hub' ) ) {
			$guide = EngineeringPageSchema::compliance( $post );
			if ( $guide ) {
				return $guide;
			}
		}
		if ( in_array( $slug, array( 'compare-products', 'produkte-vergleichen' ), true ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shared selections, including empty values, are not public landing pages.
			if ( isset( $_GET['ids'] ) || isset( $_GET['capped'] ) ) {
				return array();
			}
			return ( new PageEntities( $post ) )->comparison();
		}
		$service = match ( $slug ) {
			'solution', 'loesung' => __( 'Solar and battery storage solutions', 'linker-commerce' ),
			'residential-storage', 'heimspeicher' => __( 'Residential Solar Battery Storage', 'linker-commerce' ),
			'commercial-storage', 'gewerbespeicher' => __( 'Commercial & Industrial Battery Storage', 'linker-commerce' ),
			'utility-storage', 'grossspeicher' => __( 'Utility-Scale Battery Energy Storage Systems', 'linker-commerce' ),
			default => '',
		};
		if ( '' !== $service ) {
			$page = new PageEntities( $post );
			return $page->solution( $service, $this->solution_faq( $post, $page->url, $page->publisher()->lang ) );
		}

		return match ( $slug ) {
			'solution-configurator', 'loesungskonfigurator' => ( new PageEntities( $post ) )->configurator(),
			'inverter-battery-compatibility', 'wechselrichter-speicher-kompatibilitaet' => EngineeringPageSchema::matrix( new PageEntities( $post ) ),
			'about', 'ueber-uns', 'services-support', 'kundendienst', 'capability', 'leistungsfaehigkeit',
			'imprint', 'impressum', 'privacy-policy', 'datenschutz', 'terms-of-sale', 'verkaufsbedingungen',
			'refund-returns', 'rueckgabe-erstattung', 'for-installer', 'fuer-installateur', 'for-epc', 'fuer-epc',
			'contact', 'kontakt', 'faq-download', 'faq-dokumente', 'sitemap', 'seitenverzeichnis' => ( new PageEntities( $post ) )->information(),
			default => $post->post_parent && BrandCompatibilityProfiles::is_child( $post )
				? EngineeringPageSchema::manufacturer( new PageEntities( $post ) )
				: array(),
		};
	}

	/**
	 * Describe the services and resources visitors can see on this homepage.
	 *
	 * @param WP_Post|null $post Localized front page.
	 */
	private function front_page( ?WP_Post $post ): void {
		$publisher    = new SchemaPublisher();
		$lang         = $publisher->lang;
		$de           = 'de' === $lang;
		$home         = PageUrls::home();
		$name         = null !== $post ? trim( wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) : '';
		$description  = null !== $post ? trim( (string) get_post_meta( $post->ID, '_seopress_titles_desc', true ) ) : '';
		$organization = array( '@id' => $publisher->id );
		$items        = $this->front_page_items( $lang, $home );
		$page         = array(
			'@type'       => 'WebPage',
			'@id'         => $home . '#webpage',
			'url'         => $home,
			'name'        => '' !== $name ? $name : 'Linker Technology GmbH',
			'description' => '' !== $description ? $description : $publisher->description(),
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
				'description' => $publisher->description(),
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
	 * Encode a public structured-data block.
	 *
	 * @param array<string,mixed> $node Schema.org entity.
	 */
	private function print_node( array $node ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG keeps JSON inside the script element.
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org' ) + $node, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}
