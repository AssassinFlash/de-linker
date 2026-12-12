<?php
/**
 * Real Woo adoption and immediate withdrawal of an engineering reference input.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Products\EngineeringData;
use Linker\Commerce\Products\EngineeringFeed;
use Linker\Commerce\Products\EngineeringReference;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\EvidenceBindings;
use Linker\Commerce\Products\Publication\ReferenceMigration;
use Linker\Commerce\Products\Publication\Visibility;
use Linker\Commerce\Products\SelectionFacts;
use WC_Cart;
use WC_Product;
use WP_REST_Request;

/**
 * Adopted engineering inputs remain ordinary current Woo dependencies.
 *
 * @coversNothing
 */
final class EngineeringReferenceTest extends IntegrationTestCase {
	/**
	 * A direct ID follows the same rules as a collection, except for product editors.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_reference_item_is_private_to_product_editors(): void {
		$reference = $this->reference_product();
		$sale      = $this->product( '1' )->get_id();
		$buyer     = $this->customer()->get_id();
		$editors   = get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
				'number' => 1,
			)
		);
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Simulate a REST request.

		$route = '/wp/v2/product/';
		foreach ( array( 0, $buyer ) as $user_id ) {
			$this->as_user( $user_id );
			foreach ( array( 'GET', 'HEAD' ) as $method ) {
				self::assertSame( 404, rest_do_request( new WP_REST_Request( $method, $route . $reference ) )->get_status() );
				self::assertSame( 200, rest_do_request( new WP_REST_Request( $method, $route . $sale ) )->get_status() );
			}
			$request = new WP_REST_Request( 'GET', $route . $sale );
			$request->set_query_params( array( 'id' => $reference ) );
			self::assertSame( 404, rest_do_request( $request )->get_status() );
		}

		// A contributor may edit some products without access to this published reference.
		$contributor = new \WP_User( $buyer );
		$contributor->add_cap( 'edit_products' );
		$this->as_user( 0 );
		$this->as_user( $buyer );
		self::assertTrue( current_user_can( 'edit_products' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- This fixture grants Woo's edit_products capability above.
		self::assertFalse( current_user_can( 'edit_post', $reference ) );
		foreach ( array( '/wp/v2/product', '/wp/v2/search' ) as $path ) {
			$selection = new WP_REST_Request( 'GET', $path );
			$selection->set_query_params( array( 'include' => array( $reference, $sale ) ) );
			self::assertSame( array( $sale ), array_column( rest_do_request( $selection )->get_data(), 'id' ) );
		}

		$this->as_user( (int) $editors[0] );
		$edit = new WP_REST_Request( 'GET', $route . $reference );
		$edit->set_query_params( array( 'context' => 'edit' ) );
		self::assertSame( 200, rest_do_request( $edit )->get_status() );
		$list = new WP_REST_Request( 'GET', '/wp/v2/product' );
		$list->set_query_params(
			array(
				'include' => array( $reference ),
				'context' => 'edit',
			)
		);
		self::assertSame( array( $reference ), array_column( rest_do_request( $list )->get_data(), 'id' ) );
	}

	/**
	 * A user can find ordinary pages and sale products together, never the reference link.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_search_keeps_other_types_and_supports_product_only_queries(): void {
		$reference = $this->reference_product();
		$sale      = $this->product( '1' )->get_id();
		$term      = get_the_title( $reference );
		$expected  = array( $sale );
		self::assertSame(
			$sale,
			wp_update_post(
				array(
					'ID'         => $sale,
					'post_title' => $term,
				)
			)
		);
		foreach ( array( 'page', 'post' ) as $type ) {
			$id = wp_insert_post(
				array(
					'post_type'   => $type,
					'post_status' => 'publish',
					'post_title'  => $term,
				)
			);
			self::assertGreaterThan( 0, $id );
			$expected[] = $id;
			$this->later(
				static function () use ( $id ): void {
					wp_delete_post( $id, true );
				}
			);
		}
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Simulate a REST request.

		$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$request->set_query_params( array( 'include' => array_merge( $expected, array( $reference ) ) ) );
		$response = rest_do_request( $request );
		self::assertSame( 200, $response->get_status() );
		self::assertEqualsCanonicalizing( $expected, array_column( $response->get_data(), 'id' ) );
		self::assertSame( 3, (int) $response->get_headers()['X-WP-Total'] );

		$request->set_query_params(
			array(
				'subtype' => 'product',
				'include' => array( $reference ),
			)
		);
		self::assertSame( array(), rest_do_request( $request )->get_data() );
		$keyword = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$keyword->set_query_params( array( 'search' => $term ) );
		self::assertEqualsCanonicalizing( $expected, array_column( rest_do_request( $keyword )->get_data(), 'id' ) );
	}

	/**
	 * The REST controller must count only visible products, even for a caller's explicit selection.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_product_collection_filters_references_before_paging(): void {
		$reference = $this->reference_product();
		$sale      = $this->product( '1' )->get_id();
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Model an actual REST read in this isolated process.

		$request = new WP_REST_Request( 'GET', '/wp/v2/product' );
		$request->set_query_params(
			array(
				'include'  => array( $reference, $sale ),
				'orderby'  => 'include',
				'per_page' => 1,
				'_fields'  => 'id',
			)
		);
		$response = rest_do_request( $request );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( array( $sale ), array_column( $response->get_data(), 'id' ) );
		self::assertSame( 1, (int) $response->get_headers()['X-WP-Total'] );
		self::assertSame( 1, (int) $response->get_headers()['X-WP-TotalPages'] );

		$head = new WP_REST_Request( 'HEAD', '/wp/v2/product' );
		$head->set_query_params( $request->get_query_params() );
		$headers = rest_do_request( $head )->get_headers();
		self::assertSame( 1, (int) $headers['X-WP-Total'] );
		self::assertSame( 1, (int) $headers['X-WP-TotalPages'] );

		$request->set_query_params(
			array(
				'search'  => get_the_title( $sale ),
				'exclude' => array( $sale ),
				'_fields' => 'id',
			)
		);
		self::assertSame( array(), rest_do_request( $request )->get_data() );
	}

	/** Keep a published engineering input available to the calculation feed. */
	private function reference_product(): int {
		$product = $this->product( '1' );
		EngineeringReference::configure( $product );
		$product->update_meta_data( EngineeringReference::ROLE_META_KEY, EngineeringReference::CABLE );
		return $product->save();
	}

