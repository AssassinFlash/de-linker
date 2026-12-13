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
use Linker\Commerce\Mail\Outbox;

/**
 * Exercises the production producer and verifies the existing mail consumer before rollback.
 *
 * @coversNothing
 */
final class LandingInquiryMailTest extends IntegrationTestCase {
	/** A committed receipt must not wait for the first transport attempt. */
	public function test_committed_inquiry_waits_for_its_one_original_background_job(): void {
		global $wpdb;
		Schema::ensure_tables();
		$marker = self::newest_mail_job();
		$sends  = did_action( 'wp_mail_succeeded' );
		$row    = InquiryEndpoint::fields(
			array(
				'surface'      => 'de',
				'source_slot'  => 'desk_form',
				'work_email'   => self::TESTER,
				'name_company' => 'Local test',
				'gdpr'         => true,
			)
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Restore this one synthetic committed lead and its day bucket.
		$bucket = array(
			'stat_date'     => Schema::day(),
			'surface'       => 'de',
			'click_kind'    => 'direct',
			'traffic_class' => 'human',
		);
		$count  = static fn () => $wpdb->get_var( $wpdb->prepare( "SELECT inquiries FROM %i WHERE stat_date = %s AND surface = 'de' AND click_kind = 'direct' AND traffic_class = 'human'", $wpdb->prefix . 'linker_lp_daily_stats', $bucket['stat_date'] ) );
		$before = $count();
		$stored = ( new InquiryEndpoint() )->persist( $row, null );
		$this->later(
			static function () use ( $wpdb, $stored, $bucket, $before ): void {
				$wpdb->delete( $wpdb->prefix . 'linker_lp_inquiries', array( 'id' => $stored['id'] ) );
				if ( null === $before ) {
					$wpdb->delete( $wpdb->prefix . 'linker_lp_daily_stats', $bucket );
				} else {
					$wpdb->update( $wpdb->prefix . 'linker_lp_daily_stats', array( 'inquiries' => $before ), $bucket );
				}
			}
		);
		// phpcs:enable
		self::assertSame( (int) $before + 1, (int) $count() );
		self::assertSame( $sends, did_action( 'wp_mail_succeeded' ) );
		$jobs = self::mail_jobs_after( $marker );
		self::assertCount( 1, $jobs );
		$id  = $jobs[0];
		$job = ( new JobStore() )->load( $id );
		self::assertNotNull( $job );
		self::assertSame( 0, $job['attempts'] );
		$pending = as_get_scheduled_actions(
			array(
				'hook'   => Outbox::HOOK,
				'group'  => Outbox::GROUP,
				'args'   => array( $id ),
				'status' => 'pending',
			),
			'ids'
		);
		self::assertCount( 1, $pending );
		\ActionScheduler_QueueRunner::instance()->process_action( (int) $pending[0], 'local LP notification test' );
		self::assertNull( ( new JobStore() )->load( $id ) );
		do_action( Outbox::HOOK, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound,WooCommerce.Commenting.CommentHooks.MissingHookComment -- Repeated wake for the original job.
		self::assertSame( $sends + 1, did_action( 'wp_mail_succeeded' ) );
		self::assertFalse( as_has_scheduled_action( Outbox::HOOK, array( $id ), Outbox::GROUP ) );
	}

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
			'surface'       => 'en',
			'source_slot'   => 'side_card',
			'work_email'    => 'proof@example.invalid',
			'request_id'    => bin2hex( random_bytes( 16 ) ),
			'receipt_token' => bin2hex( random_bytes( 16 ) ),
			'gdpr'          => '1',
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
			$job = self::newest_mail_job();
			self::assertSame( $response->get_data(), $endpoint->submit( $request )->get_data() );
			self::assertSame( $job, self::newest_mail_job() );
			self::assertCount( 6, get_transient( $key ) );
			$this->as_user( 1 );
			self::assertSame( 422, $endpoint->submit( $request )->get_status() );
			$this->as_user( 0 );
			$request->set_body_params( $input );
			self::assertSame( 400, $endpoint->submit( $request )->get_status() );
			foreach ( array(
				array( 'receipt_token' => bin2hex( random_bytes( 16 ) ) ),
				array( 'receipt_token' => null ),
				array( 'request_id' => array() ),
				array( 'request_id' => '1234' ),
				array( 'work_email' => 'other@example.invalid' ),
				array( 'notes' => 'Other project' ),
				array( 'source_slot' => 'exit_modal' ),
				array( 'surface' => 'de' ),
			) as $change ) {
				$request->set_body_params( $change + $input + array( 'cf-turnstile-response' => 'lp-proof' ) );
				$wrong = $endpoint->submit( $request );
				self::assertSame( 422, $wrong->get_status() );
				self::assertArrayNotHasKey( 'reference', $wrong->get_data() );
			}
			self::assertSame( $job, self::newest_mail_job() );
			self::assertCount( 6, get_transient( $key ) );
			$request->set_body_params( array( 'request_id' => bin2hex( random_bytes( 16 ) ) ) + $input + array( 'cf-turnstile-response' => 'lp-proof' ) );
			$new = $endpoint->submit( $request );
			self::assertSame( 200, $new->get_status() );
			self::assertNotSame( $response->get_data()['reference'], $new->get_data()['reference'] );
			self::assertGreaterThan( $job, self::newest_mail_job() );
			self::assertCount( 7, get_transient( $key ) );
			// A queue refusal cannot leave a receipt that falsely confirms the retry.
			$last_job = self::newest_mail_job();
			$refuse   = static fn ( $pre, $at, $hook ) => Outbox::HOOK === $hook ? 0 : $pre;
			$request->set_body_params( array( 'request_id' => bin2hex( random_bytes( 16 ) ) ) + $input + array( 'cf-turnstile-response' => 'lp-proof' ) );
			add_filter( 'pre_as_schedule_single_action', $refuse, 10, 3 );
			try {
				$failed = $endpoint->submit( $request );
				self::assertSame( 503, $failed->get_status() );
				self::assertArrayNotHasKey( 'reference', $failed->get_data() );
				self::assertSame( $last_job, self::newest_mail_job() );
			} finally {
				remove_filter( 'pre_as_schedule_single_action', $refuse, 10 );
			}
			$recovered = $endpoint->submit( $request );
			self::assertSame( 200, $recovered->get_status() );
			self::assertGreaterThan( $last_job, self::newest_mail_job() );
			set_transient( $key, array_fill( 0, 30, time() ), HOUR_IN_SECONDS );
			self::assertSame( $recovered->get_data(), $endpoint->submit( $request )->get_data() );
			$request->set_body_params( array( 'request_id' => bin2hex( random_bytes( 16 ) ) ) + $input + array( 'cf-turnstile-response' => 'lp-proof' ) );
			self::assertSame( 429, $endpoint->submit( $request )->get_status() );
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
