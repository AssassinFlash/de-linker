<?php
/**
 * One message from the contact form.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Inquiry\OrderLocale;
use WP_Error;

/**
 * What the visitor sent through the contact form, validated: the one shape
 * the receipt, the team letter and the page's state read (ticket #68, GAP-8).
 */
final class Submission {

	/**
	 * Longest name, company and email the form accepts (the plugin's other
	 * fields carry 190 too).
	 */
	public const MAX_TEXT = FormFields::MAX_TEXT;

	/**
	 * Longest message the form accepts (the site's previous contact form).
	 */
	public const MAX_MESSAGE = FormFields::MAX_MESSAGE;

	/**
	 * The topic the visitor picked in the card's "This is about" select.
	 */
	public const INTENT_FIELD = FormFields::INTENT_FIELD;

	/**
	 * The value of INTENT_FIELD when the select was left as it arrived.
	 */
	public const INTENT_DEFAULT = FormFields::INTENT_DEFAULT;

	/**
	 * Sets up the submission.
	 *
	 * @param string              $name    The visitor's name.
	 * @param string              $email   Where the reply goes.
	 * @param string              $company The visitor's company, '' when not given.
	 * @param string              $message The question.
	 * @param string              $intent  What the enquiry is about, one of FormFields::INTENTS.
	 * @param string              $locale  The language the visitor wrote in.
	 * @param array<string,mixed> $selection Validated optional public selection context.
	 */
	private function __construct(
		public readonly string $name,
		public readonly string $email,
		public readonly string $company,
		public readonly string $message,
		public readonly string $intent,
		public readonly string $locale,
		private readonly array $selection = array()
	) {
	}

	/**
	 * The submission the posted values make, or the reason they do not.
	 *
	 * The language is the language the form posted — the same reader the
	 * inquiry chain uses (OrderLocale::current()), so a message from the
	 * German page is answered in German.
	 *
	 * @param  array<string, mixed> $post The posted values, unslashed.
	 * @param  bool                 $message_required Contact requires a question; a product inquiry does not.
	 * @return self|WP_Error
	 */
	public static function from_post( array $post, bool $message_required = true ): self|WP_Error {
		return self::validate( $post, $message_required, true );
	}

	/**
	 * Genie supplies a reply email and message; a name is optional for that door.
	 * The caller owns its consent UI and bot/nonce checks before Sender::message().
	 *
	 * @param array<string, mixed> $post Validated transport fields, unslashed.
	 * @return self|WP_Error
	 */
	public static function from_handoff( array $post ): self|WP_Error {
		return self::validate( $post, true, false );
	}

	/**
	 * The same field validation for each door's required details.
	 *
	 * @param array<string, mixed> $post Unslashed fields.
	 * @param bool                 $message_required Whether the message is required.
	 * @param bool                 $name_required Whether the name is required.
	 * @return self|WP_Error
	 */
	private static function validate( array $post, bool $message_required, bool $name_required ): self|WP_Error {
		$name    = FormFields::text( $post['name'] ?? '' );
		$email   = FormFields::text( $post['email'] ?? '' );
		$company = FormFields::text( $post['company'] ?? '' );
		$message = FormFields::long_text( $post['message'] ?? '' );
		$intent  = FormFields::intent( $post[ self::INTENT_FIELD ] ?? '' );
		$consent = isset( $post['consent'] ) && '1' === (string) $post['consent'];

		if ( $name_required && '' === $name ) {
			return new WP_Error( 'linker_contact_name', __( 'Please add your name.', 'linker-commerce' ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'linker_contact_email', __( 'Please add an email address we can reply to.', 'linker-commerce' ) );
		}
		if ( $message_required && '' === $message ) {
			return new WP_Error( 'linker_contact_message', __( 'Please write your message.', 'linker-commerce' ) );
		}
		if ( ! $consent ) {
			return new WP_Error( 'linker_contact_consent', __( 'Please agree to the use of your details for the reply.', 'linker-commerce' ) );
		}

		$language  = isset( $post['lang'] ) && is_string( $post['lang'] ) ? sanitize_key( $post['lang'] ) : null;
		$selection = array();
		// Only the native Contact door carries this optional selection.
		if ( $name_required && $message_required && array_key_exists( SelectionContext::FIELD, $post ) ) {
			$raw       = $post[ SelectionContext::FIELD ] ?? '';
			$selection = SelectionContext::normalize( is_string( $raw ) ? json_decode( $raw, true ) : null );
			if ( array() === $selection ) {
				return new WP_Error( 'linker_contact_selection', __( 'These details could not be loaded. To send your message without them, uncheck “Include these details with my message”.', 'linker-commerce' ) );
			}
		}
		return new self( $name, strtolower( $email ), $company, $message, $intent, OrderLocale::current( $language ), $selection );
	}

	/**
	 * Optional Contact-only background, excluded from other doors' existing payloads.
	 *
	 * @return array<string,mixed>
	 */
	public function selection(): array {
		return $this->selection;
	}

	/**
	 * Whether the visitor wrote in German.
	 */
	public function is_german(): bool {
		return str_starts_with( strtolower( $this->locale ), 'de' );
	}
}
