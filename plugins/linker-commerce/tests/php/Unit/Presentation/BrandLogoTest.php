<?php
/**
 * Brand marks resolve the monochrome assets and media library images.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\BrandLogo;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Proportional brand marks for the PDP and documents.
 *
 * @covers \Linker\Commerce\Presentation\BrandLogo
 */
final class BrandLogoTest extends TestCase {

	/** An empty slug has no brand mark. */
	public function test_empty_slug_returns_null(): void {
		$this->assertNull( BrandLogo::image( '', 26 ) );
	}

	/** SAJ uses the shipped monochrome asset with proportional sizes. */
	public function test_saj_uses_the_plugin_monochrome_asset(): void {
		$url = 'https://linker.test/wp-content/plugins/linker-commerce/assets/brand-saj-mono-light.png';
		WP_Mock::userFunction( 'plugins_url' )->with( 'assets/brand-saj-mono-light.png', dirname( __DIR__, 4 ) . '/linker-commerce.php' )->andReturn( $url );
		$this->assertSame(
			array(
				'src'    => $url,
				'srcset' => '',
				'sizes'  => '89px',
				'width'  => 1200,
				'height' => 352,
			),
			BrandLogo::image( 'saj', 26 )
		);
	}

	/** Other brands keep the media library lookup. */
	public function test_other_brands_read_the_media_library(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( 321 ) );
		WP_Mock::userFunction( 'wp_get_attachment_image_src' )->with( 321, 'medium' )->andReturn( array( 'https://linker.test/uploads/goodwe.webp', 720, 300, false ) );
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->with( 321, 'medium' )->andReturn( 'https://linker.test/uploads/goodwe-300.webp 300w' );
		$this->assertSame(
			array(
				'src'    => 'https://linker.test/uploads/goodwe.webp',
				'srcset' => 'https://linker.test/uploads/goodwe-300.webp 300w',
				'sizes'  => '68px',
				'width'  => 720,
				'height' => 300,
			),
			BrandLogo::image( 'goodwe', 28 )
		);
	}
}
