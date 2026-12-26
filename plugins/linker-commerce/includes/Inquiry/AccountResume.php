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

	/**
	 * Opaque reference issued to the login form on this request only.
	 *
	 * @var string
	 */
	private static string $inline_ticket = '';

	/** Use the native forms and their successful redirects. */
	public static function register(): void {
		add_action( 'woocommerce_login_form', array( self::class, 'ticket' ) );
		add_action( 'woocommerce_register_form', array( self::class, 'ticket' ) );
		add_action( 'woocommerce_lostpassword_form', array( self::class, 'password_field' ) );
		add_filter( 'woocommerce_login_redirect', array( self::class, 'accept' ), 30, 2 );
		add_filter( 'woocommerce_registration_redirect', array( self::class, 'accept' ), 30 );
	}

	/** The review handoff never needs report credentials or a submission nonce.
	 *
	 * @param string $project Verified project ID and revision.
	 */
	public static function nonce( string $project ): string {
		return wp_create_nonce( self::KEY . ':' . $project );
	}

	/** Resolve only a published planner URL for the exact project, or the configured checkout.
	 *
	 * @param string $target  Requested local return URL.
	 * @param string $project Project ID and revision, empty at checkout.
	 */
	private static function matches( string $target, string $project ): bool {
		if ( '' === $target ) {
			return false;
		}
		if ( '' === $project ) {
			return wc_get_checkout_url() === $target;
		}
		return 1 === preg_match( '/\A([a-f0-9]{32}):[1-9][0-9]{0,9}(?::[a-f0-9]{32})?\z/', $project, $match )
			&& str_ends_with( $target, '?project=' . $match[1] )
			&& AccountReturn::validated( $target ) === $target;
	}

	/** Keep a single short-lived message in Woo. The account form holds only its random ticket. */
	public static function ticket(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validate the checkout nonce below, or repeat an existing ticket after failed sign-in.
		if ( ! isset( $_POST['linker_resume_message'] ) && ! isset( $_POST[ self::KEY ] ) ) {
			return;
		}
		$target = AccountReturn::requested();
		if ( '' === $target || is_user_logged_in() ) {
			return;
		}
		$session = WC()->session;
		if ( isset( $_POST['linker_resume_message'], $_POST['linker_resume_nonce'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The project-specific nonce is checked below.
			$project = isset( $_POST['linker_resume_project'] ) && is_string( $_POST['linker_resume_project'] ) ? sanitize_text_field( wp_unslash( $_POST['linker_resume_project'] ) ) : '';
			$action  = '' === $project ? FormRequest::ACTION : self::KEY . ':' . $project;
			if ( ! self::matches( $target, $project ) || ! is_string( $_POST['linker_resume_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['linker_resume_nonce'] ) ), $action ) ) {
				return;
			}
			$message = FormFields::long_text( wp_unslash( $_POST['linker_resume_message'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Native textarea sanitizer.
			if ( '' === $message && '' === $project ) {
				return;
			}
			$ticket = wp_generate_uuid4();
			$session->set(
				self::KEY,
				array(
					'ticket'  => $ticket,
					'project' => $project,
					'message' => $message,
					'until'   => time() + 15 * MINUTE_IN_SECONDS,
				)
			);
			if ( $session instanceof \WC_Session_Handler ) {
				$session->set_customer_session_cookie( true );
			}
		} else {
			$saved  = self::pending( self::submitted() );
			$ticket = $saved && self::matches( $target, $saved['project'] ) ? $saved['ticket'] : '';
		}
		if ( '' !== $ticket ) {
			self::$inline_ticket = $ticket;
			self::field( $ticket );
		}
	}

	/** A retry renders the password form by itself. Recheck the reference on both paths. */
	public static function password_field(): void {
		$pending = self::pending( '' !== self::$inline_ticket ? self::$inline_ticket : self::submitted() );
		if ( $pending && self::matches( AccountReturn::requested(), $pending['project'] ) ) {
			self::field( $pending['ticket'] );
		}
	}

	/**
	 * Share only the opaque reference between forms, never the message or contact fields.
	 *
	 * @param string $ticket Browser's short-lived reference.
	 */
	private static function field( string $ticket ): void {
		echo '<input type="hidden" name="' . esc_attr( self::KEY ) . '" value="' . esc_attr( $ticket ) . '" />';
	}

	/** The account form never supplies the note itself during recovery. */
	private static function submitted(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified against this Woo session before use.
		return isset( $_POST[ self::KEY ] ) && is_string( $_POST[ self::KEY ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::KEY ] ) ) : '';
	}

	/** Remember only a verified reference across password recovery. */
	public static function recovery_ticket(): string {
		return self::pending( self::submitted() )['ticket'] ?? '';
	}

	/**
	 * Resolve only the original unexpired reference in this session.
	 *
	 * @param string $ticket Reference submitted with the form or carried through a confirmed reset.
	 * @return array{ticket:string,project:string,message:string,until:int}|null
	 */
	private static function pending( string $ticket ): ?array {
		if ( '' === $ticket ) {
			return null;
		}
		$saved = WC()->session->get( self::KEY );
		if ( ! is_array( $saved ) || ! is_string( $saved['ticket'] ?? null ) || ! is_string( $saved['project'] ?? null ) || ! is_string( $saved['message'] ?? null ) || ! is_int( $saved['until'] ?? null ) ) {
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
		$ticket = self::submitted();
		if ( '' === $ticket || AccountReturn::requested() !== $url ) {
			return $url;
		}
		return self::restore( $url, $user ? $user->ID : get_current_user_id(), $ticket );
	}

	/**
	 * Both sign-in paths bind a single pending note to the authenticated buyer.
	 *
	 * @param string $url    Validated return URL.
	 * @param int    $owner  Authenticated customer.
	 * @param string $ticket Original browser reference.
	 */
	public static function restore( string $url, int $owner, string $ticket ): string {
		$pending = self::pending( $ticket );
		if ( ! $pending || ! self::matches( $url, $pending['project'] ) ) {
			return $url;
		}
		WC()->session->set( self::KEY, null );
		if ( $owner > 0 && '' !== $pending['message'] ) {
			WC()->session->set(
				'linker_form_recovery_' . self::KEY . $pending['project'],
				array(
					'until'  => time() + MINUTE_IN_SECONDS,
					'fields' => array(
						'owner'   => (string) $owner,
						'message' => $pending['message'],
					),
				)
			);
		}
		return '' === $pending['project'] ? $url : $url . '#sc-preliminary-review';
	}

	/** Consume the note once for the authenticated buyer on the original form.
	 *
	 * @param string $project Owner-verified project, revision and optional report run.
	 */
	public static function take( string $project = '' ): string {
		// The registration fetch follows the redirect to check for errors before the
		// browser navigates. Only the actual document may consume the message.
		$owner = get_current_user_id();
		if ( $owner < 1 || ( '' === $project && isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) && 'document' !== $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) {
			return '';
		}
		$fields = FormRecovery::consume( self::KEY . $project );
		return ( $fields['owner'] ?? '' ) === (string) $owner ? $fields['message'] : '';
	}
}
