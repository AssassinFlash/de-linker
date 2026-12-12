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
	/** Valid proof from the desk remains usable after five colleagues submit from the same address. */
	public function test_anonymous_rest_boundary_verifies_action_before_reserving_capacity(): void {
		$this->as_user( 0 );
		Schema::ensure_tables();
		$settings = array(
			'LINKER_PUBLIC_PROTECTION_MODE' => 'enforce',
			'LINKER_TURNSTILE_SITE_KEY'     => '1x00000000000000000000AA',
			'LINKER_TURNSTILE_SECRET_KEY'   => '1x0000000000000000000000000000000AA',
			'LINKER_TURNSTILE_HOSTNAME'     => 'example.com',
		);
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Local test keys, restored after this test.
		foreach ( $settings as $name => $value ) {
			$prior = getenv( $name );
			$this->later(
				static function () use ( $name, $prior ): void {
					putenv( false === $prior ? $name : $name . '=' . $prior );
				}
			);
			putenv( $name . '=' . $value );
		}
		// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
		$seen = array();
		$http = static function ( $pre, $args, $url ) use ( &$seen ) {
			if ( 'https://challenges.cloudflare.com/turnstile/v0/siteverify' !== $url ) {
				return $pre;
			}
			$token  = $args['body']['response'];
			$seen[] = $token;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array(
						'success'  => true,
						'hostname' => 'example.com',
						'action'   => 'lp-proof' === $token ? 'lp_inquiry' : 'contact',
					)
				),
			);
		};
		add_filter( 'pre_http_request', $http, 10, 3 );
		$this->later(
			static function () use ( $http ): void {
				remove_filter( 'pre_http_request', $http, 10 );
			}
		);
		$key     = 'linker_lp_' . hash_hmac( 'sha256', '127.0.0.246', wp_salt( 'nonce' ) );
		$history = array_fill( 0, 5, time() );
		$old     = get_transient( $key );
		$this->later(
			static function () use ( $key, $old ): void {
				if ( false === $old ) {
					delete_transient( $key );
				} else {
					set_transient( $key, $old, HOUR_IN_SECONDS );
				}
			}
		);
		set_transient( $key, $history, HOUR_IN_SECONDS );
		$request = new \WP_REST_Request( 'POST', '/linker/v1/lp-inquiry' );
		$request->set_header( 'origin', home_url() );
		$input    = array(
			'surface'     => 'en',
			'source_slot' => 'side_card',
			'work_email'  => 'proof@example.invalid',
			'gdpr'        => '1',
		);
		$endpoint = new InquiryEndpoint();
		$outer    = new NativeTransaction();
		try {
			$this->as_user( 1 );
			self::assertTrue( is_user_logged_in() );
			$request->set_body_params( $input );
			self::assertSame( 400, $endpoint->submit( $request )->get_status() );
			self::assertSame( $history, get_transient( $key ) );
			$this->as_user( 0 );
			$request->set_body_params( $input + array( 'cf-turnstile-response' => 'wrong-action' ) );
			self::assertSame( 400, $endpoint->submit( $request )->get_status() );
			self::assertSame( $history, get_transient( $key ) );
			$request->set_body_params( $input + array( 'cf-turnstile-response' => 'lp-proof' ) );
			$response = $endpoint->submit( $request );
			self::assertSame( 200, $response->get_status() );
			self::assertTrue( $response->get_data()['ok'] );
			self::assertCount( 6, get_transient( $key ) );
			self::assertSame( array( 'wrong-action', 'lp-proof' ), $seen );
		} finally {
			$outer->rollback();
		}
	}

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
