<?php
/**
 * Customer lookup from the signed-in workplace.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Account;

use Linker\Commerce\Presentation\AccountTemplates;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Exercise customer-specific search through the Woo account callback.
 *
 * @covers \Linker\Commerce\Account\InquirySearch
 * @covers \Linker\Commerce\Presentation\AccountTemplates::orders_query
 */
final class InquirySearchTest extends TestCase {

	/** The tab only narrows statuses, without replacing Woo's ownership/paging. */
	public function test_open_tab_keeps_customer_and_pagination(): void {
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn ( string $value ): string => stripslashes( $value ) ) );
		WP_Mock::userFunction( 'sanitize_key', array( 'return' => static fn ( string $value ): string => (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ) ) );
		$adapter = new AccountTemplates();
		$query   = array(
			'customer_id' => 3,
			'page'        => 2,
			'limit'       => 10,
			'paginate'    => true,
		);
		unset( $_GET['inquiry-status'] );
		$this->assertSame( $query, $adapter->orders_query( $query ) );
		$_GET['inquiry-status'] = 'open';
		try {
			$this->assertSame( $query + array( 'status' => array( 'inquiry-received', 'quotation-issued' ) ), $adapter->orders_query( $query ) );
		} finally {
			unset( $_GET['inquiry-status'] );
		}
	}

	/** State shortcuts only narrow Woo's own query; arbitrary states are ignored. */
	public function test_state_shortcuts_preserve_customer_and_paging(): void {
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn ( string $value ): string => stripslashes( $value ) ) );
		WP_Mock::userFunction( 'sanitize_key', array( 'return' => static fn ( string $value ): string => (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ) ) );
		$adapter = new AccountTemplates();
		$query   = array(
			'customer_id' => 5,
			'page'        => 2,
			'limit'       => 10,
			'paginate'    => true,
		);
		try {
			foreach ( array( 'inquiry-received', 'quotation-issued', 'completed', 'cancelled' ) as $status ) {
				$_GET['inquiry-status'] = $status;
				$this->assertSame( $query + array( 'status' => array( $status ) ), $adapter->orders_query( $query ) );
			}
			$_GET['inquiry-status'] = 'processing';
			$this->assertSame( $query, $adapter->orders_query( $query ) );
			$_GET['inquiry-status'] = array( 'completed' );
			// @phpstan-ignore method.alreadyNarrowedType (the guard is the point: an array in $_GET must be ignored, not fatal. PHPStan proves the guarded branch dead and reads the assertion as redundant; at runtime it is the assertion.)
			$this->assertSame( $query, $adapter->orders_query( $query ) );
		} finally {
			unset( $_GET['inquiry-status'] );
		}
	}

	/** An exact lookup reaches an older order without widening Woo's customer scope. */
	public function test_inquiry_number_search_preserves_customer_and_paging(): void {
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn ( string $value ): string => $value ) );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		$adapter = new AccountTemplates();
		$query   = array(
			'customer' => 5,
			'page'     => 1,
			'paginate' => true,
		);

		try {
			$_GET['inquiry_number'] = ' #7541 ';
			$this->assertSame( $query + array( 'post__in' => array( 7541 ) ), $adapter->orders_query( $query ) );
			$_GET['inquiry_number'] = '7541x';
			$this->assertSame( $query + array( 'post__in' => array( 0 ) ), $adapter->orders_query( $query ) );
		} finally {
			unset( $_GET['inquiry_number'] );
		}
	}

	/** A printed reference needs an exact match on the current issued number only. */
	public function test_quotation_preserves_woo_owner_paging_and_status(): void {
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::passthruFunction( 'sanitize_key' );
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 5 );
		$adapter = new AccountTemplates();
		$query   = array(
			'customer' => 5,
			'page'     => 1,
			'paginate' => true,
		);
		try {
			$_GET['inquiry-status'] = 'open';
			foreach ( array( 'DLK-QT-2026-0001', 'DLK-QT-2026-0001-R2', 'EU-2026-10000-R12' ) as $number ) {
				foreach ( array( $number, ' #' . $number . ' ', $number . '.pdf' ) as $input ) {
					$_GET['inquiry_number'] = $input;
					$filtered               = $adapter->orders_query( $query );
					$this->assertSame( $query, array_intersect_key( $filtered, $query ) );
					$this->assertSame( array( 'inquiry-received', 'quotation-issued' ), $filtered['status'] );
					$this->assertSame( Issuer::NUMBER_META, $filtered['meta_key'] ?? null );
					$this->assertSame( $number, $filtered['meta_value'] ?? null );
					$this->assertArrayNotHasKey( 'post__in', $filtered );
				}
			}
			foreach ( array( array(), array( 'customer' => 0 ), array( 'customer_id' => 6 ) ) as $invalid ) {
				$this->assertSame( array( 0 ), $adapter->orders_query( $invalid )['post__in'] );
			}
			foreach ( array( 'DLK-QT-2026-', 'DLK-QT-2026-0001-R', 'DLK-QT-2026-0001*' ) as $input ) {
				$_GET['inquiry_number'] = $input;
				$this->assertSame( array( 0 ), $adapter->orders_query( $query )['post__in'] );
			}
		} finally {
			unset( $_GET['inquiry_number'], $_GET['inquiry-status'] );
		}
	}
}
