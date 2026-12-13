<?php
/**
 * Canonical product and evidence fingerprints.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

/** Use the same byte-level contract for manifests, compatibility declarations and bindings. */
final class ContentRevision {
	/**
	 * Stable canonical JSON hash; generated times and readiness stay outside it.
	 *
	 * @param mixed $value Content to version.
	 */
	public static function revision( mixed $value ): string {
		return hash( 'sha256', (string) wp_json_encode( self::ordered( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * A figure entry's identity, independent of which site host its citation names.
	 *
	 * A local instance's database rewrite replaces the citation URL's host
	 * (de-linker.com -> 127.0.0.1:port); the fact and the cited bytes are the
	 * same, so the binding fingerprint must not change with the host.
	 *
	 * @param array<string,mixed> $entry Figure entry with a citation.
	 * @return string Host-insensitive revision of the entry.
	 */
	public static function figure_revision( array $entry ): string {
		if ( is_array( $entry['citation'] ?? null ) && is_string( $entry['citation']['url'] ?? null ) ) {
			$entry['citation'] = array_merge(
				$entry['citation'],
				array( 'url' => (string) wp_parse_url( $entry['citation']['url'], PHP_URL_PATH ) )
			);
		}
		return self::revision( $entry );
	}

	/**
	 * Normalize object keys recursively.
	 *
	 * @param mixed $value Content to normalize.
	 * @return mixed
	 */
	public static function ordered( mixed $value ): mixed {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}
		foreach ( $value as $key => $child ) {
			if ( is_array( $child ) || is_object( $child ) ) {
				$value[ $key ] = self::ordered( $child );
			}
		}
		return $value;
	}
}
