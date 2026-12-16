<?php
/**
 * The company address form.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use WC_Customer;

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
