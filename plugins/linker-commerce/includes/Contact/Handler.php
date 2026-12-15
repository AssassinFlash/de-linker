<?php
/**
 * What happens when the contact form is sent.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Inquiry\PublicGuard;
use Linker\Commerce\Inquiry\Sender;
use Linker\Commerce\Inquiry\ReceiptLimit;
use Linker\Commerce\Presentation\PageUrls;
use WC_Order;
use WP_Error;
use Linker\Commerce\Protection\Business;
use Linker\Commerce\Protection\Outcome;

/**
 * The admin-post handler of the contact form (ticket #68, GAP-8): the form
 * posts here, the message goes through the mail pipeline (the receipt to the
 * visitor, the team letter with the settings' blind copies), and the visitor
 * returns to the page with the state in the address — none of it needs
 * JavaScript.
 *
 * The form is public, so it carries the protections a public form needs: a
 * nonce, a honeypot ("website"), and a small per-connection limit that keeps
 * one connection from filling the shared host's mail quota. Filled honeypots and forged clocks are rejected before any inquiry is written.
 */
final class Handler {
	/**
	 * The native result of the most recent submission, if it failed.
	 *
	 * @var WP_Error|null
	 */
	private ?WP_Error $last_error = null;

	/**
	 * The inquiry just saved, so the confirmation can follow its receipt decision.
	 *
	 * @var WC_Order|null
	 */
	private ?WC_Order $last_order = null;

	/**
	 * Validated source of a failed follow-up.
	 *
	 * @var int
	 */
	private int $previous_id = 0;


	/** The native refusal or unconfirmed result from the last submission. */
	public function last_error(): ?WP_Error {
		return $this->last_error;
	}

	/** The native inquiry created or recovered by the last submission. */
	public function last_order(): ?WC_Order {
		return $this->last_order;
	}

	/**
	 * The action the form posts (admin_post[_nopriv]_linker_contact).
	 */
	public const ACTION = FormFields::ACTION;

	/**
	 * Adds the handler; it runs for visitors and for signed-in customers alike.
	 */
	public function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Takes the posted form: validates, sends, and returns to the page.
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified below, before anything is read or sent.
		$post  = wp_unslash( $_POST );
		$back  = $this->back_url( $post );
		$state = $this->process( $post );
		if ( ! in_array( $state, FormFields::RECEIPT_STATES, true ) ) {
			if ( $this->previous_id ) {
				$back = add_query_arg( InquiryReference::FIELD, $this->previous_id, $back );
			}
			if ( $this->previous_id || ! array_key_exists( InquiryReference::FIELD, $post ) ) {
				\Linker\Commerce\Protection\FormRecovery::save( InquiryReference::recovery( $this->previous_id ), $post, $this->last_error );
			}
		}
		if ( $this->last_order instanceof WC_Order ) {
			\Linker\Commerce\Consent\BasicMode::remember_conversion( 'generate_lead', array( 'lead_surface' => 'contact' ) );
		}
		$this->back( $back, $state );
	}

	/**
	 * The decision of one submission, without the redirect: the state the
	 * visitor returns to, and the sending a delivered message causes.
	 *
	 * @phpstan-impure
	 *
	 * @param  array<string, mixed> $post The posted values, unslashed.
	 * @return string One of `Contact\Form`'s state names: `sent`, `sent_no_receipt`,
	 *                `receipt_pending`, `saved_review`, or a refusal state the form renders.
	 */
	public function process( array $post ): string {
		$this->last_error  = null;
		$this->last_order  = null;
		$nonce             = isset( $post[ FormFields::NONCE_FIELD ] ) && is_string( $post[ FormFields::NONCE_FIELD ] ) ? sanitize_text_field( $post[ FormFields::NONCE_FIELD ] ) : '';
		$this->previous_id = 0;
		$linked            = array_key_exists( InquiryReference::FIELD, $post );
		$previous          = $linked ? InquiryReference::resolve( $post[ InquiryReference::FIELD ] ) : null;
		$id                = $previous ? $previous->get_id() : 0;
		if ( ( $linked && ! $previous ) || ! wp_verify_nonce( $nonce, InquiryReference::action( $id ) ) ) {
			$this->last_error = new WP_Error( 'linker_contact_invalid', 'The form expired.' );
			return 'invalid';
		}

		$this->previous_id = $id;
		$submission        = Submission::from_post( $post );
		if ( $submission instanceof WP_Error ) {
			// Submission's own field codes are already definite refusals.
			$this->last_error = $submission;
			return 'invalid';
		}
		if ( ! PublicGuard::allows( $post ) ) {
			$this->last_error = new WP_Error( 'linker_contact_invalid', 'The form was refused.' );
			return 'invalid';
		}

		$selection = $submission->selection();
		$payload   = get_object_vars( $submission );
		$meta      = array();
		if ( array() !== $selection ) {
			$payload['selection']           = $selection;
			$meta[ SelectionContext::META ] = (string) wp_json_encode( $selection );
		}
		if ( $id ) {
			$payload[ InquiryReference::FIELD ] = $id;
			$meta[ InquiryReference::META ]     = $id;
		}
		$order = Business::run( 'contact', $post, $payload, static fn () => ( new Sender( $post ) )->message( $submission, $meta ) );
		if ( $order instanceof WP_Error ) {
			$this->last_error = $order;
			// One shared table owns both the sentence and the recovery hint, so a
			// native code cannot be reported as a verification verdict.
			return Outcome::contact_state( (string) $order->get_error_code() );
		}
		$this->last_order = $order;
		if ( 'individual' === $order->get_meta( \Linker\Commerce\Protection\IntakeStore::LANE_META ) ) {
			\Linker\Commerce\Protection\IntakeAdmin::remember( $order );
			return 'saved_review';
		}
		return self::receipt_state( $order );
	}

	/**
	 * Contact confirmation state for the saved inquiry.
	 *
	 * @param WC_Order $order Saved contact inquiry.
	 */
	public static function receipt_state( WC_Order $order ): string {
		return match ( ReceiptLimit::delivery_state( $order ) ) {
			'sent'    => 'sent',
			'omitted' => 'sent_no_receipt',
			default   => 'receipt_pending',
		};
	}

	/**
	 * Where the visitor returns: the page the form was rendered on (posted by
	 * the form itself), without anything that is not this site.
	 *
	 * @param array<string, mixed> $post The posted values.
	 */
	private function back_url( array $post ): string {
		$posted = isset( $post[ FormFields::BACK_FIELD ] ) ? esc_url_raw( (string) $post[ FormFields::BACK_FIELD ] ) : '';
		if ( '' === $posted ) {
			return PageUrls::page( 'contact' );
		}
		$host = (string) wp_parse_url( $posted, PHP_URL_HOST );
		if ( '' !== $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return PageUrls::page( 'contact' );
		}
		return $posted;
	}

	/**
	 * Returns to the page with the state and leaves the request.
	 *
	 * @param string $back  The page.
	 * @param string $state One of the states `Contact\Form` renders.
	 */
	private function back( string $back, string $state ): void {
		$args = array( FormFields::STATE_PARAM => $state );
		if ( $this->last_order instanceof WC_Order ) {
			$args[ FormFields::ORDER_PARAM ] = $this->last_order->get_order_key();
		}
		wp_safe_redirect( add_query_arg( $args, $back ) . '#' . FormFields::ANCHOR );
		exit;
	}
}
