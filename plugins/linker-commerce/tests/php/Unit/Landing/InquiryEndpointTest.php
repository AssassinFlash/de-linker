<?php
/**
 * Tests the landing page's inquiry boundary.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Landing;

use Linker\Commerce\Landing\InquiryEndpoint;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;
use WP_REST_Request;
use ZipArchive;

/** Visitor-controlled intake fields and upload types.
 *
 * @covers \Linker\Commerce\Landing\InquiryEndpoint
 */
final class InquiryEndpointTest extends TestCase {
	/** Use the WP primitives called by the standalone inquiry. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'sanitize_text_field' )->andReturnUsing( 'trim' );
		WP_Mock::userFunction( 'sanitize_textarea_field' )->andReturnUsing( 'trim' );
		WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing( 'stripslashes' );
		WP_Mock::userFunction( 'is_email' )->andReturnUsing( static fn( $email ) => filter_var( $email, FILTER_VALIDATE_EMAIL ) );
	}

	/** Only deliberate current-purpose consent flags are recorded. */
	public function test_quick_contact_records_consents_and_exact_first_party_tags(): void {
		$cookies = $_COOKIE;
		try {
			$_COOKIE['cookieyes-consent'] = 'consent:yes,action:yes,analytics:yes,advertisement:yes';
			unset( $_COOKIE['lk_ads_consent'] );
			$fields = array(
				'surface'             => 'de',
				'source_slot'         => 'exit_modal',
				'gdpr'                => '1',
				'work_email'          => 'engineer@example.com',
				'gclid'               => 'A-1',
				'utm_campaign'        => 'Köln Süd',
				'landing_path'        => '/ignored/?q=personal',
				'analytics_consented' => '0',
				'ads_consented'       => '1',
			);
			$row    = InquiryEndpoint::fields( $fields );
			self::assertSame( 'engineer [Quick Popup Intake]', $row['name_company'] );
			self::assertSame( '/de/gewerbespeicher-systeme/', $row['landing_path'] );
			self::assertSame( '/commercial-energy-storage/', InquiryEndpoint::fields( array( 'surface' => 'en' ) + $fields )['landing_path'] );
			self::assertSame( 'A-1', $row['gclid'] );
			self::assertSame( 'Köln Süd', $row['utm_campaign'] );
			self::assertSame( 1, $row['analytics_consented'] );
			self::assertSame( 0, $row['ads_consented'] );
			$_COOKIE['lk_ads_consent'] = '1';
			self::assertSame( 1, InquiryEndpoint::fields( $fields )['ads_consented'] );
			$_COOKIE['cookieyes-consent'] .= ',analytics:no';
			$row                           = InquiryEndpoint::fields( $fields );
			self::assertSame( 0, $row['analytics_consented'] );
			self::assertSame( 0, $row['ads_consented'] );
			self::assertSame( 'A-1', $row['gclid'] );
		} finally {
			$_COOKIE = $cookies;
		}
	}

	/** Invalid requests have no database or mail side effects. */
	public function test_invalid_submission_rejected_at_rest_boundary(): void {
		$endpoint = new InquiryEndpoint();
		$foreign  = new WP_REST_Request();
		$foreign->set_header( 'origin', 'https://foreign.test' );
		self::assertSame( 403, $endpoint->submit( $foreign )->get_status() );
		$valid = array(
			'surface'      => 'en',
			'source_slot'  => 'desk_form',
			'gdpr'         => true,
			'work_email'   => 'a@example.com',
			'name_company' => 'Engineering',
		);
		foreach ( array( array( 'website' => 'filled' ), array( 'gdpr' => false ), array( 'work_email' => 'broken' ), array( 'name_company' => '' ), array( 'source_slot' => 'unknown' ), array( 'work_email' => array() ) ) as $change ) {
			$request = Mockery::mock( WP_REST_Request::class )->makePartial();
			$request->set_header( 'origin', 'http://linker.test' );
			$request->expects( 'is_json_content_type' )->andReturn( true );
			$request->expects( 'get_json_params' )->andReturn( $change + $valid );
			$outcome = $endpoint->submit( $request );
			self::assertSame( 422, $outcome->get_status() );
			self::assertSame( 'invalid_input', $outcome->get_data()['code'] );
			self::assertArrayNotHasKey( 'Set-Cookie', $outcome->get_headers() );
		}
	}

	/** A caller cannot skip the challenge with a probe header or a posted flag. */
	public function test_anonymous_post_requires_lp_verification(): void {
		$this->plain_text();
		$request = Mockery::mock( WP_REST_Request::class )->makePartial();
		$request->set_header( 'origin', 'http://linker.test' );
		$request->set_header( 'x-linker-probe', '1' );
		$request->expects( 'is_json_content_type' )->andReturn( true );
		$request->expects( 'get_json_params' )->andReturn(
			array(
				'surface'     => 'de',
				'source_slot' => 'side_card',
				'gdpr'        => true,
				'work_email'  => 'epc@example.com',
				'logged_in'   => true,
				'dry_run'     => true,
			)
		);
		$outcome = ( new InquiryEndpoint() )->submit( $request );
		self::assertSame( 400, $outcome->get_status() );
		self::assertSame( 'linker_admission_proof', $outcome->get_data()['code'] );
		self::assertArrayNotHasKey( 'Set-Cookie', $outcome->get_headers() );
	}

