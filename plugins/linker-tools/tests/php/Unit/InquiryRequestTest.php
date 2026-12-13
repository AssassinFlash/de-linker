<?php
/**
 * Genie must confirm the selected project even when the same SKU is reused.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Commerce\Planning\DraftContents;
use Linker\Commerce\Planning\Handoff;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\InquiryRequest;
use Linker\Tools\Genie\PageContext;
use Linker\Tools\Genie\Thread;
use Mockery;
use WP_Mock;
use WP_Mock\Tools\TestCase;

require_once dirname( __DIR__, 4 ) . '/linker-commerce/vendor/autoload.php';
require_once dirname( __DIR__, 4 ) . '/linker-commerce/tests/php/Doubles/woocommerce.php';

/**
 * Exercise the REST card's actual display lines and draft proof.
 *
 * @covers \Linker\Tools\Genie\InquiryRequest
 */
final class InquiryRequestTest extends TestCase {
	/** Product, price, quantity, title and cart key are all unchanged. */
	public function test_project_identity_and_revision_are_part_of_the_reviewed_lines(): void {
		WP_Mock::userFunction( 'wc_load_cart' );
		WP_Mock::passthruFunction( 'esc_url_raw' );
		WP_Mock::passthruFunction( '__' );
		WP_Mock::userFunction( 'pll_get_post' )->andReturn( 0 );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$product = Mockery::mock( \WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 42 );
		$product->allows( 'get_name' )->andReturn( 'Inverter' );
		$product->allows( 'get_sku' )->andReturn( 'PV42' );
		$product->allows( 'get_price_html' )->andReturn( '€100' );
		$product->allows( 'get_permalink' )->andReturn( '/product/inverter/' );
		$product->allows( 'is_in_stock' )->andReturn( true );
		$id       = str_repeat( 'a', 32 );
		$handoff  = array(
			'schema_version'  => 1,
			'id'              => $id,
			'snapshot_sha256' => str_repeat( 'e', 64 ),
			'snapshot'        => array(
				'schema_version' => 1,
				'kind'           => 'planning_products_v1',
				'project_id'     => str_repeat( 'b', 32 ),
				'title'          => 'Roof',
				'revision'       => 2,
				'report_run_id'  => str_repeat( 'c', 32 ),
				'items'          => array(
					array(
						'product_id' => 42,
						'quantity'   => 1,
						'label'      => 'Inverter',
					),
				),
			),
		);
		$contents = array( $id => Handoff::native_context( $handoff ) );
		$session  = Mockery::mock();
		$session->allows( 'get' )->with( DraftContents::CONTEXTS, array() )->andReturnUsing(
			static function () use ( &$contents ): array {
				return $contents;
			}
		);
		$line = array(
			'data'     => $product,
			'quantity' => 1,
		);
		$cart = Mockery::mock();
		$cart->allows( 'get_cart' )->andReturn(
			array(
				'linked' => $line + array( DraftContents::LINE_META => $id ),
				'manual' => $line,
			)
		);
		WP_Mock::userFunction( 'WC' )->andReturn( (object) compact( 'session', 'cart' ) );
		$card                              = new class( new Conversations(), new Thread(), new PageContext() ) extends InquiryRequest {
			/** Read just the native draft consumed by both REST operations.
			 *
			 * @return array{lines:list<array<string,mixed>>,digest:string}
			 */
			public function review(): array {
				return $this->draft( 'en' );
			}
		};
		$first                             = $card->review();
		$handoff['snapshot']['project_id'] = str_repeat( 'd', 32 );
		$contents[ $id ]                   = Handoff::native_context( $handoff );
		$second                            = $card->review();
		self::assertNotSame( $first['digest'], $second['digest'] );
		self::assertSame( 'Roof · input revision 2', $first['lines'][0]['project'] );
		self::assertSame( '', $first['lines'][1]['project'] ?? '' );
		self::assertNotSame( $first['lines'][0]['line_id'], $first['lines'][1]['line_id'] );
		$handoff['snapshot']['revision'] = 3;
		$contents[ $id ]                 = Handoff::native_context( $handoff );
		$new                             = $card->review();
		self::assertNotSame( $second['digest'], $new['digest'] );
		self::assertSame( 'Roof · input revision 3', $new['lines'][0]['project'] );
		$handoff['snapshot_sha256'] = str_repeat( '5', 64 );
		$contents[ $id ]            = Handoff::native_context( $handoff );
		self::assertNotSame( $new['digest'], $card->review()['digest'] );
	}
}
