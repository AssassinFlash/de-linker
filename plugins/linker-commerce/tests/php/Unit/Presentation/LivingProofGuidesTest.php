<?php
/**
 * Guide eligibility and language-specific spotlight selection.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\LivingProofGuides;
use Linker\Commerce\Storefront\AgentMarkdown;
use Linker\Commerce\Storefront\GuidePublications;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;

/** Public journal selection in the requested edition.
 *
 * @covers \Linker\Commerce\Presentation\LivingProofGuides
 */
final class LivingProofGuidesTest extends TestCase {

	/** A translated guide inherits the source equipment check, and a replaced cover becomes eligible. */
	public function test_source_and_current_cover_decide_eligibility(): void {
		$source = new WP_Post(
			(object) array(
				'ID'        => 557,
				'post_name' => 'remote-monitoring-after-installation',
			)
		);
		$local  = new WP_Post(
			(object) array(
				'ID'        => 6895,
				'post_name' => 'fernueberwachung',
			)
		);
		WP_Mock::userFunction( 'pll_get_post' )->with( 6895, 'en' )->andReturn( 557 );
		WP_Mock::userFunction( 'get_post' )->with( 557 )->andReturn( $source );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( $local )->andReturn( 1740, 1740, 1741 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 1740, '_wp_attached_file', true )->andReturn( '2026/07/ecoflow-stream-home-battery.png', '2026/07/home-battery.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 1740, '_wp_attachment_image_alt', true )->andReturn( '', 'EcoFlow STREAM' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 1741, '_wp_attached_file', true )->andReturn( '2026/12/gateway.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 1741, '_wp_attachment_image_alt', true )->andReturn( 'Monitoring gateway' );
		self::assertFalse( LivingProofGuides::is_clean_engineering_guide( $local ) );
		self::assertFalse( LivingProofGuides::is_clean_engineering_guide( $local ) );
		self::assertTrue( LivingProofGuides::is_clean_engineering_guide( $local ) );
		$source->post_title = 'Huawei gateway setup';
		self::assertFalse( LivingProofGuides::is_clean_engineering_guide( $local ) );
	}

