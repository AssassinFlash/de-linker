<?php
/**
 * Tests for business types.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Registration;

use Linker\Commerce\Registration\CustomerRole;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Tests for CustomerRole.
 *
 * @covers \Linker\Commerce\Registration\CustomerRole
 */
final class CustomerRoleTest extends TestCase {

	/**
	 * Only current roles are offered. Staff can still read older accounts.
	 */
	public function test_options(): void {
		WP_Mock::passthruFunction( '__' );

		$this->assertSame(
			array(
				'installer'   => 'Electrical installer',
				'epc'         => 'EPC contractor & system integrator',
				'ci_operator' => 'Commercial & industrial operator',
			),
			CustomerRole::options()
		);
		$this->assertSame( 'EPC contractor & system integrator', CustomerRole::label( 'epc' ) );
		$this->assertSame( 'Distributor', CustomerRole::label( 'distributor' ) );
		$this->assertSame( '', CustomerRole::label( 'wholesaler' ) );
	}
}
