<?php
/**
 * Dedicated bilingual project inquiry pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

use Linker\Commerce\Cache\DynamicHtml;
use Linker\Commerce\Consent\BasicMode;
use Linker\Commerce\Presentation\AssetVersion;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Publication\DocumentCache;
use Linker\Commerce\Protection\Assets;
use Linker\Commerce\Protection\Configuration;

/** Serve only the two campaign routes, outside the post, theme and catalogue lifecycles. */
final class SolutionLandingPage {
	public const PATHS = array(
		'en' => '/commercial-energy-storage/',
		'de' => '/de/gewerbespeicher-systeme/',
	);

	private const LEGACY_PATHS = array(
		'en' => '/lp/project-inquiry/',
		'de' => '/de/lp/projektanfrage/',
	);

	/** Install the virtual route before WordPress attempts to resolve a post. */
	public function register(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare registered literal paths and preserve the original query on redirects.
		$uri     = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path    = explode( '?', $uri, 2 )[0];
		$surface = self::surface( $path );
		if ( null === $surface ) {
			return;
		}
		// CookieYes builds its translated template on init, before parse_request.
		add_filter( 'cky_current_language', static fn() => $surface );
		add_filter(
			'do_parse_request',
			function ( bool $parse ) use ( $uri, $path, $surface ): bool {
				if ( $parse ) {
					$this->serve( $uri, $path, $surface );
				}
				return $parse;
			},
			-20
		);
	}

	/**
	 * Match a canonical or legacy path, with or without its trailing slash.
	 *
	 * @param string $path Raw request path without query.
	 */
	public static function surface( string $path ): ?string {
		foreach ( self::PATHS as $surface => $canonical ) {
			$legacy = self::LEGACY_PATHS[ $surface ];
			if ( $path === $canonical || $path . '/' === $canonical || $path === $legacy || $path . '/' === $legacy ) {
				return $surface;
			}
		}
		return null;
	}

