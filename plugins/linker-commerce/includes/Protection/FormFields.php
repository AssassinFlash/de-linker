<?php
/**
 * Native business-form verification and inquiry retry identity.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Protection;

use Linker\Commerce\Settings\Options;

/** Keep the native request identity independent of optional provider fields. */
final class FormFields {
	/**
	 * The request ID connects an inquiry retry to its original submission.
	 *
	 * @param string      $action Native form action.
	 * @param string|null $id     Previous request ID, or null to issue it when a cached form is opened.
	 */
	public static function render( string $action, ?string $id = '' ): string {
		if ( ! Configuration::verification_required( $action ) ) {
			return '';
		}
		$html = '';
		if ( in_array( $action, array( 'contact', 'inquiry' ), true ) ) {
			$id   = null === $id ? '' : ( wp_is_uuid( $id, 4 ) ? $id : wp_generate_uuid4() );
			$html = '<input type="hidden" name="linker_request_id" value="' . esc_attr( $id ) . '" />';
		}
		if ( ! Configuration::turnstile_enabled() || is_user_logged_in() ) {
			return $html;
		}
		do_action( 'linker_commerce_public_protection_assets' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- Shared native client registered by Protection\Module.
		/* translators: %s: public team email address. */
		return $html . '<div data-linker-turnstile="' . esc_attr( $action ) . '"></div><noscript><p>' . esc_html( sprintf( __( 'Please enable JavaScript to verify this request, or email %s.', 'linker-commerce' ), ( new Options() )->team_mailbox() ) ) . '</p></noscript>';
	}
}
