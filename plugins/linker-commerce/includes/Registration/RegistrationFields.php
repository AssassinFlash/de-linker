<?php
/**
 * The registration form and its read-only consumers share these field definitions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

/** Only fields on the public registration form for the selected billing country. */
class RegistrationFields {

	/**
	 * The fields, in WooCommerce's form field format. Labels and rules of the
	 * name fields are WooCommerce's own for the chosen country.
	 *
	 * @param string $country Country whose address rules apply.
	 * @return array<string, array<string, mixed>>
	 */
	public function fields( string $country ): array {
		$address = WC()->countries->get_address_fields( $country, 'billing_' );
		$fields  = array(
			'billing_company'    => array(
				'label'        => __( 'Company name', 'linker-commerce' ),
				'required'     => true,
				'autocomplete' => 'organization',
				'class'        => array( 'form-row-wide' ),
			),
			'billing_country'    => array(
				'type'         => 'linker_country',
				'label'        => $address['billing_country']['label'] ?? __( 'Country / Region', 'linker-commerce' ),
				'required'     => true,
				'autocomplete' => 'country',
				'options'      => CountryOptions::all(),
				'class'        => array( 'form-row-wide' ),
			),
			CustomerRole::META   => array(
				// RoleField renders the options, each native input nested inside
				// its own label (#351); WooCommerce's own radio markup keeps the
				// input a sibling of the label, which the pill design could only
				// dress by hiding the input off pointer events.
				'type'     => RoleField::TYPE,
				'label'    => __( 'Business type', 'linker-commerce' ),
				'required' => true,
				'options'  => CustomerRole::options(),
				'class'    => array( 'form-row-wide' ),
			),
			Website::META        => array(
				'type'              => 'text',
				'label'             => __( 'Company website', 'linker-commerce' ),
				'required'          => false,
				'placeholder'       => 'example.com',
				'autocomplete'      => 'url',
				// The accepted values include a bare host (example.com), which a
				// type=url field rejects in the browser before our own check runs.
				// Website::valid() is the validator; inputmode keeps the phone
				// keyboard on the URL layout.
				'custom_attributes' => array( 'inputmode' => 'url' ),
				'class'             => array( 'form-row-wide' ),
			),
			VatVerdict::VAT_META => array(
				'label'       => __( 'VAT ID', 'linker-commerce' ),
				'required'    => false,
				'description' => __( 'We check EU VAT IDs in the European Commission\'s VIES system.', 'linker-commerce' ),
				'class'       => array( 'form-row-wide' ),
			),
		);
		foreach ( array( 'billing_first_name', 'billing_last_name' ) as $key ) {
			if ( isset( $address[ $key ] ) && is_array( $address[ $key ] ) ) {
				$fields[ $key ]             = $address[ $key ];
				$fields[ $key ]['required'] = true;
			}
		}
		return $fields;
	}
}
