<?php
/**
 * Content-based cache versions for unbundled frontend assets.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** Keep unchanged asset URLs stable across deployments. */
final class AssetVersion {

	/**
	 * Content version of a local asset for this request.
	 *
	 * @param string $file Absolute file path.
	 */
	public static function of( string $file ): string {
		static $versions = array();
		if ( isset( $versions[ $file ] ) ) {
			return $versions[ $file ];
		}
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return '';
		}
		$hash = md5_file( $file );
		if ( false === $hash ) {
			return '';
		}
		$versions[ $file ] = substr( $hash, 0, 12 );
		return $versions[ $file ];
	}
}
