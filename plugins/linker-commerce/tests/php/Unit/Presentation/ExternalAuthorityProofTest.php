<?php
/**
 * On-site authority proof surfaces and structured external works.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\ExternalAuthorityProof;
use Linker\Commerce\Storefront\SchemaPublisher;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Variant C proof sections render localized links and inject once per page.
 *
 * @covers \Linker\Commerce\Presentation\ExternalAuthorityProof
 * @covers \Linker\Commerce\Storefront\SchemaPublisher
 */
final class ExternalAuthorityProofTest extends TestCase {
	/** Commercial destinations and open datasets render in both languages. */
	public function test_middleman_stage_renders_four_commercial_destinations_and_dois(): void {
		$this->plain_text();
		$ids  = array(
			'solution/commercial-storage' => 101,
			'solution/utility-storage'    => 102,
			'products'                    => 104,
		);
		$urls = array();
		foreach ( $ids as $slug => $id ) {
			$urls[ $id ]       = 'https://example.org/' . $slug . '/';
			$urls[ $id + 100 ] = 'https://example.org/de/' . $slug . '/';
		}
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing(
			static function ( string $slug ) use ( $ids ): ?WP_Post {
				return isset( $ids[ $slug ] ) ? new WP_Post( (object) array( 'ID' => $ids[ $slug ] ) ) : null;
			}
		);
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing(
			static fn( int $id, string $lang ): int => 'de' === $lang ? $id + 100 : $id
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( int $id ): string => $urls[ $id ] ?? ''
		);
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing(
			static fn( string $path ): string => rtrim( $path, '/' ) . '/'
		);
		foreach ( array( 'en', 'de' ) as $lang ) {
			$de           = 'de' === $lang;
			$html         = ExternalAuthorityProof::middleman_stage( $lang );
			$category_url = $de ? 'https://example.org/de/produkt-kategorie/gewerbespeicher/' : 'https://example.org/product-category/commercial-storage/';
			self::assertStringContainsString( 'class="lk-mm-stage"', $html );
			self::assertSame( 4, substr_count( $html, 'class="lk-mm-card"' ) );
			foreach ( $ids as $slug => $id ) {
				$url = $de ? $urls[ $id + 100 ] : $urls[ $id ];
				self::assertStringContainsString( 'href="' . $url . '"', $html );
			}
			self::assertStringContainsString( 'href="' . $category_url . '"', $html );
			self::assertStringContainsString( $de ? 'Gewerbliche Speicherlösungen' : 'Commercial & Industrial Storage', $html );
			self::assertStringContainsString( 'href="' . ExternalAuthorityProof::ZENODO_DATASET_DOI_URL . '"', $html );
			self::assertStringContainsString( 'href="' . ExternalAuthorityProof::MENDELEY_DATASET_DOI_URL . '"', $html );
			self::assertStringContainsString( 'href="' . ContactChannels::DIRECTORY_APIS_IO . '"', $html );
			self::assertStringContainsString( 'APIs.io · EU C&I BESS Grid Compliance API', $html );
		}
	}

	/** The expert archive exposes the verified APIs.io catalog entry in both languages. */
	public function test_expert_publications_renders_apis_io_catalog_entry(): void {
		$this->plain_text();
		foreach ( array( 'en', 'de' ) as $lang ) {
			$html = ExternalAuthorityProof::expert_publications( $lang );
			self::assertStringContainsString( 'href="' . ContactChannels::DIRECTORY_APIS_IO . '"', $html );
			self::assertStringContainsString( 'APIs.io · Open API Catalog', $html );
			self::assertStringContainsString( 'de' === $lang ? 'Katalogeintrag öffnen ↗' : 'Open catalog entry ↗', $html );
		}
	}

	/** Missing pages leave the system sizing stage out of the page. */
	public function test_middleman_stage_returns_empty_when_pages_are_unavailable(): void {
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		self::assertSame( '', ExternalAuthorityProof::middleman_stage( 'en' ) );
	}