	/** Actual main-query SQL retains public content without reintroducing forbidden products. */
	public function test_mixed_site_search_keeps_pages_and_posts_with_current_product_permission(): void {
		$tag      = 'sitesearch' . self::tag();
		$products = array();
		foreach ( array(
			'sale'      => 'publish',
			'reference' => 'publish',
			'draft'     => 'draft',
			'private'   => 'private',
		) as $role => $status ) {
			$product = new \WC_Product_Simple();
			$product->set_name( $tag . ' ' . $role );
			$product->set_status( $status );
			if ( 'reference' === $role ) {
				EngineeringReference::configure( $product );
				$product->update_meta_data( EngineeringReference::ROLE_META_KEY, EngineeringReference::CABLE );
			}
			$products[ $role ] = $product->save();
			$this->retain_fixture_product( $products[ $role ] );
		}
		$content = array();
		foreach ( array( 'page', 'post' ) as $type ) {
			$id = wp_insert_post(
				array(
					'post_type'   => $type,
					'post_status' => 'publish',
					'post_title'  => $tag . ' ' . $type,
				)
			);
			$this->assertGreaterThan( 0, $id );
			$content[ $type ] = $id;
			$this->later(
				static function () use ( $id ): void {
					wp_delete_post( $id, true );
				}
			);
		}
		$original = $GLOBALS['wp_the_query'];
		$run      = static function ( array $extra = array() ) use ( $tag ): \WP_Query {
			$query                   = new \WP_Query();
			$GLOBALS['wp_the_query'] = $query; // Native is_main_query() identity, restored in finally below.
			$query->query(
				array_merge(
					array(
						's'                => $tag,
						'post_type'        => 'any',
						'posts_per_page'   => 2,
						'paged'            => 1,
						'fields'           => 'ids',
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'lang'             => '',
						'suppress_filters' => true,
					),
					$extra
				)
			);
			return $query;
		};
		try {
			$first = $run();
			$this->assertSame( array( 'post', 'page', 'product' ), $first->get( 'post_type' ) );
			$this->assertSame( 3, (int) $first->found_posts );
			$this->assertSame( 2, (int) $first->max_num_pages );
			$second     = $run( array( 'paged' => 2 ) );
			$first_ids  = $first->posts;
			$second_ids = $second->posts;
			$this->assertIsArray( $first_ids );
			$this->assertIsArray( $second_ids );
			$all  = array_merge( $first_ids, $second_ids );
			$want = array( $products['sale'], $content['page'], $content['post'] );
			sort( $all );
			sort( $want );
			$this->assertSame( $want, $all );
			$included = $run(
				array(
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'post__in'       => array( '0' . $products['reference'], -$products['draft'], '0' . $products['private'], $content['page'], $products['sale'] ),
				)
			);
			$this->assertSame( array( $products['sale'], $content['page'] ), $included->posts );
			$empty = $run(
				array(
					'post_status' => 'any',
					'post__in'    => array( '0' . $products['reference'], -$products['draft'] ),
				)
			);
			$this->assertSame( array(), $empty->posts );
		} finally {
			$GLOBALS['wp_the_query'] = $original;
		}
	}

