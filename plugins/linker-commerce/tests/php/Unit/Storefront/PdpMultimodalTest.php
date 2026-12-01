<?php
/**
 * Bilingual product media and the packaged release assets.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Products\Materials;
use Linker\Commerce\Storefront\PdpMultimodal;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/** Bilingual media on products selected for a studio deck.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 * @covers \Linker\Commerce\Storefront\PdpMultimodal
 */
final class PdpMultimodalTest extends TestCase {
	/** Each selection has both of its cards and a packaged silent loop. */
	public function test_all_model_assets_are_packaged(): void {
		$root   = dirname( __DIR__, 4 );
		$models = json_decode( (string) file_get_contents( $root . '/data/pdp-multimodal-35.json' ), true, 512, JSON_THROW_ON_ERROR );
		$assets = $root . '/assets/pdp-multimodal/';
		$cards  = array();
		$loops  = array();
		self::assertCount( 63, $models );
		foreach ( $models as $model ) {
			$media   = $model['multimodal'];
			$cards[] = $media['card_en'];
			$cards[] = $media['card_de'];
			$loops[] = $media['loop_dir'];
		}
		self::assertCount( 126, array_unique( $cards ) );
		self::assertCount( 25, array_unique( $loops ) );
		foreach ( $cards as $file ) {
			self::assertFileExists( $assets . 'cards/' . $file );
		}
		foreach ( array_unique( $loops ) as $loop ) {
			$directory = $assets . 'loops/' . $loop . '/';
			self::assertFileExists( $directory . 'poster.webp' );
			foreach ( array( 'loop.webm', 'loop.mp4' ) as $file ) {
				self::assertFileExists( $directory . $file );
				self::assertLessThan( 900000, filesize( $directory . $file ) );
			}
		}
	}

	/**
	 * German media follows the product translation pair.
	 *
	 * @dataProvider editions
	 * @param int    $id Product in this language.
	 * @param int    $source_id Canonical product.
	 * @param string $model Model slug used in the media filenames.
	 * @param string $lang Page language.
	 */
	public function test_localized_media_for_published_model( int $id, int $source_id, string $model, string $lang ): void {
		Materials::reset_cache();
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturn( 'de' === $lang );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_get_post' )->with( $id, 'en' )->andReturn( $source_id );
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing( static fn( string $path ) => 'https://linker.test/wp-content/plugins/linker-commerce/' . $path );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn( $key, $version, $url ) => $url . '?' . $key . '=' . $version );
		$media = PdpMultimodal::for_product( $id );
		self::assertNotNull( $media );
		self::assertSame( 'de' === $lang ? 'Technische Auswahlhilfe' : 'Engineering Decision Proof', $media['kicker'] );
		self::assertMatchesRegularExpression( '~cards/goodwe-' . $model . '-' . $lang . '\.webp\?ver=\d+$~', $media['card_url'] );
		self::assertMatchesRegularExpression( '~loops/' . $model . '/loop\.webm\?ver=\d+$~', $media['webm_url'] );
	}

	/** English product pairs and their German editions.
	 *
	 * @return list<array{int,int,string,string}>
	 */
	public static function editions(): array {
		return array(
			array( 6529, 6529, 'gw30k-sts-g10', 'en' ),
			array( 6566, 6529, 'gw30k-sts-g10', 'de' ),
			array( 2403, 2403, 'gw125k-sts-g10', 'en' ),
			array( 6714, 2403, 'gw125k-sts-g10', 'de' ),
		);
	}

	/** The published GW10K-ETA-G20 is outside the editorial selection. */
	public function test_unlisted_product_and_empty_id(): void {
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturn( false );
		self::assertNull( PdpMultimodal::for_product( 3556 ) );
		self::assertNull( PdpMultimodal::for_product( 0 ) );
	}
}
