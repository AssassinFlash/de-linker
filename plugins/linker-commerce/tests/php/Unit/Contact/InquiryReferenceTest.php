<?php
/**
 * A follow-up belongs to one signed-in buyer and a specific inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Contact;

use Linker\Commerce\Contact\InquiryReference;
use Linker\Commerce\Contact\FormFields;
use Linker\Commerce\Inquiry\Assessment\ReviewState;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WP_Mock;

/**
 * Test owner and nonce scope.
 *
 * @covers \Linker\Commerce\Contact\InquiryReference
 */
final class InquiryReferenceTest extends TestCase {

	/** A form for one order cannot be rebound to a different receipt. */
	public function test_reference_is_bound_to_the_current_account_and_document(): void {
		$user   = 6;
		$erased = false;
		$order  = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 27 );
		$order->allows( 'get_status' )->andReturn( 'quotation-issued' );
		$order->allows( 'get_customer_id' )->andReturn( 6 );
		$order->allows( 'get_meta' )->andReturnUsing(
			static function ( string $key ) use ( &$erased ) {
				return match ( $key ) {
					'_linker_inquiry_source' => 'inquiry',
					ReviewState::ERASED      => $erased,
					default                  => '',
				};
			}
		);
		WP_Mock::userFunction( 'get_current_user_id' )->andReturnUsing(
			static function () use ( &$user ) {
				return $user;
			}
		);
		WP_Mock::userFunction( 'wc_get_order' )->with( 27 )->andReturn( $order );
		$this->assertSame( $order, InquiryReference::resolve( '27' ) );
		$this->assertSame( FormFields::NONCE_ACTION, InquiryReference::action( 0 ) );
		$this->assertNotSame( InquiryReference::action( 27 ), InquiryReference::action( 28 ) );
		$this->assertNotSame( InquiryReference::action( 27 ), InquiryReference::action( 0 ) );
		$erased = true;
		$this->assertNull( InquiryReference::resolve( '27' ) );
		$erased = false;
		$user   = 7;
		$this->assertNull( InquiryReference::resolve( '27' ) );
		$user = 0;
		$this->assertNull( InquiryReference::resolve( '27' ) );
	}

	/** A stale account session must fail before any message or receipt is written. */
	public function test_invalid_parent_does_not_degrade_to_standalone_contact(): void {
		WP_Mock::userFunction( 'sanitize_text_field' )->andReturn( 'test' );
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 0 );
		$handler = new \Linker\Commerce\Contact\Handler();
		$this->assertSame( 'invalid', $handler->process( array( InquiryReference::FIELD => '27' ) ) );
		$this->assertNull( $handler->last_order() );
	}

	/** Reject a malformed reference before looking up any order. */
	public function test_invalid_references(): void {
		foreach ( array( null, '0', false, '027', '-27', '27.8', '27xxx', array( '27' ) ) as $candidate ) {
			$this->assertNull( InquiryReference::resolve( $candidate ) );
		}
	}
}
