<?php
/**
 * WordPress and WooCommerce mail producers.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

use Linker\Commerce\Registration\Emails\CustomerApprovalEmail;
use WC_Email;

/**
 * Identify server-selected mail producers before their native callbacks.
 */
final class NativeMailHooks {
	/**
	 * Wrap explicitly critical native WooCommerce producers.
	 *
	 * @param  callable $callback WooCommerce's selected callback.
	 * @param  WC_Email $email    Actual server-side email instance.
	 * @return callable Wrapped callback only for the explicitly critical native classes.
	 */
	public function woocommerce( callable $callback, WC_Email $email ): callable {
		$critical = $email instanceof CustomerApprovalEmail || $email instanceof \WC_Email_Customer_Reset_Password || $email instanceof \WC_Email_Admin_Payment_Gateway_Enabled;
		return static function ( ...$args ) use ( $critical, $callback, $email ) {
			$content = $email instanceof \Linker\Commerce\Inquiry\Emails\NewInquiryEmail || $email instanceof \Linker\Commerce\Inquiry\Emails\InquiryReceivedEmail || $email instanceof \Linker\Commerce\Genie\ConversationEmail;
			$origin  = array(
				'kind'     => $content ? 'unclassified' : 'transaction',
				'producer' => $email->id,
			);
			if ( $email instanceof \Linker\Commerce\Quotation\Emails\QuotationIssuedEmail && $email->object instanceof \WC_Order ) {
				$origin['record'] = $email->object->get_id();
				$origin['owner']  = $email->object->get_customer_id();
				$origin['number'] = (string) $email->object->get_meta( \Linker\Commerce\Quotation\IssuedQuotation::NUMBER_META );
			}
			$send  = static fn () => $critical ? Producer::critical( static fn () => $callback( ...$args ) ) : $callback( ...$args );
			$scope = $email instanceof \WC_Email_Customer_Reset_Password ? ResetNotice::scope( (int) $email->user_id ) : null;
			return Producer::with_origin(
				$origin,
				static fn () => null !== $scope ? Producer::within( $scope, $send ) : $send()
			);
		};
	}

	/**
	 * Remember one native WordPress reset message.
	 *
	 * @param  array<string, mixed> $email Native retrieve_password() notification.
	 * @param string               $key Native generated key, retained by the core writer.
	 * @param string               $login Native login, retained by the core writer.
	 * @param \WP_User|null        $user Native user bound to the critical pre-reservation.
	 * @return array<string, mixed> Unchanged notification.
	 */
	public function password_reset( array $email, string $key = '', string $login = '', ?\WP_User $user = null ): array {
		unset( $key, $login );
		if ( $user instanceof \WP_User ) {
			ResetNotice::bind( $email, $user ); }
		Producer::remember( $email, 'password_reset' );
		return $email;
	}

	/** Core profile notifications substitute placeholders after their native filter.
	 *
	 * @param array<string,mixed> $email Native notification template.
	 * @param array<string,mixed> $user Authoritative original account.
	 * @param array<string,mixed> $updated Native updated data.
	 * @return array<string,mixed> Original native template.
	 */
	public function account_change( array $email, array $user, array $updated ): array {
		$final = $email;
		$site  = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$text  = (string) ( $email['message'] ?? '' );
		foreach ( array(
			'###USERNAME###'    => (string) ( $user['user_login'] ?? '' ),
			'###ADMIN_EMAIL###' => (string) get_option( 'admin_email' ),
			'###NEW_EMAIL###'   => (string) ( $updated['user_email'] ?? '' ),
			'###EMAIL###'       => (string) ( $user['user_email'] ?? '' ),
			'###SITENAME###'    => $site,
			'###SITEURL###'     => home_url(),
		) as $key => $value ) {
			$text = str_replace( $key, $value, $text ); }
		$final['message'] = $text;
		$final['subject'] = sprintf( (string) ( $email['subject'] ?? '' ), $site );
		Producer::remember( $final, 'account_change' );
		return $email;
	}

	/** Native core administrator password-change notice has a formatted subject.
	 *
	 * @param array<string,mixed> $email Actual native notice.
	 * @param \WP_User            $user Account changed by core.
	 * @param string              $site Native decoded site name.
	 * @return array<string,mixed> Unchanged native notice.
	 */
	public function password_changed_admin( array $email, \WP_User $user, string $site ): array {
		$final            = $email;
		$final['subject'] = wp_specialchars_decode( sprintf( (string) ( $email['subject'] ?? '' ), $site ) );
		Producer::remember( $final, 'account_password_security_notice' );
		return $email;
	}
}
