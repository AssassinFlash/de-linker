<?php
/**
 * The contact form of the /contact/ page.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Presentation\FloatingInquiry;

/**
 * The contact page's form (ticket #68, GAP-8): the shortcode that renders it,
 * the handler that takes its submission, and the shared inquiry sender. Inquiry status emails notify the team and
 * acknowledge the visitor through the same Outbox pipeline. The site's previous contact form is not carried over: its
 * workspace, project bindings and receipts have no successor, the message
 * itself does.
 *
 * The mount is the page's own region: `[linker_contact_form]` stands inside
 * the `[data-linker-contact-mount]` of the /contact/ pages (EN and DE), where
 * the previous runtime rendered its form (tools/migrate/68-contact-form.py).
 * A deployed page whose content still carries the old fallback is mounted at
 * render time: the cutover list does not run that migration, and the live
 * pages measured 2026-10-14 still print the fallback with no form.
 */
final class Module {


	/**
	 * Adds the public form and handler; inquiry status hooks own the emails.
	 */
	public function register(): void {
		( new Form() )->register();
		$handler = new Handler();
		$handler->register();
		( new SelectionView() )->register();
		add_action( 'rest_api_init', array( new SessionEndpoint(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new SubmitEndpoint( $handler ), 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_language' ) );
		add_action( 'wp_enqueue_scripts', array( DirectInquiryModal::class, 'enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( FloatingInquiry::class, 'enqueue' ) );
		add_action( 'wp_footer', array( DirectInquiryModal::class, 'render' ) );
		add_action( 'wp_footer', array( FloatingInquiry::class, 'render' ) );
		add_action( 'template_redirect', array( $this, 'prepare_form_owner' ) );
		add_action( 'template_redirect', array( $this, 'render_article_form' ), 100 );
		// Before do_shortcode (priority 11 on the_content, WordPress default):
		// the replacement has to be a shortcode by the time that filter runs.
		add_filter( 'the_content', array( $this, 'mount_form' ), 9 );
	}

	/** Bind the displayed contact form before the theme sends the first HTML bytes. */
	public function prepare_form_owner(): void {
		$page = get_queried_object();
		if ( $page instanceof \WP_Post && self::is_contact_page( $page ) && ! self::is_cacheable_shell() ) {
			\Linker\Commerce\Cache\DynamicHtml::forbid( 'contact form' );
			\Linker\Commerce\Protection\Identity::ensure_browser_cookie();
		}
	}

	/**
	 * Whether the form can share its initial HTML with other visitors.
	 *
	 * @param string $back Embedded article form URL.
	 */
	public static function is_cacheable_shell( string $back = '' ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Test only for query presence and the two public read methods.
		if ( '' !== $back || ! empty( $_GET ) || ! in_array( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ), array( 'GET', 'HEAD' ), true ) || is_user_logged_in() ) {
			return false;
		}
		foreach ( array_keys( $_COOKIE ) as $key ) {
			if ( is_string( $key ) && ( str_starts_with( $key, 'wp_woocommerce_session_' ) || 'woocommerce_items_in_cart' === $key ) ) {
				return false;
			}
		}
		return true;
	}

	/** Serve the same native form and receipt in the author's dialog. */
	public function render_article_form(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Public view selector accepted only as the literal '1'.
		if ( '1' !== ( $_GET[ Form::ARTICLE_VIEW ] ?? '' ) ) {
			return;
		}
		$page = get_queried_object();
		if ( ! $page instanceof \WP_Post || ! self::is_contact_page( $page ) ) {
			return;
		}

		$back = add_query_arg( Form::ARTICLE_VIEW, '1', (string) get_permalink( $page ) );
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
		</head>
		<body class="linker-article-contact-frame">
			<main id="<?php echo esc_attr( Form::ANCHOR ); ?>" class="linker-article-contact-main">
				<?php echo ( new Form() )->render_embedded( $back ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form renders escaped markup. ?>
			</main>
			<?php wp_print_footer_scripts(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Queue the entry for the queried Contact page before the head script printer.
	 *
	 * Request identity does not depend on the content loop or render the form.
	 */
	public function enqueue_language(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Public view selector.
		if ( '1' === ( $_GET[ Form::ARTICLE_VIEW ] ?? '' ) ) {
			return;
		}
		$page = get_queried_object();
		if ( $page instanceof \WP_Post && self::is_contact_page( $page ) ) {
			LanguageDraft::enqueue();
		}
	}

	/**
	 * Replaces the contact page's old fallback mount with the form shortcode.
	 *
	 * The pages ship their markup in post content (page template `empty`,
	 * measured on the deployed /contact/ and /de/kontakt/ on 2026-10-14).
	 * That content still holds the previous runtime's mount — a visible
	 * fallback and a noscript line — because the migration that swaps them
	 * for `[linker_contact_form]` is not in the cutover list. The swap
	 * happens here, on the way out, so a deploy renders the form without a
	 * content write. A page that already carries the shortcode keeps it —
	 * only the fallback line left beside it goes. Any other page is left
	 * alone: the mount marker belongs to these two pages.
	 *
	 * The fallback line stays in the page and is shown only when this
	 * shortcode is not registered — the form really cannot render. While
	 * the shortcode exists, the line is removed with the noscript note of
	 * the previous runtime.
	 *
	 * @param string $content The page content.
	 */
	public function mount_form( string $content ): string {
		if ( ! self::is_contact_page( $this->rendered_page() ) || ! str_contains( $content, 'data-linker-contact-mount' ) ) {
			return $content;
		}
		// Either branch: the fallback stays while the shortcode cannot
		// render. A page that already names the shortcode is not a reason
		// to drop the line — an unregistered tag would then leave nothing.
		if ( ! shortcode_exists( Form::SHORTCODE ) ) {
			return $content;
		}
		if ( str_contains( $content, '[' . Form::SHORTCODE ) ) {
			return $this->without_previous_fallback( $content );
		}
		$mounted = preg_replace(
			'/(<div\b[^>]*\bdata-linker-contact-mount\b[^>]*>)\s*<div\b[^>]*\bcp-contact-fallback\b[^>]*>.*?<\/div>\s*(<\/div>)/s',
			'$1[' . Form::SHORTCODE . ']$2',
			$content,
			1,
			$count
		);
		// A PCRE failure returns null. Casting that to a string would blank
		// the page; the visitor keeps the content they already had.
		if ( ! is_string( $mounted ) || 1 !== $count ) {
			return $content;
		}
		return $this->without_previous_fallback( $mounted );
	}

	/**
	 * Whether the request is one of the two contact pages.
	 *
	 * English is the page at `contact`. German is its Polylang twin
	 * (`pll_get_post`), which is `/de/kontakt/` on the deployed site — not
	 * a slug this code invents.
	 *
	 * @param \WP_Post|null $page The queried page, or the page whose content is rendering.
	 */
	public static function is_contact_page( ?\WP_Post $page ): bool {
		if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type ) {
			return false;
		}
		$english = get_page_by_path( 'contact' );
		if ( ! $english instanceof \WP_Post ) {
			return false;
		}
		if ( (int) $english->ID === (int) $page->ID ) {
			return true;
		}
		if ( ! function_exists( 'pll_get_post' ) ) {
			return false;
		}
		// 0 is "not translated" (Polylang 3.4+); it is not a page id.
		return pll_get_post( (int) $english->ID, 'de' ) === (int) $page->ID;
	}

	/**
	 * The contact page of this request, when the content being filtered is
	 * that page's own.
	 *
	 * The empty template prints the page through `the_content()`, so the
	 * post in the loop is the page. A widget or another loop on the same
	 * request is a different post: its content is not this form, even if
	 * it happens to carry the mount marker. Outside a loop the queried
	 * page is what is rendering.
	 */
	private function rendered_page(): ?\WP_Post {
		$queried = get_queried_object();
		if ( ! $queried instanceof \WP_Post || 'page' !== $queried->post_type ) {
			return null;
		}
		$loop = get_post();
		if ( $loop instanceof \WP_Post && (int) $loop->ID !== (int) $queried->ID ) {
			return null;
		}
		return $queried;
	}

	/**
	 * Drops the previous runtime's fallback line and its noscript note.
	 *
	 * Both describe a JavaScript form that is no longer what renders. The
	 * visible line is the one the 2026-10-14 recheck found in place of the
	 * form ("If the form is unavailable…" / "Falls das Formular nicht
	 * verfügbar ist…").
	 *
	 * The line survives in two stored shapes. The deployed pages and the
	 * stored snapshot content wrap it in `<noscript>` (de-linker.com
	 * /contact/ and /de/kontakt/ fetched 2026-10-14; plugins/linker-i18n/
	 * tests/fixtures/live/pages.json, entry `contact`). The bare paragraph
	 * is what a re-save of the contactform instance left on posts 10 and 11,
	 * 2026-10-14 13:26–13:33 UTC: `<script>`, `<style>` and `<noscript>`
	 * dropped with their text kept — the shape a kses-filtered save leaves.
	 * The loader did not do that: it calls `kses_remove_filters()` before it
	 * inserts (plugins/linker-i18n/tests/fixtures/seed.php:78), and t110's
	 * snapshot-loaded pages keep `<script>`/`<style>` (post 6917, whose
	 * fallback line the migration has already replaced with the shortcode).
	 * Which process ran the stripping save is not recorded; the lane README
	 * (docs/acceptance/2026-10-14/contact-form/) carries the reads and the
	 * open question.
	 *
	 * Both shapes are this line, so both are matched.
	 *
	 * @param string $content Page content that already mounts the form.
	 */
	private function without_previous_fallback( string $content ): string {
		$without_line = preg_replace(
			'/\s*(?:<noscript>\s*)?<p\b[^>]*\bcp-contact-fallback\b[^>]*>.*?<\/p>\s*(?:<\/noscript>)?/s',
			'',
			$content,
			1
		);
		if ( ! is_string( $without_line ) ) {
			return $content;
		}
		$without_fallback = preg_replace(
			'/\s*<div\b[^>]*\bcp-contact-fallback\b[^>]*>.*?<\/div>/s',
			'',
			$without_line,
			1
		);
		return is_string( $without_fallback ) ? $without_fallback : $content;
	}
}