	/** Feed metadata is canonical while native Woo facts and proof versions are retained. */
	public function test_legacy_document_metadata_is_derived_without_rewriting_woo(): void {
		$input                                       = $this->input();
		$input['overlay'][0]['documents'][0]['lang'] = 'MULTI';
		$input['overlay'][0]['documents'][0]['type'] = 'Datenblatt';
		$input['overlay'][0]['documents'][1]['lang'] = '';
		$input['overlay'][0]['documents'][1]['type'] = 'Handbuch';
		$result                                      = ReferenceMigration::run( $input, false );
		$id = $result['product_id'];
		$this->retain_fixture_product( $id );
		$reference = $this->reference( EngineeringFeed::feed(), $id );
		$this->assertNotNull( $reference );
		$documents = array_column( $reference['documents'], null, 'document_id' );
		$manifest  = array_column( Publication::manifest()['documents'], null, 'document_id' );
		foreach ( $input['overlay'][0]['documents'] as $index => $source ) {
			$document_id = \Linker\Commerce\Products\Publication\DocumentFiles::id( $source['url'] );
			$this->assertSame( 0 === $index ? 'mul' : 'und', $documents[ $document_id ]['lang'] );
			$this->assertSame( 0 === $index ? 'datasheet' : 'manual', $documents[ $document_id ]['type'] );
			$this->assertSame( $source['lang'], $manifest[ $document_id ]['lang'] );
			$this->assertSame( $source['type'], $manifest[ $document_id ]['type'] );
			$this->assertSame( $manifest[ $document_id ]['document_revision'], $documents[ $document_id ]['document_revision'] );
			$this->assertSame( $manifest[ $document_id ]['blob_sha256'], $documents[ $document_id ]['blob_sha256'] );
		}
	}

