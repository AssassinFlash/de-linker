<?php
/**
 * Carry a guest's unsent project message through one explicit account action.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry;

use Linker\Commerce\Account\AccountReturn;
use Linker\Commerce\Contact\FormFields;
use Linker\Commerce\Protection\FormRecovery;

/** No guest contact fields, consent, submission credentials or order references cross sign-in. */
final class AccountResume {
	private const KEY = 'linker_inquiry_resume';

	/** Use the native forms and their successful redirects. */
	public static function register(): void {
		add_action( 'woocommerce_login_form', array( self::class, 'ticket' ) );
		add_action( 'woocommerce_register_form', array( self::class, 'ticket' ) );
		add_filter( 'woocommerce_login_redirect', array( self::class, 'accept' ), 30, 2 );
		add_filter( 'woocommerce_registration_redirect', array( self::class, 'accept' ), 30 );
	}

	/** Keep a single short-lived message in Woo. The account form holds only its random ticket. */
	public static function ticket(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validate the checkout nonce below, or repeat an existing ticket after failed sign-in.
		if ( ! isset( $_POST['linker_resume_message'] ) && ! isset( $_POST[ self::KEY ] ) ) {
			return;
		}
		$target = AccountReturn::requested();
		if ( '' === $target || wc_get_checkout_url() !== $target || is_user_logged_in() ) {
			return;
		}
		$session = WC()->session;
		if ( isset( $_POST['linker_resume_message'], $_POST['linker_resume_nonce'] ) && is_string( $_POST['linker_resume_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['linker_resume_nonce'] ) ), FormRequest::ACTION ) ) {
			$message = FormFields::long_text( wp_unslash( $_POST['linker_resume_message'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Native textarea sanitizer.
			if ( '' === $message ) {
				return;
			}
			$ticket = wp_generate_uuid4();
			$session->set(
				self::KEY,
				array(
					'ticket'  => $ticket,
					'message' => $message,
					'until'   => time() + 15 * MINUTE_IN_SECONDS,
				)
			);
			if ( $session instanceof \WC_Session_Handler ) {
				$session->set_customer_session_cookie( true );
			}
		} else {
			$ticket = self::pending()['ticket'] ?? '';
		}
		if ( '' !== $ticket ) {
			echo '<input type="hidden" name="' . esc_attr( self::KEY ) . '" value="' . esc_attr( $ticket ) . '" />';
		}
	}

	/**
	 * Resolve only the ticket supplied by this account form.
	 *
	 * @return array{ticket:string,message:string,until:int}|null
	 */
	private static function pending(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only the opaque ticket previously issued in this Woo session.
		$ticket = isset( $_POST[ self::KEY ] ) && is_string( $_POST[ self::KEY ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::KEY ] ) ) : '';
		if ( '' === $ticket ) {
			return null;
		}
		$saved = WC()->session->get( self::KEY );
		if ( ! is_array( $saved ) || ! is_string( $saved['ticket'] ?? null ) || ! is_string( $saved['message'] ?? null ) || ! is_int( $saved['until'] ?? null ) ) {
			return null;
		}
		return $saved['until'] > time() && hash_equals( $saved['ticket'], $ticket ) ? $saved : null;
	}

	/**
	 * Woo has already checked the credentials and chosen the validated return URL.
	 *
	 * @param string        $url  Final destination.
	 * @param \WP_User|null $user Woo passes the user on login and sets the current user on registration.
	 */
	public static function accept( string $url, ?\WP_User $user = null ): string {
		$pending = self::pending();
		if ( ! $pending || wc_get_checkout_url() !== $url || AccountReturn::requested() !== $url ) {
			return $url;
		}
		$owner = $user ? $user->ID : get_current_user_id();
		WC()->session->set( self::KEY, null );
		if ( $owner > 0 ) {
			WC()->session->set(
				'linker_form_recovery_' . self::KEY,
				array(
					'until'  => time() + MINUTE_IN_SECONDS,
					'fields' => array(
						'owner'   => (string) $owner,
						'message' => $pending['message'],
					),
				)
			);
		}
		return $url;
	}

	/** Consume the note once for the same authenticated buyer. */
	public static function take(): string {
		// The registration fetch follows the redirect to check for errors before the
		// browser navigates. Only the actual document may consume the message.
		$owner = get_current_user_id();
		if ( $owner < 1 || ( isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) && 'document' !== $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) {
			return '';
		}
		$fields = FormRecovery::consume( self::KEY );
		return ( $fields['owner'] ?? '' ) === (string) $owner ? $fields['message'] : '';
	}
}
