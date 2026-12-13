<?php
/**
 * Localized editions of the native grid compliance guides.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

/** Read-only guide content, independent of product cards and link rendering. */
final class ComplianceContent {
	/**
	 * Read a bundled edition once per request.
	 *
	 * @param string $name Pack basename.
	 * @return array<string,mixed>
	 */
	private static function data( string $name ): array {
		static $files = array();
		if ( ! isset( $files[ $name ] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local immutable publication data.
			$files[ $name ] = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/' . $name . '.json' ), true, 512, JSON_THROW_ON_ERROR );
		}
		return $files[ $name ];
	}

	/**
	 * Localized pages, revisions and cards.
	 *
	 * @return array<string,mixed>
	 */
	public static function editorial(): array {
		return self::data( 'compliance-page-content' );
	}

	/**
	 * Reviewed technical topics in publication order.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function topics(): array {
		return self::data( 'eu-grid-compliance-hubs-4-en-de' )['hubs'];
	}

	/** The native page definitions used by the Polylang migration.
	 *
	 * @return array<string,array<string,array<string,string>>>
	 */
	public static function definitions(): array {
		return self::editorial()['pages'];
	}

	/**
	 * Reviewed heading for the guide at the native page's localized path.
	 *
	 * @param \WP_Post $post Public page used by the inquiry link.
	 */
	public static function title_for_page( \WP_Post $post ): string {
		$pages = self::definitions();
		foreach ( $pages as $topic => $editions ) {
			foreach ( $editions as $lang => $edition ) {
				if ( $post->post_name !== $edition['slug'] ) {
					continue;
				}
				$path = 'overview' === $topic ? $edition['slug'] : $pages['overview'][ $lang ]['slug'] . '/' . $edition['slug'];
				if ( get_page_uri( $post ) === $path ) {
					return $edition['title'];
				}
			}
		}
		return '';
	}
}
