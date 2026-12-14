<?php
/**
 * The same localized equipment family powers archive, schema and search.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Products\EngineeringReference;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\PageIndexing;
use Linker\Commerce\Storefront\ProductFamilies;
use Linker\Commerce\Storefront\ProductGroupIndex;
use Linker\Commerce\Storefront\SitemapSync;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Localized families, their archive projections and search representatives.
 *
 * @covers \Linker\Commerce\Storefront\CanonicalProductFamilies
 * @covers \Linker\Commerce\Storefront\ProductFamilies
 * @covers \Linker\Commerce\Storefront\ProductGroupIndex
 */
final class CanonicalProductFamiliesTest extends TestCase {
	private const SKUS = array(
		11 => 'DLK-GOODWE-GW75KETG10',
		12 => 'DLK-GOODWE-GW80KETG10',
		13 => 'DLK-GOODWE-GW9999KETG10',
		14 => 'DLK-GOODWE-GW100KETG10',
		31 => 'DLK-GOODWE-SEC3000C',
		32 => 'DLK-GOODWE-EZMANAGER3000',
		51 => 'FIXTURE-A',
		52 => 'FIXTURE-B',
	);

	/**
	 * Per-language publication status.
	 *
	 * @var array<int,string>
	 */
	private array $statuses = array();

	/** No item number can own a second series or a standalone unit. */
	public function test_one_representative_for_each_registered_unit(): void {
		$members = array_merge( ...array_column( CanonicalProductFamilies::FAMILIES, 'member_skus' ) );
		$singles = CanonicalProductFamilies::STANDALONE_SKUS;
		self::assertCount( 16, CanonicalProductFamilies::FAMILIES );
		self::assertCount( 73, $members );
		self::assertCount( 18, $singles );
		self::assertCount( 91, array_unique( array_merge( $members, $singles ) ) );
		foreach ( CanonicalProductFamilies::FAMILIES as $group ) {
			self::assertContains( $group['lead_sku'], $group['member_skus'] );
		}
	}

