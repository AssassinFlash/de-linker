<?php
/**
 * Published manufacturer compatibility pages, products and editorial records.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;
use WP_Post;

/** The localized page tree and the products shown in its model indexes. */
final class BrandCompatibilityProfiles {
	/** The English source path of the existing matrix. */
	public const PARENT = 'inverter-battery-compatibility';

	/**
	 * Paired page titles, search metadata, engineering notes and hardware IDs.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages(): array {
		static $pages = null;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The maintained publication pack ships with the plugin.
		return $pages ??= json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/brand-compatibility-profiles.json' ), true, 512, JSON_THROW_ON_ERROR );
	}

	/**
	 * A localized brand child, or an empty URL for a brand without a page.
	 *
	 * @param string      $brand Manufacturer name or normalized slug.
	 * @param string|null $language Optional explicit edition.
	 */
	public static function url( string $brand, ?string $language = null ): string {
		$slug = strtolower( trim( $brand ) );
		return isset( self::pages()[ $slug ] ) ? PageUrls::translated( self::PARENT . '/' . $slug, $language ) : '';
	}

	/**
	 * Match a brand page only under its native English or German matrix parent.
	 *
	 * @param WP_Post $post Queried object.
	 */
	public static function is_child( WP_Post $post ): bool {
		if ( 'page' !== $post->post_type || ! isset( self::pages()[ $post->post_name ] ) || ! $post->post_parent ) {
			return false;
		}
		$parent = get_page_by_path( self::PARENT );
		return $parent instanceof WP_Post && in_array( (int) $post->post_parent, array( (int) $parent->ID, PageUrls::twin( (int) $parent->ID, 'de' ) ), true );
	}

	/**
	 * The public local products behind the visible tables and structured data.
	 *
	 * @param array<string,mixed> $manifest Published Woo authority read.
	 * @param string              $language Current edition.
	 * @param string              $brand Optional manufacturer slug.
	 * @return array<int,array<string,mixed>> Indexed by canonical Woo ID.
	 */
	public static function models( array $manifest, string $language, string $brand = '' ): array {
		$models = array();
		foreach ( $manifest['products'] as $item ) {
			$id = $item['locale_product_ids'][ $language ] ?? 0;
			if ( ! $id || ! in_array( $id, $item['published_locale_ids'], true ) || '' !== $item['engineering_role'] || ( '' !== $brand && 0 !== strcasecmp( $brand, $item['brand'] ) ) ) {
				continue;
			}
			$model                         = $item['model'];
			$name                          = 0 === stripos( $model, $item['brand'] . ' ' ) ? $model : trim( $item['brand'] . ' ' . $model );
			$models[ $item['product_id'] ] = array(
				'id'    => $id,
				'model' => $model,
				'name'  => $name,
				'brand' => $item['brand'],
				'url'   => CanonicalProductFamilies::canonical_url( $id ),
			);
		}
		uasort( $models, static fn ( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
		return $models;
	}

	/**
	 * Localized entries on the parent matrix and download center.
	 *
	 * @param string|null $language Explicit language for a stored page or current edition.
	 */
	public static function links( ?string $language = null ): string {
		$links = '';
		foreach ( self::pages() as $slug => $page ) {
			$url = self::url( $slug, $language );
			if ( '' !== $url ) {
				/* translators: %s: manufacturer name. */
				$links .= '<a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( '%s compatibility', 'linker-commerce' ), $page['name'] ) ) . '</a>';
			}
		}
		return '' === $links ? '' : '<nav class="lk-matrix-brand-strip" aria-label="' . esc_attr__( 'Compatibility by manufacturer', 'linker-commerce' ) . '">' . $links . '</nav>';
	}
}
