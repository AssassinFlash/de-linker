<?php
/**
 * Resolve private files from paid landing page inquiries.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

use Linker\Commerce\Account\PrivateFiles;

/** Intake and staff review use the same owner-specific directory. */
final class InquiryUpload {
	/**
	 * Open the existing upload store outside the web root.
	 *
	 * @param string|null $base Parent of the private directory.
	 */
	public static function storage( ?string $base = null ): PrivateFiles {
		return new PrivateFiles( 'linker-lp-attachments', $base ?? dirname( rtrim( ABSPATH, '/\\' ) ) );
	}

	/**
	 * Decode the name, byte count and location recorded at intake.
	 *
	 * @param string $json Stored upload metadata.
	 * @return array{name:string,size:int,path:string}|null
	 */
	public static function metadata( string $json ): ?array {
		$file = json_decode( $json, true );
		if ( ! is_array( $file ) || ! is_string( $file['name'] ?? null ) || ! is_int( $file['size'] ?? null ) || ! is_string( $file['path'] ?? null )
			|| $file['size'] < 1 || $file['size'] > 10 * 1024 * 1024 || '' === $file['name'] || sanitize_file_name( $file['name'] ) !== $file['name'] ) {
			return null;
		}
		return $file;
	}

	/**
	 * Ignore the stored directory. Resolve the file under the actual row's ID and
	 * reject an unexpected location or any link in the private subtree.
	 *
	 * @param int         $id   Native inquiry ID.
	 * @param string      $json Stored upload metadata.
	 * @param string|null $base Parent of the private directory.
	 * @return array{name:string,size:int,path:string}|null
	 */
	public static function file( int $id, string $json, ?string $base = null ): ?array {
		$file = self::metadata( $json );
		if ( null === $file || $id < 1 || ! preg_match( '~\A[a-f0-9]{32}\.bin\z~', basename( $file['path'] ) ) ) {
			return null;
		}
		$path = self::storage( $base )->path( $id . '/' . basename( $file['path'] ) );
		if ( '' === $path || $path !== $file['path'] || is_link( $path ) || is_link( dirname( $path ) ) || is_link( dirname( $path, 2 ) )
			|| ! is_readable( $path ) || filesize( $path ) !== $file['size'] ) {
			return null;
		}
		return $file;
	}
}
