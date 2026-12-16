<?php
/**
 * Share artwork for the site's Open Graph and Twitter previews.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;

/** SEOPress renders Open Graph before Twitter in the same page head. */
final class SocialCards {

	public const META_DOMAIN_VERIFICATION = 'wmuo0z9zanm2ye6l5fpzqywavsy6v2';

	public const ARTWORK = array(
		'default' => 'Linker Technology GmbH — Residential and C&I energy storage systems, Barleben, Germany',
		'blog'    => 'Linker Journal — Technical guidance on PV and energy storage sizing, pairing and commissioning by Chester John',
	);

	/** The Open Graph URL chosen for the current page head.
	 *
	 * @var string
	 */
	private string $image_url = '';

	/** Register the homepage verification tag and social preview filters. */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'domain_verification' ), 1 );
		add_action( 'wp_head', array( $this, 'not_found_card' ), 1 );
		add_filter( 'seopress_social_og_type', array( $this, 'open_graph_type' ) );
		add_filter( 'site_icon_meta_tags', array( $this, 'site_icons' ) );
		add_filter( 'seopress_social_twitter_card_summary', array( $this, 'summary' ), 10, 0 );
		add_filter( 'seopress_social_og_thumb', array( $this, 'open_graph' ) );
		add_filter( 'seopress_social_twitter_card_site', '__return_empty_string' );
		add_filter( 'seopress_social_twitter_card_creator', array( $this, 'creator' ), 10, 0 );
		add_filter( 'seopress_social_twitter_card_thumb', array( $this, 'twitter_image' ) );
		foreach ( array( 'seopress_social_og_title', 'seopress_social_twitter_card_title', 'seopress_social_og_desc', 'seopress_social_twitter_card_desc' ) as $filter ) {
			add_filter( $filter, array( $this, 'front_page_copy' ), 45 );
		}
	}

	/**
	 * Mirror the active search title and description on the front page social tags.
	 *
	 * SEOPress filters both its raw field values and the completed meta tags. Only complete
	 * tags on the front page are rewritten; raw fields keep their original contract.
	 *
	 * @param string $existing Rendered social meta tag or raw SEOPress field value.
	 * @phpstan-impure Reads current front-page and filter state on each call.
	 */
	public function front_page_copy( string $existing ): string {
		if ( ! str_starts_with( ltrim( $existing ), '<meta' ) || ! is_front_page() ) {
			return $existing;
		}
		$is_title = str_ends_with( (string) current_filter(), 'title' );
		if ( $is_title && function_exists( 'seopress_titles_the_title' ) ) {
			$value = trim( html_entity_decode( (string) seopress_titles_the_title(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		} elseif ( ! $is_title && function_exists( 'seopress_titles_the_description_content' ) ) {
			$value = trim( html_entity_decode( (string) seopress_titles_the_description_content(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		} else {
			return $existing;
		}
		if ( '' === $value ) {
			return $existing;
		}
		$tag = new \WP_HTML_Tag_Processor( $existing );
		$tag->next_tag( array( 'tag_name' => 'META' ) );
		$tag->set_attribute( 'content', $value );
		return $tag->get_updated_html();
	}

	/** Render Meta's domain verification tag on the front page. */
	public function domain_verification(): void {
		if ( ! is_front_page() ) {
			return;
		}
		echo '<meta name="facebook-domain-verification" content="' . esc_attr( self::META_DOMAIN_VERIFICATION ) . '" />' . "\n";
	}

	/**
	 * Public archives use the website card type.
	 *
	 * @param string $tag SEOPress Open Graph type tag.
	 */
	public function open_graph_type( string $tag ): string {
		if ( ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) || is_category() ) {
			return str_replace( 'content="object"', 'content="website"', $tag );
		}
		return $tag;
	}

	/**
	 * Use the registered brand mark at the exact dimensions advertised in the head.
	 *
	 * @param string[] $tags Core site icon tags.
	 * @return string[]
	 */
	public function site_icons( array $tags ): array {
		$base   = plugins_url( 'assets/icons/', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		$tags   = array_values( array_filter( $tags, static fn( string $tag ): bool => ! str_contains( $tag, 'rel="icon"' ) && ! str_contains( $tag, 'rel="apple-touch-icon"' ) ) );
		$tags[] = '<link rel="icon" href="' . esc_url( PageUrls::root() . 'favicon.ico' ) . '" sizes="any">';
		foreach ( array( 48, 96, 192 ) as $size ) {
			$pixels = $size . 'x' . $size;
			$tags[] = '<link rel="icon" href="' . esc_url( $base . 'icon-' . $pixels . '.png' ) . '" type="image/png" sizes="' . $pixels . '">';
		}
		$tags[] = '<link rel="apple-touch-icon" href="' . esc_url( $base . 'apple-touch-icon-180x180.png' ) . '" sizes="180x180">';
		return $tags;
	}

	/** Always request a large Twitter/X preview. */
	public function summary(): string {
		return '<meta name="twitter:card" content="summary_large_image">';
	}

	/** Attribute a journal post only to its own named author. */
	public function creator(): string {
		if ( ! is_singular( 'post' ) ) {
			return '';
		}
		$post = get_post( get_queried_object_id() );
		$user = $post instanceof \WP_Post ? get_userdata( (int) $post->post_author ) : false;
		return $user instanceof \WP_User && 'chester-john' === $user->user_nicename ? '<meta name="twitter:creator" content="@chester_linker">' : '';
	}

	/**
	 * Published JPEGs indexed by their canonical page paths.
	 *
	 * @return array<string,array{card_id:string,file:string,alt:string,width:int,height:int,mime:string}>
	 */
	public static function manifest_by_path(): array {
		static $by_path = null;
		if ( null === $by_path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The reviewed publication manifest ships with the plugin.
			$manifest = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/og-cards-manifest.json' ), true, 512, JSON_THROW_ON_ERROR );
			$by_path  = array();
			foreach ( $manifest['urls'] as $entry ) {
				$by_path[ '/' . ltrim( trailingslashit( $entry['path'] ), '/' ) ] = $entry;
			}
		}
		return $by_path;
	}

	/**
	 * Resolve the queried object's canonical card, including subsequent archive pages.
	 *
	 * @return array{url:string,alt:string,width:int,height:int,mime:string}
	 */
	public function resolve_card_for_request(): array {
		$lang = function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
		$url  = '';
		if ( is_front_page() ) {
			// A translated front page can have its own permalink while sharing the language root's card.
			$url = 'de' === $lang ? '/de/' : '/';
		} elseif ( is_home() ) {
			$id = (int) get_option( 'page_for_posts' );
			if ( $id && 'de' === $lang ) {
				$id = PageUrls::twin( $id, $lang );
			}
			$url = $id ? (string) get_permalink( $id ) : '';
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$url = wc_get_page_permalink( 'shop' );
		} elseif ( is_singular() ) {
			$url = (string) get_permalink( get_queried_object_id() );
		} elseif ( is_category() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$link = 'product_brand' === $term->taxonomy ? PageUrls::brand_archive( $term->slug, $lang ) : get_term_link( $term );
				$url  = is_string( $link ) ? $link : '';
			}
		}
		if ( '' === $url && ! is_404() ) {
			$url = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		}
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path  = (string) preg_replace( '#/(?:page|seite)/[0-9]+/?$#', '/', $path );
		$path  = '/' . ltrim( trailingslashit( $path ), '/' );
		$cards = self::manifest_by_path();
		if ( '' !== $url && isset( $cards[ $path ] ) ) {
			$entry = $cards[ $path ];
		} else {
			$kind  = is_home() || is_category() || is_singular( 'post' ) ? 'blog' : 'default';
			$by_id = array_column( $cards, null, 'card_id' );
			$entry = $by_id[ 'hub-' . $kind . '-' . $lang ];
		}
		return array(
			'url'    => plugins_url( 'assets/social/' . $entry['file'], dirname( __DIR__, 2 ) . '/linker-commerce.php' ),
			'alt'    => $entry['alt'],
			'width'  => $entry['width'],
			'height' => $entry['height'],
			'mime'   => $entry['mime'],
		);
	}

	/**
	 * Select the manifest image for the head while preserving the raw URL contract used by SEOPress.
	 *
	 * @param string $html Image meta tags or the underlying SEOPress image service URL.
	 */
	public function open_graph( string $html ): string {
		if ( '' !== $html && ! str_starts_with( ltrim( $html ), '<' ) ) {
			return $html;
		}
		$card            = $this->resolve_card_for_request();
		$this->image_url = $card['url'];
		$tags            = array( '<meta property="og:image" content="' . esc_url( $card['url'] ) . '">' );
		if ( str_starts_with( $card['url'], 'https://' ) ) {
			$tags[] = '<meta property="og:image:secure_url" content="' . esc_url( $card['url'] ) . '">';
		}
		$tags[] = '<meta property="og:image:type" content="' . esc_attr( $card['mime'] ) . '">';
		$tags[] = '<meta property="og:image:width" content="' . $card['width'] . '">';
		$tags[] = '<meta property="og:image:height" content="' . $card['height'] . '">';
		$tags[] = '<meta property="og:image:alt" content="' . esc_attr( $card['alt'] ) . '">';
		return implode( "\n", $tags ) . "\n";
	}

	/**
	 * Use the same preview as Open Graph.
	 *
	 * @param string $html Twitter tag, or a raw URL from SEOPress.
	 */
	public function twitter_image( string $html ): string {
		if ( '' !== $html && ! str_starts_with( ltrim( $html ), '<' ) ) {
			return $html;
		}
		if ( '' === $this->image_url ) {
			$this->image_url = $this->resolve_card_for_request()['url'];
		}
		return '<meta name="twitter:image" content="' . esc_url( $this->image_url ) . '">';
	}

	/** SEOPress omits its image and summary tags from the native 404 template. */
	public function not_found_card(): void {
		if ( is_404() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Card URLs and text are escaped when building these tags.
			echo $this->open_graph( '' ) . $this->summary() . "\n" . $this->twitter_image( '' ) . "\n";
		}
	}
}
