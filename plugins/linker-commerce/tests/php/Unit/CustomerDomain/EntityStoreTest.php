<?php
/**
 * Customer entity ledger reads.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\CustomerDomain;

use Linker\Commerce\CustomerDomain\EntityStore;
use Linker\Commerce\Tests\TestCase;

/**
 * Entity candidates are read in a bounded number of database round trips.
 *
 * @covers \Linker\Commerce\CustomerDomain\EntityStore
 */
final class EntityStoreTest extends TestCase {
	/** Member enrichment uses one query and keeps entity and member ordering intact. */
	public function test_entities_batches_member_lookup_without_changing_the_candidate_shape(): void {
		$entity_rows       = array(
			array(
				'id'          => '11',
				'legal_name'  => 'Alpha GmbH',
				'company_key' => 'alpha-gmbh',
				'country'     => 'DE',
				'vat_key'     => 'vat-alpha',
			),
			array(
				'id'          => '22',
				'legal_name'  => 'Beta Ltd',
				'company_key' => 'beta-ltd',
				'country'     => 'GB',
				'vat_key'     => 'vat-beta',
			),
		);
		$member_rows       = array(
			array(
				'entity_id' => '22',
				'user_id'   => '31',
				'email_key' => 'buyer-beta',
			),
			array(
				'entity_id' => '11',
				'user_id'   => '17',
				'email_key' => 'buyer-alpha',
			),
			array(
				'entity_id' => '11',
				'user_id'   => 'not-a-user-id',
				'email_key' => '',
			),
		);
		$database          = new class( $entity_rows, $member_rows ) extends \wpdb {
			/**
			 * Entity rows returned by the fake database.
			 *
			 * @var list<array<string,mixed>>
			 */
			public array $entity_rows;
			/**
			 * Member rows returned by the fake database.
			 *
			 * @var list<array<string,mixed>>
			 */
			public array $member_rows;
			/**
			 * SQL statements observed by the fake database.
			 *
			 * @var list<string>
			 */
			public array $observed_queries = array();

			/**
			 * Store rows for the fake database.
			 *
			 * @param list<array<string,mixed>> $entity_rows Entity rows.
			 * @param list<array<string,mixed>> $member_rows Member rows.
			 */
			public function __construct( array $entity_rows, array $member_rows ) {
				$this->prefix      = 'wp_';
				$this->entity_rows = $entity_rows;
				$this->member_rows = $member_rows;
			}

			/**
			 * Prepare only the placeholders used by EntityStore's read.
			 *
			 * @param string $query Query containing placeholders.
			 * @param mixed  ...$args Placeholder values.
			 * @return string Prepared query.
			 */
			public function prepare( $query, ...$args ) {
				if ( 1 === count( $args ) && is_array( $args[0] ) ) {
					$args = $args[0];
				}
				$index = 0;
				return (string) preg_replace_callback(
					'/%([idsf])/',
					static function ( array $placeholder ) use ( $args, &$index ): string {
						$value = $args[ $index++ ] ?? '';
						if ( 'd' === $placeholder[1] ) {
							return (string) (int) $value;
						}
						if ( 'f' === $placeholder[1] ) {
							return (string) (float) $value;
						}
						return (string) $value;
					},
					$query
				);
			}

			/**
			 * Answer the two queries and record every round trip.
			 *
			 * @param string|null $query SQL query.
			 * @param mixed       $output Output mode.
			 * @return list<array<string,mixed>> Rows matching the query.
			 */
			public function get_results( $query = null, $output = OBJECT ) {
				$query                    = (string) $query;
				$this->observed_queries[] = $query;
				if ( str_contains( $query, 'linker_customer_entities' ) ) {
					return $this->entity_rows;
				}
				if ( ! str_contains( $query, 'linker_customer_members' ) ) {
					return array();
				}
				preg_match( '/IN \\(([^)]*)\\)/', $query, $matches );
				$ids = array_map( 'intval', explode( ',', $matches[1] ?? '' ) );
				return array_values(
					array_filter(
						$this->member_rows,
						static fn ( array $row ): bool => in_array( (int) $row['entity_id'], $ids, true )
					)
				);
			}
		};
		$previous_database = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb']   = $database;
		try {
			$method = new \ReflectionMethod( EntityStore::class, 'entities' );
			$result = $method->invoke( new EntityStore() );
		} finally {
			$GLOBALS['wpdb'] = $previous_database;
		}

		$this->assertSame(
			array(
				array(
					'id'          => 11,
					'user_ids'    => array( 17 ),
					'email_keys'  => array( 'buyer-alpha' ),
					'vat_key'     => 'vat-alpha',
					'company_key' => 'alpha-gmbh',
					'country'     => 'DE',
				),
				array(
					'id'          => 22,
					'user_ids'    => array( 31 ),
					'email_keys'  => array( 'buyer-beta' ),
					'vat_key'     => 'vat-beta',
					'company_key' => 'beta-ltd',
					'country'     => 'GB',
				),
			),
			$result
		);
		$this->assertCount( 2, $database->observed_queries );
		$this->assertStringContainsString( 'SELECT id,legal_name,company_key,country,vat_key FROM wp_linker_customer_entities', $database->observed_queries[0] );
		$this->assertStringContainsString( 'SELECT entity_id,user_id,email_key FROM wp_linker_customer_members WHERE entity_id IN (11,22)', $database->observed_queries[1] );
	}
}