	/** Series links stay local and never substitute another language or a hidden product. */
	public function test_local_series_link_preserves_model_identity(): void {
		$this->published_products();
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( int|\WP_Post $post ): string => 'https://linker.test/model/' . ( $post instanceof \WP_Post ? $post->ID : $post ) . '/'
		);
		foreach ( array( 14, 114 ) as $id ) {
			$post = new \WP_Post(
				(object) array(
					'ID'        => $id,
					'post_type' => 'product',
				)
			);
			WP_Mock::userFunction( 'get_post' )->with( $id )->andReturn( $post );
			$row = array(
				'loc'               => get_permalink( $post ),
				'linker_alternates' => array(),
			);
			$this->filter_returns( 'seopress_sitemaps_single_url', $row, array( $row, $post ) );
		}
		$allowed = \Mockery::mock( \WC_Product::class );
		$allowed->allows( 'get_catalog_visibility' )->andReturn( 'visible' );
		$hidden = \Mockery::mock( \WC_Product::class );
		$hidden->allows( 'get_catalog_visibility' )->andReturn( 'hidden' );
		WP_Mock::userFunction( 'wc_get_product' )->with( 14 )->andReturn( $allowed );
		WP_Mock::userFunction( 'wc_get_product' )->with( 114 )->andReturn( $allowed, $hidden );
		self::assertSame(
			array(
				'name' => 'GoodWe ET-G10 Series',
				'url'  => 'https://linker.test/model/14/',
			),
			CanonicalProductFamilies::series_link( 11 )
		);
		self::assertNull( CanonicalProductFamilies::series_link( 14 ) );
		self::assertNull( CanonicalProductFamilies::series_link( 51 ) );
		self::assertSame( 'https://linker.test/model/14/', CanonicalProductFamilies::canonical_url( 11 ) );
		self::assertSame( 'https://linker.test/model/14/', CanonicalProductFamilies::canonical_url( 14 ) );
		self::assertSame(
			array(
				'name' => 'GoodWe ET-G10-Serie',
				'url'  => 'https://linker.test/model/114/',
			),
			CanonicalProductFamilies::series_link( 113 )
		);
		self::assertNull( CanonicalProductFamilies::series_link( 113 ) );
	}

	/** The series chooses one representative per language, including partial translations. */
	public function test_lead_fallback_and_filtered_family_order(): void {
		$this->published_products();
		$this->statuses[114] = 'draft';

		self::assertSame( 14, CanonicalProductFamilies::lead_id_for( 11 ) );
		self::assertTrue( CanonicalProductFamilies::is_canonical_product( 14 ) );
		self::assertFalse( CanonicalProductFamilies::is_canonical_product( 11 ) );
		self::assertSame( 111, CanonicalProductFamilies::lead_id_for( 113 ) );
		self::assertTrue( CanonicalProductFamilies::is_canonical_product( 111 ) );
		self::assertSame(
			array(
				'goodwe-et-g10'            => 111,
				'dlk-goodwe-sec3000c'      => 131,
				'dlk-goodwe-ezmanager3000' => 132,
			),
			CanonicalProductFamilies::representatives( 'de' )
		);
		self::assertSame( 14, CanonicalProductFamilies::representatives( 'en' )['goodwe-et-g10'] );
		self::assertSame( array( 111, 113 ), ProductFamilies::published_members( 111 ) );
		self::assertSame( 'GoodWe ET-G10-Serie', CanonicalProductFamilies::for_product( 111 )['name'] ?? null );

		$archive = new ProductFamilies( array( 13, 31, 11, 14 ) );
		self::assertSame(
			array(
				array(
					'lead' => 14,
					'ids'  => array( 11, 13, 14 ),
				),
				array(
					'lead' => 31,
					'ids'  => array( 31 ),
				),
			),
			$archive->rows( array( 13, 31, 11, 14 ) )
		);
		self::assertSame( 11, $archive->rows( array( 13, 11 ) )[0]['lead'] );
		$this->statuses[114] = 'publish';
		Materials::reset_cache();
		self::assertSame( 114, CanonicalProductFamilies::lead_id_for( 111 ) );
	}

	/** The English lead and published German replacement advertise each other in HTML and XML. */
	public function test_language_links_with_an_unpublished_lead_translation(): void {
		$this->published_products();
		$this->statuses[114] = 'draft';
		$urls                = array(
			'en' => 'https://linker.test/product/100-kw/',
			'de' => 'https://linker.test/de/produkt/75-kw/',
		);
		$leads               = array(
			'en' => 14,
			'de' => 111,
		);
		$posts               = array();
		foreach ( $leads as $lead ) {
			$posts[ $lead ] = new \WP_Post(
				(object) array(
					'ID'        => $lead,
					'post_type' => 'product',
				)
			);
			self::assertSame( $leads, CanonicalProductFamilies::for_product( $lead )['leads'] ?? null );
		}
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( int $id ) => $posts[ $id ] );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( $post ) => $urls[ ( $post instanceof \WP_Post ? $post->ID : $post ) === 14 ? 'en' : 'de' ]
		);
		WP_Mock::userFunction( 'get_post_modified_time' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $posts[14] );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( true );
		WP_Mock::userFunction( 'is_tax' )->andReturn( false );
		$id = 14;
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturnUsing(
			static function () use ( &$id ): int {
				return $id;
			}
		);
		$policy = new PageIndexing();
		$sync   = new SitemapSync();
		foreach ( $leads as $lang => $id ) {
			$other     = 'en' === $lang ? 'de' : 'en';
			$candidate = array(
				'loc'               => $urls[ $other ],
				'linker_alternates' => array(),
			);
			$this->filter_returns( 'seopress_sitemaps_single_url', $candidate, array( $candidate, $posts[ $leads[ $other ] ] ) );
			$entry = $sync->post_entry( array( 'loc' => $urls[ $lang ] ), $posts[ $id ] );
			self::assertSame( $urls, $entry['linker_alternates'] ?? null );
			$xml = $sync->entry_xml( '<url></url>', $entry );
			self::assertStringContainsString( 'hreflang="x-default" href="' . $urls['en'] . '"', $xml );
			self::assertStringContainsString( 'hreflang="de" href="' . $urls['de'] . '"', $xml );
			self::assertSame( $urls, $policy->alternates( array( 'en' => '/native-75-kw/' ) ) );
		}
		$id = 11;
		self::assertSame( array(), $policy->alternates( $urls ) );

		$id = 14;
		WP_Mock::userFunction( 'did_filter' )->with( 'pll_rel_hreflang_attributes' )->andReturn( 0, 1 );
		WP_Mock::userFunction( 'is_paged' )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'page' )->andReturn( 0 );
		WP_Mock::passthruFunction( 'esc_attr' );
		WP_Mock::passthruFunction( 'esc_url' );
		$this->filter_returns( 'pll_rel_hreflang_attributes', $urls + array( 'x-default' => $urls['en'] ), array( $urls ) );
		ob_start();
		$policy->unpaired_product_alternates();
		$policy->unpaired_product_alternates();
		$head = (string) ob_get_clean();
		self::assertSame( 3, substr_count( $head, 'hreflang=' ) );
		self::assertStringContainsString( 'hreflang="x-default" href="' . $urls['en'] . '"', $head );
		self::assertStringContainsString( 'hreflang="de" href="' . $urls['de'] . '"', $head );

		$this->statuses[111] = 'draft';
		$this->statuses[113] = 'draft';
		Materials::reset_cache();
		self::assertSame( array( 'en' => 14 ), CanonicalProductFamilies::for_product( 14 )['leads'] ?? null );
		self::assertSame( array(), $policy->alternates( $urls ) );
	}

	/** Reciprocal legacy links and a reused taxonomy term cannot absorb a registered model. */
	public function test_registered_groups_and_legacy_rows_stay_disjoint(): void {
		$this->published_products();
		self::assertNull( CanonicalProductFamilies::for_product( 51 ) );
		self::assertSame( array( 31 ), ProductFamilies::published_members( 31 ) );
		$archive = new ProductFamilies( array( 51, 31, 52 ) );
		self::assertSame( array( 51, 52 ), $archive->rows( array( 51, 31, 52 ) )[0]['ids'] );

		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array( (object) array( 'name' => 'ET-G10' ) ) );
		WP_Mock::userFunction( 'sanitize_title' )->andReturnUsing( strtolower( ... ) );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => 'https://linker.test/model-' . $id . '/' );
		$records = array();
		foreach ( array( 14, 13, 31, 32, 52, 11, 51 ) as $id ) {
			$records[] = array(
				'product_id'           => $id,
				'published_locale_ids' => array( $id ),
				'locale_product_ids'   => array( 'en' => $id ),
				'model'                => self::SKUS[ $id ],
				'brand'                => 'GoodWe',
			);
		}
		$groups = ProductGroupIndex::current(
			array(
				'source_revision' => __METHOD__,
				'products'        => $records,
			)
		);
		self::assertSame( 'https://linker.test/#product-group-goodwe-et-g10', $groups->identity( 14 ) );
		self::assertSame( array( 11, 13, 14 ), $groups->members_for( 14 ) );
		self::assertSame( 'GoodWe ET-G10 Series', $groups->schema( 14 )['name'] );
		self::assertSame( array( 31 ), $groups->members_for( 31 ) );
		self::assertSame( array( 32 ), $groups->members_for( 32 ) );
		self::assertSame( $groups->identity( 51 ), $groups->identity( 52 ) );
		self::assertNotSame( $groups->identity( 11 ), $groups->identity( 51 ) );
	}

	/** German twins have no SKU of their own. The 80 kW unit is an engineering reference. */
	private function published_products(): void {
		$sources = array();
		foreach ( array_keys( self::SKUS ) as $id ) {
			$sources[ $id ]       = $id;
			$sources[ 100 + $id ] = $id;
		}
		$this->english_products( $sources );
		WP_Mock::userFunction( 'has_filter' )->with( 'linker_commerce_facts_product_id' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array_keys( $sources ) );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing( fn( int $id ): string => $this->statuses[ $id ] ?? 'publish' );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturnUsing( static fn( int $id ): string => $id >= 100 ? 'de' : 'en' );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing( static fn( int $id ): string => 'Model ' . $id );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ): string => match ( $key ) {
				'_sku' => self::SKUS[ $id ] ?? '',
				EngineeringReference::ROLE_META_KEY => 12 === $id ? EngineeringReference::CABLE : '',
				'_tv_legacy_acf_json' => '{"family_variants":[{"id":31},{"id":51},{"id":52}]}',
				default => '',
			}
		);
	}
}
