<?php
/**
 * Brand replies need the same two current revisions as the service's last check.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Integration;

/**
 * Exercise the real catalogue, including a second turn with a warm public cache.
 *
 * @coversNothing
 */
final class GenieBrandPublicationTest extends SiteTestCase {
	/** A visitor can receive brand cards without bypassing the final Woo check. */
	public function test_brand_cards_keep_both_revisions_after_scoping(): void {
		$script = <<<'PHP'
		wp_set_current_user( 0 );
		$results = array();
		foreach ( array( 'goodwe', 'saj' ) as $brand ) {
			foreach ( array( 'en', 'de' ) as $language ) {
				$context = \Linker\Tools\Genie\ChatCatalog::context( $brand, $language );
				$catalog = \Linker\Tools\Genie\ChatCatalog::scope( $context['publication'], $context['brand_products'] ?? array() );
				$check   = \Linker\Commerce\Products\Publication::current_revisions();
				$results[] = array(
					$context['brand_query'] ?? '',
					$language,
					count( $catalog['products'] ),
					$catalog['revision_check'] ?? null,
					$catalog['source_revision'] === $check['source_revision'],
					! empty( $catalog['model_identity_revision'] ) && $catalog['model_identity_revision'] === $check['model_identity_revision'],
				);
			}
		}
		echo wp_json_encode( $results );
		PHP;
		$rows   = json_decode( self::wp( array( 'eval', $script ) ), true );
		$this->assertIsArray( $rows );
		$this->assertCount( 4, $rows );
		foreach ( array_values( $rows ) as $i => $row ) {
			$this->assertSame( $i < 2 ? 'goodwe' : 'saj', $row[0] );
			$this->assertSame( 0 === $i % 2 ? 'en' : 'de', $row[1] );
			$this->assertGreaterThan( 0, $row[2] );
			$this->assertLessThanOrEqual( 3, $row[2] );
			$this->assertSame( 1, $row[3] );
			$this->assertTrue( $row[4], 'The public catalogue revision must match.' );
			$this->assertTrue( $row[5], 'The model identity revision must match.' );
		}
	}
}
