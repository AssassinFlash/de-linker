<?php
/**
 * Parse the supported contact fields consistently across forms and handoffs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

/** Parse the supported contact fields consistently across forms and handoffs. */
final class FormFields {

	public const INTENTS        = array( 'general', 'product', 'offer', 'document', 'project', 'support', 'partnership' );
	public const NONCE_ACTION   = 'linker_contact_form';
	public const NONCE_FIELD    = 'linker_contact_nonce';
	public const ACTION         = 'linker_contact';
	public const STATE_PARAM    = 'contact';
	public const RECEIPT_STATES = array( 'sent', 'sent_no_receipt', 'receipt_pending', 'saved_review' );
	public const ORDER_PARAM    = 'contact_order';
	public const ANCHOR         = 'contact-form';
	public const BACK_FIELD     = 'linker_contact_back';

	public const MAX_TEXT       = 190;
	public const MAX_MESSAGE    = 5000;
	public const INTENT_FIELD   = 'intent';
	public const INTENT_DEFAULT = 'general';

	/**
	 * What the enquiry is about, one of the card's topics.
	 *
	 * The value decides nothing (every enquiry reaches the same mailbox); the
	 * team letter names it. A value the card does not offer — an old link, a
	 * hand-made request — is the card's general topic rather than a string
	 * the mail would repeat back.
	 *
	 * @param mixed $value Posted value.
	 */
	public static function intent( $value ): string {
		$intent = sanitize_key( is_scalar( $value ) ? (string) $value : '' );
		return in_array( $intent, self::INTENTS, true ) ? $intent : self::INTENT_DEFAULT;
	}

	/**
	 * One line of text, trimmed to the field's length.
	 *
	 * @param mixed $value Posted value.
	 */
	public static function text( $value ): string {
		return mb_substr( trim( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) ), 0, self::MAX_TEXT );
	}

	/**
	 * The message, trimmed to its length.
	 *
	 * @param mixed $value Posted value.
	 */
	public static function long_text( $value ): string {
		return mb_substr( trim( sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ) ), 0, self::MAX_MESSAGE );
	}

	/**
	 * Apply the customer's editable contact fields to the assembled form.
	 *
	 * @param string               $html Contact form.
	 * @param array<string,string> $previous Restored edit or account defaults.
	 */
	public static function populate( string $html, array $previous ): string {
		if ( array() !== $previous ) {
			// Insert escaped values after shortcode/template assembly; no user text is executable.
			$html = preg_replace_callback( '/(<input[^>]+name="(name|email|company)"[^>]*)(\s\/>)/', static fn ( array $m ): string => $m[1] . ' value="' . esc_attr( $previous[ $m[2] ] ?? '' ) . '"' . $m[3], $html ) ?? $html;
			$html = str_replace( 'required></textarea>', 'required>' . esc_textarea( $previous['message'] ?? '' ) . '</textarea>', $html );
			$html = str_replace( 'name="consent" value="1" required', 'name="consent" value="1"' . ( '1' === ( $previous['consent'] ?? '' ) ? ' checked' : '' ) . ' required', $html );
			$html = preg_replace( '/(<option[^>]+) selected/', '$1', $html ) ?? $html;
			if ( in_array( $previous['intent'] ?? '', self::INTENTS, true ) ) {
				$html = str_replace( '<option value="' . $previous['intent'] . '"', '<option value="' . $previous['intent'] . '" selected', $html );
			}
		}
		return $html;
	}
}
