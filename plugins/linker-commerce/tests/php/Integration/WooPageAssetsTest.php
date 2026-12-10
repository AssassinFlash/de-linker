<?php
/**
 * WordPress resolves the Site Kit Woo adapter's dependencies after the enqueue action.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Registration\Approval;
use WP_Post;

/** The shared tag and the Site Kit Woo event adapter have different consumers. */
final class WooPageAssetsTest extends IntegrationTestCase {

	/**
	 * Marketing pages with and without a storefront control.
	 *
	 * @return array<string,array{bool,string,bool,?string}>
	 */
	public static function pages(): array {
		return array(
			'no adapter'       => array( false, 'Installer services', false, null ),
			'editorial page'   => array( true, 'Installer services', false, Approval::APPROVED ),
			'guest embed'      => array( true, '[add_to_cart id="123"]', true, null ),
			'guest block'      => array( true, '<!-- wp:woocommerce/product-button /-->', true, null ),
			'pending embed'    => array( true, '[add_to_cart id="123"]', true, Approval::PENDING ),
			'restricted embed' => array( true, '[add_to_cart id="123"]', true, Approval::RESTRICTED ),
			'approved embed'   => array( true, '[add_to_cart id="123"]', true, Approval::APPROVED ),
		);
	}

	/**
	 * The head and footer share one dependency queue.
	 *
	 * @dataProvider pages
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool        $adapter   Whether Site Kit has an active Analytics snippet.
	 * @param string      $content   Current page body.
	 * @param bool        $uses_cart Whether the page needs Woo draft controls.
	 * @param string|null $status    Account approval status or null for a guest.
	 */
	public function test_resolved_frontend_queue( bool $adapter, string $content, bool $uses_cart, ?string $status ): void {
		global $wp_query;
		$page                     = new WP_Post(
			(object) array(
				'post_type'    => 'page',
				'post_content' => $content,
			)
		);
		$wp_query->queried_object = $page;
		$wp_query->is_page        = true;
		$wp_query->is_singular    = true;

		if ( null !== $status ) {
			$id = $this->customer()->get_id();
			update_user_meta( $id, Approval::STATUS_META, $status );
			$this->as_user( $id );
		}
		$provider = 'googlesitekit-events-provider-woocommerce';
		// Site Kit registers the adapter at priority 30 when its Analytics snippet is active.
		add_action(
			'wp_enqueue_scripts',
			static function () use ( $adapter, $provider ): void {
				wp_enqueue_script( 'google_gtagjs', '/gtag.js', array(), '1', true );
				if ( $adapter ) {
					wp_enqueue_script( $provider, '/woo-events.js', array( 'woocommerce' ), '1', true );
				}
			},
			30
		);
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Exercise the native WordPress enqueue lifecycle.
		$scripts = wp_scripts();
		$scripts->all_deps( $scripts->queue );
		$this->assertContains( 'google_gtagjs', $scripts->to_do );
		$this->assertSame( $adapter && $uses_cart && Approval::APPROVED === $status, in_array( $provider, $scripts->to_do, true ) );
		foreach ( array( 'woocommerce', 'wc-jquery-blockui', 'wc-js-cookie' ) as $handle ) {
			$this->assertSame( $uses_cart, in_array( $handle, $scripts->to_do, true ), $handle );
		}
		$this->assertSame( $uses_cart, is_int( has_filter( 'body_class', 'wc_body_class' ) ) );
		$this->assertSame( $uses_cart, in_array( 'woocommerce-no-js', get_body_class(), true ) );
		$this->assertSame( $uses_cart, is_int( has_action( 'wp_footer', 'wc_no_js' ) ) );
		if ( ! $uses_cart ) {
			$styles = wp_styles();
			$styles->all_deps( $styles->queue );
			$this->assertNotContains( 'woocommerce-inline', $styles->to_do );
			$this->assertFalse( has_action( 'wp_head', 'wc_gallery_noscript' ) );
		}
	}

	/**
	 * The custom product gallery and first-touch attribution survive Woo queue resolution.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_gallery_and_attribution_assets(): void {
		global $wp_query;
		$wp_query->queried_object = new WP_Post( (object) array( 'post_type' => 'product' ) );
		$wp_query->is_single      = true;
		$wp_query->is_singular    = true;
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Exercise the native WordPress enqueue lifecycle.
		$scripts = wp_scripts();
		$scripts->all_deps( $scripts->queue );
		$this->assertContains( 'linker-pdp-ui', $scripts->to_do );
		foreach ( array( 'wc-zoom', 'wc-flexslider', 'wc-photoswipe', 'wc-photoswipe-ui-default', 'wc-single-product', 'wc-add-to-cart', 'woocommerce', 'wc-jquery-blockui', 'wc-js-cookie' ) as $handle ) {
			$this->assertNotContains( $handle, $scripts->to_do );
		}
		$styles = wp_styles();
		$styles->all_deps( $styles->queue );
		foreach ( array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline', 'brands-styles', 'photoswipe', 'photoswipe-default-skin' ) as $handle ) {
			$this->assertNotContains( $handle, $styles->to_do );
		}
		$this->assertFalse( has_action( 'wp_head', 'wc_gallery_noscript' ) );
		$this->assertFalse( has_action( 'wp_footer', 'woocommerce_photoswipe' ) );

		ob_start();
		$scripts->do_items( array( 'wc-order-attribution' ), 1 );
		$tags = new \WP_HTML_Tag_Processor( (string) ob_get_clean() );
		foreach ( array( 'sourcebuster-js-js', 'wc-order-attribution-js' ) as $id ) {
			while ( $tags->next_tag( array( 'tag_name' => 'SCRIPT' ) ) && $tags->get_attribute( 'id' ) !== $id ) {
				continue;
			}
			$this->assertSame( $id, $tags->get_attribute( 'id' ) );
			$this->assertNotNull( $tags->get_attribute( 'defer' ) );
		}
	}
}
