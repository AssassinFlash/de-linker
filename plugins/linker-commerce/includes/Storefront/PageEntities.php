<?php
/**
 * Localized entities and navigation for one WordPress page.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\ExternalAuthorityProof;
use Linker\Commerce\Presentation\PageUrls;
use WP_Post;

/** Resolve a page once and reuse its identity for the related nodes and breadcrumb. */
final class PageEntities {
	/**
	 * Localized canonical URL.
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * Decoded visible title.
	 *
	 * @var string
	 */
	public readonly string $title;

	/**
	 * Localized site URL.
	 *
	 * @var string
	 */
	public readonly string $home;

	/**
	 * Publisher and edition for this page.
	 *
	 * @var SchemaPublisher|null
	 */
	private ?SchemaPublisher $publisher = null;

	/**
	 * Capture the current page, after resolving whether this route publishes a graph.
	 *
	 * @param WP_Post $post Queried page.
	 */
	public function __construct( public readonly WP_Post $post ) {
		$this->url   = (string) get_permalink( $post );
		$this->title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$this->home  = PageUrls::home();
	}

	/** Only resolve the publisher on routes that use it. */
	public function publisher(): SchemaPublisher {
		return $this->publisher ??= new SchemaPublisher();
	}

	/**
	 * The head describes public content only, including for logged-in readers.
	 *
	 * @param WP_Post $post Current page or article.
	 */
	public static function is_public( WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password;
	}

