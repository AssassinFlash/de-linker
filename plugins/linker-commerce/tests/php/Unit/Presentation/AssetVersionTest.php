<?php
/**
 * Content versions across frontend asset deployments.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\AssetVersion;
use PHPUnit\Framework\TestCase;

/** File content determines the published asset version.
 *
 * @covers \Linker\Commerce\Presentation\AssetVersion
 */
final class AssetVersionTest extends TestCase {

	/** A new checkout can change file dates while preserving the same asset. */
	public function test_content_determines_the_version_across_releases(): void {
		$first   = (string) tempnam( sys_get_temp_dir(), 'linker-asset-' );
		$next    = $first . '-next';
		$changed = $first . '-changed';
		file_put_contents( $first, 'first release' );
		copy( $first, $next );
		touch( $next, 1700000000 );
		file_put_contents( $changed, 'updated asset' );
		touch( $changed, 1700000000 );
		try {
			$ver = AssetVersion::of( $first );
			self::assertSame( substr( md5( 'first release' ), 0, 12 ), $ver );
			self::assertSame( $ver, AssetVersion::of( $next ) );
			self::assertSame( substr( md5( 'updated asset' ), 0, 12 ), AssetVersion::of( $changed ) );
			self::assertNotSame( $ver, AssetVersion::of( $changed ) );
		} finally {
			unlink( $first );
			unlink( $next );
			unlink( $changed );
		}
	}

	/** A missing file has no cache version. */
	public function test_missing_file_has_no_version(): void {
		self::assertSame( '', AssetVersion::of( __DIR__ . '/missing-asset.js' ) );
	}
}
