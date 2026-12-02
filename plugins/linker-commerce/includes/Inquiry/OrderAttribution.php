<?php
/**
 * Statistics consent and first-party source data for customer inquiries.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry;

use Automattic\WooCommerce\Vendor\Detection\MobileDetect;
use Linker\Commerce\Consent\BasicMode;
use Linker\Commerce\Presentation\PageUrls;
use WC_Order;

/** Applies Woo's source fields at the same boundary as the inquiry's first save. */
final class OrderAttribution {

	/** Explicit statistics permission for the disclosed 180-day inquiry source. */
	public const CONSENT_VERSION = '1';

	/** Referrer domains shared with the browser channel classifier. */
	public const AI_HOSTS = array(
		'chatgpt'    => array( 'chatgpt.com', 'openai.com' ),
		'perplexity' => array( 'perplexity.ai' ),
		'copilot'    => array( 'copilot.microsoft.com', 'edgeservices.bing.com' ),
		'claude'     => array( 'claude.ai', 'anthropic.com' ),
		'gemini'     => array( 'gemini.google.com' ),
	);

	/** Social platform referrer domains and exact campaign source tokens. */
	public const SOCIAL_HOSTS = array(
		'linkedin'  => array( 'linkedin.com', 'lnkd.in' ),
		'youtube'   => array( 'youtube.com', 'youtu.be' ),
		'facebook'  => array( 'facebook.com', 'fb.com' ),
		'x'         => array( 'x.com', 'twitter.com', 't.co' ),
		'instagram' => array( 'instagram.com' ),
		'tiktok'    => array( 'tiktok.com' ),
		'reddit'    => array( 'reddit.com', 'redd.it' ),
	);

	/** Stored staff-facing self-report vocabulary. */
	public const HEARD_FROM_OPTIONS = array(
		'google'    => 'Google',
		'ai_search' => 'AI Search (ChatGPT / Perplexity / Copilot / Claude)',
		'bing'      => 'Bing',
		'directory' => 'Manufacturer / Industry Directory',
		'partner'   => 'Partner / Colleague',
		'other'     => 'Other',
	);

