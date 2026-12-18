<?php
/**
 * Direct follow-ups on the original buyer's inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Account;

use Linker\Commerce\Account\InquiryList;
use Linker\Commerce\Contact\InquiryReference;
use Linker\Commerce\Inquiry\Assessment\ReviewState;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Protection\BusinessRecord;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_DateTime;
use WC_Order;
use WP_Mock;

/**
 * Check buyer-visible links on the original inquiry.
 *
 * @covers \Linker\Commerce\Account\InquiryList
 * @covers \Linker\Commerce\Contact\InquiryReference
 */
final class InquiryFollowUpsTest extends TestCase {

	/** An issued quotation leads back to each of the buyer's direct follow-ups. */
	public function test_open_support_message_and_repeated_inquiry_from_the_original(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 6 );
		WP_Mock::userFunction( 'current_user_can' )->andReturnUsing( static fn ( $cap, $id ) => 'view_order' === $cap && 109 !== $id );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'contact' )->andReturn( new \WP_Post( (object) array( 'ID' => 18 ) ) );
		WP_Mock::userFunction( 'add_query_arg' )->andReturn( 'https://example.test/contact/' );
		WP_Mock::userFunction( 'get_permalink' )->with( 18 )->andReturn( 'https://example.test/contact/' );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://example.test/' );
		WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing( 'strtolower' );
		WP_Mock::userFunction( 'wc_format_datetime' )->andReturn( '17 December 2026' );
		WP_Mock::userFunction( 'wc_get_order_status_name' )->andReturnUsing( static fn ( string $status ): string => 'completed' === $status ? 'Completed' : 'Inquiry received' );
		WP_Mock::expectFilterAdded( 'woocommerce_valid_order_statuses_for_order_again', \Closure::class, PHP_INT_MAX );
		WP_Mock::expectAction( 'woocommerce_view_order', 100 );
		WP_Mock::userFunction( 'remove_filter' )->andReturn( true );

		$original = $this->receipt(
			100,
			array(
				Issuer::NUMBER_META      => 'QT-01',
				InquiryReference::META   => '',
				'_linker_inquiry_source' => 'inquiry',
			),
			6,
			Statuses::QUOTATION
		);
		$receipts = array(
			$this->receipt( 103, array( '_linker_inquiry_source' => 'inquiry' ) ),
			$this->receipt( 102, array( '_linker_inquiry_topic' => 'offer' ) ),
			$this->receipt( 101 ),
			$this->receipt( 110, array(), 6, 'completed' ),
			$this->receipt( 104, array(), 7 ),
			$this->receipt( 105, array( ReviewState::ERASED => true ) ),
			$this->receipt( 106, array( BusinessRecord::ERASED => true ) ),
			$this->receipt( 107, array(), 6, 'cancelled' ),
			$this->receipt( 108, array( InquiryReference::META => '101' ) ),
			$this->receipt( 109 ),
			$this->receipt( 99 ),
		);
		WP_Mock::userFunction( 'wc_get_orders' )->once()->andReturnUsing(
			function ( array $query ) use ( $receipts ): array {
				$this->assertSame( 6, $query['customer_id'] );
				$this->assertSame( InquiryReference::META, $query['meta_key'] );
				$this->assertSame( '100', (string) $query['meta_value'] );
				return $receipts;
			}
		);

		ob_start();
		InquiryList::details( $original );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Follow-up requests', $html );
		$this->assertStringContainsString( 'Request support after delivery', $html );
		$this->assertSame( 4, substr_count( $html, 'https://example.test/inquiry/' ) );
		foreach ( array(
			103 => 'Repeat inquiry',
			102 => 'Price & availability',
			101 => 'Support after delivery',
			110 => 'Support after delivery',
		) as $id => $label ) {
			$href = 'href="https://example.test/inquiry/' . $id . '/"';
			$this->assertStringContainsString( $href, $html );
			$link = explode( '</a>', explode( $href, $html, 2 )[1], 2 )[0];
			$this->assertStringContainsString( '#Q-' . $id, $link );
			$this->assertStringContainsString( $label, $link );
			$this->assertStringContainsString( 110 === $id ? 'Completed' : 'Inquiry received', $link );
			$this->assertStringNotContainsString( 110 === $id ? 'Inquiry received' : 'Completed', $link );
		}
		$this->assertStringContainsString( '17 December 2026', $html );
	}

	/**
	 * Build a receipt for the current account or another buyer.
	 *
	 * @param int                  $id     Native ID.
	 * @param array<string, mixed> $meta   Receipt metadata.
	 * @param int                  $owner  Account.
	 * @param string               $status Woo status.
	 */
	private function receipt( int $id, array $meta = array(), int $owner = 6, string $status = Statuses::RECEIVED ): WC_Order {
		$meta += array(
			InquiryReference::META   => '100',
			'_linker_inquiry_source' => 'contact',
			'_linker_inquiry_topic'  => 'support',
		);
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( $id );
		$order->allows( 'get_customer_id' )->andReturn( $owner );
		$order->allows( 'get_status' )->andReturn( $status );
		$order->allows( 'get_meta' )->andReturnUsing( static fn ( $key ) => $meta[ $key ] ?? '' );
		$order->allows( 'get_order_number' )->andReturn( 'Q-' . $id );
		$order->allows( 'get_date_created' )->andReturn( new WC_DateTime( '2026-12-17' ) );
		$order->allows( 'get_view_order_url' )->andReturn( 'https://example.test/inquiry/' . $id . '/' );
		return $order;
	}
}
