<?php
/**
 * The bilingual written inquiry and WhatsApp project desk.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Presentation\AssetVersion;

/** Public pages carry only an inert template. Session fields are issued on interaction. */
final class DirectInquiryModal {
	/** Load the local entry and the shared native form listener. */
	public static function enqueue(): void {
		$root = dirname( __DIR__, 2 );
		wp_enqueue_script( 'linker-direct-inquiry', plugins_url( 'assets/direct-inquiry.js', $root . '/linker-commerce.php' ), array(), AssetVersion::of( $root . '/assets/direct-inquiry.js' ), true );
		if ( ! is_user_logged_in() ) {
			do_action( 'linker_commerce_public_protection_assets' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- Shared native client registered by Protection\Module.
		}
	}

	/** Print the static dialog before the footer scripts. */
	public static function render(): void {
		require dirname( __DIR__, 2 ) . '/templates/direct-inquiry.php';
	}
}
