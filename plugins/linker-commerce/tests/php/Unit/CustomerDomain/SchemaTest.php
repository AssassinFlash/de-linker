<?php
/**
 * Customer-domain storage schema contract.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\CustomerDomain;

use Linker\Commerce\CustomerDomain\Schema;
use Linker\Commerce\Tests\TestCase;

/**
 * Customer-domain DDL remains indexed and explicit.
 *
 * @covers \Linker\Commerce\CustomerDomain\Schema
 */
final class SchemaTest extends TestCase {

	/** The relationship tables carry indexed opaque keys and review state. */
	public function test_statements_define_entity_group_membership_and_inquiry_tables(): void {
		$statements = Schema::statements( 'wp_' );
		self::assertCount( 4, $statements );
		self::assertStringContainsString( 'wp_linker_customer_groups', $statements['groups'] );
		self::assertStringContainsString( 'wp_linker_customer_entities', $statements['entities'] );
		self::assertStringContainsString( 'wp_linker_customer_members', $statements['members'] );
		self::assertStringContainsString( 'wp_linker_customer_inquiries', $statements['inquiries'] );
		self::assertStringContainsString( 'UNIQUE KEY entity_user', $statements['members'] );
		self::assertStringContainsString( 'KEY match_state', $statements['inquiries'] );
		self::assertStringContainsString( 'company_key varchar(190)', $statements['entities'] );
		self::assertStringContainsString( 'KEY member_email', $statements['members'] );
	}
}