	/**
	 * Optional self-report on a voluntarily submitted inquiry.
	 *
	 * @param string $selected Previously selected key.
	 * @param string $id_prefix Form instance.
	 */
	public static function heard_from_fieldset( string $selected = '', string $id_prefix = 'contact' ): string {
		$selected = isset( self::HEARD_FROM_OPTIONS[ $selected ] ) ? $selected : '';
		$labels   = array(
			'google'    => 'Google',
			'ai_search' => __( 'AI Search (ChatGPT / Perplexity / Copilot / Claude)', 'linker-commerce' ),
			'bing'      => 'Bing',
			'directory' => __( 'Manufacturer / Industry Directory', 'linker-commerce' ),
			'partner'   => __( 'Partner / Colleague', 'linker-commerce' ),
			'other'     => __( 'Other', 'linker-commerce' ),
		);
		$html     = '<fieldset class="lk-heard-from" data-selected="' . esc_attr( $selected ) . '"><legend>' . esc_html__( 'How did you hear about Linker?', 'linker-commerce' ) . ' <small class="linker-form-optional">' . esc_html__( '(Optional)', 'linker-commerce' ) . '</small></legend><div class="lk-heard-from-pills">';
		foreach ( $labels as $key => $label ) {
			$id    = esc_attr( $id_prefix . '-heard-' . $key );
			$html .= '<label for="' . $id . '"><input type="radio" id="' . $id . '" name="heard_from" value="' . esc_attr( $key ) . '"' . ( $key === $selected ? ' checked' : '' ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		return $html . '</div></fieldset>';
	}

	/**
	 * Strip attribution URLs to an external origin or a same-site landing path.
	 *
	 * @param string $url Submitted URL.
	 * @param bool   $landing Accept a site landing path.
	 */
	private static function public_url( string $url, bool $landing ): string {
		if ( '' === $url || str_contains( $url, '\\' ) || preg_match( '/@|%40|[\x00-\x20]/i', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$path   = (string) ( $parts['path'] ?? '/' );
		if ( '' === $host && $landing ) {
			return str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ? mb_substr( $path, 0, 300 ) : '';
		}
		if ( '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) || ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
			return '';
		}
		$site     = wp_parse_url( PageUrls::root(), PHP_URL_HOST );
		$internal = in_array( $host, array( $site, 'de-linker.com', 'www.de-linker.com' ), true );
		if ( $landing ) {
			return $internal && ! str_starts_with( $path, '//' ) ? mb_substr( $path, 0, 300 ) : '';
		}
		return $internal ? '' : $scheme . '://' . $host . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . '/';
	}

	/**
	 * Classify a submitted public referrer origin and a safe campaign token.
	 *
	 * @param string $referrer External origin.
	 * @param string $utm      Campaign source.
	 */
	private static function channel( string $referrer, string $utm ): string {
		$host     = (string) preg_replace( '/^www\./', '', (string) wp_parse_url( $referrer, PHP_URL_HOST ) );
		$campaign = str_replace( array( 'openai', 'anthropic' ), array( 'chatgpt', 'claude' ), $utm );
		foreach ( self::AI_HOSTS as $name => $domains ) {
			if ( str_contains( $campaign, $name ) ) {
				return $name;
			}
			foreach ( $domains as $domain ) {
				if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
					return $name;
				}
			}
		}
		$aliases = array(
			'twitter' => 'x',
			'fb'      => 'facebook',
			'ig'      => 'instagram',
			'yt'      => 'youtube',
			'li'      => 'linkedin',
		);
		$social  = $aliases[ $utm ] ?? $utm;
		foreach ( self::SOCIAL_HOSTS as $name => $domains ) {
			if ( $social === $name ) {
				return $name;
			}
			foreach ( $domains as $domain ) {
				if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
					return $name;
				}
			}
		}
		if ( 'google' === $utm || preg_match( '/(^|\.)google\.(com|de|at|ch|dk|co\.uk)$/', $host ) ) {
			return 'google';
		}
		if ( 'bing' === $utm || preg_match( '/(^|\.)bing\.com$/', $host ) ) {
			return 'bing';
		}
		return '' !== $utm ? 'utm' : ( '' !== $referrer ? 'referral' : 'direct' );
	}

	/**
	 * Accept only the coarse source measurements offered by the submitting form.
	 *
	 * @param WC_Order            $order     Customer inquiry.
	 * @param bool                $consent   Current statistics permission.
	 * @param array<string,mixed> $submitted Unslashed form values.
	 */
	private static function apply_touchpoints( WC_Order $order, bool $consent, array $submitted ): void {
		$posted = static function ( string $key ) use ( $submitted ): string {
			$value = $submitted[ $key ] ?? '';
			return is_string( $value ) ? trim( $value ) : '';
		};
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each first-touch field is validated below.
		$raw     = $consent && is_string( $_COOKIE['lk_ft'] ?? null ) ? wp_unslash( $_COOKIE['lk_ft'] ) : '';
		$stored  = '' === $raw ? array() : json_decode( $raw, true );
		$keys    = array(
			'source'      => 's',
			'referrer'    => 'r',
			'utm_source'  => 'u',
			'landing_url' => 'l',
			'ts'          => 't',
		);
		$sources = array( 'chatgpt', 'perplexity', 'copilot', 'claude', 'gemini', 'linkedin', 'youtube', 'facebook', 'x', 'instagram', 'tiktok', 'reddit', 'google', 'bing', 'utm', 'referral', 'direct' );
		foreach ( array( 'first', 'last' ) as $touch ) {
			$row = array_fill_keys( array_keys( $keys ), '' );
			foreach ( $keys as $key => $short ) {
				$row[ $key ] = $posted( 'linker_attr_' . $touch . '_' . $key );
			}
			if ( 'first' === $touch && ! array_filter( $row ) && is_array( $stored ) ) {
				foreach ( $keys as $key => $short ) {
					$row[ $key ] = is_string( $stored[ $short ] ?? null ) ? $stored[ $short ] : '';
				}
			}
			if ( ! array_filter( $row ) ) {
				continue;
			}
			$row['utm_source']  = preg_match( '/\A[a-zA-Z0-9._~-]{1,80}\z/', $row['utm_source'] ) ? strtolower( $row['utm_source'] ) : '';
			$row['referrer']    = self::public_url( $row['referrer'], false );
			$row['landing_url'] = self::public_url( $row['landing_url'], true );
			if ( ! in_array( $row['source'], $sources, true ) ) {
				$row['source'] = self::channel( $row['referrer'], $row['utm_source'] );
			}
			if ( 'last' === $touch || ! $consent || ! preg_match( '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $row['ts'] ) || gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $row['ts'] ) ) !== $row['ts'] ) {
				unset( $row['ts'] );
			}
			foreach ( $row as $key => $value ) {
				if ( '' !== $value ) {
					$order->update_meta_data( '_linker_' . $touch . '_' . $key, $value );
				}
			}
		}
		$heard = $posted( 'heard_from' );
		if ( isset( self::HEARD_FROM_OPTIONS[ $heard ] ) ) {
			$order->update_meta_data( '_linker_heard_from', self::HEARD_FROM_OPTIONS[ $heard ] );
		}
		$order->update_meta_data( '_linker_attribution_consent_tier', $consent ? 'analytics_consented' : 'session_transient_only' );
	}

	/** Woo fields and their corresponding Sourcebuster cookie keys. */
	private const SOURCES = array(
		'sbjs_current'     => array(
			'typ' => 'source_type',
			'src' => 'utm_source',
			'mdm' => 'utm_medium',
			'cmp' => 'utm_campaign',
			'cnt' => 'utm_content',
			'id'  => 'utm_id',
			'trm' => 'utm_term',
			'plt' => 'utm_source_platform',
			'fmt' => 'utm_creative_format',
			'tct' => 'utm_marketing_tactic',
		),
		'sbjs_current_add' => array(
			'ep' => 'session_entry',
			'rf' => 'referrer',
			'fd' => 'session_start_time',
		),
		'sbjs_session'     => array( 'pgs' => 'session_pages' ),
		'sbjs_udata'       => array(
			'vst' => 'session_count',
			'uag' => 'user_agent',
		),
	);

	/** Woo initializes existing forms. A planning form can also mount later. */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'hydrate_planner' ), 99 );
		add_filter( 'wc_order_attribution_allow_tracking', '__return_false', 99 );
		add_filter( 'script_loader_tag', array( self::class, 'hold_native' ), 10, 2 );
	}

