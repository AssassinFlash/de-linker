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
		self::assertCount( 91, $models );
		foreach ( $models as $model ) {
			$media   = $model['multimodal'];
			$cards[] = $media['card_en'];
			$cards[] = $media['card_de'];
			$loops[] = $media['loop_dir'];
		}
		self::assertCount( 182, array_unique( $cards ) );
		self::assertCount( 31, array_unique( $loops ) );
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
	 * @param string $model Basename of the localized diagram.
	 * @param string $loop Directory of the published video.
	 * @param string $lang Page language.
	 */
	public function test_localized_media_for_published_model( int $id, int $source_id, string $model, string $loop, string $lang ): void {
		Materials::reset_cache();
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturn( 'de' === $lang );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_get_post' )->with( $id, 'en' )->andReturn( $source_id );
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing( static fn( string $path ) => 'https://linker.test/wp-content/plugins/linker-commerce/' . $path );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn( $key, $version, $url ) => $url . '?' . $key . '=' . $version );
		$media = PdpMultimodal::for_product( $id );
		self::assertNotNull( $media );
		self::assertSame( 'de' === $lang ? 'Technische Auswahlhilfe' : 'Technical Selection Overview', $media['kicker'] );
		$paths = array(
			'card_url'   => "cards/{$model}-{$lang}.webp",
			'webm_url'   => "loops/{$loop}/loop.webm",
			'mp4_url'    => "loops/{$loop}/loop.mp4",
			'poster_url' => "loops/{$loop}/poster.webp",
		);
		foreach ( $paths as $key => $path ) {
			$asset = 'assets/pdp-multimodal/' . $path;
			$ver   = substr( (string) md5_file( dirname( __DIR__, 4 ) . '/' . $asset ), 0, 12 );
			self::assertMatchesRegularExpression( '/\?ver=[a-f0-9]{12}$/', $media[ $key ] );
			self::assertSame( 'https://linker.test/wp-content/plugins/linker-commerce/' . $asset . '?ver=' . $ver, $media[ $key ] );
		}
	}

	/** English product pairs and their German editions.
	 *
	 * @return list<array{int,int,string,string,string}>
	 */
	public static function editions(): array {
		return array(
			array( 6529, 6529, 'goodwe-gw30k-sts-g10', 'gw30k-sts-g10', 'en' ),
			array( 6566, 6529, 'goodwe-gw30k-sts-g10', 'gw30k-sts-g10', 'de' ),
			array( 2403, 2403, 'goodwe-gw125k-sts-g10', 'gw125k-sts-g10', 'en' ),
			array( 6714, 2403, 'goodwe-gw125k-sts-g10', 'gw125k-sts-g10', 'de' ),
			array( 3556, 3556, 'goodwe-esa-gw10k-eta-g20-10-kw-three-phase-all-in-one', 'eta-g20', 'en' ),
			array( 6690, 3556, 'goodwe-esa-gw10k-eta-g20-10-kw-three-phase-all-in-one', 'eta-g20', 'de' ),
		);
	}

	/** Unknown and empty product IDs have no media. */
	public function test_unlisted_product_and_empty_id(): void {
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturn( false );
		self::assertNull( PdpMultimodal::for_product( 999999 ) );
		self::assertNull( PdpMultimodal::for_product( 0 ) );
	}
}
