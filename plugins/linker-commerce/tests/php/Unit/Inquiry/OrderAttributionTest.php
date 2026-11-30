<?php
/**
 * Public inquiry attribution at the statistics consent boundary.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Inquiry;

use Linker\Commerce\Inquiry\OrderAttribution;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WP_Mock;

/**
 * Campaign values on a new public inquiry.
 *
 * @covers \Linker\Commerce\Inquiry\OrderAttribution
 */
final class OrderAttributionTest extends TestCase {

	/** A stale allow from the WP bridge cannot override a withdrawn CookieYes choice. */
	public function test_withdrawal_ignores_posted_campaign_and_tracking_cookies(): void {
		$_COOKIE['cookieyes-consent']              = 'consent:yes,analytics:no';
		$_COOKIE['wp_consent_statistics']          = 'allow';
		$_COOKIE['sbjs_current']                   = 'typ=utm|||src=linkedin';
		$_POST['wc_order_attribution_source_type'] = 'utm';
		$_POST['wc_order_attribution_utm_source']  = 'linkedin';
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_has_consent', array( 'return' => true ) );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_meta_data' )->andReturn( array( (object) array( 'key' => '_wc_order_attribution_source_type' ), (object) array( 'key' => '_linker_inquiry_source' ) ) );
		$order->expects( 'delete_meta_data' )->with( '_wc_order_attribution_source_type' );
		$order->expects( 'update_meta_data' )->with( '_linker_attribution_consent_tier', 'session_transient_only' );
		try {
			OrderAttribution::apply_to_order( $order );
			$this->assertFalse( OrderAttribution::tracking_allowed() );
		} finally {
			unset( $_COOKIE['cookieyes-consent'], $_COOKIE['wp_consent_statistics'], $_COOKIE['sbjs_current'], $_POST['wc_order_attribution_source_type'], $_POST['wc_order_attribution_utm_source'] );
		}
	}

	/** Browser form fields take precedence over an older campaign in the same browser. */
	public function test_form_source_and_public_paths_without_private_query_values(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the isolated test request.
		$post    = $_POST;
		$cookies = $_COOKIE;
		try {
			$_COOKIE = array(
				'wp_consent_statistics' => 'allow',
				'lk_attr_consent'       => OrderAttribution::CONSENT_VERSION,
				'sbjs_current'          => 'typ=referral|||src=old',
			);
			$_POST   = array(
				'wc_order_attribution_utm_source'    => 'linkedin',
				'wc_order_attribution_utm_medium'    => 'social',
				'wc_order_attribution_utm_campaign'  => 'ci_case_01',
				'wc_order_attribution_session_entry' => 'https://example.org/my-account/lost-password/?key=private&login=private',
				'wc_order_attribution_referrer'      => 'https://example.org/?s=private#private',
				'wc_order_attribution_other'         => 'unused',
			);
			$meta    = $this->recorded();
			$this->assertSame( 'utm', $meta['source_type'] );
			$this->assertSame( 'linkedin', $meta['utm_source'] );
			$this->assertSame( 'social', $meta['utm_medium'] );
			$this->assertSame( 'ci_case_01', $meta['utm_campaign'] );
			$this->assertSame( 'https://example.org/my-account/lost-password/', $meta['session_entry'] );
			$this->assertSame( 'https://example.org/', $meta['referrer'] );
			$this->assertArrayNotHasKey( 'other', $meta );
		} finally {
			$_POST   = $post;
			$_COOKIE = $cookies;
		}
	}

	/** The CookieYes choice and first-party Sourcebuster cookies accompany Genie JSON requests. */
	public function test_genie_uses_the_current_first_party_campaign_and_session(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the isolated test request.
		$post    = $_POST;
		$cookies = $_COOKIE;
		try {
			$_POST   = array();
			$_COOKIE = array(
				'cookieyes-consent' => 'consent:yes,action:yes,analytics:yes',
				'lk_attr_consent'   => OrderAttribution::CONSENT_VERSION,
				'sbjs_current'      => 'typ=utm|||src=linkedin|||mdm=social|||cmp=ci_case_01|||cnt=(none)',
				'sbjs_current_add'  => 'ep=https://example.org/about/?utm_source=linkedin|||rf=https://www.linkedin.com/feed/',
				'sbjs_session'      => 'pgs=2',
				'sbjs_udata'        => 'vst=1',
			);
			$meta    = $this->recorded();
			$this->assertSame( 'utm', $meta['source_type'] );
			$this->assertSame( 'linkedin', $meta['utm_source'] );
			$this->assertSame( 'social', $meta['utm_medium'] );
			$this->assertSame( '2', $meta['session_pages'] );
			$this->assertSame( '1', $meta['session_count'] );
			$this->assertSame( 'https://example.org/about/', $meta['session_entry'] );
			$this->assertSame( 'https://www.linkedin.com/feed/', $meta['referrer'] );
			$this->assertArrayNotHasKey( 'utm_content', $meta );
			$_COOKIE['wp_consent_statistics'] = 'deny';
			$this->assertTrue( OrderAttribution::tracking_allowed() );
			unset( $_COOKIE['cookieyes-consent'] );
			$this->assertFalse( OrderAttribution::tracking_allowed() );
		} finally {
			$_POST   = $post;
			$_COOKIE = $cookies;
		}
	}

	/** A legacy allow or older purpose receipt cannot authorize the 180-day source. */
	public function test_previous_analytics_choice_cannot_authorize_first_touch(): void {
		$cookies = $_COOKIE;
		try {
			WP_Mock::passthruFunction( 'wp_unslash' );
			$_COOKIE = array(
				'cookieyes-consent'     => 'action:yes,consent:yes,analytics:yes',
				'wp_consent_statistics' => 'allow',
			);
			$this->assertFalse( OrderAttribution::tracking_allowed() );
			$_COOKIE['lk_attr_consent'] = '0';
			$this->assertFalse( OrderAttribution::tracking_allowed() );
			$_COOKIE['lk_attr_consent'] = OrderAttribution::CONSENT_VERSION;
			$this->assertTrue( OrderAttribution::tracking_allowed() );
			$_COOKIE['cookieyes-consent'] = 'action:,consent:yes,analytics:yes';
			$this->assertFalse( OrderAttribution::tracking_allowed() );
		} finally {
			$_COOKIE = $cookies;
		}
	}

	/** Unconsented submissions keep a coarse origin and clean landing path. */
	public function test_transient_source_and_optional_answer(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the isolated test request.
		$prior   = $_POST;
		$cookies = $_COOKIE;
		try {
			$_COOKIE = array(
				'cookieyes-consent' => 'consent:yes,analytics:no',
				'lk_ft'             => '{"s":"google"}',
			);
			$_POST   = array(
				'linker_attr_first_referrer'    => 'https://www.perplexity.ai/private-question?token=secret',
				'linker_attr_first_landing_url' => '/contact/?claim=private',
				'linker_attr_first_ts'          => '2026-11-29T01:23:45Z',
				'linker_attr_last_referrer'     => 'https://person%40example.com/secret',
				'linker_attr_last_landing_url'  => 'https://elsewhere.test/private',
				'linker_attr_last_utm_source'   => 'name@example.com',
				'heard_from'                    => 'ai_search',
			);
			$meta    = $this->recorded();
			$this->assertSame( 'perplexity', $meta['_linker_first_source'] );
			$this->assertSame( 'https://www.perplexity.ai/', $meta['_linker_first_referrer'] );
			$this->assertSame( '/contact/', $meta['_linker_first_landing_url'] );
			$this->assertSame( OrderAttribution::HEARD_FROM_OPTIONS['ai_search'], $meta['_linker_heard_from'] );
			$this->assertSame( 'session_transient_only', $meta['_linker_attribution_consent_tier'] );
			foreach ( array( 'first_ts', 'last_utm_source', 'last_landing_url', 'last_referrer' ) as $key ) {
				$this->assertArrayNotHasKey( '_linker_' . $key, $meta );
			}
		} finally {
			$_POST   = $prior;
			$_COOKIE = $cookies;
		}
	}

	/** Consented callers with no form fields can recover the original visit. */
	public function test_first_touch_cookie_fallback_with_optional_answer_omitted(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the isolated test request.
		$prior   = $_POST;
		$cookies = $_COOKIE;
		try {
			$_POST   = array();
			$_COOKIE = array(
				'cookieyes-consent' => 'consent:yes,action:yes,analytics:yes,advertisement:no',
				'lk_attr_consent'   => OrderAttribution::CONSENT_VERSION,
				'lk_ft'             => '{"s":"chatgpt","u":"openai","l":"/about/","t":"2026-11-29T01:23:45Z"}',
			);
			$meta    = $this->recorded();
			$this->assertSame( 'chatgpt', $meta['_linker_first_source'] );
			$this->assertSame( 'openai', $meta['_linker_first_utm_source'] );
			$this->assertSame( '2026-11-29T01:23:45Z', $meta['_linker_first_ts'] );
			$this->assertSame( 'analytics_consented', $meta['_linker_attribution_consent_tier'] );
			$this->assertArrayNotHasKey( '_linker_heard_from', $meta );
		} finally {
			$_POST   = $prior;
			$_COOKIE = $cookies;
		}
	}

	/**
	 * Map the referrer on the first touch and the campaign on the last touch.
	 *
	 * @dataProvider social_sources
	 * @param string $host    Referring host.
	 * @param string $token   Campaign source.
	 * @param string $channel Expected source.
	 */
	public function test_social_touchpoints( string $host, string $token, string $channel ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the isolated test request.
		$prior = $_POST;
		try {
			$_POST = array(
				'linker_attr_first_referrer'   => '' === $host ? '' : 'https://' . $host . '/',
				'linker_attr_first_utm_source' => '' === $host ? $token : '',
				'linker_attr_last_utm_source'  => $token,
			);
			$meta  = $this->recorded();
			$this->assertSame( $channel, $meta['_linker_first_source'] );
			$this->assertSame( $channel, $meta['_linker_last_source'] );
		} finally {
			$_POST = $prior;
		}
	}

	/**
	 * Referrers, short links and exact campaign aliases.
	 *
	 * @return array<int,array{string,string,string}>
	 */
	public static function social_sources(): array {
		return array(
			array( 'lnkd.in', 'li', 'linkedin' ),
			array( 'youtu.be', 'yt', 'youtube' ),
			array( 'm.facebook.com', 'fb', 'facebook' ),
			array( 't.co', 'twitter', 'x' ),
			array( 'instagram.com', 'ig', 'instagram' ),
			array( 'www.tiktok.com', 'tiktok', 'tiktok' ),
			array( 'www.reddit.com', 'reddit', 'reddit' ),
			array( '', 'mplix', 'utm' ),
		);
	}

	/**
	 * Observe what a new Woo inquiry receives.
	 *
	 * @return array<string,string>
	 */
	private function recorded(): array {
		$meta = array();
		WP_Mock::userFunction(
			'wp_has_consent',
			array(
				'args'   => array( 'statistics' ),
				'return' => true,
			)
		);
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::passthruFunction( 'esc_url_raw' );
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( $url, $component = -1 ) => parse_url( $url, $component ) ) );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://de-linker.com' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn ( $url ) => rtrim( $url, '/' ) . '/' );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_meta_data' )->andReturn( array() );
		$order->allows( 'update_meta_data' )->andReturnUsing(
			static function ( $key, $value ) use ( &$meta ): void {
				$meta[ str_starts_with( $key, '_wc_order_attribution_' ) ? substr( $key, strlen( '_wc_order_attribution_' ) ) : $key ] = $value;
			}
		);
		OrderAttribution::apply_to_order( $order );
		return $meta;
	}
}
