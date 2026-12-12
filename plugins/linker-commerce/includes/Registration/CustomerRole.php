<?php
/**
 * What kind of business a customer is.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

/**
 * The customer's business type at registration and on staff review cards.
 */
final class CustomerRole {

	/**
	 * Customer meta holding the business type.
	 */
	public const META = 'linker_customer_role';

	/**
	 * The business types by key.
	 *
	 * @return array<string, string>
	 */
	public static function options(): array {
		return array(
			'installer'   => __( 'Electrical installer', 'linker-commerce' ),
			'epc'         => __( 'EPC contractor & system integrator', 'linker-commerce' ),
			'ci_operator' => __( 'Commercial & industrial operator', 'linker-commerce' ),
		);
	}

	/**
	 * The name of a stored business type, '' for none.
	 *
	 * @param string $key Stored key.
	 */
	public static function label( string $key ): string {
		if ( 'distributor' === $key ) {
			return __( 'Distributor', 'linker-commerce' );
		}
		return self::options()[ $key ] ?? '';
	}
}
