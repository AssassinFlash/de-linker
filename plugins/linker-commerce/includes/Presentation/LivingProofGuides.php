<?php
/**
 * Engineering guides for the six bilingual project pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\GuideEquipmentMesh;
use WP_Post;

/** Select current published guides and their approved editorial introductions. */
final class LivingProofGuides {

	private const RETIRED_BRANDS = '/\b(?:ecoflow|sungrow|byd|huawei|deye|growatt|tesla|sma|fronius|victron|kostal|solax|foxess|solaredge)\b/i';

	private const SCENES = array(
		'home'       => array(
			'categories' => array( 'applications-blog', 'system-design' ),
			'guides'     => array( 'ci-storage-peak-shaving-backup-scalability', 'installer-checklist-inverter-battery-pairing', 'residential-storage-backup-self-consumption' ),
		),
		'about'      => array(
			'categories' => array( 'system-design', 'installation-commissioning' ),
			'guides'     => array( 'installer-checklist-inverter-battery-pairing', 'indoor-vs-outdoor-battery-storage-planning', 'installer-handover-documentation-checklist' ),
		),
		'capability' => array(
			'categories' => array( 'system-design', 'monitoring-energy-management' ),
			'guides'     => array( 'hybrid-inverter-vs-ac-coupled-storage', 'installer-checklist-inverter-battery-pairing', 'indoor-vs-outdoor-battery-storage-planning' ),
		),
		'solution'   => array(
			'categories' => array( 'applications-blog', 'battery-storage-blog' ),
			'guides'     => array( 'residential-storage-backup-self-consumption', 'ci-storage-peak-shaving-backup-scalability', 'size-battery-storage-residential-backup' ),
		),
		'services'   => array(
			'categories' => array( 'installation-commissioning', 'monitoring-energy-management' ),
			'guides'     => array( 'installer-checklist-inverter-battery-pairing', 'solar-plus-storage-commissioning-checklist', 'gateway-meter-cloud-monitoring-data-layer' ),
		),
		'epc'        => array(
			'categories' => array( 'applications-blog', 'installation-commissioning' ),
			'guides'     => array( 'ci-storage-peak-shaving-backup-scalability', 'indoor-vs-outdoor-battery-storage-planning', 'solar-plus-storage-commissioning-checklist' ),
		),
	);

	/**
	 * English source of a published language edition.
	 *
	 * @param WP_Post $post Current edition.
	 */
	private static function source( WP_Post $post ): WP_Post {
		$id = PageUrls::twin( $post->ID, 'en' );
		return $id && $id !== $post->ID ? ( get_post( $id ) ?? $post ) : $post;
	}

	/**
	 * Admit technical posts with a current equipment title and cover.
	 *
	 * @param WP_Post $post Candidate edition.
	 */
	public static function is_clean_engineering_guide( WP_Post $post ): bool {
		$source = self::source( $post );
		if ( preg_match( self::RETIRED_BRANDS, "$post->post_name $post->post_title $source->post_name $source->post_title" )
			|| false === ( GuideEquipmentMesh::entries()[ $source->post_name ]['technical'] ?? true ) ) {
			return false;
		}
		$image = (int) get_post_thumbnail_id( $post );
		if ( $image <= 0 ) {
			return false;
		}
		$file = (string) get_post_meta( $image, '_wp_attached_file', true );
		$alt  = (string) get_post_meta( $image, '_wp_attachment_image_alt', true );
		return '' !== $file && ! preg_match( self::RETIRED_BRANDS, "$file $alt" );
	}