	/**
	 * Encode an existing navigation path, including the Woo category hierarchy.
	 *
	 * @param array<int,array{label:string,url?:string|null}> $trail Breadcrumb links.
	 * @param string                                          $url   Current page.
	 * @return array<string,mixed>
	 */
	public static function breadcrumb( array $trail, string $url ): array {
		$items = array();
		foreach ( $trail as $index => $crumb ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => html_entity_decode( $crumb['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'item'     => $crumb['url'] ?? $url,
			);
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}

	/**
	 * The localized home, optional parent and current page.
	 *
	 * @param array{label:string,url:string}|null $ancestor Parent destination.
	 * @param string|null                         $label  Optional short label.
	 * @return array<string,mixed>
	 */
	public function trail( ?array $ancestor = null, ?string $label = null ): array {
		$trail = array(
			array(
				'label' => _x( 'Home', 'breadcrumb', 'linker-commerce' ),
				'url'   => $this->home,
			),
		);
		if ( $ancestor ) {
			$trail[] = $ancestor;
		}
		$trail[] = array(
			'label' => $label ?? $this->title,
			'url'   => $this->url,
		);
		return self::breadcrumb( $trail, $this->url );
	}

	/**
	 * An article already owned by SEOPress needs only a trail and any visible questions.
	 *
	 * @param array<string,mixed> $faq Optional questions.
	 * @return list<array<string,mixed>>
	 */
	public function article( array $faq ): array {
		$journal = array(
			'label' => get_the_title( (int) get_option( 'page_for_posts' ) ),
			'url'   => PageUrls::page( 'blog' ),
		);
		return array( $faq, $this->trail( $journal ) );
	}

	/**
	 * The page points to the equipment entity owned by ProductSchema.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function product(): array {
		$url  = CanonicalProductFamilies::canonical_url( $this->post->ID, $this->url );
		$node = array(
			'@type'      => array( 'ItemPage', 'WebPage' ),
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $this->title,
			'inLanguage' => $this->publisher()->lang,
			'isPartOf'   => array( '@id' => $this->home . '#website' ),
			'publisher'  => array( '@id' => $this->publisher()->id ),
			'mainEntity' => array( '@id' => $url . '#product' ),
		);
		return array( $node, self::breadcrumb( ProductView::crumbs( $this->post->ID ), $url ) );
	}

	/**
	 * The reviewer profile under the localized About page.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function profile(): array {
		$node     = array(
			'@type'        => array( 'ProfilePage', 'WebPage' ),
			'@id'          => $this->url . '#webpage',
			'url'          => $this->url,
			'name'         => $this->title,
			'description'  => $this->description(),
			'inLanguage'   => $this->publisher()->lang,
			'dateModified' => get_post_modified_time( 'c', true, $this->post ),
			'isPartOf'     => array( '@id' => $this->home . '#website' ),
			'mainEntity'   => $this->publisher()->chester(),
			'hasPart'      => ExternalAuthorityProof::expert_has_part( $this->publisher()->chester_id ),
		);
		$ancestor = array(
			'label' => __( 'About', 'linker-commerce' ),
			'url'   => PageUrls::page( 'about' ),
		);
		return array( $node, $this->trail( $ancestor ) );
	}

	/** Read the published description only when a node needs it. */
	private function description(): string {
		return (string) get_post_meta( $this->post->ID, '_seopress_titles_desc', true );
	}

	/**
	 * Standard public page identity, also used by the compatibility matrix.
	 *
	 * @return array<string,mixed>
	 */
	public function webpage(): array {
		return array(
			'isPartOf'    => array( '@id' => $this->home . '#website' ),
			'publisher'   => array( '@id' => $this->publisher()->id ),
			'@type'       => 'ueber-uns' === $this->post->post_name ? array( 'AboutPage', 'WebPage' ) : 'WebPage',
			'@id'         => $this->url . '#webpage',
			'name'        => $this->title,
			'url'         => $this->url,
			'description' => $this->description(),
		);
	}

	/**
	 * Static pages and their existing English SEOPress templates.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function information(): array {
		$slug = $this->post->post_name;
		if ( in_array( $slug, array( 'sitemap', 'seitenverzeichnis' ), true ) ) {
			$lang        = $this->publisher()->lang;
			$description = $this->description();
			if ( '' === trim( $description ) ) {
				$description = 'de' === $lang
					? 'Systemlösungen, EU-Netzanschluss-Leitfäden, Kompatibilitätslisten, Geräteserien und Praxisleitfäden im Überblick.'
					: 'Explore solar and storage solutions, EU grid connection guides, compatibility matrices, equipment series and engineering guides.';
			}
			$node = array(
				'@type'       => array( 'CollectionPage', 'WebPage' ),
				'@id'         => $this->url . '#webpage',
				'name'        => $this->title,
				'url'         => $this->url,
				'description' => $description,
				'inLanguage'  => $lang,
				'isPartOf'    => array( '@id' => $this->home . '#website' ),
				'publisher'   => array( '@id' => $this->publisher()->id ),
			);
			return array( $node, $this->trail() );
		}
		if ( in_array( $slug, array( 'contact', 'faq-download' ), true ) ) {
			return array( $this->trail() );
		}
		if ( 'about' === $slug ) {
			return array( $this->publisher()->chester(), $this->trail() );
		}
		if ( in_array( $slug, array( 'kontakt', 'faq-dokumente' ), true ) ) {
			$node = array(
				'@type'       => array( 'kontakt' === $slug ? 'ContactPage' : 'CollectionPage', 'WebPage' ),
				'@id'         => $this->url . '#webpage',
				'name'        => $this->title,
				'url'         => $this->url,
				'description' => $this->description(),
				'isPartOf'    => array( '@id' => $this->home . '#website' ),
				'publisher'   => array( '@id' => $this->publisher()->id ),
			);
			if ( 'kontakt' === $slug ) {
				$node['mainEntity'] = $node['publisher'];
			}
			return array( $node, $this->trail() );
		}
		$node = $this->webpage();
		if ( 'ueber-uns' === $slug ) {
			$node['mentions'] = array( array( '@id' => $this->publisher()->chester_id ) );
			$node['about']    = $node['publisher'];
			return array( $this->publisher()->chester(), $node, $this->trail() );
		}
		$ancestor = null;
		if ( in_array( $slug, array( 'capability', 'leistungsfaehigkeit' ), true ) ) {
			$ancestor = array(
				'label' => (string) get_the_title( $this->post->post_parent ),
				'url'   => PageUrls::page( 'about' ),
			);
		}
		return array( $node, $this->trail( $ancestor ) );
	}

	/**
	 * The public landing lists the same published localized presets as the comparison page.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function comparison(): array {
		$node               = $this->webpage();
		$node['inLanguage'] = $this->publisher()->lang;
		$items              = ComparePresets::items( ComparePresets::all( $this->publisher()->lang ) );
		if ( $items ) {
			$node['mainEntity'] = $this->item_list( $items );
		}
		return array( $node, $this->trail() );
	}

	/**
	 * The page's localized product selection, in visible order.
	 *
	 * @param array<int,array<string,mixed>> $items Published items.
	 * @return array<string,mixed>
	 */
	public function item_list( array $items ): array {
		return array(
			'@type'           => 'ItemList',
			'@id'             => $this->url . '#itemlist',
			'name'            => $this->title,
			'numberOfItems'   => count( $items ),
			'itemListElement' => $items,
		);
	}

	/**
	 * Service shared by the sizing tool and solution pages.
	 *
	 * @param string $type        Public service label.
	 * @param string $description Page description.
	 * @return array<string,mixed>
	 */
	private function service( string $type, string $description ): array {
		return array(
			'@type'       => 'Service',
			'@id'         => $this->url . '#service',
			'name'        => $this->title,
			'url'         => $this->url,
			'description' => $description,
			'provider'    => array( '@id' => $this->publisher()->id ),
			'areaServed'  => 'EU',
			'serviceType' => $type,
		);
	}

	/**
	 * The online sizing service.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function configurator(): array {
		$type        = 'de' === $this->publisher()->lang ? 'Online-Auslegung für PV- und Batteriespeichersysteme' : 'Online PV and Battery Storage System Sizing Tool';
		$description = $this->description();
		$node        = array(
			'@type'       => 'WebPage',
			'@id'         => $this->url . '#webpage',
			'name'        => $this->title,
			'url'         => $this->url,
			'description' => $description,
			'inLanguage'  => $this->publisher()->lang,
			'isPartOf'    => array( '@id' => $this->home . '#website' ),
			'publisher'   => array( '@id' => $this->publisher()->id ),
			'mainEntity'  => $this->service( $type, $description ),
		);
		return array( $node, $this->trail() );
	}

	/**
	 * Published service, visible featured equipment and solution navigation.
	 *
	 * @param string              $type Service label.
	 * @param array<string,mixed> $faq  Optional questions extracted from this solution.
	 * @return list<array<string,mixed>>
	 */
	public function solution( string $type, array $faq ): array {
		$node               = $this->webpage();
		$node['mainEntity'] = $this->service( $type, $node['description'] );
		$items              = $this->featured_items();
		if ( $items ) {
			$node['mentions'] = array(
				'@type'           => 'ItemList',
				'itemListElement' => $items,
			);
		}
		$label = __( 'Solutions', 'linker-commerce' );
		if ( in_array( $this->post->post_name, array( 'solution', 'loesung' ), true ) ) {
			$trail = $this->trail( null, $label );
		} else {
			$trail = $this->trail(
				array(
					'label' => $label,
					'url'   => PageUrls::page( 'solution' ),
				)
			);
		}
		return array( $faq, $node, $trail );
	}

	/**
	 * Resolve only a real, unescaped featured-products shortcode.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function featured_items(): array {
		$content = $this->post->post_content;
		if ( ! str_contains( $content, '[linker_solution_products' )
			|| ! preg_match( '/' . get_shortcode_regex( array( 'linker_solution_products' ) ) . '/s', $content, $match )
			|| '[' === $match[1] || ']' === $match[6] ) {
			return array();
		}
		$atts  = shortcode_parse_atts( $match[3] );
		$rows  = SolutionProducts::featured( (string) ( $atts['scope'] ?? 'hub' ) );
		$items = array();
		foreach ( $rows as $index => $row ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => trim( $row['name'] . ' ' . $row['rating'] ),
				'url'      => $row['url'],
			);
		}
		return $items;
	}
}