	/** About and backup posts receive their sections once and unrelated posts stay untouched. */
	public function test_about_trust_stage_and_backup_callout_inject_cleanly_via_the_content(): void {
		$this->plain_text();
		unset( $GLOBALS['post'] );
		$queried = new WP_Post(
			(object) array(
				'ID'          => 10,
				'post_type'   => 'page',
				'post_name'   => 'about',
				'post_parent' => 0,
			)
		);
		$loop    = $queried;
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturnUsing(
			static function () use ( &$queried ): WP_Post {
				return $queried;
			}
		);
		WP_Mock::userFunction( 'get_post' )->andReturnUsing(
			static function () use ( &$loop ): WP_Post {
				return $loop;
			}
		);

		$content  = '<section id="about-journal">Journal</section><section class="closing closing-c">Closing</section>';
		$filtered = ExternalAuthorityProof::append_page_sections( $content );
		self::assertStringContainsString( 'id="lk-ab-trust-stage"', $filtered );
		self::assertStringContainsString( '</section><section class="closing closing-c">', $filtered );
		self::assertStringContainsString( 'Amtsgericht Stendal · HRB 33824', $filtered );
		self::assertSame( 4, substr_count( $filtered, 'class="lk-ab-dir-card"' ) );
		self::assertSame( 1, substr_count( $filtered, 'class="lk-ab-press-card"' ) );
		self::assertStringContainsString( 'Trade Press', $filtered );
		self::assertStringContainsString( 'EnergyTech · EndeavorB2B', $filtered );
		self::assertStringContainsString( '<time datetime="2026-12-15">Dec 15, 2026</time>', $filtered );
		self::assertStringContainsString( '<h3 class="lk-ab-press-title">' . ExternalAuthorityProof::ENERGYTECH_PUBLICATION_TITLE . '</h3>', $filtered );
		self::assertStringContainsString(
			'<a class="lk-ab-press-link" href="' . ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL . '" target="_blank" rel="noopener noreferrer">Read on EnergyTech <span aria-hidden="true">↗</span></a>',
			$filtered
		);
		self::assertStringNotContainsString( 'nofollow', $filtered );
		$directories = array(
			ContactChannels::DIRECTORY_EUROPAGES          => 'Europages',
			ContactChannels::DIRECTORY_WLW                => 'WLW — Wer liefert was',
			ContactChannels::DIRECTORY_SECONDSOL          => 'SecondSol',
			ContactChannels::DIRECTORY_BATTERY_TECH_ASSOC => 'Battery Tech Association',
		);
		foreach ( $directories as $url => $label ) {
			self::assertStringContainsString( 'href="' . $url . '"', $filtered );
			self::assertStringContainsString( $label, $filtered );
		}
		self::assertSame( $filtered, ExternalAuthorityProof::append_page_sections( $filtered ) );

		$queried      = new WP_Post(
			(object) array(
				'ID'          => 11,
				'post_type'   => 'page',
				'post_name'   => 'ueber-uns',
				'post_parent' => 0,
			)
		);
		$loop         = $queried;
		$german_about = ExternalAuthorityProof::append_page_sections( $content );
		self::assertSame( 1, substr_count( $german_about, 'id="lk-ab-trust-stage"' ) );
		self::assertSame( 4, substr_count( $german_about, 'class="lk-ab-dir-card"' ) );
		self::assertSame( 1, substr_count( $german_about, 'class="lk-ab-press-card"' ) );
		self::assertStringContainsString( 'REGISTERDATEN, INDUSTRIEPROFILE & FACHPRESSE', $german_about );
		self::assertStringContainsString( 'Fachpresse', $german_about );
		self::assertStringContainsString( 'EnergyTech · EndeavorB2B', $german_about );
		self::assertStringContainsString( '<time datetime="2026-12-15">15.12.2026</time>', $german_about );
		self::assertStringContainsString( '<h3 class="lk-ab-press-title">' . ExternalAuthorityProof::ENERGYTECH_PUBLICATION_TITLE . '</h3>', $german_about );
		self::assertStringContainsString(
			'<a class="lk-ab-press-link" href="' . ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL . '" target="_blank" rel="noopener noreferrer">Bei EnergyTech lesen <span aria-hidden="true">↗</span></a>',
			$german_about
		);
		self::assertStringNotContainsString( 'nofollow', $german_about );
		self::assertSame( $german_about, ExternalAuthorityProof::append_page_sections( $german_about ) );

		$loop = new WP_Post( (object) array( 'ID' => 999 ) );
		self::assertSame( $content, ExternalAuthorityProof::append_page_sections( $content ) );

		$queried = new WP_Post(
			(object) array(
				'ID'        => 20,
				'post_type' => 'post',
				'post_name' => 'commercial-solar-backup-retrofit-europe',
			)
		);
		$loop    = $queried;
		$callout = ExternalAuthorityProof::append_page_sections( '<p>Body</p>' );
		self::assertStringContainsString( 'id="lk-bk-companion-callout"', $callout );
		self::assertStringContainsString( '<h3 class="lk-bk-title">', $callout );
		self::assertStringNotContainsString( '<h2', $callout );
		self::assertStringContainsString( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL, $callout );
		self::assertSame( $callout, ExternalAuthorityProof::append_page_sections( $callout ) );

		$queried = new WP_Post(
			(object) array(
				'ID'        => 21,
				'post_type' => 'post',
				'post_name' => 'gewerbe-pv-notstrom-nachruesten',
			)
		);
		$loop    = $queried;
		$german  = ExternalAuthorityProof::append_page_sections( '<p>Inhalt</p>' );
		self::assertStringContainsString( 'id="lk-bk-companion-callout"', $german );
		self::assertStringContainsString( 'NORDAMERIKANISCHE FACHPUBLIKATION · ENERGYTECH', $german );
		self::assertStringContainsString( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL, $german );
		self::assertStringNotContainsString( '<h2', $german );

		$queried = new WP_Post(
			(object) array(
				'ID'        => 22,
				'post_type' => 'post',
				'post_name' => 'unrelated-guide',
			)
		);
		$loop    = $queried;
		$plain   = '<p>Unchanged</p>';
		self::assertSame( $plain, ExternalAuthorityProof::append_page_sections( $plain ) );
	}