	/**
	 * Return the language-specific public shell. It contains no visitor data.
	 *
	 * @param string $uri     Original relative request URL.
	 * @param string $path    Original request path.
	 * @param string $surface Validated language code.
	 */
	private function serve( string $uri, string $path, string $surface ): never {
		$method = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
		header( 'X-Robots-Tag: noindex' );
		header( 'Referrer-Policy: strict-origin' );
		if ( 'get' !== $method && 'head' !== $method ) {
			DynamicHtml::forbid( 'landing method' );
			status_header( 405 );
			header( 'Allow: GET, HEAD' );
			exit;
		}
		if ( self::PATHS[ $surface ] !== $path ) {
			$location = rtrim( PageUrls::root(), '/' ) . self::PATHS[ $surface ] . substr( $uri, strlen( $path ) );
			// The origin and path are fixed. The WordPress redirect sanitizer strips
			// legitimate query characters such as apostrophes and dollar signs.
			if ( preg_match( '/[\x00-\x20\x7f]/', $location ) ) {
				status_header( 400 );
				exit;
			}
			header( 'Location: ' . $location, true, 301 );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Content-Language: ' . $surface );
		if ( ! str_contains( $uri, '?' ) && ! is_user_logged_in() && 'get' === $method ) {
			DocumentCache::allow( array( 'LK.lp' ), DAY_IN_SECONDS );
		} else {
			DynamicHtml::forbid( 'landing query or private request' );
		}
		if ( 'head' === $method ) {
			exit;
		}
		if ( '1' !== sanitize_key( wp_unslash( $_SERVER['HTTP_X_LINKER_PROBE'] ?? '' ) ) ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Schema reduces query and UA to two enumeration values in memory.
			Schema::record_php_arrival( $surface, Schema::click_kind( wp_unslash( $_GET ) ), Schema::is_bot( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		$this->document( $surface );
		exit;
	}

	/**
	 * Keep the installed vendors' own consent snippets, dependencies and template.
	 * Site Kit registers its Analytics tag on template_redirect, then enqueues it
	 * through GTag. Neither step requires a WP_Post or the Woo template lifecycle.
	 *
	 * @param string $surface Validated language code.
	 */
	private function document( string $surface ): void {
		$cmp     = 'CookieYes\Lite\Frontend\Frontend';
		$consent = 'Google\Site_Kit\Core\Consent_Mode\Consent_Mode';
		self::keep_callbacks( 'template_redirect', array( 'Google\Site_Kit\Modules\Analytics_4' ) );
		self::keep_callbacks( 'wp_enqueue_scripts', array( BasicMode::class, $cmp, $consent, 'Google\Site_Kit\Core\Tags\GTag', 'wp_consent_api_enqueue_assets' ) );
		self::keep_callbacks( 'wp_head', array( $cmp, $consent ) );
		self::keep_callbacks( 'wp_footer', array( $cmp ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Only the native Site Kit registration survives above.
		do_action( 'template_redirect' );
		wp_enqueue_scripts();
		$root = dirname( __DIR__, 2 );
		$base = plugins_url( 'assets/solution-lp/', $root . '/linker-commerce.php' );
		// This public REST form has no signed-in nonce, even when a visitor has a WP cookie.
		( new Assets( $root . '/linker-commerce.php', Configuration::current() ) )->enqueue_public( $surface, '' );
		wp_enqueue_style( 'linker-solution-lp', $base . 'app.css', array(), AssetVersion::of( $root . '/assets/solution-lp/app.css' ) );
		wp_enqueue_script( 'linker-solution-lp', $base . 'app.js', array(), AssetVersion::of( $root . '/assets/solution-lp/app.js' ), array( 'strategy' => 'defer' ) );
		wp_add_inline_script(
			'linker-solution-lp',
			'window.linkerSolutionLpConfig = ' . wp_json_encode(
				array(
					'lang'             => $surface,
					'turnstileEnabled' => Configuration::turnstile_enabled(),
					'assetBaseUrl'     => $base . 'media/',
					'arrivalUrl'       => rest_url( 'linker/v1/lp-arrival' ),
					'inquiryUrl'       => rest_url( 'linker/v1/lp-inquiry' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);

		$de      = 'de' === $surface;
		$title   = $de ? 'Gewerbespeicher & Industriespeicher ab 30 kW | Linker' : 'Commercial & Industrial Battery Storage (30 kW+) | Linker';
		$desc    = $de ? 'Besprechen Sie Ihr gewerbliches Speicherprojekt mit dem Engineering-Team von Linker Technology GmbH in Barleben.' : 'Discuss your commercial or industrial battery storage project with the Linker Technology GmbH engineering team in Barleben.';
		$heading = $de ? 'Gewerbespeicher & Industrie-Batteriespeicher Systemlösungen (30 kW – 5 MWh+)' : 'Commercial & Industrial Battery Energy Storage Solutions (30 kW – 5 MWh+)';
		?>
<!doctype html>
<html lang="<?php echo $de ? 'de-DE' : 'en-US'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $title ); ?></title>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
		<?php
		wp_head();
		wp_styles()->do_items( array( 'linker-solution-lp' ) );
		wp_scripts()->do_items( array( 'wp-consent-api', 'linker-consent-withdrawal', 'cookie-law-info', 'cookie-law-info-wca', BasicMode::GOOGLE_HANDLE ) );
		?>
</head>
<body><div id="root"><main class="lp-ssr-fallback"><h1><?php echo esc_html( $heading ); ?></h1><p><?php echo esc_html( $desc ); ?></p></main></div>
		<?php
		wp_footer();
		wp_scripts()->do_items( array( 'googlesitekit-consent-mode', Assets::HANDLE, 'linker-solution-lp' ) );
		?>
</body></html>
		<?php
	}

	/**
	 * Restrict a shell hook to its registered providers. Site Kit registers
	 * bound closures, CookieYes uses instance methods and WP Consent API a function.
	 *
	 * @param string   $hook   Native action name.
	 * @param string[] $owners Allowed callback classes or function names.
	 */
	private static function keep_callbacks( string $hook, array $owners ): void {
		global $wp_filter;
		foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$callback = $entry['function'];
				$owner    = $callback;
				if ( $callback instanceof \Closure ) {
					$owner = ( new \ReflectionFunction( $callback ) )->getClosureScopeClass()?->getName();
				} elseif ( is_array( $callback ) ) {
					$owner = is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0];
				}
				if ( ! in_array( $owner, $owners, true ) ) {
					remove_action( $hook, $callback, $priority );
				}
			}
		}
	}
}
