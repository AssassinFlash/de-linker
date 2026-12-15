<?php
/**
 * Native expert profile and article graph contract.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\ExpertProfilePage;
use Linker\Commerce\Presentation\ExternalAuthorityProof;
use Linker\Commerce\Storefront\PageSchema;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;
use WP_User;

/** The identity and its editorial work use the native locale and revision day.
 *
 * @covers \Linker\Commerce\Presentation\ExpertProfilePage
 * @covers \Linker\Commerce\Storefront\PageSchema
 */
final class ExpertProfilePageTest extends TestCase {
	/** The profile lists its author's published guides, and the guide identifies the same person.
	 *
	 * @dataProvider languages
	 * @param string $lang Locale under review.
	 */
	public function test_expert_profile_and_reviewed_guide( string $lang ): void {
		$this->plain_text();
		$home                  = 'https://example.org/' . ( 'de' === $lang ? 'de/' : '' );
		$profile               = $home . ( 'de' === $lang ? 'ueber-uns/' : 'about/' ) . 'chester-john/';
		$author                = new WP_User();
		$author->ID            = 37;
		$author->user_nicename = 'chester-john';
		$guide                 = new WP_Post(
			(object) array(
				'ID'          => 71,
				'post_type'   => 'post',
				'post_name'   => 'remote-monitoring-after-installation',
				'post_author' => '37',
				'post_title'  => 'A guide',
			)
		);
		$overview              = new WP_Post(
			(object) array(
				'ID'        => 73,
				'post_name' => 'ecoflow-goodwe-saj-pylontech-europe-storage-2026',
			)
		);
		$native                = new WP_Post(
			(object) array(
				'ID'          => 72,
				'post_type'   => 'page',
				'post_name'   => 'chester-john',
				'post_parent' => 11,
			)
		);
		WP_Mock::userFunction( 'get_user_by' )->with( 'slug', 'chester-john' )->andReturn( $author );
		WP_Mock::userFunction( 'get_posts' )->with(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'author'           => 37,
				'lang'             => $lang,
				'numberposts'      => -1,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		)->andReturn( array( $overview, $guide ) );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( $home );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( $native );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $post ) => $guide === $post ? $home . 'guide/' : $profile );
		WP_Mock::userFunction( 'wc_get_product_id_by_sku' )->andReturn( 0 );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing( static fn( $post ) => $guide === $post ? 'A guide' : 'Chester John' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( 'Review scope' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_name', 11 )->andReturn( 'de' === $lang ? 'ueber-uns' : 'about' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_name', 71 )->andReturn( $guide->post_name );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_name', 73 )->andReturn( $overview->post_name );
		WP_Mock::userFunction( 'get_post_modified_time' )->with( 'U', true, $guide )->andReturn( 1795910400 );
		WP_Mock::userFunction( 'get_post_modified_time' )->with( 'c', true, $native )->andReturn( '2026-11-29T00:00:00+00:00' );
		WP_Mock::userFunction( 'wp_date' )->andReturnUsing( static fn( $format, $time ) => gmdate( $format, $time ) );
		WP_Mock::userFunction( 'add_query_arg' )->andReturn( $home . 'contact/?intent=project' );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( $home . 'assets/chester-john.webp' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_userdata' )->with( 37 )->andReturn( $author );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $native, $guide, $native );
		WP_Mock::userFunction( 'is_home' )->andReturn( false );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$html = ( new ExpertProfilePage() )->render();
		self::assertStringContainsString( '<h1>Chester John</h1>', $html );
		self::assertStringContainsString( 'href="' . $home . 'guide/"', $html );
		self::assertStringContainsString( '<strong>A guide</strong>', $html );
		self::assertSame( 1, substr_count( $html, 'class="lk-ep-category"' ) );
		self::assertStringContainsString( 'de' === $lang ? '1 Fachleitfaden' : '1 Technical Guide', $html );
		self::assertStringContainsString( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL, $html );
		self::assertStringContainsString( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_TITLE, $html );
		self::assertStringContainsString( ContactChannels::CHESTER_ENERGYTECH, $html );
		self::assertStringContainsString( 'class="lk-ep-ext-drawer"', $html );
		self::assertSame( 2, substr_count( $html, 'class="lk-ep-ext-card"' ) );
		self::assertStringContainsString( '<time datetime="2026-11-29">' . ( 'de' === $lang ? '29.11.2026' : 'Nov 29, 2026' ) . '</time>', $html );
		$schema  = new PageSchema();
		$article = $schema->article_schema( array( 'dateModified' => '2026-11-29T00:00:00+00:00' ) );
		self::assertSame( array( 'BlogPosting', 'TechArticle' ), $article['@type'] );
		self::assertSame( '2026-11-29T00:00:00+00:00', $article['dateModified'] );
		self::assertSame( $profile, $article['author']['url'] );
		ob_start();
		$schema->print_blocks();
		$graph = (string) ob_get_clean();
		preg_match_all( '~<script[^>]*>(.*?)</script>~s', $graph, $scripts );
		$nodes = array_map( static fn( $json ) => json_decode( $json, true, 512, JSON_THROW_ON_ERROR ), $scripts[1] );
		self::assertSame( array( 'ProfilePage', 'WebPage' ), $nodes[0]['@type'] );
		self::assertSame( 'Person', $nodes[0]['mainEntity']['@type'] );
		self::assertArrayNotHasKey( 'reviewedBy', $article );
		self::assertSame( 'WebPage', $article['mainEntityOfPage']['@type'] );
		self::assertSame( $home . 'guide/', $article['mainEntityOfPage']['@id'] );
		self::assertSame( $article['mainEntityOfPage']['reviewedBy']['@id'], $nodes[0]['mainEntity']['@id'] );
		self::assertCount( 3, $nodes[0]['hasPart'] );
		self::assertSame( 'TechArticle', $nodes[0]['hasPart'][0]['@type'] );
		self::assertSame( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL, $nodes[0]['hasPart'][0]['url'] );
		self::assertSame( $nodes[0]['mainEntity']['@id'], $nodes[0]['hasPart'][0]['author']['@id'] );
		self::assertSame( 'Dataset', $nodes[0]['hasPart'][1]['@type'] );
		self::assertSame( ExternalAuthorityProof::MENDELEY_DATASET_DOI_URL, $nodes[0]['hasPart'][1]['identifier'] );
		self::assertSame( $nodes[0]['mainEntity']['@id'], $nodes[0]['hasPart'][1]['creator']['@id'] );
		self::assertSame( 'Dataset', $nodes[0]['hasPart'][2]['@type'] );
		self::assertSame( ExternalAuthorityProof::ZENODO_DATASET_DOI_URL, $nodes[0]['hasPart'][2]['identifier'] );
		self::assertSame( $nodes[0]['mainEntity']['@id'], $nodes[0]['hasPart'][2]['creator']['@id'] );
		self::assertSame( $profile, $nodes[0]['mainEntity']['url'] );
		self::assertSame( $lang, $nodes[0]['inLanguage'] );
		self::assertSame( 'BreadcrumbList', $nodes[1]['@type'] );
		self::assertCount( 3, $nodes[1]['itemListElement'] );
	}

	/** The two public languages.
	 *
	 * @return list<array{string}>
	 */
	public static function languages(): array {
		return array( array( 'en' ), array( 'de' ) );
	}
}