	/** The organization subject lists the EnergyTech feature and both open datasets. */
	public function test_organization_subject_of_lists_energytech_and_open_datasets(): void {
		$items = ExternalAuthorityProof::organization_subject_of();
		self::assertCount( 3, $items );
		self::assertSame( 'TechArticle', $items[0]['@type'] );
		self::assertSame( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_URL, $items[0]['url'] );
		self::assertSame( ExternalAuthorityProof::ENERGYTECH_PUBLICATION_TITLE, $items[0]['headline'] );
		self::assertSame( 'Chester John', $items[0]['author']['name'] );
		self::assertSame( 'Dataset', $items[1]['@type'] );
		self::assertSame( ExternalAuthorityProof::MENDELEY_DATASET_DOI_URL, $items[1]['identifier'] );
		self::assertSame( 'Organization', $items[1]['creator']['@type'] );
		self::assertSame( 'Dataset', $items[2]['@type'] );
		self::assertSame( ExternalAuthorityProof::ZENODO_DATASET_DOI_URL, $items[2]['identifier'] );
		self::assertSame( 'Organization', $items[2]['creator']['@type'] );
	}

	/** Google Dataset descriptions must accompany the same work on both public profiles. */
	public function test_dataset_descriptions_on_the_homepage_and_expert_profile(): void {
		$organization = array_column( ExternalAuthorityProof::organization_subject_of(), null, 'identifier' );
		$expert       = array_column( ExternalAuthorityProof::expert_has_part( 'https://de-linker.com/about/chester-john/#person' ), null, 'identifier' );
		$topics       = array(
			ExternalAuthorityProof::MENDELEY_DATASET_DOI_URL => 'inverter',
			ExternalAuthorityProof::ZENODO_DATASET_DOI_URL => 'Denmark',
		);

		foreach ( $topics as $doi => $topic ) {
			$organization_dataset = $organization[ $doi ];
			$expert_dataset       = $expert[ $doi ];
			self::assertArrayHasKey( 'description', $organization_dataset );
			self::assertGreaterThanOrEqual( 50, mb_strlen( trim( $organization_dataset['description'] ) ) );
			self::assertLessThanOrEqual( 5000, mb_strlen( $organization_dataset['description'] ) );
			self::assertStringContainsStringIgnoringCase( $topic, $organization_dataset['description'] );
			self::assertSame( $organization_dataset['description'], $expert_dataset['description'] );
		}
	}

	/** Real HTML escaping and stylesheet emission cover the About trade press card in both languages. */
	public function test_about_trust_stage_escapes_html_entities_and_emits_press_card_styles(): void {
		WP_Mock::userFunction( 'esc_html' )->andReturnUsing(
			static fn( string $text ): string => htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
		);
		WP_Mock::userFunction( 'esc_attr' )->andReturnUsing(
			static fn( string $text ): string => htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
		);
		WP_Mock::userFunction( 'esc_url' )->andReturnUsing(
			static fn( string $url ): string => htmlspecialchars( $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
		);

		$en = ExternalAuthorityProof::about_trust_stage( 'en' );
		$de = ExternalAuthorityProof::about_trust_stage( 'de' );

		self::assertStringContainsString( 'CORPORATE REGISTRY, INDUSTRY PROFILES &amp; TRADE PRESS', $en );
		self::assertStringContainsString( 'REGISTERDATEN, INDUSTRIEPROFILE &amp; FACHPRESSE', $de );
		self::assertStringContainsString( 'AC-coupled vs. hybrid BESS architecture', $en );
		self::assertStringContainsString( 'AC-gekoppelter vs. hybrider BESS-Architektur', $de );
		self::assertStringNotContainsString( 'nofollow', $en );
		self::assertStringNotContainsString( 'nofollow', $de );

		$queried = new WP_Post(
			(object) array(
				'ID'        => 10,
				'post_type' => 'page',
				'post_name' => 'about',
			)
		);
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $queried );
		ob_start();
		ExternalAuthorityProof::print_styles();
		$styles = (string) ob_get_clean();
		self::assertStringContainsString( '.lk-ab-press-card{', $styles );
		self::assertStringContainsString( '.lk-ab-press-link{', $styles );
	}
}
