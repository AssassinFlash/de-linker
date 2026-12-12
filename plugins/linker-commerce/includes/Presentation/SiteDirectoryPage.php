<?php
/**
 * Public equipment links for the home page and the bilingual site directory.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Storefront\SitemapSync;
use WP_Post;

/** Native anchors for public pages, equipment, guides and engineering downloads. */
final class SiteDirectoryPage {
	private const BRANDS = array( 'GoodWe', 'SAJ', 'Pylontech', 'Chint' );

	/** Series keys from the equipment registry, in homepage reading sequence. */
	private const FLAGSHIPS = array(
		'dlk-goodwe-gw125261esalcng10',
		'dlk-pylontech-optimusl260omni',
		'goodwe-bat-lc-g10',
		'saj-cb2-hv5',
		'goodwe-esa-eta-g20',
		'saj-chs2',
		'goodwe-etr-g10',
		'goodwe-ht',
		'goodwe-esa-bat-d',
		'saj-hs2-t2',
		'goodwe-hca',
		'dlk-chint-dtsu666',
	);

	/**
	 * Keep native titles and URLs paired with their public, canonical page.
	 *
	 * @param WP_Post $post Published object.
	 */
	public static function public_url( WP_Post $post ): string {
		if ( '' !== $post->post_password || 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true ) || 'yes' === get_post_meta( $post->ID, '_seopress_redirections_enabled', true ) ) {
			return '';
		}
		$url       = (string) get_permalink( $post );
		$canonical = get_post_meta( $post->ID, '_seopress_robots_canonical', true );
		if ( '' === $url || ( $canonical && $canonical !== $url ) ) {
			return '';
		}
		$entry = array(
			'loc'               => $url,
			'linker_alternates' => array(),
		);
		$row   = apply_filters( 'seopress_sitemaps_single_url', $entry, $post ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Native sitemap membership.
		return $row['loc'] ?? '';
	}

	/**
	 * The localized representative's short designation comes from the source Woo attributes.
	 *
	 * @param string   $lang Edition.
	 * @param string[] $keys Optional selection of series.
	 * @return array<int,array{url:string,name:string}>
	 */
	private static function equipment( string $lang, array $keys = array() ): array {
		$ids   = CanonicalProductFamilies::representatives( $lang );
		$items = array();
		foreach ( $keys ? $keys : array_keys( $ids ) as $key ) {
			if ( ! isset( $ids[ $key ] ) ) {
				continue;
			}
			$id      = $ids[ $key ];
			$post    = get_post( $id );
			$product = wc_get_product( $id );
			if ( ! $post || ! $product || in_array( $product->get_catalog_visibility(), array( 'search', 'hidden' ), true ) ) {
				continue;
			}
			$url = self::public_url( $post );
			if ( '' === $url ) {
				continue;
			}
			$source       = Publication::canonical_id( $id );
			$brands       = get_the_terms( $source, 'pa_brand' );
			$models       = get_the_terms( $source, 'pa_model' );
			$brand        = is_array( $brands ) ? ( $brands[0]->name ?? '' ) : '';
			$model        = is_array( $models ) ? ( $models[0]->name ?? '' ) : '';
			$items[ $id ] = array(
				'url'  => $url,
				'name' => '' !== $model ? trim( $brand . ' ' . $model ) : get_the_title( $post ),
			);
		}
		return $items;
	}

	/**
	 * One short rated value for a homepage model chip.
	 *
	 * @param int    $id   Localized representative.
	 * @param string $lang Edition.
	 */
	private static function rating( int $id, string $lang ): string {
		$facts = SelectionFacts::for_product( $id );
		foreach ( array( array( $facts->ac_power_kw, 'kW' ), array( $facts->nominal_kwh, 'kWh' ), array( $facts->usable_kwh, 'kWh' ) ) as list( $value, $unit ) ) {
			if ( is_float( $value ) && $value > 0 ) {
				$number = (string) $value;
				return ( 'de' === $lang ? str_replace( '.', ',', $number ) : $number ) . ' ' . $unit;
			}
		}
		return 3 === $facts->phase ? ( 'de' === $lang ? 'Dreiphasig' : 'Three-phase' ) : '';
	}