	/** Native Woo attribute options use term IDs even when taxonomy IDs diverge. */
	public function test_migration_preserves_attributes_with_distinct_term_and_taxonomy_ids(): void {
		$input    = $this->input();
		$tag      = self::tag();
		$taxonomy = 'ref_ids_' . $tag;
		$this->assertFalse( taxonomy_exists( $taxonomy ) );
		register_taxonomy(
			$taxonomy,
			array(),
			array(
				'public'  => false,
				'rewrite' => false,
			)
		);
		$this->later(
			static function () use ( $taxonomy ): void {
				unregister_taxonomy( $taxonomy );
			}
		);
		$seed = wp_insert_term( 'Reference identity seed ' . $tag, $taxonomy );
		$this->assertIsArray( $seed );
		$this->later(
			static function () use ( $seed, $taxonomy ): void {
				wp_delete_term( $seed['term_id'], $taxonomy );
			}
		);
		// The next taxonomy ID is one after the seed; choose term IDs beyond
		// that slot through the scoped native insertion filter, without SQL.
		$next_id      = max( $seed['term_id'], $seed['term_taxonomy_id'] ) + 2;
		$identity     = array(
			'pa_brand' => 'Reference brand ' . $tag,
			'pa_model' => 'Reference model ' . $tag,
		);
		$distinct_ids = static function ( array $data, string $target_taxonomy, array $args ) use ( $identity, &$next_id ): array {
			if ( ( $identity[ $target_taxonomy ] ?? null ) === ( $args['name'] ?? null ) ) {
				$data['term_id'] = $next_id++;
			}
			return $data;
		};
		add_filter( 'wp_insert_term_data', $distinct_ids, 10, 3 );
		$expected = array();
		try {
			foreach ( $identity as $target_taxonomy => $name ) {
				$term = wp_insert_term( $name, $target_taxonomy );
				$this->assertIsArray( $term );
				$this->later(
					static function () use ( $term, $target_taxonomy ): void {
						wp_delete_term( $term['term_id'], $target_taxonomy );
					}
				);
				$this->assertNotSame( $term['term_id'], $term['term_taxonomy_id'], 'The fixture must exercise different native IDs.' );
				$expected[ $target_taxonomy ] = $term['term_id'];
			}
		} finally {
			remove_filter( 'wp_insert_term_data', $distinct_ids, 10 );
		}
		$input['overlay'][0]['brand'] = $identity['pa_brand'];
		$input['overlay'][0]['model'] = $identity['pa_model'];
		$result                       = ReferenceMigration::run( $input, false );
		$id                           = $result['product_id'];
		$this->retain_fixture_product( $id );
		$product = wc_get_product( $id );
		$this->assertInstanceOf( WC_Product::class, $product );
		$attributes = $product->get_attributes();
		foreach ( $identity as $target_taxonomy => $name ) {
			$this->assertArrayHasKey( $target_taxonomy, $attributes );
			$this->assertSame( array( $expected[ $target_taxonomy ] ), $attributes[ $target_taxonomy ]->get_options() );
			$terms = $attributes[ $target_taxonomy ]->get_terms();
			$this->assertIsArray( $terms );
			$this->assertSame( array( $name ), array_column( $terms, 'name' ) );
		}
		$reference = $this->reference( EngineeringFeed::feed(), $id );
		$this->assertNotNull( $reference );
		$this->assertSame( $identity['pa_brand'], $reference['brand'] );
		$this->assertSame( $identity['pa_model'], $reference['model'] );
	}