	/** The hourly flood limit remains in force even for a signed-in account. */
	public function test_source_quota_uses_only_an_expiring_digest(): void {
		$request = Mockery::mock( WP_REST_Request::class )->makePartial();
		$request->set_header( 'origin', 'http://linker.test' );
		$request->expects( 'is_json_content_type' )->andReturn( false );
		$request->expects( 'get_body_params' )->andReturn(
			array(
				'surface'               => 'de',
				'source_slot'           => 'drawer_form',
				'gdpr'                  => '1',
				'name_company'          => 'EPC',
				'work_email'            => 'epc@example.com',
				'cf-turnstile-response' => 'valid-proof',
			)
		);
		$request->expects( 'get_file_params' )->andReturn( array() );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( true );
		WP_Mock::userFunction( 'wp_get_environment_type' )->andReturn( 'local' );
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		WP_Mock::userFunction( 'wp_remote_post' )->once()->andReturn( array() );
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code' )->andReturn( 200 );
		WP_Mock::userFunction( 'wp_remote_retrieve_body' )->andReturn( '{"success":true,"action":"lp_inquiry","hostname":"linker.test"}' );
		WP_Mock::userFunction( 'wp_salt' )->with( 'nonce' )->andReturn( 'test-salt' );
		WP_Mock::userFunction( 'get_transient' )->with( 'linker_lp_' . hash_hmac( 'sha256', '192.0.2.1', 'test-salt' ) )->once()->andReturn( array_fill( 0, 30, time() - 1800 ) );
		$db         = Mockery::mock( \stdClass::class );
		$db->prefix = 'wp_';
		$db->allows( 'prepare' )->andReturn( 'mutex' );
		$db->expects( 'get_var' )->twice()->andReturn( '1' );
		$previous = $GLOBALS['wpdb'] ?? null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Restore the previous process fixture after exercising the native source boundary.
		$peer                   = $_SERVER['REMOTE_ADDR'] ?? null;
		$GLOBALS['wpdb']        = $db;
		$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
		$settings               = array(
			'LINKER_TURNSTILE_SITE_KEY'   => 'local-site',
			'LINKER_TURNSTILE_SECRET_KEY' => 'local-secret',
			'LINKER_TURNSTILE_HOSTNAME'   => 'linker.test',
		);
		$original               = array();
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restore local verification fixtures in finally.
		try {
			foreach ( $settings as $name => $value ) {
				$original[ $name ] = getenv( $name );
				putenv( $name . '=' . $value );
			}
			self::assertSame( 429, ( new InquiryEndpoint() )->submit( $request )->get_status() );
		} finally {
			foreach ( $original as $name => $value ) {
				putenv( false === $value ? $name : $name . '=' . $value );
			}
			// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
			$GLOBALS['wpdb'] = $previous;
			if ( null === $peer ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $peer;
			}
		}
	}

	/** A renamed file or generic zip is never treated as a blueprint. */
	public function test_attachment_identification_looks_inside_the_file(): void {
		$file = (string) tempnam( sys_get_temp_dir(), 'linker-lp-mime-' );
		try {
			file_put_contents( $file, "time,power\n08:00,45\n" );
			self::assertTrue( InquiryEndpoint::matches_file( 'curve.csv', $file ) );
			self::assertFalse( InquiryEndpoint::matches_file( 'curve.pdf', $file ) );
			self::assertFalse( InquiryEndpoint::matches_file( 'curve.php', $file ) );
			file_put_contents( $file, "<html><script>x</script>,\n</html>" );
			self::assertFalse( InquiryEndpoint::matches_file( 'curve.csv', $file ) );
			file_put_contents( $file, "0\nSECTION\n2\nHEADER\n0\nENDSEC\n0\nEOF\n" );
			self::assertTrue( InquiryEndpoint::matches_file( 'plan.dxf', $file ) );
			file_put_contents( $file, "%PDF-1.4\n1 0 obj\nendobj\n%%EOF\n" );
			self::assertTrue( InquiryEndpoint::matches_file( 'plan.pdf', $file ) );
			$zip = new ZipArchive();
			self::assertTrue( $zip->open( $file, ZipArchive::OVERWRITE ) );
			$zip->addFromString( 'data.txt', 'not a spreadsheet' );
			$zip->close();
			self::assertFalse( InquiryEndpoint::matches_file( 'curve.xlsx', $file ) );
			self::assertTrue( $zip->open( $file ) );
			$zip->addFromString( '[Content_Types].xml', '<Types><Override ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml" /></Types>' );
			$zip->addFromString( 'xl/workbook.xml', '<workbook/>' );
			$zip->close();
			self::assertTrue( InquiryEndpoint::matches_file( 'curve.xlsx', $file ) );
		} finally {
			unlink( $file );
		}
	}
}
