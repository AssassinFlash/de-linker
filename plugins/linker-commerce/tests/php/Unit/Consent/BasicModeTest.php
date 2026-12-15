<?php
/**
 * Tests the Site Kit gaps without replacing either plugin's consent engine.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Consent;

use Linker\Commerce\Consent\BasicMode;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;

/**
 * Exercises the consent boundaries in the Site Kit adapter.
 *
 * @covers \Linker\Commerce\Consent\BasicMode
 */
final class BasicModeTest extends TestCase {

	/** The banner keeps other images and its local close labels intact. */
	public function test_banner_close_alt_populates_localized_close_label(): void {
		$consent = new BasicMode();
		$src     = 'https://de-linker.com/wp-content/plugins/cookie-law-info/lite/frontend/images/close.svg';
		$other   = '<img src="/logo.svg" alt=""><img src="' . $src . '" alt="Dismiss">';
		$input   = array(
			'en' => array( 'html' => '<img src="' . $src . '" alt="">' . $other ),
			'de' => array(
				'html'   => "<img alt='' src='{$src}' />",
				'styles' => 'img { width: 12px; }',
			),
		);

		$expect               = $input;
		$expect['en']['html'] = '<img src="' . $src . '" alt="Close" width="16" height="16"><img src="/logo.svg" alt=""><img src="' . $src . '" alt="Dismiss" width="16" height="16">';
		$expect['de']['html'] = '<img alt="Schließen" src="' . $src . '" width="16" height="16" />';
		$this->assertSame( $expect, $consent->banner_close_alt( $input ) );
		$this->assertSame( false, $consent->banner_close_alt( false ) );
	}

