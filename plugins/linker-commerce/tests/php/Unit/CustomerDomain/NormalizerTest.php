<?php
/**
 * Customer entity evidence normalization.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\CustomerDomain;

use Linker\Commerce\CustomerDomain\Normalizer;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Normalized keys stay stable and pseudonymous.
 *
 * @covers \Linker\Commerce\CustomerDomain\Normalizer
 */
final class NormalizerTest extends TestCase {

	/** Company spelling differences produce one comparison key. */
	public function test_company_key_is_case_and_punctuation_insensitive(): void {
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		self::assertSame( 'linker technologie gmbh', Normalizer::company_key( '  Linker-Technologie GmbH  ' ) );
		self::assertSame( Normalizer::company_key( 'Linker Technology GmbH' ), Normalizer::company_key( 'LINKER TECHNOLOGY GMBH' ) );
	}

	/** VAT keys retain country identity and strip formatting only. */
	public function test_vat_key_is_country_bound(): void {
		self::assertSame( 'de123456789', Normalizer::vat_key( 'DE 123 456 789' ) );
		self::assertSame( 'at123456789', Normalizer::vat_key( 'ATU123456789' ) );
		self::assertNotSame( Normalizer::vat_key( 'DE123456789' ), Normalizer::vat_key( 'AT123456789' ) );
	}

	/** Email keys are deterministic HMACs and do not expose the address. */
	public function test_email_key_is_pseudonymous(): void {
		WP_Mock::userFunction( 'wp_salt' )->with( 'auth' )->andReturn( 'unit-salt' );
		$key = Normalizer::email_key( ' Buyer@Example.TEST ' );
		self::assertSame( hash_hmac( 'sha256', 'customer-email|buyer@example.test', 'unit-salt' ), $key );
		self::assertStringNotContainsString( 'example.test', $key );
	}
}
