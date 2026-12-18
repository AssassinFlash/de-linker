<?php
/**
 * Bind the form and its submission to one reviewed project revision.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry;

use Linker\Commerce\Contact\FormFields;
use Linker\Commerce\Planning\InquiryTransfer;
use Linker\Commerce\Protection\Identity;
use WP_Error;

/** Bind the form and its submission to one reviewed project revision. */
final class FormRequest {

	public const NONCE  = 'linker_inquiry_nonce';
	public const ACTION = 'linker_inquiry';

	/** Bind preliminary forms to the reviewed revision. Older handlers reject this nonce.
	 *
	 * @param string               $project Project reference, empty for ordinary and legacy forms.
	 * @param InquiryTransfer|null $transfer Exact report draft shown with this form.
	 */
	public static function nonce_action( string $project, ?InquiryTransfer $transfer = null ): string {
		if ( '' === $project ) {
			return self::ACTION;
		}
		return self::ACTION . ':' . $project . ( null === $transfer ? '' : ':' . $transfer->value() );
	}

	/** Bind the preview to this browser and cart. WordPress also binds the login session. */
	private static function preview_action(): string {
		$owner = Identity::current();
		return $owner instanceof Identity && function_exists( 'WC' )
			? 'linker_genie_prefill:' . $owner->binding() . ':' . WC()->cart->get_cart_hash()
			: '';
	}

	/** The card gets a proof for opening a draft, never the nonce to send it. */
	public static function preview_nonce(): string {
		$action = self::preview_action();
		return '' === $action ? '' : wp_create_nonce( $action );
	}

	/** Read a deliberate form navigation only. No storage, submission or conversation lookup. */
	public static function preview_message(): string|WP_Error|null {
		if ( ! isset( $_POST['linker_genie_prefill_nonce'] ) ) {
			return null;
		}
		$action = self::preview_action();
		$nonce  = is_string( $_POST['linker_genie_prefill_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['linker_genie_prefill_nonce'] ) ) : '';
		if ( '' === $action || ! wp_verify_nonce( $nonce, $action ) ) {
			return new WP_Error( 'inquiry_preview_expired', __( 'Verification expired. Please try again.', 'linker-commerce' ) . ' ' . __( 'Please write your message.', 'linker-commerce' ) );
		}
		// Form posts encode textarea line breaks as CRLF. Count them as one character.
		$message = isset( $_POST['linker_genie_message'] ) && is_string( $_POST['linker_genie_message'] )
			? str_replace( "\r\n", "\n", wp_unslash( $_POST['linker_genie_message'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- FormFields::long_text below.
			: null;
		if ( null === $message || mb_strlen( $message ) > FormFields::MAX_MESSAGE ) {
			return new WP_Error( 'inquiry_preview_invalid', __( 'Please check your entries and send the form again.', 'linker-commerce' ) . ' ' . __( 'Please write your message.', 'linker-commerce' ) );
		}
		return FormFields::long_text( $message );
	}
}
