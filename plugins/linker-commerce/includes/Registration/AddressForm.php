<?php
/**
 * The company address form.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use WC_Customer;
use WP_Error;

/**
 * A German address has no state: WooCommerce's German address format has none
 * ({postcode} {city}), and WooCommerce already hides the field for Austria.
 * So the form asks no state for Germany, and the shop's own address counts
 * without its state (stored as DE:DE-ST, Saxony-Anhalt). WooCommerce derives a
 * new customer's address from the shop's: with the state, every customer would
 * start in Saxony-Anhalt, and every German customer elsewhere would count as
 * outside the shop's location, with "estimated for Germany" beside the VAT.
 */
final class AddressForm {
	/**
	 * Only the contact fields involved in the current native account update.
	 *
	 * @var array{id:int, before:array<string,string>, after:array<string,string>}|null
	 */
	private ?array $profile = null;

	/**
	 * Capture the old identity before Woo updates the user and copies the
	 * new personal details into the billing address. Never keep credentials.
	 *
	 * @param WP_Error $errors Native account validation errors.
	 * @param object   $user   Validated profile update.
	 */
	public function remember_profile( WP_Error $errors, object $user ): void {
		$this->profile = null;
		$owner         = wp_get_current_user();
		if ( ! $owner->ID || ! isset( $user->ID, $user->first_name, $user->last_name ) || (int) $user->ID !== $owner->ID || $errors->has_errors() || wc_notice_count( 'error' ) ) {
			return;
		}
		$this->profile = array(
			'id'     => $owner->ID,
			'before' => array(
				'email'      => (string) $owner->user_email,
				'first_name' => (string) $owner->first_name,
				'last_name'  => (string) $owner->last_name,
			),
			'after'  => array(
				'email'      => (string) ( $user->user_email ?? '' ),
				'first_name' => (string) $user->first_name,
				'last_name'  => (string) $user->last_name,
			),
		);
	}

	/**
	 * Keep an independently addressed recipient. A shared mailbox follows
	 * the login, but a separate contact's two name fields belong together.
	 * Company edits, checkout and staff changes have no pending profile.
	 *
	 * @param WC_Customer $customer Customer about to be saved.
	 */
	public function preserve_company_contact( WC_Customer $customer ): void {
		$profile = $this->profile;
		if ( null === $profile || $profile['id'] !== $customer->get_id() ) {
			return;
		}
		$this->profile = null;
		$changed       = $customer->get_changes()['billing'] ?? array();
		if ( ! $changed ) {
			return;
		}
		$billing   = $customer->get_data()['billing'];
		$old       = $profile['before'];
		$separate  = '' !== $billing['email'] && 0 !== strcasecmp( $billing['email'], $old['email'] );
		$name      = trim( $billing['first_name'] . ' ' . $billing['last_name'] );
		$keep_name = $separate || ( '' !== $name && trim( $old['first_name'] . ' ' . $old['last_name'] ) !== $name );
		// Only undo a copy from the profile, never an unrelated address change.
		$copied = static fn( string $key ): bool => isset( $changed[ $key ] ) && $changed[ $key ] === $profile['after'][ $key ];
		if ( $separate && $copied( 'email' ) ) {
			$customer->set_billing_email( $billing['email'] );
		}
		if ( $keep_name && $copied( 'first_name' ) ) {
			$customer->set_billing_first_name( $billing['first_name'] );
		}
		if ( $keep_name && $copied( 'last_name' ) ) {
			$customer->set_billing_last_name( $billing['last_name'] );
		}
	}


	/**
	 * Add the verification website to the account editor only. It is not an inquiry field.
	 *
	 * @param array<string, array<string, mixed>> $fields  Woo address fields.
	 * @param string                              $type    Address type.
	 * @return array<string, array<string, mixed>>
	 */
	public function company_fields( array $fields, string $type ): array {
		if ( 'billing' === $type ) {
			$fields[ Website::META ] = Website::field() + array(
				'priority' => 32,
				'value'    => (string) get_user_meta( get_current_user_id(), Website::META, true ),
			);
		}
		return $fields;
	}

	/**
	 * Attach the change to Woo's verified edit-address save, never a separate write.
	 * Forms opened before the field was introduced must not clear the website.
	 *
	 * @param int                  $user_id  Owner of the native address form.
	 * @param string               $type     Address type.
	 * @param array<string, mixed> $fields   Address fields.
	 * @param WC_Customer          $customer The customer Woo will save after validation.
	 */
	public function validate_company( int $user_id, string $type, array $fields, WC_Customer $customer ): void {
		if ( 'billing' !== $type ) {
			return;
		}
		// Woo has verified the edit-address nonce before dispatching this hook.
		if ( ! isset( $_POST[ Website::META ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$value = wc_get_post_data_by_key( Website::META );
		if ( ! is_string( $value ) || ( '' !== $value && ! Website::valid( $value ) ) ) {
			wc_add_notice( __( 'Enter a web address such as example.com.', 'linker-commerce' ), 'error' );
			return;
		}
		if ( '' === $value && '' !== (string) $customer->get_meta( Website::META ) && '' === trim( (string) $customer->get_meta( VatVerdict::VAT_META ) ) ) {
			wc_add_notice( __( 'Enter your company website or VAT ID, so we can verify your company.', 'linker-commerce' ), 'error' );
			return;
		}
		$customer->update_meta_data( Website::META, Website::normalize( $value ) );
	}


	/**
	 * The shop's location without a German state; runs on option_woocommerce_default_country.
	 *
	 * @param mixed $location Stored "Country" or "Country:State".
	 * @return mixed
	 */
	public function base_location( $location ) {
		return is_string( $location ) && str_starts_with( $location, 'DE:' ) ? 'DE' : $location;
	}

	/**
	 * No state field for German addresses; runs on woocommerce_get_country_locale.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $locale Address field rules by country.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function country_locale( array $locale ): array {
		$locale['DE']['state']['required'] = false;
		$locale['DE']['state']['hidden']   = true;
		return $locale;
	}
}
