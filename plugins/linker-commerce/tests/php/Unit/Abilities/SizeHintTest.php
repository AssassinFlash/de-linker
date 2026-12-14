<?php
/**
 * Tests for linker/size-hint.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Abilities;

use Linker\Commerce\Abilities\SizeHint;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Tests for SizeHint: the configurator URL, not a second engine.
 *
 * @covers \Linker\Commerce\Abilities\SizeHint
 */
final class SizeHintTest extends TestCase {

	/**
	 * Home URL and query arguments behave as WordPress does for these values.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::passthruFunction( '__' );
		WP_Mock::userFunction( 'urlencode_deep' )->andReturnUsing( static fn ( array $values ): array => array_map( 'urlencode', $values ) );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution-configurator' )->andReturn( new \WP_Post( (object) array( 'ID' => 41 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 41, 'de' )->andReturn( 42 )->byDefault();
		WP_Mock::userFunction( 'get_post' )->with( 42 )->andReturn(
			new \WP_Post(
				(object) array(
					'ID'        => 42,
					'post_type' => 'page',
				)
			)
		)->byDefault();
		WP_Mock::userFunction( 'get_the_title' )->with( 42 )->andReturn( 'Lösungskonfigurator' );
		WP_Mock::userFunction( 'get_permalink' )->with( 42 )->andReturn( 'https://de-linker.com/de/loesungskonfigurator/' )->byDefault();
		WP_Mock::userFunction(
			'home_url',
			array(
				'return' => static fn ( string $path = '' ): string => 'https://de-linker.com' . $path,
			)
		);
		WP_Mock::userFunction(
			'add_query_arg',
			array(
				'return' => static function ( array $query, string $url ): string {
					// WordPress expects new query values to be encoded by the caller.
					$pairs = array();
					foreach ( $query as $key => $value ) {
						$pairs[] = $key . '=' . $value;
					}
					return $url . '?' . implode( '&', $pairs );
				},
			)
		);
	}

	/**
	 * Pre-fills the Solution Configurator; does not call the engine.
	 */
	public function test_builds_the_configurator_url(): void {
		$result = ( new SizeHint() )->execute(
			array(
				'pv_kwp'          => 10,
				'annual_load_kwh' => 4000,
				'phase'           => 3,
				'backup'          => 'needed',
				'plz'             => '80538',
			)
		);

		$this->assertStringContainsString( '/solution-configurator/', $result['configurator_url'] );
		$this->assertStringContainsString( 'pv_kwp=10', $result['configurator_url'] );
		$this->assertStringContainsString( 'annual_kwh=4000', $result['configurator_url'] );
		$this->assertStringContainsString( 'phase=3', $result['configurator_url'] );
		$this->assertStringContainsString( 'plz=80538', $result['configurator_url'] );
		$this->assertStringContainsString( 'Postal code 80538', $result['summary'] );
		$this->assertStringContainsString( '10 kWp PV', $result['summary'] );
		$this->assertStringNotContainsString( 'lang', $result['configurator_url'] );
		$this->assertTrue( ( new SizeHint() )->can_execute() );
		$schema = ( new SizeHint() )->args()['output_schema'];
		$this->assertSame( array( 'summary', 'configurator_url' ), $schema['required'] );
		$input_schema = ( new SizeHint() )->args()['input_schema'];
		$this->assertSame( 'string', $input_schema['properties']['plz']['type'] );
		$this->assertSame( 1, $input_schema['properties']['plz']['minLength'] );
		$this->assertSame( 4096, $input_schema['properties']['plz']['maxLength'] );
		$this->assertArrayNotHasKey( 'pattern', $input_schema['properties']['plz'] );
		$international = ( new SizeHint() )->execute( array( 'plz' => ' SW1A 1AA ' ) );
		$this->assertStringContainsString( 'plz=SW1A+1AA', $international['configurator_url'] );
		$this->assertSame( 'Open the Solution Configurator with Postal code SW1A 1AA.', $international['summary'] );
	}