	/**
	 * New published articles in this edition's scene categories, newest first.
	 *
	 * @param string[] $categories English category slugs.
	 * @param string   $lang Requested edition.
	 * @return WP_Post[]
	 */
	private static function recent( array $categories, string $lang ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'lang'       => 'en',
				'slug'       => $categories,
				'fields'     => 'ids',
				'hide_empty' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$ids = array();
		foreach ( $terms as $term ) {
			$id = 'de' === $lang ? (int) pll_get_term( (int) $term, $lang ) : (int) $term;
			// Avoid a second language-filtered term lookup inside WP_Tax_Query on mixed-language sitemap requests.
			$taxonomy_id = $id ? get_term_field( 'term_taxonomy_id', $id, 'category', 'raw' ) : null;
			if ( is_numeric( $taxonomy_id ) && (int) $taxonomy_id > 0 ) {
				$ids[] = (int) $taxonomy_id;
			}
		}
		if ( ! $ids ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'has_password'     => false,
				'lang'             => $lang,
				'suppress_filters' => false,
				'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Same scene categories as category__in, already resolved for this language.
					array(
						'taxonomy'         => 'category',
						'field'            => 'term_taxonomy_id',
						'terms'            => $ids,
						'include_children' => false,
					),
				),
				'date_query'       => array(
					array(
						'column' => 'post_date_gmt',
						'after'  => '2026-11-30 23:59:59',
					),
				),
				'orderby'          => 'date',
				'order'            => 'DESC',
				'posts_per_page'   => -1,
			)
		);
	}

	/**
	 * Fill the three positions from new publications, then the scene's curated order.
	 *
	 * @param string $scene Scene on the page.
	 * @param string $lang Reader's edition.
	 * @return list<WP_Post>
	 */
	private static function selection( string $scene, string $lang ): array {
		$scene = self::SCENES[ $scene ] ?? self::SCENES['home'];
		$posts = array();
		foreach ( self::recent( $scene['categories'], $lang ) as $candidate ) {
			if ( self::is_clean_engineering_guide( $candidate ) ) {
				$posts[ $candidate->ID ] = $candidate;
				if ( 3 === count( $posts ) ) {
					return array_values( $posts );
				}
			}
		}
		foreach ( $scene['guides'] as $slug ) {
			$guide = get_page_by_path( $slug, OBJECT, 'post' );
			if ( $guide instanceof WP_Post && 'de' === $lang ) {
				$id    = PageUrls::twin( $guide->ID, $lang );
				$guide = $id ? get_post( $id ) : null;
			}
			if ( $guide instanceof WP_Post && 'post' === $guide->post_type && 'publish' === $guide->post_status && '' === $guide->post_password && ! isset( $posts[ $guide->ID ] ) && self::is_clean_engineering_guide( $guide ) ) {
				$posts[ $guide->ID ] = $guide;
				if ( 3 === count( $posts ) ) {
					break;
				}
			}
		}
		return array_values( $posts );
	}

	/**
	 * Latest publication among the guides selected for the visible cards.
	 *
	 * @param string $scene Shortcode scene.
	 * @param string $lang Page language.
	 */
	public static function latest_publication( string $scene, string $lang ): int {
		$latest = 0;
		foreach ( self::selection( $scene, $lang ) as $guide ) {
			$latest = max( $latest, (int) get_post_time( 'U', true, $guide ) );
		}
		return $latest;
	}

	/**
	 * Approved captions for existing editions and native editorial text for new guides.
	 *
	 * @param WP_Post $post Published guide in the requested language.
	 * @param string  $lang Reader's edition.
	 * @return array{title:string,summary:string,category:string,reading:string,cover?:string}
	 */
	private static function caption( WP_Post $post, string $lang ): array {
		static $captions = null;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Approved bilingual copy shipped with the component.
		$captions ??= json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/content/living-proof-guides.json' ), true, 512, JSON_THROW_ON_ERROR );
		$caption    = $captions[ self::source( $post )->post_name ][ $lang ] ?? null;
		if ( null !== $caption ) {
			return $caption;
		}
		$text    = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$words   = (int) preg_match_all( '/\S+/u', $text );
		$minutes = max( 1, (int) ceil( $words / 200 ) );
		return array(
			'title'    => get_the_title( $post ),
			'summary'  => wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 24 ),
			'category' => BlogShortcodes::guide_category( $post ),
			'reading'  => $minutes . ( 'de' === $lang ? ' Min. Lesezeit' : ' min read' ),
		);
	}

	/**
	 * Public headings and links from the guides shown in this scene.
	 *
	 * @param string $scene Scene on the page.
	 * @param string $lang Reader's edition.
	 * @return list<array{name:string,url:string}>
	 */
	public static function spotlight_items( string $scene, string $lang ): array {
		$items = array();
		foreach ( self::selection( $scene, $lang ) as $guide ) {
			$name = self::caption( $guide, $lang )['title'];
			$url  = (string) get_permalink( $guide );
			if ( '' !== trim( $name ) && '' !== $url ) {
				$items[] = array(
					'name' => $name,
					'url'  => $url,
				);
			}
		}
		return $items;
	}

	/**
	 * A linked heading and separate summary for the native and Markdown editions.
	 *
	 * @param WP_Post $post Published guide.
	 * @param string  $lang Edition.
	 * @param bool    $featured Lead card.
	 */
	private static function card( WP_Post $post, string $lang, bool $featured ): string {
		$caption = self::caption( $post, $lang );
		$id      = isset( $caption['cover'] )
			? (int) ( get_page_by_path( $caption['cover'], OBJECT, 'attachment' )->ID ?? 0 )
			: (int) get_post_thumbnail_id( $post );
		$image   = wp_get_attachment_image_url( $id, 'large' );
		$html    = '<article class="lp-guide-card' . ( $featured ? ' lp-guide-hero' : '' ) . '"><div class="lp-guide-cover">';
		if ( $image ) {
			$html .= '<img src="' . esc_url( $image ) . '" alt="' . esc_attr( $caption['title'] ) . '" loading="lazy" decoding="async">';
		}
		$html .= '</div><div class="lp-guide-body">';
		$meta  = esc_html( $caption['category'] );
		if ( $featured ) {
			$meta = '<span class="lp-desktop-only">' . $meta . '</span><span class="lp-mobile-only" aria-hidden="true">' . ( 'de' === $lang ? 'EMPFOHLEN' : 'FEATURED GUIDE' ) . '</span>';
		}
		$html .= '<p class="lp-guide-meta">' . $meta . ' · ' . esc_html( $caption['reading'] ) . '</p>';
		$html .= '<h3><a class="lp-guide-link" href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( $caption['title'] ) . '</a></h3>';
		$html .= '<p class="lp-guide-desc">' . esc_html( $caption['summary'] ) . '</p>';
		if ( $featured ) {
			$html .= '<span class="lp-guide-arrow" aria-hidden="true">→</span>';
		}
		return $html . '</div></article>';
	}

	/**
	 * Render the scene's featured and related engineering guides.
	 *
	 * @param array<string,string>|string $attributes Scene and background.
	 */
	public static function render( $attributes = array() ): string {
		do_action( 'litespeed_tag_add', 'PT.post' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Publishing an article changes its scene's spotlight.
		$atts  = shortcode_atts(
			array(
				'scene' => 'home',
				'bg'    => '#f3f5f7',
			),
			is_array( $attributes ) ? $attributes : array()
		);
		$lang  = function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
		$posts = self::selection( $atts['scene'], $lang );
		$strip = is_front_page() ? SiteDirectoryPage::home_strip( $lang ) : '';
		if ( ! $posts ) {
			return $strip;
		}
		$de    = 'de' === $lang;
		$lead  = array_shift( $posts );
		$html  = '<section id="living-proof-guides" class="lp-surface" style="background-color:' . esc_attr( sanitize_hex_color( $atts['bg'] ) ?? '#f3f5f7' ) . '"><div class="lp-inner">';
		$html .= '<div class="lp-guide-head"><div><span class="lp-eyebrow lp-desktop-only">' . ( $de ? 'PRAXISWISSEN' : 'DYNAMIC KNOWLEDGE BASE' ) . '</span><h2 class="lp-h2">' . ( $de ? 'Praxisleitfäden' : 'Engineering guides' ) . '</h2></div>';
		$html .= '<a class="lp-guide-all" href="' . esc_url( PageUrls::translated( 'blog', $lang ) ) . '">' . ( $de ? 'Alle Leitfäden →' : 'See All →' ) . '</a></div>';
		$html .= '<div class="lp-guide-grid">' . self::card( $lead, $lang, true );
		if ( $posts ) {
			$html .= '<div class="lp-guide-related"><div class="lp-mobile-only lp-guide-related-title"><span>' . ( $de ? 'Weitere Leitfäden' : 'Related guides' ) . '</span><span>' . ( $de ? 'Aktualisiert sich automatisch' : 'Auto-updates with new posts' ) . '</span></div><div class="lp-app-2up">';
			foreach ( $posts as $post ) {
				$html .= self::card( $post, $lang, false );
			}
			$html .= '</div></div>';
		}
		return $html . '</div></div></section>' . $strip;
	}
}