	/** A brand-neutral guide whose cover alt names benchmark brands stays eligible, while withdrawn catalog brands do not. */
	public function test_brand_neutral_guide_with_benchmark_cover_alt_remains_eligible(): void {
		$neutral     = new WP_Post(
			(object) array(
				'ID'         => 7001,
				'post_name'  => 'home-battery-storage-without-solar-europe',
				'post_title' => 'Home battery storage without solar',
			)
		);
		$comparative = new WP_Post(
			(object) array(
				'ID'         => 7002,
				'post_name'  => 'tesla-powerwall-3-alternatives-europe',
				'post_title' => 'Tesla Powerwall 3 alternatives in Europe',
			)
		);
		$withdrawn   = new WP_Post(
			(object) array(
				'ID'         => 7003,
				'post_name'  => 'ecoflow-home-battery-review',
				'post_title' => 'EcoFlow home battery review',
			)
		);
		WP_Mock::userFunction( 'pll_get_post' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( $neutral )->andReturn( 8001 );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( $comparative )->andReturn( 8002 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 8001, '_wp_attached_file', true )->andReturn( '2026/12/home-battery-storage.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 8001, '_wp_attachment_image_alt', true )->andReturn( 'Victron MultiPlus-II and BYD HVS compared with GoodWe and SAJ' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 8002, '_wp_attached_file', true )->andReturn( '2026/12/powerwall-alternatives.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 8002, '_wp_attachment_image_alt', true )->andReturn( 'Tesla Powerwall 3 alternatives' );
		self::assertTrue( LivingProofGuides::is_clean_engineering_guide( $neutral ) );
		self::assertTrue( GuidePublications::is_recommendable_journal_guide( $comparative ) );
		self::assertFalse( GuidePublications::is_recommendable_journal_guide( $withdrawn ) );
	}

	/** The guide card displays its selected installation photo. */
	public function test_inverter_guide_uses_its_project_photo(): void {
		$this->plain_text();
		$guide = new WP_Post(
			(object) array(
				'ID'        => 91,
				'post_name' => 'best-solar-inverter-europe',
			)
		);
		$cover = new WP_Post( (object) array( 'ID' => 92 ) );
		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.post' );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'shortcode_atts' )->andReturnUsing( 'array_replace' );
		WP_Mock::userFunction( 'sanitize_hex_color' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array( 1 ) );
		WP_Mock::userFunction( 'get_term_field' )->with( 'term_taxonomy_id', 1, 'category', 'raw' )->andReturn( 91 );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $guide ) );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( $guide )->andReturn( 93 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 93, '_wp_attached_file', true )->andReturn( 'guide.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 93, '_wp_attachment_image_alt', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null )->byDefault();
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'goodwe-hybrid-inverter-and-twin-lynx-battery-stacks-exterior-brick-wall', OBJECT, 'attachment' )->andReturn( $cover );
		WP_Mock::userFunction( 'wp_get_attachment_image_src' )->with( 92, 'large' )->andReturn( array( '/installation.webp', 1024, 576, true ) );
		WP_Mock::userFunction( 'get_permalink' )->with( $guide )->andReturn( '/guide/' );
		$html = LivingProofGuides::render( array( 'scene' => 'home' ) );
		self::assertStringContainsString( 'src="/installation.webp"', $html );
		self::assertStringContainsString( 'width="1024" height="576"', $html );
	}

	/** The latest German guide leads, followed by its scene's distinct curated editions. */
	public function test_new_post_leads_and_markdown_links_only_the_heading(): void {
		$this->plain_text();
		$commercial = $this->article( 560, 'ci-storage-peak-shaving-backup-scalability' );
		$pairing    = $this->article( 552, 'installer-checklist-inverter-battery-pairing' );
		$source     = $this->article( 20000, 'commissioning-in-winter' );
		$fresh      = $this->article( 20001, 'inbetriebnahme-im-winter' );
		$de_ci      = $this->article( 6901, 'gewerbespeicher' );
		$de_pairing = $this->article( 6885, 'wechselrichter-speicher' );
		$blog       = $this->article( 700, 'blog' );
		$by_id      = array_column( array( $commercial, $pairing, $source, $fresh, $de_ci, $de_pairing, $blog ), null, 'ID' );
		$twins      = array(
			20001 => 20000,
			6901  => 560,
			6885  => 552,
		);
		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.post' );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'shortcode_atts' )->andReturnUsing( 'array_replace' );
		WP_Mock::userFunction( 'sanitize_hex_color' )->andReturn( '#ffffff' );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'de' );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( $id, $lang ) => ( 'en' === $lang ? $twins : array_flip( $twins ) )[ $id ] ?? $id );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array( 21, 22 ) );
		WP_Mock::userFunction( 'get_term_field' )->with( 'term_taxonomy_id', 61, 'category', 'raw' )->andReturn( 161 );
		WP_Mock::userFunction( 'get_term_field' )->with( 'term_taxonomy_id', 62, 'category', 'raw' )->andReturn( 162 );
		WP_Mock::userFunction( 'pll_get_term' )->andReturnUsing( static fn( $id, $lang ) => 'de' === $lang ? $id + 40 : $id );
		WP_Mock::userFunction( 'get_page_by_path' )->with( $commercial->post_name, OBJECT, 'post' )->andReturn( $commercial );
		WP_Mock::userFunction( 'get_page_by_path' )->with( $pairing->post_name, OBJECT, 'post' )->andReturn( $pairing );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'blog' )->andReturn( $blog );
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( $id ) => $by_id[ $id ] );
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( $query ) use ( $fresh, $de_ci ): array {
				self::assertSame( 'de', $query['lang'] );
				self::assertSame( 'category', $query['tax_query'][0]['taxonomy'] );
				self::assertSame( 'term_taxonomy_id', $query['tax_query'][0]['field'] );
				self::assertSame( array( 161, 162 ), $query['tax_query'][0]['terms'] );
				self::assertFalse( $query['tax_query'][0]['include_children'] );
				self::assertSame( '2026-11-30 23:59:59', $query['date_query'][0]['after'] );
				self::assertSame( 'post_date_gmt', $query['date_query'][0]['column'] );
				self::assertSame( 'date', $query['orderby'] );
				self::assertSame( 'DESC', $query['order'] );
				return array( $fresh, $de_ci );
			}
		);
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->andReturn( 80 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 80, '_wp_attached_file', true )->andReturn( 'guide.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 80, '_wp_attachment_image_alt', true )->andReturn( '' );
		WP_Mock::userFunction( 'wp_get_attachment_image_src' )->with( 80, 'large' )->andReturn( array( '/guide.webp', 1024, 576, true ) );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $post ) => '/de/' . ( $post instanceof WP_Post ? $post->post_name : 'blog' ) . '/' );
		WP_Mock::userFunction( 'get_the_title' )->with( $fresh )->andReturn( 'Winterbetrieb planen' );
		WP_Mock::userFunction( 'get_the_excerpt' )->with( $fresh )->andReturn( 'Prüfung nach § 9 EEG....Read More...' );
		WP_Mock::userFunction( 'strip_shortcodes' )->andReturnUsing( static fn( $text ) => $text );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'wp_trim_words' )->andReturnUsing( static fn( $text ) => $text );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'get_post_meta' )->with( 20001, '_seopress_robots_primary_cat', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_post_time' )->with( 'U', true, $fresh )->once()->andReturn( 130 );
		WP_Mock::userFunction( 'get_post_time' )->with( 'U', true, $de_ci )->once()->andReturn( 110 );
		WP_Mock::userFunction( 'get_post_time' )->with( 'U', true, $de_pairing )->once()->andReturn( 120 );
		self::assertSame( 130, LivingProofGuides::latest_publication( 'home', 'de' ) );
		$fresh->post_content = str_repeat( 'Modul ', 201 );
		$html                = LivingProofGuides::render( array( 'scene' => 'home' ) );
		$markdown            = ( new AgentMarkdown() )->html_to_markdown( null, $html );
		self::assertStringContainsString( 'alt="Winterbetrieb planen"', $html );
		self::assertStringContainsString( 'width="1024" height="576"', $html );
		self::assertSame( 3, substr_count( $markdown, '### [' ) );
		self::assertStringContainsString( '### [Winterbetrieb planen](/de/inbetriebnahme-im-winter/)', $markdown );
		self::assertStringContainsString( 'Prüfung nach § 9 EEG.', $html );
		self::assertStringContainsString( 'Prüfung nach § 9 EEG.', $markdown );
		self::assertStringNotContainsString( 'Read More', $html );
		self::assertStringNotContainsString( 'Read More', $markdown );
		self::assertStringContainsString( '2 Min. Lesezeit', $markdown );
		self::assertSame( 1, substr_count( $markdown, '](/de/gewerbespeicher/)' ) );
		self::assertStringContainsString( '### [Checkliste Wechselrichter & Speicher: 4 Prüfungen vor Montage](/de/wechselrichter-speicher/)', $markdown );
		self::assertTrue( strpos( $markdown, '](/de/inbetriebnahme-im-winter/)' ) < strpos( $markdown, '](/de/gewerbespeicher/)' ) );
	}

	/**
	 * Published native journal post.
	 *
	 * @param int    $id Native ID.
	 * @param string $slug Post slug.
	 */
	private function article( int $id, string $slug ): WP_Post {
		return new WP_Post(
			(object) array(
				'ID'        => $id,
				'post_name' => $slug,
			)
		);
	}
}