	/**
	 * An empty call, and a call that only carries the service language, both
	 * open the configurator with no query (#393). lang is not a stated field.
	 */
	public function test_empty_object_and_lang_are_accepted(): void {
		$schema = ( new SizeHint() )->args()['input_schema'];

		$this->assertSame( array(), $schema['default'] );
		$this->assertFalse( $schema['additionalProperties'] );
		$this->assertSame( array(), $schema['required'] ?? array() );
		$this->assertSame(
			array(
				'type' => 'string',
				'enum' => array( 'en', 'de' ),
			),
			$schema['properties']['lang']
		);

		$bare     = ( new SizeHint() )->execute( array() );
		$with_en  = ( new SizeHint() )->execute( array( 'lang' => 'en' ) );
		$with_de  = ( new SizeHint() )->execute( array( 'lang' => 'de' ) );
		$expected = array(
			'summary'          => 'Open the Solution Configurator.',
			'configurator_url' => 'https://de-linker.com/solution-configurator/',
		);
		$this->assertSame( $expected, $bare );
		$this->assertSame( $expected, $with_en );
		$this->assertSame( 'https://de-linker.com/de/loesungskonfigurator/', $with_de['configurator_url'] );

		$stated = ( new SizeHint() )->execute(
			array(
				'lang'   => 'en',
				'pv_kwp' => 12,
			)
		);
		$this->assertSame(
			'https://de-linker.com/solution-configurator/?pv_kwp=12&step=roof',
			$stated['configurator_url']
		);
		$this->assertStringNotContainsString( 'lang=', $stated['configurator_url'] );
	}

	/**
	 * Language selects the public destination. Both forms take the same inputs.
	 */
	public function test_a_german_hint_uses_the_translated_page_with_the_same_fields(): void {
		$stated  = array(
			'pv_kwp'          => 10,
			'annual_load_kwh' => 4500,
			'phase'           => 3,
			'backup'          => 'needed',
			'plz'             => '80538',
		);
		$english = ( new SizeHint() )->execute( $stated );
		$german  = ( new SizeHint() )->execute( (object) ( $stated + array( 'lang' => 'de' ) ) );
		$query   = '?pv_kwp=10&annual_kwh=4500&phase=3&backup=needed&plz=80538&step=roof';
		$this->assertSame( 'https://de-linker.com/solution-configurator/' . $query, $english['configurator_url'] );
		$this->assertSame( 'https://de-linker.com/de/loesungskonfigurator/' . $query, $german['configurator_url'] );
		$this->assertSame( $english['summary'], $german['summary'] );
	}

	/** A missing translation must leave the public source button usable. */
	public function test_a_missing_twin_preserves_the_original_destination(): void {
		WP_Mock::userFunction( 'pll_get_post' )->with( 41, 'de' )->andReturn( 0 );
		$result = ( new SizeHint() )->execute( array( 'lang' => 'de' ) );
		$this->assertSame( 'https://de-linker.com/solution-configurator/', $result['configurator_url'] );
	}

	/** Withdrawing a translated page must not discard the customer's inputs. */
	public function test_a_draft_twin_keeps_the_prefill_on_the_english_page(): void {
		WP_Mock::userFunction( 'get_post' )->with( 42 )->andReturn(
			new \WP_Post(
				(object) array(
					'ID'          => 42,
					'post_type'   => 'page',
					'post_status' => 'draft',
				)
			)
		);
		$result = ( new SizeHint() )->execute(
			array(
				'lang'            => 'de',
				'annual_load_kwh' => 4200,
			)
		);
		$this->assertSame( 'https://de-linker.com/solution-configurator/?annual_kwh=4200', $result['configurator_url'] );
	}

	/** The location stays one value even with query delimiters. */
	public function test_the_native_permalink_and_single_location_value_are_preserved(): void {
		WP_Mock::userFunction( 'get_permalink' )->with( 42 )->andReturn( 'https://site.test/shop/de/loesungskonfigurator/' );
		$result = ( new SizeHint() )->execute(
			array(
				'lang'   => 'de',
				'phase'  => 3,
				'plz'    => 'A+B &phase=1#5%',
				'pv_kwp' => 12.5,
			)
		);
		$this->assertSame( 'https://site.test/shop/de/loesungskonfigurator/?pv_kwp=12.5&phase=3&plz=A%2BB+%26phase%3D1%235%25&step=roof', $result['configurator_url'] );
		$this->assertStringContainsString( 'Postal code A+B &phase=1#5%', $result['summary'] );
	}

	/**
	 * The query mapping genie looks up (#365 round 2).
	 *
	 * The file services/genie/tests/fixtures/size-hint-urls.json is produced
	 * by this class with the public page doubles above. The Python tests read that file
	 * and do not reimplement (string)(float), the annual_kwh rename, or the
	 * whitelist.
	 */
	public function test_the_committed_fixture_is_the_query_mapping(): void {
		$path    = dirname( __DIR__, 6 ) . '/services/genie/tests/fixtures/size-hint-urls.json';
		$fixture = json_decode( (string) file_get_contents( $path ), true );
		$this->assertIsArray( $fixture );
		$this->assertNotEmpty( $fixture['cases'] );
		foreach ( $fixture['cases'] as $case ) {
			$result = ( new SizeHint() )->execute( $case['input'] );
			$this->assertSame( $case['configurator_url'], $result['configurator_url'] );
		}
	}
}