	/**
	 * Keep native Woo initialization pending until the visitor's choice is known.
	 *
	 * @param string $tag Script markup.
	 * @param string $handle Script handle.
	 */
	public static function hold_native( string $tag, string $handle ): string {
		if ( 'wc-order-attribution' !== $handle ) {
			return $tag;
		}
		$script = new \WP_HTML_Tag_Processor( $tag );
		while ( $script->next_tag( array( 'tag_name' => 'SCRIPT' ) ) ) {
			if ( is_string( $script->get_attribute( 'src' ) ) ) {
				$script->set_attribute( 'type', 'text/plain' );
				$script->set_attribute( 'data-linker-woo-attribution', '1' );
				break;
			}
		}
		return $script->get_updated_html();
	}

	/** Read the existing page's tracking data without counting another page view. */
	public static function hydrate_planner(): void {
		// The CMP statistics bridge in consent.js owns changes to Woo's tracking state.
		foreach ( array( 'sourcebuster-js', 'wc-order-attribution' ) as $handle ) {
			if ( wp_script_is( $handle, 'enqueued' ) ) {
				wp_script_add_data( $handle, 'strategy', 'defer' );
			}
		}
		if ( wp_script_is( 'wc-order-attribution', 'enqueued' ) ) {
			wp_dequeue_script( 'wp-consent-api-integration' );
			$root = dirname( __DIR__, 2 );
			wp_enqueue_script(
				'linker-woo-attribution',
				plugins_url( 'assets/woo-attribution.js', $root . '/linker-commerce.php' ),
				array( 'wc-order-attribution', 'linker-attribution' ),
				substr( (string) md5_file( $root . '/assets/woo-attribution.js' ), 0, 12 ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
			wp_add_inline_script(
				'wc-order-attribution',
				"document.addEventListener('linker:inquiry-form-mounted',function(event){const fields=event.target.querySelector('wc-order-attribution-inputs');const woo=window.wc_order_attribution;if(fields && woo?.params.allowTracking && woo.getAttributionData){fields.values=woo.getAttributionData();}});",
				'before'
			);
		}
	}

	/** The explicit CMP choice takes precedence over an older WP Consent API cookie. */
	public static function tracking_allowed(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare a fixed purpose version.
		if ( self::CONSENT_VERSION !== wp_unslash( $_COOKIE['lk_attr_consent'] ?? '' ) ) {
			return false;
		}
		if ( isset( $_COOKIE['cookieyes-consent'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Inspect the native CMP action token.
			$cmp = wp_unslash( $_COOKIE['cookieyes-consent'] );
			return is_string( $cmp ) && in_array( 'action:yes', explode( ',', $cmp ), true ) && BasicMode::statistics_allowed();
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact consent token comparison.
		return 'allow' === wp_unslash( $_COOKIE['wp_consent_statistics'] ?? '' ) && function_exists( 'wp_has_consent' ) && wp_has_consent( 'statistics' );
	}

	/**
	 * Replace any attribution on a resumed order with this consented submission.
	 *
	 * @param WC_Order                 $order     Native public inquiry, before its first save.
	 * @param array<string,mixed>|null $submitted Unslashed form values, or the native POST when omitted.
	 */
	public static function apply_to_order( WC_Order $order, ?array $submitted = null ): void {
		foreach ( $order->get_meta_data() as $meta ) {
			if ( str_starts_with( (string) $meta->key, '_wc_order_attribution_' ) ) {
				$order->delete_meta_data( $meta->key );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public handlers verify the request; each attribution field is validated below.
		$submitted ??= wp_unslash( $_POST );
		$consent     = self::tracking_allowed();
		self::apply_touchpoints( $order, $consent, $submitted );
		if ( ! $consent ) {
			return;
		}

		$values = array();
		foreach ( self::SOURCES as $fields ) {
			foreach ( $fields as $field ) {
				$value = self::clean( $field, $submitted[ 'wc_order_attribution_' . $field ] ?? '' );
				if ( '' !== $value ) {
					$values[ $field ] = $value;
				}
			}
		}
		if ( array() === $values ) {
			$values = self::cookie_values();
		}
		if ( ! isset( $values['source_type'] ) && ( isset( $values['utm_source'] ) || isset( $values['utm_campaign'] ) ) ) {
			$values['source_type'] = 'utm';
		}
		if ( isset( $values['user_agent'] ) ) {
			$detect                = new MobileDetect( array(), $values['user_agent'] );
			$values['device_type'] = $detect->isTablet() ? 'Tablet' : ( $detect->isMobile() ? 'Mobile' : 'Desktop' );
		}
		foreach ( $values as $field => $value ) {
			$order->update_meta_data( '_wc_order_attribution_' . $field, $value );
		}
	}

	/** Read the same first-party fields when a Genie JSON request carries no form body.
	 *
	 * @return array<string,string>
	 */
	private static function cookie_values(): array {
		$values = array();
		foreach ( self::SOURCES as $cookie => $fields ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Split the allowlisted Sourcebuster fields before sanitizing each value.
			$raw = wp_unslash( $_COOKIE[ $cookie ] ?? '' );
			if ( ! is_string( $raw ) || '' === $raw ) {
				continue;
			}
			foreach ( explode( '|||', $raw ) as $pair ) {
				$parts = explode( '=', $pair, 2 );
				if ( isset( $parts[1], $fields[ $parts[0] ] ) ) {
					$field = $fields[ $parts[0] ];
					$value = self::clean( $field, $parts[1] );
					if ( '' !== $value ) {
						$values[ $field ] = $value;
					}
				}
			}
		}
		return $values;
	}

	/**
	 * Keep campaign columns separate from landing paths, which can include account claim keys.
	 *
	 * @param string $field Allowed Woo field.
	 * @param mixed  $raw   Submitted text.
	 */
	private static function clean( string $field, $raw ): string {
		if ( ! is_string( $raw ) || '' === $raw || '(none)' === $raw ) {
			return '';
		}
		if ( 'source_type' === $field && ! in_array( $raw, array( 'utm', 'typein', 'organic', 'referral' ), true ) ) {
			return '';
		}
		$text = $raw;
		if ( 'session_entry' === $field || 'referrer' === $field ) {
			$text  = substr( $text, 0, strcspn( $text, '?#' ) );
			$parts = wp_parse_url( $text );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true ) ) {
				return '';
			}
			return mb_substr( esc_url_raw( $text, array( 'http', 'https' ) ), 0, 512 );
		}
		return mb_substr( sanitize_text_field( $text ), 0, 512 );
	}

	/**
	 * Woo registers anonymous attribution writers for both native admin and checkout orders.
	 * Public Sender owns those fields while it creates this inquiry, including via admin-post.
	 *
	 * @template T
	 * @param callable():T $create Customer submission.
	 * @return T
	 */
	public static function with_public_intake( callable $create ) {
		global $wp_filter;
		$removed = array();
		foreach ( array( 'woocommerce_new_order', 'woocommerce_checkout_order_created' ) as $hook ) {
			foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
				foreach ( $callbacks as $entry ) {
					$callback = $entry['function'];
					if ( ! $callback instanceof \Closure || ( new \ReflectionFunction( $callback ) )->getClosureScopeClass()?->getName() !== 'Automattic\WooCommerce\Internal\Orders\OrderAttributionController' ) {
						continue;
					}
					remove_action( $hook, $callback, $priority );
					$removed[] = array( $hook, $callback, $priority, $entry['accepted_args'] );
				}
			}
		}
		try {
			return $create();
		} finally {
			foreach ( $removed as [ $hook, $callback, $priority, $args ] ) {
				add_action( $hook, $callback, $priority, $args );
			}
		}
	}
}
