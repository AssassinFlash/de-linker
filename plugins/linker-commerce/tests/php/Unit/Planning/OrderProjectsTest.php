<?php
/**
 * Native order quantities are grouped by the original project handoff.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Planning;

use Linker\Commerce\Account\InquiryList;
use Linker\Commerce\Planning\Context;
use Linker\Commerce\Planning\DraftTransfer;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Linking two projects must preserve the per-project quantities.
 *
 * @covers \Linker\Commerce\Planning\Context
 */
final class OrderProjectsTest extends TestCase {
	/** Same product and project title must not merge references from different projects. */
	public function test_repeated_and_manual_products_are_attributed_in_one_order_read(): void {
		$first    = str_repeat( 'a', 32 );
		$second   = str_repeat( 'b', 32 );
		$contents = array(
			$first  => $this->handoff( $first, 3 ),
			$second => $this->handoff( $second, 7 ),
		);
		$session  = \Mockery::mock( \WC_Session_Handler::class );
		$session->shouldReceive( 'get' )->with( DraftTransfer::CONTEXTS, array() )->andReturn( $contents );
		$session->shouldReceive( 'set' )->with( DraftTransfer::CONTEXTS, array() );
		WP_Mock::userFunction( 'WC' )->andReturn( (object) array( 'session' => $session ) );
		WP_Mock::userFunction( 'has_filter' )->with( 'linker_commerce_facts_product_id' )->andReturn( false );

		$lines = array( $this->line( $first, 1 ), $this->line( $second, 1 ), $this->line( '', 99 ), $this->line( $first, 2 ) );
		$order = $this->getMockBuilder( \WC_Order::class )->disableOriginalConstructor()->onlyMethods( array( 'get_meta', 'update_meta_data' ) )->addMethods( array( 'get_items' ) )->getMock();
		$order->expects( $this->once() )->method( 'get_items' )->willReturn( $lines );
		$stored = '';
		$order->expects( $this->once() )->method( 'update_meta_data' )->with( Context::META, $this->isType( 'string' ) )->willReturnCallback(
			static function ( string $key, string $encoded ) use ( &$stored ): void {
				$stored = $encoded;
			}
		);
		$order->method( 'get_meta' )->with( Context::META )->willReturnCallback(
			static function () use ( &$stored ): string {
				return $stored;
			}
		);
		$context = new Context();
		$context->capture( $order );
		$context->emptied();
		$projects = Context::stored( $order );
		$this->assertSame( array( $first, $second ), array_keys( $projects ) );
		$this->assertSame( array( 19 => 3 ), $projects[ $first ]['included_items'] );
		$this->assertSame( array( 19 => 1 ), $projects[ $second ]['included_items'] );
		$this->assertFalse( $projects[ $first ]['quantities_changed'] );
		$this->assertTrue( $projects[ $second ]['quantities_changed'] );
		$this->assertSame( array( 3, 7 ), array_column( array_column( $projects, 'reference' ), 'revision' ) );
	}

	/** A stored report is meaningful in the workspace even without product lines. */
	public function test_report_summary_without_products(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'number_format_i18n' )->andReturn( '0' );
		$id    = str_repeat( 'a', 32 );
		$order = \Mockery::mock( \WC_Order::class );
		$order->allows( 'get_items' )->andReturn( array() );
		$order->allows( 'get_meta' )->with( \Linker\Commerce\Quotation\Issuer::NUMBER_META )->andReturn( '' );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_source' )->andReturn( 'planning' );
		$order->allows( 'get_meta' )->with( Context::META )->andReturn( array( $id => array( 'handoff' => $this->handoff( $id, 3 ) ) ) );
		$this->assertSame( 'Planning report', InquiryList::items_summary( $order ) );
	}

	/**
	 * An actual order line for the same Woo product.
	 *
	 * @param string $id Handoff identity or an empty manual reference.
	 * @param int    $quantity Quantity in this order.
	 */
	private function line( string $id, int $quantity ): \WC_Order_Item_Product {
		$item = $this->getMockBuilder( \WC_Order_Item_Product::class )->disableOriginalConstructor()->onlyMethods( array( 'get_meta' ) )->addMethods( array( 'get_product_id', 'get_quantity' ) )->getMock();
		$item->method( 'get_meta' )->with( DraftTransfer::LINE_META )->willReturn( $id );
		$item->method( 'get_product_id' )->willReturn( 19 );
		$item->method( 'get_quantity' )->willReturn( $quantity );
		return $item;
	}

	/**
	 * A frozen selection of three inverters.
	 *
	 * @param string $id Frozen handoff identity.
	 * @param int    $revision Project revision.
	 * @return array<string,mixed>
	 */
	private function handoff( string $id, int $revision ): array {
		return DraftTransfer::native_context(
			array(
				'schema_version'  => 1,
				'id'              => $id,
				'snapshot_sha256' => hash( 'sha256', $id ),
				'snapshot'        => array(
					'schema_version'       => 1,
					'kind'                 => 'planning_products_v1',
					'project_id'           => str_repeat( (string) $revision, 32 ),
					'title'                => 'Solar project',
					'revision'             => $revision,
					'report_run_id'        => str_repeat( 'f', 32 ),
					'input_sha256'         => str_repeat( '2', 64 ),
					'report_source_sha256' => str_repeat( '3', 64 ),
					'report_sha256'        => str_repeat( '4', 64 ),
					'pdf'                  => array(
						'asset_id'   => str_repeat( '5', 32 ),
						'sha256'     => str_repeat( '6', 64 ),
						'media_type' => 'application/pdf',
					),
					'items'                => array(
						array(
							'product_id' => 19,
							'label'      => 'Inverter',
							'quantity'   => 3,
						),
					),
				),
			)
		);
	}
}
