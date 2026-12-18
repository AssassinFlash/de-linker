<?php
/**
 * Tests for the site search's scope.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products;

use Linker\Commerce\Products\SearchScope;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;
use WP_Query;

/**
 * Tests for SearchScope: a main search that names no post type is narrowed to
 * public pages, products and posts; an explicit journal request keeps control.
 *
 * @covers \Linker\Commerce\Products\SearchScope
 */
final class SearchScopeTest extends TestCase {


	/**
	 * What the last query was set to, when the scope set its post type.
	 *
	 * @var mixed
	 */
	private mixed $scoped = null;

	/**
	 * The scope listens on pre_get_posts.
	 */
	public function test_registers_the_query_filter(): void {
		$scope = new SearchScope();
		WP_Mock::expectFilterAdded( 'woocommerce_redirect_single_search_result', '__return_false' );
		WP_Mock::expectActionAdded( 'pre_get_posts', array( $scope, 'scope' ) );
		WP_Mock::expectFilterAdded( 'posts_search', array( $scope, 'include_models' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'posts_search_orderby', array( $scope, 'rank_power_matches' ), 10, 2 );
		$scope->register();
		$this->assertConditionsMet();
	}

	/**
	 * The same rated power wins over full-text results in both languages.
	 */
	public function test_power_matches_lead_without_replacing_native_relevance(): void {
		global $wpdb;
		$previous    = $wpdb;
		$wpdb        = Mockery::mock( \wpdb::class );
		$wpdb->posts = 'test_posts';
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		$scope = new SearchScope();
		try {
			foreach ( array( '10,0 kW', '10 kW' ) as $term ) {
				$query = $this->query( SearchScope::POST_TYPES, term: $term );
				$this->assertSame( "(test_posts.post_type = 'product') DESC, relevance", $scope->rank_power_matches( 'relevance', $query ) );
				$this->assertSame( "(test_posts.post_type = 'product') DESC", $scope->rank_power_matches( '', $query ) );
			}
		} finally {
			$wpdb = $previous;
		}
	}

	/**
	 * The new priority is confined to the public mixed power search.
	 */
	public function test_native_relevance_is_retained_elsewhere(): void {
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		$scope   = new SearchScope();
		$queries = array(
			$this->query( SearchScope::POST_TYPES, term: '100 kWh' ),
			$this->query( 'post', term: '10,0 kW' ),
			$this->query( 'product', term: '10,0 kW' ),
			$this->query( SearchScope::POST_TYPES, main: false, term: '10,0 kW' ),
		);
		foreach ( $queries as $query ) {
			$this->assertSame( 'relevance', $scope->rank_power_matches( 'relevance', $query ) );
		}
	}

	/**
	 * The general query covers site content; explicit journal/product queries
	 * retain their own native scope.
	 */
	public function test_implicit_search_is_scoped(): void {
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		$scope = new SearchScope();

		$scope->scope( $this->query( null ) );
		$this->assertSame( array( 'post', 'page', 'product' ), $this->scoped, 'The general search includes the public content promised by its entry.' );

		$this->scoped = null;
		$scope->scope( $this->query( '' ) );
		$this->assertSame( array( 'post', 'page', 'product' ), $this->scoped, 'An empty post type is the implicit case.' );

		$scope->scope( $this->query( 'any' ) );
		$this->assertSame( array( 'post', 'page', 'product' ), $this->scoped, '"any" is the implicit case.' );

		$scope->scope( $this->query( array() ) );
		$this->assertSame( array( 'post', 'page', 'product' ), $this->scoped, 'An empty post-type list is the implicit case.' );

		$scope->scope( $this->query( array( 'any' ) ) );
		$this->assertSame( array( 'post', 'page', 'product' ), $this->scoped, 'A list that names "any" is the implicit case.' );

		$this->scoped = null;
		$scope->scope( $this->query( array( 'product' ) ) );
		$this->assertNull( $this->scoped, 'A request that names its post type keeps control.' );

		$scope->scope( $this->query( array( 'post', 'page' ) ) );
		$this->assertNull( $this->scoped, 'A list that names its post types keeps control.' );

		$scope->scope( $this->query( 'product' ) );
		$this->assertNull( $this->scoped, 'An explicit product search is not rewritten to posts.' );
	}

	/**
	 * A query that is not the main search stays untouched.
	 */
	public function test_other_queries_stay_untouched(): void {
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		$scope = new SearchScope();

		$scope->scope( $this->query( null, main: true, search: false ) );
		$this->assertNull( $this->scoped, 'A query that is not a search is not scoped.' );

		$scope->scope( $this->query( null, main: false, search: true ) );
		$this->assertNull( $this->scoped, 'A secondary search is not scoped.' );
	}

	/**
	 * A query mock that names a post type or none; what set() narrowed it to
	 * lands in $this->scoped.
	 *
	 * @param mixed  $post_type What the query says.
	 * @param bool   $main      Whether it is the main query.
	 * @param bool   $search    Whether it is a search.
	 * @param string $term      Search words.
	 */
	private function query( mixed $post_type, bool $main = true, bool $search = true, string $term = '' ): WP_Query {
		$this->scoped = null;
		$query        = Mockery::mock( WP_Query::class );
		$query->allows( 'is_main_query' )->andReturn( $main );
		$query->allows( 'is_search' )->andReturn( $search );
		$query->allows( 'get' )->with( 'post_type' )->andReturn( $post_type );
		$query->allows( 'get' )->with( 's' )->andReturn( $term );
		$query->allows( 'set' )->andReturnUsing(
			function ( string $key, mixed $value ): void {
				if ( 'post_type' === $key ) {
					$this->scoped = $value;
				}
			}
		);
		return $query;
	}
}
