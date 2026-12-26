<?php
/**
 * Published guide selection and reference markup.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Presentation\BlogShortcodes;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\GuideEquipmentMesh;
use Linker\Commerce\Storefront\PageSchema;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;
use WP_Term;

/** Validate guide discovery in both languages.
 *
 * @covers \Linker\Commerce\Storefront\GuideEquipmentMesh
 */
final class GuideEquipmentMeshTest extends TestCase {
	/** Resolve the local references for every journal entry in each language. */
	public function test_bilingual_technical_guides_reference_local_pages(): void {
		$entries = GuideEquipmentMesh::entries();
		self::assertFalse( $entries['ecoflow-goodwe-saj-pylontech-europe-storage-2026']['technical'] );
		$schema = new PageSchema();
		$this->plain_text();
		WP_Mock::userFunction( 'is_product' )->andReturn( false );
		WP_Mock::userFunction( 'get_userdata' )->andReturn( false );
		WP_Mock::userFunction( 'wc_get_product_id_by_sku' )->andReturn( 0 );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );
		$matrix = new WP_Post( (object) array( 'ID' => 100 ) );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'inverter-battery-compatibility' )->andReturn( $matrix );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( $id, $lang ) => 'en' === $lang ? $id : $id + 100 );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $id ) => 'https://linker.test/' . $id . '/' );
		$reference_ids = array(
			'eu-grid-compliance/vde-ar-n-4105-vs-4110' => 11,
			'eu-grid-compliance/enwg-14a-solarspitzengesetz' => 12,
			'eu-grid-compliance/zerez-id-nelev'        => 13,
			'inverter-battery-compatibility/pylontech' => 14,
			'solution/commercial-storage'              => 15,
			'inverter-battery-compatibility/goodwe'    => 16,
			'inverter-battery-compatibility/saj'       => 17,
		);
		foreach ( $reference_ids as $path => $id ) {
			WP_Mock::userFunction( 'get_page_by_path' )->with( $path )->andReturn( new WP_Post( (object) array( 'ID' => $id ) ) );
		}
		$this->mock_journal( $entries );
		$commercial_guides = array( 'ci-storage-peak-shaving-backup-scalability', 'hybrid-inverter-vs-ac-coupled-storage', 'grid-tie-solar-inverter-guide', 'solar-panels-without-battery', 'commercial-solar-backup-retrofit-europe', 'commercial-battery-storage-cabinet-100-261-kwh-europe', 'goodwe-lynx-vs-esa', 'saj-hybrid-inverter-review-h2-hs3-chs2', 'goodwe-hybrid-inverter-review' );
		foreach ( array( 'en', 'de' ) as $lang ) {
			WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang )->byDefault();
			foreach ( array_keys( $entries ) as $i => $slug ) {
				$post = new WP_Post(
					(object) array(
						'ID'        => $i + 1,
						'post_name' => 'en' === $lang ? $slug : 'de-' . $slug,
					)
				);
				WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post )->byDefault();
				$html   = ( new BlogShortcodes() )->equipment_links();
				$offset = 'de' === $lang ? 100 : 0;
				foreach ( array( 'goodwe', 'saj', 'pylontech' ) as $brand ) {
					$id   = $reference_ids[ 'inverter-battery-compatibility/' . $brand ] + $offset;
					$link = '<a href="https://linker.test/' . $id . '/">';
					self::assertSame( in_array( $brand, $entries[ $slug ]['brands'], true ), str_contains( $html, $link ), $slug );
				}
				$solution = '<a href="https://linker.test/' . ( 15 + $offset ) . '/">' . ( 'de' === $lang ? 'Gewerbespeicher' : 'Commercial & Industrial Storage' ) . '</a>';
				self::assertSame( in_array( $slug, $commercial_guides, true ), str_contains( $html, $solution ), $slug );
				if ( $entries[ $slug ]['technical'] ) {
					self::assertMatchesRegularExpression( '#href="https://linker.test/' . ( 'de' === $lang ? '1' : '' ) . '1[123]/"#', $html );
				}
				$node = $schema->article_schema( array( '@type' => 'BlogPosting' ) );
				if ( ! $entries[ $slug ]['technical'] ) {
					self::assertSame( 'BlogPosting', $node['@type'] );
					continue;
				}
				self::assertSame( array( 'BlogPosting', 'TechArticle' ), $node['@type'] );
				self::assertSame( 'Expert', $node['proficiencyLevel'] );
				self::assertSame( 'WebPage', $node['mentions'][0]['@type'] );
				self::assertSame( 'https://linker.test/' . ( 'en' === $lang ? 100 : 200 ) . '/', $node['mentions'][0]['url'] );
			}
		}
	}

	/** A release must still offer the reviewed equipment on both live comparison guides. */
	public function test_comparison_guides_retain_their_reviewed_models(): void {
		$guides = GuideEquipmentMesh::entries();
		$models = array(
			'pylontech-battery-review-us5000-force-h2-h3' => array( 'DLK-PYLONTECH-OPTIMUSL260OMNI', 'DLK-GOODWE-GW29999KETAG20', 'DLK-SAJ-HS38KT2WP' ),
			'goodwe-vs-sma-sunny-tripower-smart-energy'   => array( 'DLK-GOODWE-GW29999KETAG20', 'DLK-GOODWE-GW83BATDG21', 'DLK-SAJ-HS38KT2WP', 'DLK-SAJ-H225KT3' ),
		);
		foreach ( $models as $slug => $skus ) {
			self::assertArrayHasKey( $slug, $guides );
			self::assertTrue( $guides[ $slug ]['technical'], $slug );
			self::assertSame( $skus[0], $guides[ $slug ]['skus'][0], $slug );
			self::assertSame( array(), array_diff( $skus, $guides[ $slug ]['skus'] ), $slug );
		}
	}

	/** Every canonical family lead and standalone has an editorial link. */
	public function test_links_cover_all_family_leads_without_duplicates(): void {
		$leads = array_merge( array_column( CanonicalProductFamilies::FAMILIES, 'lead_sku' ), CanonicalProductFamilies::STANDALONE_SKUS );
		$used  = array();
		foreach ( GuideEquipmentMesh::entries() as $slug => $entry ) {
			self::assertSame( array_values( array_unique( $entry['skus'] ) ), $entry['skus'], $slug );
			$used = array_merge( $used, $entry['skus'] );
		}
		self::assertCount( 34, $leads );
		self::assertEqualsCanonicalizing( $leads, array_unique( $used ) );
	}

	/** Product and brand recommendations keep their technical card counts. */
	public function test_commercial_cards_only_link_technical_guides(): void {
		$brand = new WP_Term(
			(object) array(
				'taxonomy' => 'product_brand',
				'slug'     => 'goodwe',
			)
		);
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'pll_is_translated_taxonomy' )->andReturn( false );
		WP_Mock::userFunction( 'get_the_terms' )->with( 15, 'product_cat' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->with( 15, 'product_brand' )->andReturn( array( $brand ) );
		WP_Mock::userFunction( 'get_post_meta' )->with( 15, '_sku', true )->andReturn( 'DLK-GOODWE-GW29999KETAG20' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing( static fn( $slug ) => new WP_Post( (object) array( 'post_name' => $slug ) ) );

		$product = GuideEquipmentMesh::for_product( 15 );
		$archive = GuideEquipmentMesh::for_archive( $brand );
		self::assertCount( 3, $product );
		self::assertCount( 4, $archive );
		foreach ( array_merge( $product, $archive ) as $post ) {
			self::assertTrue( GuideEquipmentMesh::entries()[ $post->post_name ]['technical'], $post->post_name );
		}
	}

	/**
	 * English source slugs for the mock translation pairs.
	 *
	 * @param array<string,mixed> $entries Canonical guide roster.
	 */
	private function mock_journal( array $entries ): void {
		$slugs = array_keys( $entries );
		WP_Mock::userFunction( 'get_post_field' )->andReturnUsing( static fn( $field, $id ) => $slugs[ $id - 1 ] );
		foreach ( $entries as $entry ) {
			self::assertGreaterThanOrEqual( 3, count( $entry['skus'] ) );
			self::assertLessThanOrEqual( 8, count( $entry['skus'] ) );
			self::assertStringNotContainsString( 'ECOFLOW', implode( ' ', $entry['skus'] ) );
		}
	}

	/** Only a visible, opt-in list without a matching SEOPress FAQ becomes structured data. */
	public function test_visible_and_deduplicated_faq(): void {
		$page = new PageSchema();
		$post = new WP_Post(
			(object) array(
				'ID'           => 10,
				'post_content' => '<p>No questions.</p>',
			)
		);
		WP_Mock::userFunction( 'has_block' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( array() )->byDefault();
		self::assertSame( array(), $page->guide_faq( $post ) );
		$post->post_content = '<section class="lk-faq-list"><h3>Which model?</h3><p>Model A</p><div hidden><h3>Hidden?</h3><p>Hidden</p></div></section>';
		$faq                = $page->guide_faq( $post );
		self::assertSame( 'FAQPage', $faq['@type'] );
		self::assertCount( 1, $faq['mainEntity'] );
		self::assertSame( 'Which model?', $faq['mainEntity'][0]['name'] );
		self::assertSame( 'Model A', $faq['mainEntity'][0]['acceptedAnswer']['text'] );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( array( array( '_seopress_pro_rich_snippets_type' => 'faq' ) ) );
		self::assertSame( array(), $page->guide_faq( $post ) );
	}
}
