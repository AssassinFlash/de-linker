<?php
/**
 * A queued team message still describes exactly the guest's accepted inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Contact\Submission;
use Linker\Commerce\Inquiry\AccountLink;
use Linker\Commerce\Inquiry\Assessment\AuthorizationStore;
use Linker\Commerce\Inquiry\Assessment\DeliveryPermit;
use Linker\Commerce\Inquiry\Assessment\ReviewState;
use Linker\Commerce\Inquiry\Sender;
use Linker\Commerce\Mail\StoredJob;
use Linker\Commerce\Tests\Fixtures\NormalMailAuthorizationFixture;
use WC_Order;

/** Validate receipt claims against the original team permission. */
final class ClaimedTeamNoticeTest extends IntegrationTestCase {
	/**
	 * Test the original queued bytes without attempting any external transport.
	 *
	 * @testWith ["claim",true]
	 *           ["transfer",false]
	 *           ["email",false]
	 *           ["message",false]
	 *           ["review",false]
	 *           ["erased",false]
	 *           ["previous",false]
	 *           ["route",false]
	 *           ["manual",false]
	 * @param string $change Change before the team job reaches the transport.
	 * @param bool   $allowed Whether exactly this pending job remains eligible.
	 */
	public function test_team_after_guest_registration( string $change, bool $allowed ): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/NormalMailAuthorizationFixture.php';
		$provider = NormalMailAuthorizationFixture::install(
			function ( callable $remove ): void {
				$this->later( $remove );
			}
		);
		$customer = $this->customer();
		$this->as_user( 0 );
		$details = Submission::from_post(
			array(
				'name'    => 'Synthetic installer',
				'email'   => $customer->get_email(),
				'company' => 'Fixture EPC',
				'message' => 'Please check the grid connection documents for this project.',
				'consent' => '1',
			)
		);
		self::assertInstanceOf( Submission::class, $details );
		$order = ( new Sender() )->message( $details );
		self::assertInstanceOf( WC_Order::class, $order );
		$this->later(
			static function () use ( $order ): void {
				$order->delete( true );
			}
		);
		self::assertSame( 0, $order->get_customer_id() );
		$state = $provider->process( $order );
		$id    = $state['jobs']['team']['id'];
		$data  = StoredJob::load( $id );
		self::assertNotNull( $data );
		if ( 'claim' === $change ) {
			$html = $data['message']->body;
			self::assertSame( 1, substr_count( $html, 'Please check the grid connection documents' ) );
			self::assertStringNotContainsString( '<thead', $html );
			self::assertStringContainsString( 'Open the inquiry', $html );
		}
		self::assertTrue( DeliveryPermit::allows( $data['message'], $id ) );
		if ( 'transfer' === $change ) {
			$order->set_customer_id( $customer->get_id() );
			$order->save();
		} else {
			$saved = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the native receipt request.
			$_GET  = array(
				'linker_inquiry' => $order->get_id(),
				'linker_key'     => $order->get_order_key(),
			);
			try {
				( new AccountLink() )->claim( $customer->get_id() );
			} finally {
				$_GET = $saved;
			}
		}
		$fresh = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $fresh );
		self::assertSame( $customer->get_id(), $fresh->get_customer_id() );
		if ( 'email' === $change ) {
			$fresh->set_billing_email( 'unrelated@example.test' );
		} elseif ( 'message' === $change ) {
			$fresh->set_customer_note( 'Changed after the check' );
		} elseif ( 'review' === $change || 'erased' === $change ) {
			$fresh->update_meta_data( 'review' === $change ? ReviewState::OVERRIDE : ReviewState::ERASED, 'yes' );
		} elseif ( in_array( $change, array( 'previous', 'route', 'manual' ), true ) ) {
			AuthorizationStore::edit(
				$order->get_id(),
				static function ( array &$current ) use ( $change ): void {
					if ( 'previous' === $change ) {
						unset( $current['guest_team_policy'] );
					} elseif ( 'route' === $change ) {
						$current['routing'] = 'obsolete';
					} else {
						$current['producer'] = 'human_override';
					}
				}
			);
		}
		$fresh->save();
		self::assertSame( $allowed, DeliveryPermit::allows( $data['message'], $id ) );
		self::assertFalse( DeliveryPermit::team_notice_allowed( $fresh ) );
	}
}
