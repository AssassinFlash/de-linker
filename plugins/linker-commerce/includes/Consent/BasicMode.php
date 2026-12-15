<?php
/**
 * Connects the native CMP blocker to Site Kit's Basic consent mode.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Consent;

use Linker\Commerce\Presentation\AssetVersion;

/**
 * Leaves the banner, preference storage and Woo attribution to their plugins.
 */
final class BasicMode {

	/** WooCommerce log source when the barrier cannot see the handle it knows. */
	public const LOG_SOURCE = 'linker-consent';

	/** Site Kit 1.189.0 prints the Google tag on this handle. */
	public const GOOGLE_HANDLE = 'google_gtagjs';

	/**
	 * One warning per request; deploy verify is what fails the batch.
	 *
	 * @var bool
	 */
	private bool $alerted = false;

	/** One conversion carried across its native form's success redirect. */
	private const FLASH = 'linker_analytics_conversion';

	/**
	 * Dispatch the consented conversion once on its redirected browser page.
	 *
	 * @var string
	 */
	private string $conversion_script = '';

	/** Registers the gaps verified against CookieYes 3.5.7 / Site Kit 1.189.0. */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'read_conversion' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_withdrawal' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'google_loader_purpose' ), 2 );
		add_filter( 'seopress_clarity_tracking_js', array( $this, 'clarity_project' ) );
		add_filter( 'wp_get_consent_type', array( $this, 'opt_in' ) );
		add_filter( 'script_loader_tag', array( $this, 'hold_google_tag' ), 30, 2 );
		add_filter( 'option_seopress_google_analytics_option_name', array( $this, 'hold_seopress_custom_tracking' ) );
		add_filter( 'googlesitekit_consent_defaults', array( $this, 'deny_everywhere' ) );
		add_filter( 'googlesitekit_consent_category_map', array( $this, 'without_personalized_ads' ) );
		add_filter( 'option_cky_banner_template', array( $this, 'banner_close_alt' ) );
	}

	/**
	 * Label the close icon in each language's stored CookieYes banner.
	 *
	 * @param mixed $templates CookieYes banner templates keyed by language.
	 */
	public function banner_close_alt( mixed $templates ): mixed {
		if ( ! is_array( $templates ) ) {
			return $templates;
		}

		foreach ( $templates as $lang => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['html'] ) || ! is_string( $entry['html'] ) ) {
				continue;
			}
			$label = str_starts_with( strtolower( (string) $lang ), 'de' ) ? 'Schließen' : 'Close';
			$tags  = new \WP_HTML_Tag_Processor( $entry['html'] );
			while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
				$src = $tags->get_attribute( 'src' );
				if ( ! is_string( $src ) ) {
					continue;
				}
				$src = strtolower( $src );
				if ( 'close.svg' !== $src && ! str_ends_with( $src, '/close.svg' ) ) {
					continue;
				}
				if ( '' === (string) $tags->get_attribute( 'alt' ) ) {
					$tags->set_attribute( 'alt', $label );
				}
				if ( null === $tags->get_attribute( 'width' ) ) {
					$tags->set_attribute( 'width', '16' );
				}
				if ( null === $tags->get_attribute( 'height' ) ) {
					$tags->set_attribute( 'height', '16' );
				}
			}
			$templates[ $lang ]['html'] = $tags->get_updated_html();
		}
		return $templates;
	}

	/** CookieYes's Site Kit branch skips its first empty choice event.
	 * Define opt-in on the server before Woo evaluates initial attribution.
	 *
	 * @param string $type Existing consent mode.
	 * @return string
	 */
	public function opt_in( string $type ): string {
		return defined( 'CLI_VERSION' ) ? 'optin' : $type;
	}

	/**
	 * Keep only the successful action and its categorical dimensions in the Woo session.
	 *
	 * @param string               $name Conversion name.
	 * @param array<string,string> $params Server-validated event dimensions.
	 */
	public static function remember_conversion( string $name, array $params ): void {
		if ( ! self::statistics_allowed() ) {
			return;
		}
		WC()->initialize_session();
		WC()->session->set(
			self::FLASH,
			array(
				'name'   => $name,
				'params' => $params,
			)
		);
		if ( WC()->session instanceof \WC_Session_Handler ) {
			WC()->session->set_customer_session_cookie( true );
		}
	}

	/** Consume the event on its confirmation page before Site Kit prints its opt-out. */
	public function read_conversion(): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$session = WC()->session;
		if ( ! $session instanceof \WC_Session_Handler ) {
			return;
		}
		$event = $session->get( self::FLASH );
		if ( ! is_array( $event ) ) {
			return;
		}
		$session->set( self::FLASH, null );
		if ( ! self::statistics_allowed() ) {
			return;
		}
		$this->conversion_script = 'document.addEventListener("DOMContentLoaded", function () { window.linkerTrack(' . wp_json_encode( $event['name'] ) . ', ' . wp_json_encode( $event['params'] ) . '); }, { once: true });';
		\Linker\Commerce\Cache\DynamicHtml::forbid( 'conversion confirmation' );
		// Woo signs the new partner in before redirecting; Site Kit normally opts logged-in users out.
		if ( 'sign_up' === $event['name'] ) {
			add_filter( 'googlesitekit_analytics_tracking_disabled', '__return_false' );
		}
	}

	/** CookieYes stores comma-separated categories in the same first-party cookie on every page. */
	public static function statistics_allowed(): bool {
		return self::category_allowed( 'analytics' );
	}

	/** The advertisement choice recorded by the native CookieYes banner. */
	public static function ads_allowed(): bool {
		return self::category_allowed( 'advertisement' );
	}

	/** Earlier banners used the same advertising slug for the first-party visit source. */
	public static function ads_attribution_allowed(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only the exact string '1' is accepted; nothing is stored or printed.
		return self::statistics_allowed() && self::ads_allowed() && '1' === ( $_COOKIE['lk_ads_consent'] ?? '' );
	}

	/**
	 * Read the CMP's categorical opt-in, with an explicit refusal taking precedence.
	 *
	 * @param string $category CookieYes category slug.
	 */
	private static function category_allowed( string $category ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Comparing exact CMP flags; no request text is stored or printed.
		$choice = isset( $_COOKIE['cookieyes-consent'] ) && is_string( $_COOKIE['cookieyes-consent'] ) ? wp_unslash( $_COOKIE['cookieyes-consent'] ) : '';
		$flags  = explode( ',', $choice );
		return in_array( $category . ':yes', $flags, true ) && ! in_array( $category . ':no', $flags, true ) && ! in_array( 'consent:no', $flags, true );
	}

	/** Supply SEOPress's enabled project to the consent bridge without starting its tracker. */
	public function clarity_project(): string {
		$options = get_option( 'seopress_google_analytics_option_name', array() );
		$id      = $options['seopress_google_analytics_clarity_project_id'] ?? '';
		return 'window.linkerClarityProject = ' . wp_json_encode( $id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';';
	}

	/**
	 * CookieYes matches its first provider rule. Both purposes audit cookies
	 * from the same host; only the GA loader itself is released on statistics.
	 * The host-wide rule still applies to other scripts on that host.
	 */
	public function google_loader_purpose(): void {
		wp_add_inline_script(
			'cookie-law-info',
			'window.linkerConsentGoogleLoader?.(window._ckyConfig);',
			'before'
		);
	}

	/** Enqueues before Site Kit's consent-update listener. */
	public function enqueue_withdrawal(): void {
		$root = dirname( __DIR__, 2 );
		wp_enqueue_script(
			'linker-attribution',
			plugins_url( 'assets/attribution.js', $root . '/linker-commerce.php' ),
			array(),
			substr( (string) md5_file( $root . '/assets/attribution.js' ), 0, 12 ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'linker-attribution',
			'window.linkerAttributionConfig = ' . wp_json_encode(
				array(
					'version' => \Linker\Commerce\Inquiry\AttributionChannels::CONSENT_VERSION,
					'ai'      => \Linker\Commerce\Inquiry\AttributionChannels::AI_HOSTS,
					'social'  => \Linker\Commerce\Inquiry\AttributionChannels::SOCIAL_HOSTS,
				)
			) . ';',
			'before'
		);
		if ( ! defined( 'WP_CONSENT_API_VERSION' ) || ! defined( 'CLI_VERSION' ) ) {
			return;
		}
		wp_enqueue_script(
			'linker-consent-withdrawal',
			plugins_url( 'assets/consent.js', dirname( __DIR__, 2 ) . '/linker-commerce.php' ),
			array( 'wp-consent-api' ),
			AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/consent.js' ),
			false
		);
		$settings = get_option( 'googlesitekit_analytics-4_settings', array() );
		$id       = is_array( $settings ) && is_string( $settings['measurementID'] ?? null ) ? $settings['measurementID'] : '';
		wp_add_inline_script( 'linker-consent-withdrawal', 'window.linkerConsentMeasurementID = ' . wp_json_encode( $id ) . ';', 'before' );
		if ( '' !== $this->conversion_script ) {
			wp_add_inline_script( 'linker-consent-withdrawal', $this->conversion_script );
		}
	}

	/**
	 * Parser-inert Google tag. CookieYes owns releasing this tag after analytics
	 * consent; its MutationObserver alone cannot prevent a parser-started request.
	 * Withdrawal re-blocks by reloading into this held markup (assets/consent.js).
	 *
	 * A renamed Site Kit handle is still held when the tag URL is Google's, and
	 * that fallback is logged. Without CookieYes (no CLI_VERSION) the tag is left
	 * unchanged, because nothing would release a held tag, and the same request
	 * logs the gap. Deploy verify fails closed in both cases.
	 *
	 * @param string $tag Enqueued script markup.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function hold_google_tag( string $tag, string $handle ): string {
		$google = self::GOOGLE_HANDLE === $handle || str_contains( $tag, 'googletagmanager.com/gtag/js' );
		if ( ! $google ) {
			return $tag;
		}
		if ( ! defined( 'CLI_VERSION' ) ) {
			$this->alert( 'CookieYes is inactive (CLI_VERSION absent) while a Google tag is printed and analytics consent is denied; the barrier did not hold it.' );
			return $tag;
		}
		if ( self::GOOGLE_HANDLE !== $handle ) {
			$this->alert( 'Site Kit handle "' . $handle . '" is not google_gtagjs while analytics consent is denied; holding the Google tag by URL.' );
		}
		return $this->hold_analytics_script_tag( $tag );
	}

	/**
	 * Marks a script tag parser-inert until CookieYes releases it on analytics consent.
	 *
	 * @param string $tag Script markup.
	 * @return string
	 */
	private function hold_analytics_script_tag( string $tag ): string {
		$html = new \WP_HTML_Tag_Processor( $tag );
		if ( $html->next_tag( array( 'tag_name' => 'script' ) ) ) {
			$html->set_attribute( 'type', 'text/plain' );
			$html->set_attribute( 'data-cookieyes', 'cookieyes-analytics' );
		}
		return $html->get_updated_html();
	}

	/**
	 * Hold SEOPress custom tracking scripts, such as Cloudflare RUM, until analytics consent.
	 *
	 * @param mixed $options SEOPress Google Analytics option array.
	 * @return mixed
	 */
	public function hold_seopress_custom_tracking( mixed $options ): mixed {
		if ( is_admin() || ! is_array( $options ) || ! defined( 'CLI_VERSION' ) ) {
			return $options;
		}
		foreach ( array(
			'seopress_google_analytics_other_tracking',
			'seopress_google_analytics_other_tracking_body',
			'seopress_google_analytics_other_tracking_footer',
		) as $key ) {
			if ( ! isset( $options[ $key ] ) || ! is_string( $options[ $key ] ) || '' === $options[ $key ] ) {
				continue;
			}
			if ( false === stripos( $options[ $key ], 'cloudflareinsights.com' ) ) {
				continue;
			}
			$updated         = preg_replace_callback(
				'~<script\b[^>]*>.*?</script>~is',
				function ( array $matches ): string {
					if ( ! preg_match( '~^<script\b[^>]*\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~is', $matches[0], $src ) ) {
						return $matches[0];
					}
					if ( false === stripos( implode( '', array_slice( $src, 1 ) ), 'cloudflareinsights.com' ) ) {
						return $matches[0];
					}
					return $this->hold_analytics_script_tag( $matches[0] );
				},
				$options[ $key ]
			);
			$options[ $key ] = is_string( $updated ) ? $updated : $options[ $key ];
		}
		return $options;
	}

	/**
	 * Logs the gap once per request.
	 *
	 * @param string $message Warning text for the WooCommerce log.
	 */
	private function alert( string $message ): void {
		if ( $this->alerted ) {
			return;
		}
		$this->alerted = true;
		wc_get_logger()->warning( $message, array( 'source' => self::LOG_SOURCE ) );
	}

	/**
	 * Site Kit's regional defaults otherwise leave visitors outside Europe
	 * without a denied default. The same opt-in contract applies worldwide.
	 *
	 * @param array<string, mixed> $defaults Site Kit defaults.
	 * @return array<string, mixed>
	 */
	public function deny_everywhere( array $defaults ): array {
		unset( $defaults['region'] );
		foreach ( array( 'analytics_storage', 'ad_storage', 'ad_user_data', 'ad_personalization' ) as $key ) {
			$defaults[ $key ] = 'denied';
		}
		$defaults['url_passthrough']    = true;
		$defaults['ads_data_redaction'] = true;
		return $defaults;
	}

	/**
	 * Marketing maps only to search conversion attribution.
	 *
	 * @param array<string, string[]> $map Consent categories.
	 * @return array<string, string[]>
	 */
	public function without_personalized_ads( array $map ): array {
		$map['marketing'] = array( 'ad_storage', 'ad_user_data' );
		return $map;
	}
}
