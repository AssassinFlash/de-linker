<?php
/**
 * Tests the anonymous paid-search counter and first-party attribution types.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Landing;

use DateTimeImmutable;
use Linker\Commerce\Landing\Schema;
use Linker\Commerce\Tests\TestCase;
use Mockery;

/** Berlin-day bucketing and bounded dimensions.
 *
 * @covers \Linker\Commerce\Landing\Schema
 */
final class LandingSchemaTest extends TestCase {
	/** Click identifiers and submitted campaign names have distinct alphabets. */
	public function test_click_classification_and_first_party_campaign_fields(): void {
		$input = array(
			'gclid'        => 'bad space',
			'gbraid'       => 'verified-B_2',
			'wbraid'       => 'W-3',
			'utm_campaign' => 'DACH – Gewerbe in Köln',
			'utm_source'   => "bad\nvalue",
			'utm_content'  => str_repeat( 'ö', 190 ),
			'utm_term'     => str_repeat( 'ü', 191 ),
		);
		$tags  = Schema::attribution( $input );
		self::assertSame( '', $tags['gclid'] );
		self::assertSame( '', $tags['utm_source'] );
		self::assertSame( '', $tags['utm_term'] );
		self::assertSame( $input['utm_campaign'], $tags['utm_campaign'] );
		self::assertSame( $input['utm_content'], $tags['utm_content'] );
		self::assertSame( 'gbraid', Schema::click_kind( $input ) );
		self::assertSame( 'utm_only', Schema::click_kind( array( 'utm_term' => 'über 30 kW' ) ) );
		self::assertSame( 'direct', Schema::click_kind( array( 'gclid' => str_repeat( 'A', 129 ) ) ) );
	}

	/** Date rollover follows Berlin through winter and summer. */
	public function test_berlin_date_and_bot_bucket(): void {
		self::assertSame( '2026-12-12', Schema::day( new DateTimeImmutable( '2026-12-11T23:05:00Z' ) ) );
		self::assertSame( '2026-07-12', Schema::day( new DateTimeImmutable( '2026-07-11T22:05:00Z' ) ) );
		self::assertTrue( Schema::is_bot( 'AdsBot-Google-Mobile' ) );
		self::assertTrue( Schema::is_bot( 'Mozilla HeadlessChrome' ) );
		self::assertFalse( Schema::is_bot( 'Mozilla Chrome Mobile' ) );
	}

	/** One upsert on a bounded set of identifiers, with no visitor values in SQL. */
	public function test_only_declared_dimensions_reach_the_atomic_counter(): void {
		$db         = Mockery::mock( \stdClass::class );
		$db->prefix = 'wp_';
		$db->expects( 'prepare' )->once()->with( Mockery::pattern( '/ON DUPLICATE KEY UPDATE %i = %i \+ 1/' ), 'wp_linker_lp_daily_stats', 'php_arrivals', Schema::day(), 'de', 'direct', 'bot', 'php_arrivals', 'php_arrivals' )->andReturn( 'prepared' );
		$db->expects( 'query' )->with( 'prepared' )->once()->andReturn( 1 );
		$previous        = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = $db;
		try {
			self::assertFalse( Schema::increment( 'gclid', 'de', 'gclid', false ) );
			self::assertFalse( Schema::increment( 'js_arrivals', 'fr', 'direct', true ) );
			self::assertFalse( Schema::increment( 'inquiries', 'en', 'visitor-token', false ) );
			self::assertTrue( Schema::record_php_arrival( 'de', 'direct', true ) );
		} finally {
			$GLOBALS['wpdb'] = $previous;
		}
	}
}
