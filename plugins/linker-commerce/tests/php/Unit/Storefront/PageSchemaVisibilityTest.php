<?php
/**
 * Public head visibility and ownership across successive page requests.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\PageSchema;
use Linker\Commerce\Storefront\SchemaGraph;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_Post;

/**
 * Page-specific content must not follow another post or an earlier permission.
 *
 * @covers \Linker\Commerce\Storefront\PageSchema
 */
final class PageSchemaVisibilityTest extends TestCase {
	/**
	 * Queried object.
	 *
	 * @var WP_Post
	 */
	private WP_Post $post;

	/**
	 * Same registered callback throughout a test.
	 *
	 * @var PageSchema
	 */
	private PageSchema $schema;

	/**
	 * Current language.
	 *
	 * @var string
	 */
	private string $lang = 'en';

	/**
	 * Whether SEOPress currently owns the FAQ.
	 *
	 * @var bool
	 */
	private bool $manual = false;

	/** A journal entry in the public head. Tests can switch page or language in place. */
	public function setUp(): void {
		parent::setUp();
		$this->schema = new PageSchema();
		$this->post   = new WP_Post(
			(object) array(
				'ID'           => 42,
				'post_type'    => 'post',
				'post_name'    => 'guide',
				'post_content' => '<section class="lk-faq-list"><h3>Size?</h3><p>Large.</p></section>',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturnUsing( fn() => $this->post );
		WP_Mock::userFunction( 'is_home' )->andReturn( false );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( fn( $type ) => $this->post->post_type === $type );
		WP_Mock::userFunction( 'is_page' )->andReturnUsing( fn( $names ) => 'page' === $this->post->post_type && in_array( $this->post->post_name, (array) $names, true ) )->byDefault();
		WP_Mock::userFunction( 'pll_current_language' )->andReturnUsing( fn() => $this->lang );
		WP_Mock::userFunction( 'pll_home_url' )->andReturnUsing( static fn( $lang ) => 'https://example.org/' . $lang . '/' );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( fn( WP_Post $post ) => 'https://example.org/' . $this->lang . '/' . $post->post_name . '/' );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Guide' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			fn( $id, $key ) => $this->manual && '_seopress_pro_schemas_manual' === $key ? array( array( '_seopress_pro_rich_snippets_type' => 'faq' ) ) : ''
		);
		WP_Mock::userFunction( 'has_block' )->andReturn( false )->byDefault();
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'get_option' )->with( 'page_for_posts' )->andReturn( 7 );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null )->byDefault();
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( '_x' )->andReturnArg( 0 );
		WP_Mock::userFunction( '__' )->andReturnArg( 0 );
	}

	/**
	 * Decode the same consolidated script consumed by crawlers.
	 *
	 * @return list<array<string,mixed>>
	 * @phpstan-impure Renders the current head, including WordPress and SEOPress state.
	 */
	private function graph(): array {
		ob_start();
		try {
			$this->schema->print_blocks();
			$head = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
		if ( '' === $head ) {
			return array();
		}
		$html = ( new SchemaGraph() )->consolidate( $head, false );
		self::assertSame( 1, substr_count( $html, '<script' ) );
		return json_decode( strip_tags( $html ), true, 512, JSON_THROW_ON_ERROR )['@graph'];
	}

	/** A post can cease to be public between two renders of the same head callback. */
	public function test_only_public_posts_contribute_body_text_and_breadcrumbs(): void {
		self::assertSame( array( 'FAQPage', 'BreadcrumbList' ), array_column( $this->graph(), '@type' ) );
		$this->post->post_password = 'required';
		self::assertSame( array(), $this->graph() );
		$this->post->post_password = '';
		$this->post->post_status   = 'private';
		self::assertSame( array(), $this->graph() );
		$this->post->post_status = 'publish';
		self::assertSame( 'Large.', $this->graph()[0]['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	/** A secondary loop must not supply a byline for a different queried article. */
	public function test_template_author_uses_the_queried_article(): void {
		$chester                = new \WP_User();
		$chester->user_nicename = 'chester-john';
		$other                  = new \WP_User();
		$other->user_nicename   = 'editor';
		$sidebar                = new WP_Post( (object) array( 'post_author' => '61' ) );
		WP_Mock::userFunction( 'get_post' )->andReturn( $sidebar );
		WP_Mock::userFunction( 'get_userdata' )->with( 61 )->andReturn( $chester );
		WP_Mock::userFunction( 'get_userdata' )->with( 17 )->andReturn( $other );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( 'https://example.org/chester-john.webp' );
		$this->post->post_author = '17';
		$template                = array( 'name' => '[[name]]' );
		$node                    = $this->schema->article_schema( array( 'author' => $template ) );
		self::assertSame( $template, $node['author'] );
		self::assertArrayNotHasKey( 'mainEntityOfPage', $node );
	}

	/** The next visible paragraph must never replace a hidden answer. */
	public function test_guide_keeps_only_visible_question_answer_pairs(): void {
		$this->post->post_content = '<section class="lk-faq-list">'
			. '<h3>Withdrawn?</h3><p hidden>Old answer</p><p>Separate note</p>'
			. '<h3>Size?</h3><p>Large.<script>tracking()</script></p>'
			. '<h3>Size?</h3><p>Large.</p>'
			. '<h3>More?</h3><p style="DISPLAY: none">Hidden.</p></section>';
		$faq                      = $this->graph()[0];
		self::assertSame( 'FAQPage', $faq['@type'] );
		self::assertSame( array( 'Size?' ), array_column( $faq['mainEntity'], 'name' ) );
		self::assertSame( 'Large.', $faq['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	/** Each language and the current SEOPress FAQ owner are resolved on every render. */
	public function test_solution_faq_tracks_language_and_editorial_ownership(): void {
		WP_Mock::userFunction( 'get_shortcode_regex' )->andReturn( '(?!)' );
		$this->manual             = false;
		$this->post->post_type    = 'page';
		$this->post->post_name    = 'solution';
		$this->post->post_content = '<section id="faq"><details><summary>Size?</summary><p>Large.</p></details></section>';
		$en                       = $this->graph();
		self::assertSame( array( 'FAQPage', 'WebPage', 'BreadcrumbList' ), array_column( $en, '@type' ) );
		self::assertSame( 'en', $en[0]['inLanguage'] );
		self::assertSame( 'https://example.org/en/solution/#faq', $en[0]['@id'] );

		$this->lang               = 'de';
		$this->post->ID           = 43;
		$this->post->post_name    = 'loesung';
		$row                      = '<details><summary>Größe?<span class="lk-faq-toggle">+</span></summary><p>Groß.</p></details>';
		$this->post->post_content = '<section id="faq">' . $row . $row . '</section>';
		$de                       = $this->graph();
		self::assertSame( 'de', $de[0]['inLanguage'] );
		self::assertSame( 'https://example.org/de/loesung/#faq', $de[0]['@id'] );
		self::assertSame( array( 'Größe?' ), array_column( $de[0]['mainEntity'], 'name' ) );
		self::assertSame( 'Groß.', $de[0]['mainEntity'][0]['acceptedAnswer']['text'] );

		$this->manual = true;
		self::assertSame( array( 'WebPage', 'BreadcrumbList' ), array_column( $this->graph(), '@type' ) );
		$this->manual = false;
		self::assertSame( $de, $this->graph() );
	}

	/** The matrix can already have a manual, block or inline FAQ publisher. */
	public function test_matrix_defers_to_an_existing_faq_without_dropping_the_dataset(): void {
		$this->post->post_type = 'page';
		$this->post->post_name = 'inverter-battery-compatibility';
		$this->manual          = true;
		WP_Mock::userFunction( 'has_block' )->andReturnUsing( static fn( $name, $post ) => str_contains( $post->post_content, '<!-- wp:' . $name . ' ' ) );
		$graph = $this->graph();
		self::assertSame( array( 'WebPage', 'BreadcrumbList' ), array_column( $graph, '@type' ) );
		self::assertSame( 'Dataset', $graph[0]['mainEntity']['@type'] );
		$this->manual = false;
		foreach ( array( '<!-- wp:wpseopress/faq-block /-->', '<!-- wp:wpseopress/faq-block-v2 /-->', '<script type="application/ld+json">{"@type":"FAQPage"}</script>' ) as $content ) {
			$this->post->post_content = $content;
			self::assertSame( $graph, $this->graph() );
		}
		$this->post->post_content = '';
		self::assertSame( array( 'FAQPage', 'WebPage', 'BreadcrumbList' ), array_column( $this->graph(), '@type' ) );
	}

	/** A protected article must not trigger equipment or reviewer enrichment. */
	public function test_protected_article_preserves_the_seopress_input(): void {
		$this->post->post_status = 'draft';
		WP_Mock::userFunction( 'get_userdata' )->andReturn( false );
		$input = array( '@type' => 'BlogPosting' );
		self::assertSame( $input, $this->schema->article_schema( $input ) );
		$this->post->post_status   = 'publish';
		$this->post->post_password = 'required';
		self::assertSame( $input, $this->schema->article_schema( $input ) );
	}

	/** A page title resembling a solution slug does not turn private content into a solution. */
	public function test_an_unrelated_page_with_a_matching_title_has_no_graph(): void {
		$this->post->post_type  = 'page';
		$this->post->post_name  = 'other';
		$this->post->post_title = 'solution';
		WP_Mock::userFunction( 'is_page' )->andReturnUsing( fn( $names ) => in_array( $this->post->post_title, (array) $names, true ) );
		self::assertSame( array(), $this->graph() );
	}

	/** Only the native public English template owns the SEOPress custom schema. */
	public function test_custom_data_cannot_move_between_pages_with_the_same_title(): void {
		$this->post->post_type  = 'page';
		$this->post->post_title = 'contact';
		WP_Mock::userFunction( 'is_page' )->andReturnUsing( fn( $names ) => in_array( $this->post->post_title, (array) $names, true ) );
		$script = '<script type="application/ld+json">{"@type":"ContactPage"}</script>';
		self::assertSame( $script, $this->schema->about_publisher( $script ) );
		$this->post->post_name     = 'contact';
		$this->post->post_password = 'required';
		self::assertSame( $script, $this->schema->about_publisher( $script ) );
		$this->post->post_password = '';
		self::assertStringContainsString( '"mainEntity":{"@id":"https://example.org/#organization"}', $this->schema->about_publisher( $script ) );
	}
}
