<?php
/**
 * The team notification must be deliverable through the existing native Outbox.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Inquiry\Assessment\SendAuthorization;
use Linker\Commerce\Landing\InquiryEndpoint;
use Linker\Commerce\Landing\Schema;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\NativeTransaction;

/**
 * Exercises the production producer and verifies the existing mail consumer before rollback.
 *
 * @coversNothing
 */
final class LandingInquiryMailTest extends IntegrationTestCase {
	/** A REST success with an unclassified, undeliverable mail job is a regression. */
	public function test_stored_inquiry_owns_an_authorized_internal_job(): void {
		global $wpdb;
		Schema::ensure_tables();
		$outer = new NativeTransaction();
		try {
			$stored = ( new InquiryEndpoint() )->persist(
				InquiryEndpoint::fields(
					array(
						'surface'     => 'de',
						'source_slot' => 'side_card',
						'work_email'  => 'proof@example.invalid',
						'gdpr'        => true,
						'gclid'       => 'click_Proof',
					)
				),
				null
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The real Outbox uses the subject as the stored native job title.
			$id  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s", JobStore::POST_TYPE, '%' . $wpdb->esc_like( $stored['reference'] ) . '%' ) );
			$job = ( new JobStore() )->load( $id );
			self::assertNotNull( $job );
			$mail = $job['message'];
			self::assertSame( $stored['id'], $mail->origin['record'] );
			self::assertTrue( $mail->is_internal() );
			self::assertFalse( $mail->critical );
			self::assertStringContainsString( 'click_Proof', $mail->body );
			self::assertTrue( SendAuthorization::allows( $mail, $id ) );
		} finally {
			$outer->rollback();
		}
	}
}
