<?php
/**
 * Published guides that can affect the directory and home page modification times.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;
use WP_Post;

/** The same article selection supplies visible cards, links and sitemap dates. */
final class GuidePublications {
	private const RETIRED_BRANDS           = '/\b(?:ecoflow|sungrow|byd|huawei|deye|growatt|tesla|sma|fronius|victron|kostal|solax|foxess|solaredge)\b/i';
	private const WITHDRAWN_CATALOG_BRANDS = '/\becoflow\b/i';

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
	public static function source( WP_Post $post ): WP_Post {
		$id = PageUrls::twin( $post->ID, 'en' );
		return $id && $id !== $post->ID ? ( get_post( $id ) ?? $post ) : $post;
	}

	/**
	 * Admit technical posts with a current equipment title and cover.
	 *
	 * @param WP_Post $post Candidate edition.
	 */
	public static function is_clean_engineering_guide( WP_Post $post ): bool {
		return self::passes_guide_gate( $post, self::RETIRED_BRANDS );
	}

	/**
	 * Admit active technical and comparative journal guides with a valid cover, excluding withdrawn catalog brands.
	 *
	 * @param WP_Post $post Candidate edition.
	 */
	public static function is_recommendable_journal_guide( WP_Post $post ): bool {
		return self::passes_guide_gate( $post, self::WITHDRAWN_CATALOG_BRANDS );
	}

	/**
	 * Admit guides whose titles avoid the given brand pattern and whose cover is present.
	 *
	 * @param WP_Post $post                Candidate edition.
	 * @param string  $title_brand_pattern Brand pattern rejected in edition titles.
	 * @return bool
	 */
	private static function passes_guide_gate( WP_Post $post, string $title_brand_pattern ): bool {
		$source = self::source( $post );
		if ( preg_match( $title_brand_pattern, "$post->post_name $post->post_title $source->post_name $source->post_title" )
			|| false === ( GuideEquipmentMesh::entries()[ $source->post_name ]['technical'] ?? true ) ) {
			return false;
		}
		$image = (int) get_post_thumbnail_id( $post );
		if ( $image <= 0 ) {
			return false;
		}
		$file = (string) get_post_meta( $image, '_wp_attached_file', true );
		$alt  = (string) get_post_meta( $image, '_wp_attachment_image_alt', true );
		return '' !== $file && ! preg_match( self::WITHDRAWN_CATALOG_BRANDS, "$file $alt" );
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
	public static function selection( string $scene, string $lang ): array {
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
	 * Read public entries in date order for both the index and its HTML directory.
	 *
	 * @param string   $lang Page language.
	 * @param string[] $types Object types to list.
	 * @return array<int,WP_Post>
	 */
	public static function publications( string $lang, array $types ): array {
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
			if ( '' !== PublicLinks::post( $post ) ) {
				return (int) get_post_time( 'U', true, $post );
			}
		}
		return 0;
	}

	/**
	 * Published home and directory translations include guides outside post_content.
	 * Resolve the same links as the front end, without changing the stored edit time.
	 *
	 * @return array<int,array{url:string,time:int}>
	 */
	public static function page_dates(): array {
		$guides    = array();
		$directory = get_page_by_path( 'sitemap' );
		$sources   = array(
			'linker_site_directory'    => $directory->ID ?? 0,
			'linker_journal_spotlight' => (int) get_option( 'page_on_front' ),
		);
		foreach ( array_filter( $sources ) as $tag => $source ) {
			foreach ( pll_get_post_translations( $source ) as $lang => $id ) {
				$page = get_post( $id );
				if ( ! in_array( $lang, array( 'en', 'de' ), true ) || ! $page || 'publish' !== $page->post_status ) {
					continue;
				}
				$url = PublicLinks::post( $page );
				if ( '' === $url || ! preg_match_all( '/' . get_shortcode_regex( array( $tag ) ) . '/s', $page->post_content, $matches, PREG_SET_ORDER ) ) {
					continue;
				}
				$latest = 0;
				foreach ( $matches as $match ) {
					if ( '[' === $match[1] && ']' === $match[6] ) {
						continue;
					}
					if ( 'linker_site_directory' === $tag ) {
						$latest = self::latest_guide_publication( $lang );
						break;
					}
					$attrs  = shortcode_parse_atts( $match[3] );
					$latest = max( $latest, self::latest_publication( $attrs['scene'] ?? 'home', $lang ) );
				}
				if ( $latest > 0 ) {
					$guides[ $id ] = array(
						'url'  => $url,
						'time' => $latest,
					);
				}
			}
		}
		return $guides;
	}
}