	/** Dry runs write nothing; first adoption uses existing Woo fields and evidence. */
	public function test_native_migration_is_hidden_non_purchasable_and_idempotent(): void {
		$input = $this->input();
		$plan  = ReferenceMigration::run( $input, true );
		$this->assertSame( 'would_create', $plan['action'] );
		$this->assertSame( 0, $plan['product_id'] );
		$this->assertSame( array(), $this->reference_ids( $plan['engineering_id'] ) );
		$result = ReferenceMigration::run( $input, false );
		$id     = $result['product_id'];
		$this->retain_fixture_product( $id );
		$this->assertSame( 'created', $result['action'] );
		$product = wc_get_product( $id );
		$this->assertInstanceOf( WC_Product::class, $product );
		$this->assertSame( 'publish', $product->get_status() );
		$this->assertSame( 'hidden', $product->get_catalog_visibility() );
		$this->assertTrue( $product->is_virtual() );
		$this->assertSame( '', $product->get_price( 'edit' ) );
		$this->assertSame( '', $product->get_sku() );
		$this->assertSame( array(), wp_get_object_terms( $id, 'product_cat', array( 'fields' => 'ids' ) ) );
		$default_category = (int) get_option( 'default_product_cat' );
		$product->set_category_ids( array( $default_category ) );
		$product->save();
		$this->assertSame( array(), wp_get_object_terms( $id, 'product_cat', array( 'fields' => 'ids' ) ), 'A subsequent native Woo save cannot restore a reference category.' );
		wp_set_object_terms( $id, array( $default_category ), 'product_cat' );
		$this->assertSame( array(), wp_get_object_terms( $id, 'product_cat', array( 'fields' => 'ids' ) ), 'Direct native term assignment also excludes engineering references.' );
		$ordinary = $this->product( '1' );
		wp_set_object_terms( $ordinary->get_id(), array(), 'product_cat' );
		$ordinary_categories = wp_get_object_terms( $ordinary->get_id(), 'product_cat', array( 'fields' => 'ids' ) );
		$this->assertIsArray( $ordinary_categories );
		$this->assertContains( $default_category, $ordinary_categories, 'Woo still restores the default category for an ordinary product.' );
		$this->assertFalse( $product->is_purchasable(), 'The real priority chain must refuse even unpriced-inquiry permission.' );
		$this->assertFalse( $product->is_visible() );
		$this->assertCount( 1, get_post_meta( $id, SelectionFacts::FIGURES_META_KEY, true ) );
		$this->assertCount( 1, get_post_meta( $id, EvidenceBindings::META_KEY, true ) );
		$this->assertCount( 2, Publication::document_rows( $id ) );
		$feed      = EngineeringFeed::feed();
		$reference = $this->reference( $feed, $id );
		$this->assertNotNull( $reference );
		$this->assertSame( $result['engineering_id'], $reference['id'] );
		$this->assertSame( $input['overlay'][0]['brand'], $reference['brand'] );
		$this->assertSame( $input['overlay'][0]['model'], $reference['model'] );
		$this->assertSame( $reference['product_revision'], $reference['reference_revision'] );
		$this->assertCount( 1, get_object_vars( $reference['figures'] ) );
		$this->assertNotContains( $id, array_column( $feed['products'], 'id' ) );
		$this->assertTrue( Publication::validate( $this->dependencies( $reference ) )['valid'] );
		$cart = new WC_Cart();
		$cart->set_cart_contents(
			array(
				'stale-reference' => array(
					'product_id' => $id,
					'data'       => $product,
					'quantity'   => 1,
				),
			)
		);
		( new Visibility() )->prune( $cart );
		$this->assertSame( array(), $cart->get_cart_contents() );
		foreach ( array( '/wc/store/v1/products/' . $id, '/wc/store/v1/products' ) as $route ) {
			$request = new WP_REST_Request( 'GET', $route );
			$request->set_query_params( array( 'include' => array( $id ) ) );
			$response = rest_do_request( $request );
			if ( '/wc/store/v1/products' === $route ) {
				$this->assertSame( array(), $response->get_data() );
			} else {
				$this->assertSame( 404, $response->get_status() );
			}
		}
		foreach ( array( array( 'models' => array( $reference['model'] ) ), array( 'text' => 'Cable ' . $reference['model'] ) ) as $body ) {
			$request = new WP_REST_Request( 'POST', '/linker/v1/publication/identify' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
			$identified = rest_do_request( $request )->get_data();
			$this->assertSame( 'unavailable', $identified['models'][0]['status'] );
			$this->assertArrayNotHasKey( 'product_id', $identified['models'][0] );
		}
		$figures                               = get_post_meta( $id, SelectionFacts::FIGURES_META_KEY, true );
		$figures['cross_section_mm2']['value'] = '4.5';
		update_post_meta( $id, SelectionFacts::FIGURES_META_KEY, $figures );
		$this->assertSame( 'unchanged', ReferenceMigration::run( $input, false )['action'] );
		$this->assertSame( '4.5', get_post_meta( $id, SelectionFacts::FIGURES_META_KEY, true )['cross_section_mm2']['value'] );
		$this->assertSame( array( $id ), $this->reference_ids( $result['engineering_id'] ) );
		$withdraw = ReferenceMigration::withdraw( $id, true );
		$this->assertSame( 'would_withdraw', $withdraw['action'] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		ReferenceMigration::withdraw( $id, false );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertNull( $this->reference( EngineeringFeed::feed(), $id ) );
		$this->assertFalse( Publication::validate( $this->dependencies( $reference ) )['valid'] );
		$this->assertSame( 'unchanged', ReferenceMigration::run( $input, false )['action'] );
		$this->assertSame( 'draft', get_post_status( $id ), 'An idempotent migration must never republish a withdrawn record.' );
	}

	/** Replaced bytes and revoked relations cannot be restored by the import file. */
	public function test_replacement_and_relation_removal_are_current_woo_authority(): void {
		$input  = $this->input();
		$result = ReferenceMigration::run( $input, false );
		$id     = $result['product_id'];
		$this->retain_fixture_product( $id );
		$before = $this->reference( EngineeringFeed::feed(), $id );
		$this->assertNotNull( $before );
		$bindings  = get_post_meta( $id, EvidenceBindings::META_KEY, true );
		$documents = Publication::document_rows( $id );
		$file      = \Linker\Commerce\Products\Publication\DocumentFiles::resolve( $documents[0]['url'] );
		$this->assertNotNull( $file );
		file_put_contents( $file['path'], "%PDF-1.4\nreplacement reference bytes\n%%EOF" );
		$this->assertSame( 'unchanged', ReferenceMigration::run( $input, false )['action'] );
		EvidenceBindings::capture( $id, true );
		$this->assertSame( $bindings, get_post_meta( $id, EvidenceBindings::META_KEY, true ) );
		$this->assertNull( $this->reference( EngineeringFeed::feed(), $id ), 'Missing bound required values omit the reference without poisoning other engine products.' );
		$this->assertFalse( Publication::validate( $this->dependencies( $before ) )['valid'] );
		$compatibility = Publication::manifest()['compatibility_revision'];
		update_post_meta( $id, EngineeringData::DOCUMENTS_META_KEY, array() );
		$this->assertSame( 'unchanged', ReferenceMigration::run( $input, false )['action'] );
		$this->assertNull( $this->reference( EngineeringFeed::feed(), $id ) );
		$this->assertFalse( Publication::validate( $this->dependencies( $before ) )['valid'] );
		$this->assertSame( $compatibility, Publication::manifest()['compatibility_revision'], 'Reference changes do not invalidate a scope which uses only the compatibility contract.' );
		$this->assertFileExists( $file['path'] );
	}

	/**
	 * Isolated cable reference and two local originals for publication tests.
	 *
	 * @return array<string,mixed>
	 */
	private function input(): array {
		$tag       = self::tag();
		$uploads   = wp_upload_dir();
		$relative  = '/reference-tests-' . $tag;
		$directory = $uploads['basedir'] . $relative;
		$this->assertTrue( wp_mkdir_p( $directory ) );
		$this->later(
			static function () use ( $directory ): void {
				rmdir( $directory );
			}
		);
		$documents = array();
		foreach ( array( 'datasheet', 'manual' ) as $type ) {
			$path = $directory . '/' . $type . '.pdf';
			file_put_contents( $path, "%PDF-1.4\nfixture " . $type . "\n%%EOF" );
			$documents[] = array(
				'url'   => $uploads['baseurl'] . $relative . '/' . $type . '.pdf',
				'type'  => $type,
				'title' => $type,
				'lang'  => 'en',
			);
			$this->later(
				static function () use ( $path ): void {
					wp_delete_file( $path );
				}
			);
		}
		$source = array(
			'document_url' => $documents[0]['url'],
			'blob_sha256'  => hash_file( 'sha256', $directory . '/datasheet.pdf' ),
			'page'         => 1,
			'quote'        => 'Synthetic cable conductor at 20 C',
		);
		return array(
			'overlay' => array(
				array(
					'id'          => 'fixture_cable_' . $tag,
					'kind'        => 'cable',
					'brand'       => 'Fixture',
					'model'       => 'Cable ' . $tag,
					'figures'     => array(
						'cross_section_mm2' => array(
							'value'    => '4',
							'unit'     => 'mm²',
							'citation' => array(
								'url'  => $source['document_url'],
								'page' => 1,
							),
						),
					),
					'documents'   => $documents,
					'cable_facts' => array(
						'schema_version'     => 1,
						'construction'       => 'single_conductor',
						'core_count'         => 1,
						'cross_section_mm2'  => 4,
						'conductor_material' => 'Copper',
						'insulation'         => 'Rubber',
						'source'             => $source,
						'parameter_sets'     => array(
							array(
								'id'                    => 'dc_20',
								'current_kind'          => 'dc',
								'temperature_c'         => 20,
								'frequency_hz'          => null,
								'arrangement'           => null,
								'resistance_ohm_per_km' => 4.5,
								'reactance_ohm_per_km'  => null,
								'resistance_basis'      => 'maximum',
								'source'                => $source,
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Identity lookup is only for this test's unique migration input.
	 *
	 * @param string $identity Engineering identity.
	 * @return list<int>
	 */
	private function reference_ids( string $identity ): array {
		return array_values(
			array_map(
				'intval',
				get_posts(
					array(
						'post_type'               => 'product',
						'post_status'             => 'any',
						'fields'                  => 'ids',
						'posts_per_page'          => -1,
						'meta_key'                => EngineeringReference::ID_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Fixture's unique migration identity.
					'meta_value'                  => $identity, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded fixture lookup.
					'suppress_filters'            => true,
					'lang'                        => '',
					'linker_publication_internal' => true,
					'cache_results'               => false,
					)
				)
			)
		);
	}

	/**
	 * Remove only the newly created fixture record on exit.
	 *
	 * @param int $id Fixture product identity.
	 */
	private function retain_fixture_product( int $id ): void {
		$this->later(
			static function () use ( $id ): void {
				wp_delete_post( $id, true );
			}
		);
	}

	/**
	 * Select only this fixture from the site's full current feed.
	 *
	 * @param array<string,mixed> $feed Actual feed.
	 * @param int                 $id Canonical product identity.
	 * @return array<string,mixed>|null
	 */
	private function reference( array $feed, int $id ): ?array {
		foreach ( $feed['overlay'] as $reference ) {
			if ( $id === $reference['canonical_product_id'] ) {
				return $reference;
			}
		}
		return null;
	}

	/**
	 * The reference uses the same normal current product/document dependency API.
	 *
	 * @param array<string,mixed> $reference Current overlay record.
	 * @return array<string,mixed>
	 */
	private function dependencies( array $reference ): array {
		$id = $reference['canonical_product_id'];
		return array(
			'products'  => array(
				array(
					'product_id'       => $id,
					'product_revision' => $reference['product_revision'],
				),
			),
			'documents' => array_map(
				static fn ( array $document ): array => array(
					'document_id'       => $document['document_id'],
					'document_revision' => $document['document_revision'],
					'product_id'        => $id,
				),
				$reference['documents']
			),
		);
	}
}
