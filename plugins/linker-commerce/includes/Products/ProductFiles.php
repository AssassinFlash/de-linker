<?php
/**
 * Read the bundled product display data.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

/** Local display resources carry no publication permissions. */
final class ProductFiles {

	/**
	 * Product identity, bindings and technical facts.
	 *
	 * @return array<string,mixed>
	 */
	public static function registry(): array {
		return self::read( 'material-registry.json' );
	}

	/**
	 * Editorial titles by exact uploads path.
	 *
	 * @return array<string,mixed>
	 */
	public static function document_titles(): array {
		return self::read( 'document-titles.json' );
	}

	/**
	 * A decoded JSON file of data/, array() when it cannot be read.
	 *
	 * @param string $name Bundled file name.
	 * @return array<string, mixed>
	 */
	private static function read( string $name ): array {
		$path = \dirname( __DIR__, 2 ) . '/data/' . $name;
		if ( ! \is_readable( $path ) ) {
			return array();
		}
		$payload = \json_decode( (string) \file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin data file on disk, not a remote URL.
		return \is_array( $payload ) ? $payload : array();
	}
}
