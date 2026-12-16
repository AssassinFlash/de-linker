<?php
/**
 * Reply details for an account holder continuing a previous inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use WC_Order;

/** Suggest contacts only after the original inquiry's ownership has been verified. */
final class ReplyContacts {

	/**
	 * Keep the original company. When the addresses differ the customer chooses
	 * a reply contact or fills in the normal editable fields without JavaScript.
	 *
	 * @param WC_Order                                       $order   Verified original inquiry.
	 * @param array{name:string,email:string,company:string} $account Current account details.
	 * @return array{defaults:array{name:string,email:string,company:string},choices:string}
	 */
	public static function for_inquiry( WC_Order $order, array $account ): array {
		$original = array(
			'name'    => trim( $order->get_formatted_billing_full_name() ),
			'email'   => $order->get_billing_email(),
			'company' => $order->get_billing_company(),
		);
		if ( '' === $original['email'] || '' === $account['email'] || 0 === strcasecmp( $original['email'], $account['email'] ) ) {
			return array(
				'defaults' => $original,
				'choices'  => '',
			);
		}

		$choices = '<fieldset class="linker-reply-contacts"><legend>' . esc_html__( 'Where should we reply?', 'linker-commerce' ) . '</legend>'
			. '<div class="linker-reply-options">'
			. self::contact( __( 'This inquiry', 'linker-commerce' ), $original )
			. self::contact( __( 'My account', 'linker-commerce' ), $account )
			. '</div><p>' . esc_html__( 'You can also enter a different name and email address below.', 'linker-commerce' ) . '</p></fieldset>';
		return array(
			'defaults' => array(
				'name'    => '',
				'email'   => '',
				'company' => $original['company'],
			),
			'choices'  => $choices,
		);
	}

	/**
	 * Render readable contact details even without the optional fill buttons.
	 *
	 * @param string                          $label   Contact source.
	 * @param array{name:string,email:string} $contact Contact details.
	 */
	private static function contact( string $label, array $contact ): string {
		return '<div data-reply-contact><strong>' . esc_html( $label ) . '</strong>'
			. '<span data-contact-name>' . esc_html( $contact['name'] ) . '</span>'
			. '<span data-contact-email>' . esc_html( $contact['email'] ) . '</span></div>';
	}
}