	/** The vendor hook prints only the enabled project identifier into the cacheable page. */
	public function test_clarity_tag_is_deferred_to_the_consent_choice(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'seopress_google_analytics_option_name', array() )->andReturn(
			array( 'seopress_google_analytics_clarity_project_id' => 'test123' )
		);
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( static fn ( mixed $value, int $flags ): string => (string) json_encode( $value, $flags ) );
		$this->assertSame( 'window.linkerClarityProject = "test123";', ( new BasicMode() )->clarity_project() );
	}

	/** A refused or unanswered submission never creates a measurement session. */
	public function test_no_conversion_is_remembered_without_statistics(): void {
		$_COOKIE['cookieyes-consent'] = 'analytics:no,advertisement:yes';
		try {
			WP_Mock::passthruFunction( 'wp_unslash' );
			WP_Mock::userFunction( 'WC', array( 'times' => 0 ) );
			BasicMode::remember_conversion( 'generate_lead', array( 'lead_surface' => 'contact' ) );
			$this->assertConditionsMet();
		} finally {
			unset( $_COOKIE['cookieyes-consent'] );
		}
	}

	/**
	 * Reloading a signup confirmation consumes no second event or opt-out exception.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_consented_registration_is_carried_across_one_redirect(): void {
		$_COOKIE['cookieyes-consent'] = 'analytics:yes,advertisement:no';
		try {
			WP_Mock::passthruFunction( 'wp_unslash' );
			WP_Mock::userFunction( 'wp_json_encode', array( 'return' => 'json_encode' ) );
			$session      = Mockery::mock( \WC_Session_Handler::class );
			$woo          = Mockery::mock( \WooCommerce::class );
			$woo->session = $session;
			$woo->expects( 'initialize_session' )->once();
			WP_Mock::userFunction( 'WC' )->andReturn( $woo );
			$dimensions = array(
				'business_type' => 'epc',
				'country'       => 'DE',
			);
			$event      = array(
				'name'   => 'sign_up',
				'params' => $dimensions,
			);
			$session->expects( 'set' )->with( 'linker_analytics_conversion', $event );
			$session->expects( 'set_customer_session_cookie' )->with( true );
			BasicMode::remember_conversion( 'sign_up', $dimensions );

			$session->expects( 'get' )->twice()->with( 'linker_analytics_conversion' )->andReturn( $event, null );
			$session->expects( 'set' )->once()->with( 'linker_analytics_conversion', null );
			WP_Mock::expectFilterAdded( 'googlesitekit_analytics_tracking_disabled', '__return_false' );
			( new BasicMode() )->read_conversion();
			( new BasicMode() )->read_conversion();
			$this->assertConditionsMet();
		} finally {
			unset( $_COOKIE['cookieyes-consent'] );
		}
	}

	/** Region-scoped defaults are unsafe for a worldwide opt-in banner. */
	public function test_first_visit_has_denied_defaults_without_a_region(): void {
		$defaults = ( new BasicMode() )->deny_everywhere(
			array(
				'region'            => array( 'DE' ),
				'analytics_storage' => 'granted',
				'wait_for_update'   => 500,
			)
		);
		$this->assertArrayNotHasKey( 'region', $defaults );
		foreach ( array( 'analytics_storage', 'ad_storage', 'ad_user_data', 'ad_personalization' ) as $key ) {
			$this->assertSame( 'denied', $defaults[ $key ] );
		}
		$this->assertSame( 500, $defaults['wait_for_update'] );
		$this->assertTrue( $defaults['url_passthrough'] );
		$this->assertTrue( $defaults['ads_data_redaction'] );
	}

	/** Search click measurement never maps the personalization signal. */
	public function test_marketing_only_maps_search_attribution(): void {
		$this->assertSame(
			array(
				'statistics' => array( 'analytics_storage' ),
				'marketing'  => array( 'ad_storage', 'ad_user_data' ),
				'functional' => array( 'security_storage' ),
			),
			( new BasicMode() )->without_personalized_ads(
				array(
					'statistics' => array( 'analytics_storage' ),
					'marketing'  => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
					'functional' => array( 'security_storage' ),
				)
			)
		);
	}

	/** The old visit-source checkbox cannot supply consent to the new purpose. */
	public function test_attribution_requires_both_choices_and_the_current_disclosure(): void {
		WP_Mock::passthruFunction( 'wp_unslash' );
		try {
			$_COOKIE['cookieyes-consent'] = 'analytics:yes,advertisement:yes';
			unset( $_COOKIE['lk_ads_consent'] );
			$this->assertTrue( BasicMode::ads_allowed() );
			$this->assertFalse( BasicMode::ads_attribution_allowed() );
			$_COOKIE['lk_ads_consent'] = '1';
			$this->assertTrue( BasicMode::ads_attribution_allowed() );
			foreach ( array( 'analytics:no', 'advertisement:no', 'consent:no' ) as $refusal ) {
				$_COOKIE['cookieyes-consent'] = 'analytics:yes,advertisement:yes,' . $refusal;
				$this->assertFalse( BasicMode::ads_attribution_allowed() );
			}
			$_COOKIE['cookieyes-consent'] = 'advertisement:yes,consent:no';
			$this->assertFalse( BasicMode::ads_allowed() );
		} finally {
			unset( $_COOKIE['cookieyes-consent'], $_COOKIE['lk_ads_consent'] );
		}
	}

	/**
	 * The known handle is parser-inert until CookieYes releases it after consent.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_google_gtagjs_is_held_before_consent(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- CookieYes defines CLI_VERSION.
		define( 'CLI_VERSION', '3.5.7' );

		$held = ( new BasicMode() )->hold_google_tag( $this->google_tag( 'google_gtagjs' ), 'google_gtagjs' );

		$this->assertStringContainsString( 'type="text/plain"', $held );
		$this->assertStringContainsString( 'data-cookieyes="cookieyes-analytics"', $held );
		$this->assertStringContainsString( 'googletagmanager.com/gtag/js', $held );
	}

	/**
	 * A Site Kit rename still cannot start a request; the fallback is logged.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_renamed_google_handle_is_held_and_reported(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- CookieYes defines CLI_VERSION.
		define( 'CLI_VERSION', '3.5.7' );
		$this->expect_warning( static fn ( string $message ): bool => str_contains( $message, 'gtag-renamed' ) && str_contains( $message, 'google_gtagjs' ) );

		$held = ( new BasicMode() )->hold_google_tag( $this->google_tag( 'gtag-renamed' ), 'gtag-renamed' );

		$this->assertStringContainsString( 'type="text/plain"', $held );
		$this->assertStringContainsString( 'data-cookieyes="cookieyes-analytics"', $held );
	}

	/**
	 * An unrelated script is not the measurement tag.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_another_handle_is_left_alone(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- CookieYes defines CLI_VERSION.
		define( 'CLI_VERSION', '3.5.7' );
		$tag = '<script src="https://de-linker.com/theme.js" id="theme-js"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- markup under test, not a page enqueue.

		$this->assertSame( $tag, ( new BasicMode() )->hold_google_tag( $tag, 'theme' ) );
	}

	/**
	 * CookieYes inactive means nothing can release a held tag, so the tag is
	 * unchanged and the gap is logged. Deploy verify then fails closed.
	 */
	public function test_inactive_cookieyes_does_not_hold_and_alerts(): void {
		$this->assertFalse( defined( 'CLI_VERSION' ) );
		$this->expect_warning( static fn ( string $message ): bool => str_contains( $message, 'CLI_VERSION' ) );
		$tag = $this->google_tag( 'google_gtagjs' );

		$this->assertSame( $tag, ( new BasicMode() )->hold_google_tag( $tag, 'google_gtagjs' ) );
	}

	/**
	 * Cloudflare RUM in SEOPress custom tracking is held until CookieYes releases it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seopress_custom_tracking_holds_cloudflare_rum_before_consent(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- CookieYes defines CLI_VERSION.
		define( 'CLI_VERSION', '3.5.7' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- markup under test, not a page enqueue.
		$rum   = '<script type=\'module\' src=\'https://static.cloudflareinsights.com/beacon.min.js\' data-cf-beacon=\'{"token": "abc"}\'></script>';
		$input = array(
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- markup under test, not a page enqueue.
			'seopress_google_analytics_other_tracking'     => '<script src="https://example.com/other.js"></script>',
			'seopress_google_analytics_other_tracking_body' => '',
			'seopress_google_analytics_other_tracking_footer' => $rum,
			'seopress_google_analytics_clarity_project_id' => 'test123',
		);

		$output = ( new BasicMode() )->hold_seopress_custom_tracking( $input );

		$this->assertSame( $input['seopress_google_analytics_other_tracking'], $output['seopress_google_analytics_other_tracking'] );
		$this->assertSame( '', $output['seopress_google_analytics_other_tracking_body'] );
		$this->assertSame( 'test123', $output['seopress_google_analytics_clarity_project_id'] );
		$this->assertStringContainsString( 'type="text/plain"', $output['seopress_google_analytics_other_tracking_footer'] );
		$this->assertStringNotContainsString( "type='module'", $output['seopress_google_analytics_other_tracking_footer'] );
		$this->assertStringContainsString( 'data-cookieyes="cookieyes-analytics"', $output['seopress_google_analytics_other_tracking_footer'] );
		$this->assertStringContainsString( 'https://static.cloudflareinsights.com/beacon.min.js', $output['seopress_google_analytics_other_tracking_footer'] );
		$this->assertStringContainsString( 'data-cf-beacon', $output['seopress_google_analytics_other_tracking_footer'] );
	}

	/**
	 * SEOPress settings screens in wp-admin keep their stored script markup intact.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seopress_custom_tracking_is_untouched_in_admin(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- CookieYes defines CLI_VERSION.
		define( 'CLI_VERSION', '3.5.7' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		$input = array(
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- markup under test, not a page enqueue.
			'seopress_google_analytics_other_tracking_footer' => '<script type=\'module\' src=\'https://static.cloudflareinsights.com/beacon.min.js\' data-cf-beacon=\'{"token": "abc"}\'></script>',
			'seopress_google_analytics_clarity_project_id' => 'test123',
		);

		$this->assertSame( $input, ( new BasicMode() )->hold_seopress_custom_tracking( $input ) );
	}

	/**
	 * Expects one WooCommerce warning whose text identifies the gap.
	 *
	 * @param \Closure $matches Selects the warning text.
	 */
	private function expect_warning( \Closure $matches ): void {
		$logger = Mockery::mock();
		$logger->expects( 'warning' )->once()->with(
			Mockery::on( $matches ),
			array( 'source' => BasicMode::LOG_SOURCE )
		);
		WP_Mock::userFunction( 'wc_get_logger', array( 'return' => $logger ) );
	}

	/**
	 * A Site Kit tag for one handle.
	 *
	 * @param string $handle Script handle.
	 */
	private function google_tag( string $handle ): string {
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- markup under test, not a page enqueue.
		return '<script src="https://www.googletagmanager.com/gtag/js?id=G-TEST" id="' . $handle . '-js"></script>';
	}
}
