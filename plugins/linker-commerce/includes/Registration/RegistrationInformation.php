<?php
/**
 * Reads saved registration information from the registration/Woo field definitions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use WC_Customer;
use WP_User;

/** One field reader for the review cards; adding a registration field adds a row. */
final class RegistrationInformation {

	/**
	 * Uses the actual form's definitions, not a second list of registration fields.
	 *
	 * @param RegistrationFields $fields Public form definitions.
	 */
	public function __construct( private readonly RegistrationFields $fields = new RegistrationFields() ) {}

	/**
	 * Saved public registration/billing values, never arbitrary user meta.
	 *
	 * @param WP_User $user Customer.
	 * @return list<array{key: string, label: string, value: string, website: bool}>
	 */
	public function rows( WP_User $user ): array {
		$customer = new WC_Customer( $user->ID );
		return $this->customer_rows( $customer, $user );
	}

	/**
	 * Bind an assessment to the saved codes, never to translated labels or option order.
	 *
	 * @param WP_User $user Customer.
	 * @return array<string,string>
	 */
	public function facts( WP_User $user ): array {
		$facts = array();
		foreach ( $this->saved_fields( new WC_Customer( $user->ID ), 'edit' ) as $key => [ , $value ] ) {
			$facts[ $key ] = $value;
		}
		$facts['user_email']      = $user->user_email;
		$facts['user_registered'] = $user->user_registered;
		ksort( $facts, SORT_STRING );
		return $facts;
	}

	/**
	 * Render prospective native fields without creating a user or checking VIES.
	 *
	 * @param array<string,string> $values Validated public business fields.
	 * @param WP_User              $user Prospective public identity, without a password.
	 * @return list<array{key:string,label:string,value:string,website:bool}>
	 */
	public function prospective( array $values, WP_User $user ): array {
		$customer = new WC_Customer();
		foreach ( array( 'billing_company', 'billing_first_name', 'billing_last_name', 'billing_country' ) as $property ) {
			$setter = 'set_' . $property;
			$customer->$setter( $values[ $property ] ?? '' );
		}
		$customer->update_meta_data( Website::META, Website::normalize( $values[ Website::META ] ?? '' ) );
		$customer->update_meta_data( VatVerdict::VAT_META, VatNumber::normalize( $values[ VatVerdict::VAT_META ] ?? '' ) );
		$customer->update_meta_data( CustomerRole::META, $values[ CustomerRole::META ] ?? '' );
		return $this->customer_rows( $customer, $user );
	}

	/**
	 * Only populated public fields, before applying presentation labels.
	 *
	 * @param WC_Customer $customer Native customer values; never saved here.
	 * @param string      $context Woo read context. Only the staff-facing rows apply view filters.
	 * @return \Generator<string,array{array<string,mixed>,string}>
	 */
	private function saved_fields( WC_Customer $customer, string $context = 'view' ): \Generator {
		$country = $customer->get_billing_country( $context );
		$billing = $customer->get_billing( $context );
		$fields  = $this->fields->fields( $country ) + WC()->countries->get_address_fields( $country, 'billing_' );
		foreach ( $fields as $key => $field ) {
			if ( in_array( $field['type'] ?? '', array( 'password', 'hidden' ), true ) ) {
				continue;
			}
			$property = str_starts_with( $key, 'billing_' ) ? substr( $key, strlen( 'billing_' ) ) : '';
			$value    = '' !== $property && array_key_exists( $property, $billing ) ? $billing[ $property ] : $customer->get_meta( $key, true, $context );
			if ( ! is_scalar( $value ) || '' === (string) $value ) {
				continue;
			}
			yield $key => array( $field, (string) $value );
		}
	}

	/**
	 * Both native saved and prospective messages use the same field definitions.
	 *
	 * @param WC_Customer $customer Native customer values; never saved here.
	 * @param WP_User     $user Public identity.
	 * @return list<array{key:string,label:string,value:string,website:bool}>
	 */
	private function customer_rows( WC_Customer $customer, WP_User $user ): array {
		$rows = array();
		foreach ( $this->saved_fields( $customer ) as $key => [ $field, $value ] ) {
			if ( CustomerRole::META === $key ) {
				$value = CustomerRole::label( $value );
			} elseif ( 'billing_country' === $key ) {
				$value = WC()->countries->get_countries()[ $value ] ?? $value;
			} elseif ( isset( $field['options'] ) && is_array( $field['options'] ) && isset( $field['options'][ $value ] ) && is_scalar( $field['options'][ $value ] ) ) {
				$value = (string) $field['options'][ $value ];
			}
			$rows[] = array(
				'key'     => $key,
				'label'   => wp_strip_all_tags( (string) ( $field['label'] ?? $key ) ),
				'value'   => $value,
				'website' => ( 'url' === ( $field['type'] ?? '' ) || str_contains( $key, 'website' ) ) && in_array( wp_parse_url( $value, PHP_URL_SCHEME ), array( 'http', 'https' ), true ),
			);
		}
		$rows[] = array(
			'key'     => 'user_email',
			'label'   => __( 'Login email', 'linker-commerce' ),
			'value'   => $user->user_email,
			'website' => false,
		);
		$rows[] = array(
			'key'     => 'user_registered',
			'label'   => __( 'Registered', 'linker-commerce' ),
			'value'   => get_date_from_gmt( $user->user_registered, 'Y-m-d H:i' ),
			'website' => false,
		);
		return $rows;
	}
}