	/**
	 * Direct manufacturer, compatibility and selected model links, after the guides.
	 *
	 * @param string $lang Edition.
	 */
	public static function home_strip( string $lang ): string {
		$de = 'de' === $lang;
		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Model publication refreshes this list.
		$html = '<section id="home-flagship-strip" aria-labelledby="home-flagship-title"><div class="lf-inner"><div class="lf-head"><h2 id="home-flagship-title"><span>' . ( $de ? 'DIREKTZUGANG ZU GERÄTESERIEN &amp; MARKEN' : 'DIRECT EQUIPMENT &amp; BRAND ACCESS' ) . '</span> · ' . ( $de ? 'Leitsysteme für Gewerbe &amp; Dreiphasen-PV' : 'Flagship three-phase &amp; C&amp;I systems' ) . '</h2><div class="lf-links">';
		foreach ( array(
			'products' => $de ? 'Alle 34 Geräteserien →' : 'All 34 equipment series →',
			'sitemap'  => $de ? 'Vollständiges Seitenverzeichnis →' : 'Full site directory →',
		) as $slug => $name ) {
			$url = PageUrls::translated( $slug, $lang );
			if ( '' !== $url ) {
				$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
			}
		}
		$html .= '</div></div><ul class="lf-brands">';
		foreach ( self::BRANDS as $brand ) {
			$slug  = strtolower( $brand );
			$html .= '<li><a class="lf-brand" href="' . esc_url( PageUrls::brand_archive( $slug, $lang ) ) . '">' . esc_html( $brand ) . '</a></li>';
			$url   = BrandCompatibilityProfiles::url( $slug, $lang );
			if ( '' !== $url ) {
				$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $brand . ( $de ? ' · Kompatibilitätsliste' : ' · Compatibility matrix' ) ) . '</a></li>';
			}
		}
		$html .= '</ul><ul class="lf-models">';
		foreach ( self::equipment( $lang, self::FLAGSHIPS ) as $id => $item ) {
			$rating = self::rating( $id, $lang );
			$html  .= '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . ( '' !== $rating ? ' <small>' . esc_html( $rating ) . '</small>' : '' ) . '</a></li>';
		}
		return $html . '</ul></div></section>';
	}

	/**
	 * Read public entries in date order for both the index and its HTML directory.
	 *
	 * @param string   $lang Page language.
	 * @param string[] $types Object types to list.
	 * @return array<int,WP_Post>
	 */
	private static function publications( string $lang, array $types ): array {
		return get_posts(
			array(
				'post_type'        => $types,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'post_status'      => 'publish',
				'has_password'     => false,
				'lang'             => $lang,
				'suppress_filters' => false,
				'posts_per_page'   => -1,
			)
		);
	}

	/**
	 * Publication of the latest guide actually linked from this directory.
	 *
	 * @param string $lang Page language.
	 */
	public static function latest_guide_publication( string $lang ): int {
		foreach ( self::publications( $lang, array( 'post' ) ) as $post ) {
			if ( '' !== self::public_url( $post ) ) {
				return (int) get_post_time( 'U', true, $post );
			}
		}
		return 0;
	}

	/** Assemble the five sections from the same public objects as the XML sitemaps. */
	public static function render(): string {
		$lang = function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
		$de   = 'de' === $lang;
		foreach ( array( 'PT.page', 'PT.product', 'PT.post' ) as $tag ) {
			do_action( 'litespeed_tag_add', $tag ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Native publications refresh the directory.
		}
		$titles = array(
			'pages'      => $de ? 'Systemlösungen, Planung & Unternehmen' : 'Solutions, planning tools & company',
			'references' => $de ? 'EU-Netzanschluss & Kompatibilitätslisten' : 'EU grid connection & compatibility matrices',
			'archives'   => $de ? 'Hersteller & Gerätekategorien' : 'Manufacturers & equipment categories',
			'series'     => $de ? 'Geräteserien' : 'Equipment series',
			'guides'     => $de ? 'Praxisleitfäden & technische Downloads' : 'Engineering guides & technical downloads',
		);
		$groups = array_fill_keys( array_keys( $titles ), array() );
		$roots  = array_filter( array( ComplianceHubs::url( 'overview', $lang ), PageUrls::translated( BrandCompatibilityProfiles::PARENT, $lang ) ) );
		$posts  = self::publications( $lang, array( 'page', 'post' ) );
		foreach ( $posts as $post ) {
			$url = self::public_url( $post );
			if ( '' === $url ) {
				continue;
			}
			$group = 'post' === $post->post_type ? 'guides' : 'pages';
			foreach ( $roots as $root ) {
				if ( str_starts_with( $url, $root ) ) {
					$group = 'references';
					break;
				}
			}
			$name                     = (string) get_the_title( $post );
			$groups[ $group ][ $url ] = 'post' === $post->post_type ? JournalTitles::technical_topic( $name ) : html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		foreach ( self::BRANDS as $brand ) {
			$groups['archives'][ PageUrls::brand_archive( strtolower( $brand ), $lang ) ] = $brand;
		}
		foreach ( array(
			'products' => 'archives',
			'blog'     => 'guides',
		) as $slug => $group ) {
			$url = PageUrls::translated( $slug, $lang );
			if ( '' !== $url ) {
				unset( $groups['pages'][ $url ] );
				$groups[ $group ][ $url ] = 'blog' === $slug ? ( $de ? 'Alle Praxisleitfäden' : 'All engineering guides' ) : ( $de ? 'Alle Geräteserien' : 'All equipment series' );
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => array( 'product_cat', 'category' ),
				'lang'       => $lang,
				'hide_empty' => false,
			)
		);
		if ( is_array( $terms ) ) {
			$sitemaps = new SitemapSync();
			foreach ( $terms as $term ) {
				$url = get_term_link( $term );
				if ( ! is_string( $url ) ) {
					continue;
				}
				$entry = $sitemaps->term_entry( array( 'loc' => $url ), $term );
				if ( ( $entry['linker_alternates'][ $lang ] ?? '' ) === $url ) {
					$groups[ 'product_cat' === $term->taxonomy ? 'archives' : 'guides' ][ $url ] = $term->name;
				}
			}
		}
		foreach ( self::equipment( $lang ) as $item ) {
			$groups['series'][ $item['url'] ] = $item['name'];
		}
		foreach ( ToolkitRegistry::pdfs() as $pdf ) {
			if ( $lang === $pdf['lang'] ) {
				$groups['guides'][ $pdf['url'] ] = $pdf['title'] . ' (PDF)';
			}
		}
		$html = '<div id="linker-site-directory"><div class="lsd-inner"><header><h1>' . ( $de ? 'Seitenverzeichnis' : 'Site Directory' ) . '</h1><p>' . ( $de ? 'Systemlösungen, EU-Netzanschluss-Leitfäden, Kompatibilitätslisten, Geräteserien und Praxisleitfäden im Überblick.' : 'Explore solar and storage solutions, EU grid connection guides, compatibility matrices, equipment series and engineering guides.' ) . '</p></header><div class="lsd-sections">';
		foreach ( $titles as $key => $title ) {
			$links = $groups[ $key ];
			natcasesort( $links );
			$html .= '<section class="lsd-' . esc_attr( $key ) . '"><h2>' . esc_html( $title ) . ' <span>(' . count( $links ) . ')</span></h2><ul>';
			foreach ( $links as $url => $name ) {
				$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a></li>';
			}
			$html .= '</ul></section>';
		}
		return $html . '</div></div></div>';
	}
}
