<?php
/**
 * Engineering guides for the six bilingual project pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\GuidePublications;
use WP_Post;

/** Select current published guides and their approved editorial introductions. */
final class LivingProofGuides {

	/**
	 * Admit technical posts with a current equipment title and cover.
	 *
	 * @param WP_Post $post Candidate edition.
	 */
	public static function is_clean_engineering_guide( WP_Post $post ): bool {
		return GuidePublications::is_clean_engineering_guide( $post );
	}

	/**
	 * Latest publication among the guides selected for the visible cards.
	 *
	 * @param string $scene Shortcode scene.
	 * @param string $lang Page language.
	 */
	public static function latest_publication( string $scene, string $lang ): int {
		return GuidePublications::latest_publication( $scene, $lang );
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
		$caption    = $captions[ GuidePublications::source( $post )->post_name ][ $lang ] ?? null;
		if ( null !== $caption ) {
			return $caption;
		}
		$text    = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$words   = (int) preg_match_all( '/\S+/u', $text );
		$minutes = max( 1, (int) ceil( $words / 200 ) );
		$excerpt = (string) preg_replace( '/(\S)\.{3,}\s*Read\s+More(?:\.{2,}|…)?\s*$/iu', '$1.', wp_strip_all_tags( get_the_excerpt( $post ) ) );
		$excerpt = (string) preg_replace( '/\s*(?:\.{2,}|…)?\s*Read\s+More(?:\.{2,}|…)?\s*$/iu', '', $excerpt );
		return array(
			'title'    => get_the_title( $post ),
			'summary'  => wp_trim_words( $excerpt, 24 ),
			'category' => GuideCategories::primary( $post ),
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
		foreach ( GuidePublications::selection( $scene, $lang ) as $guide ) {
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
		$image   = wp_get_attachment_image_src( $id, 'large' );
		$html    = '<article class="lp-guide-card' . ( $featured ? ' lp-guide-hero' : '' ) . '"><div class="lp-guide-cover">';
		if ( is_array( $image ) && '' !== $image[0] ) {
			$width  = $image[1];
			$height = $image[2];
			$html  .= '<img src="' . esc_url( (string) $image[0] ) . '"'
				. ( $width > 0 && $height > 0 ? ' width="' . $width . '" height="' . $height . '"' : '' )
				. ' alt="' . esc_attr( $caption['title'] ) . '" loading="lazy" decoding="async">';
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
		$posts = GuidePublications::selection( $atts['scene'], $lang );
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
