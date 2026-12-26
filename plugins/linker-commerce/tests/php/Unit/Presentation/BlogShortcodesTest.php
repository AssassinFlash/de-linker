<?php
/**
 * Tests for the blog single template's data shortcodes.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\BlogShortcodes;
use Linker\Commerce\Presentation\JournalTitles;
use Linker\Commerce\Tests\TestCase;
use Linker\I18n\CoverAlt;
use WP_Mock;
use WP_Post;
use WP_Term;
use WP_User;

/**
 * Tests for BlogShortcodes.
 *
 * The two fragments the blog single template renders are pinned here, where no
 * instance is needed: the meta Category prints links to the archives of the
 * page's language, and the related grid holds exactly the articles that share a
 * category with the one on display. The rendered page itself — the loop, the
 * LiveCanvas stamp, the addresses the permalink layer builds on an instance —
 * is the integration and e2e suites' subject.
 *
 * Polylang's functions are not loaded in the unit process. WP_Mock defines one
 * when a test stubs it and it stays defined for the rest of the run, so every
 * test that stubs `pll_current_language` also stubs what the language guard can
 * reach behind it, whichever test ran first.
 *
 * @covers \Linker\Commerce\Presentation\BlogShortcodes
 */
final class BlogShortcodesTest extends TestCase {

	/** The guide card identifies the primary category assigned to this article. */
	public function test_guide_card_uses_primary_category_and_links_the_reviewed_title(): void {
		$post = $this->post( 41, 'Commissioning an inverter (from &#8364;200/kWh)', 'commissioning' );
		WP_Mock::userFunction( 'get_the_terms' )->with( 41, 'category' )->andReturn( array( $this->term( 2, 'Storage', 'storage' ), $this->term( 4, 'Commissioning', 'commissioning' ) ) );
		WP_Mock::userFunction( 'get_post_meta' )->with( 41, '_seopress_robots_primary_cat', true )->andReturn( '4' );
		WP_Mock::userFunction( 'get_permalink' )->with( $post )->andReturn( 'https://linker.test/commissioning/' );
		WP_Mock::userFunction( 'get_the_title' )->with( $post )->andReturn( $post->post_title );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( '' );
		$html = BlogShortcodes::guide_links( array( $post ), true );
		$this->assertStringContainsString( '<ul class="lk-guide-cards">', $html );
		$this->assertStringContainsString( 'class="lk-guide-card-badge">Commissioning</span>', $html );
		$this->assertStringContainsString( 'class="lk-guide-card-title">Commissioning an inverter</span>', $html );
	}

	/**
	 * The translated search heading supplied by the active test.
	 *
	 * @var string
	 */
	private string $search_heading = 'All posts';

	/**
	 * Translation and escaping return their input except the search heading.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__, 5 ) . '/linker-i18n/includes/CoverAlt.php';
		WP_Mock::userFunction( '__' )->with( 'All posts', 'linker-commerce' )->andReturnUsing( fn(): string => $this->search_heading );
		$this->plain_text();
		// These native fragment fixtures have no Polylang source-pair data.
		WP_Mock::userFunction( 'pll_get_post_language', array( 'return' => false ) );
	}

	/**
	 * The shortcodes this plugin adds for the blog template.
	 */
	public function test_register_adds_the_blog_shortcodes(): void {
		$codes = new BlogShortcodes();
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_blog_equipment_links', array( $codes, 'equipment_links' ) )->once();
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_blog_verified_badge', array( $codes, 'verified_badge' ) )->once();
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_blog_cover_image', array( $codes, 'cover_image' ) )->once();
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'times' => 1,
				'args'  => array( 'linker_blog_post_categories', array( $codes, 'post_categories' ) ),
			)
		);
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_blog_categories', array( $codes, 'categories_nav' ) )->once();
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'times' => 1,
				'args'  => array( 'linker_blog_related_posts', array( $codes, 'related_posts' ) ),
			)
		);
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'times' => 1,
				'args'  => array( 'linker_blog_share', array( $codes, 'share' ) ),
			)
		);
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'times' => 1,
				'args'  => array( 'linker_blog_author', array( $codes, 'author' ) ),
			)
		);

		WP_Mock::expectActionAdded( 'init', array( JournalTitles::class, 'register' ) );
		WP_Mock::expectFilterAdded( 'pre_get_document_title', array( $codes, 'empty_search_title' ), 60 );
		WP_Mock::expectActionAdded( 'template_redirect', array( $codes, 'redirect_chester_archive' ), -1 );
		WP_Mock::expectFilterAdded( 'seopress_disable_archives_redirect_url', array( $codes, 'archive_destination' ) );
		$codes->register();

		$this->assertConditionsMet();
	}

	/** The featured article's translated alt and exact image dimensions reach the journal hero. */
	public function test_cover_uses_the_explicit_loop_post_and_reviewed_german_alt(): void {
		WP_Mock::userFunction( 'shortcode_atts' )->andReturnUsing( 'array_replace' );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( 12 )->andReturn( 90 );
		WP_Mock::userFunction( 'wp_get_attachment_image_src' )->with( 90, 'large' )->andReturn( array( 'https://linker.test/cover.webp', 960, 540, true ) );
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->andReturn( 'https://linker.test/cover.webp 960w' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 12, '_linker_i18n_cover_alt_display', true )->andReturn( 'Gewerbespeicher im Technikraum' );
		$html = ( new BlogShortcodes() )->cover_image(
			array(
				'post'          => '12',
				'size'          => 'large',
				'eager'         => '1',
				'fetchpriority' => 'high',
			)
		);
		$this->assertStringContainsString( 'width="960" height="540" alt="Gewerbespeicher im Technikraum"', $html );
		$this->assertStringContainsString( 'loading="eager"', $html );
		$this->assertStringContainsString( 'fetchpriority="high"', $html );
	}

	/** Only Chester's articles link the byline to his profile card. */
	public function test_only_chesters_byline_links_to_the_author_card(): void {
		$post              = $this->post( 551, 'System design', 'system-design' );
		$post->post_author = '12';
		$chester           = new WP_User();
		$guest             = new WP_User();

		$chester->user_nicename = 'chester-john';
		$chester->display_name  = 'Chester John';
		$guest->user_nicename   = 'guest-editor';
		$guest->display_name    = 'Guest Editor';

		WP_Mock::userFunction( 'get_post' )->with()->andReturn( $post );
		WP_Mock::userFunction( 'get_userdata' )->with( 12 )->andReturn( $guest, $guest, $chester );
		$codes = new BlogShortcodes();
		$this->assertSame( '', $codes->author() );
		$this->assertSame( '<span>Guest Editor</span>', $codes->author( array( 'view' => 'byline' ) ) );
		$this->assertSame( '<a class="reader-author-byline" href="#tv-blog-author">Chester John</a>', $codes->author( array( 'view' => 'byline' ) ) );
	}

	/**
	 * The localized reviewer strip uses the guide's native revision day.
	 *
	 * @dataProvider review_dates
	 * @param string $language Locale.
	 * @param string $formatted Expected date.
	 */
	public function test_review_badge( string $language, string $formatted ): void {
		$post                  = $this->post( 551, 'System design', 'system-design' );
		$post->post_author     = '12';
		$author                = new WP_User();
		$author->user_nicename = 'chester-john';
		$path                  = 'de' === $language ? '/de/ueber-uns/chester-john/' : '/about/chester-john/';
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( true );
		WP_Mock::userFunction( 'get_userdata' )->with( 12 )->andReturn( $author );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $language );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'about/chester-john' )->andReturn( $post );
		WP_Mock::userFunction( 'pll_get_post' )->andReturn( 552 );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( $path );
		WP_Mock::userFunction( 'get_post_modified_time' )->with( 'U', true, $post )->andReturn( 1795910400 );
		WP_Mock::userFunction( 'wp_date' )->andReturnUsing( static fn( $format, $time ) => gmdate( $format, $time ) );
		$codes = new BlogShortcodes();
		$html  = $codes->verified_badge();
		$this->assertStringContainsString( '<time datetime="2026-11-29">' . $formatted . '</time>', $html );
		$this->assertStringContainsString( '<a href="' . $path . '">Chester John</a>', $html );
		$author->user_nicename = 'guest';
		$this->assertSame( '', $codes->verified_badge() );
	}

	/** Native display dates by locale.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function review_dates(): array {
		return array(
			'English' => array( 'en', 'Nov 29, 2026' ),
			'German'  => array( 'de', '29.11.2026' ),
		);
	}

	/** A personal byline offers the same three expert profiles as the Contact page. */
	public function test_personal_card_has_expert_profiles(): void {
		$post                  = $this->post( 551, 'System design', 'system-design' );
		$post->post_author     = '12';
		$author                = new WP_User();
		$author->user_nicename = 'chester-john';
		$author->display_name  = 'Chester John';
		WP_Mock::userFunction( 'get_post' )->andReturn( $post );
		WP_Mock::userFunction( 'get_userdata' )->with( 12 )->andReturn( $author );
		WP_Mock::userFunction( 'shortcode_atts' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( 'https://example.org/photo.webp' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( $post );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://example.org/contact/' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$html = ( new BlogShortcodes() )->author();
		$this->assertStringContainsString( 'data-linker-direct-inquiry=', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringContainsString( 'class="reader-author-socials"', $html );
		$this->assertStringContainsString( 'alt="Chester John, energy storage advisor at Linker"', $html );
		$this->assertStringContainsString( 'linkedin.com/in/johnchestersr/', $html );
		$this->assertStringContainsString( 'youtube.com/@chesterjohn.linker', $html );
		$this->assertStringContainsString( 'x.com/chester_linker', $html );
	}

	/**
	 * A cleared journal search gets a useful title without altering other pages.
	 *
	 * @dataProvider search_title_cases
	 * @param bool   $is_search Whether the request is a search.
	 * @param mixed  $type      The search's post type.
	 * @param string $query     The actual search text.
	 * @param string $heading   The translated heading.
	 * @param string $title     The SEOPress title.
	 * @param string $expected  The expected title.
	 */
	public function test_only_empty_journal_search_gets_a_named_title( bool $is_search, mixed $type, string $query, string $heading, string $title, string $expected ): void {
		WP_Mock::userFunction( 'is_search' )->andReturn( $is_search );
		WP_Mock::userFunction( 'get_query_var' )->with( 'post_type' )->andReturn( $type );
		WP_Mock::userFunction( 'get_search_query' )->with( false )->andReturn( $query );
		$this->search_heading = $heading;
		$this->assertSame( $expected, ( new BlogShortcodes() )->empty_search_title( $title ) );
	}

	/**
	 * Search-title cases for both languages and the unaffected requests.
	 *
	 * @return array<string, array{bool, mixed, string, string, string, string}>
	 */
	public static function search_title_cases(): array {
		return array(
			'empty German journal'  => array( true, 'post', '', 'Alle Beiträge', 'Suchergebnisse für „“ | Linker', 'Alle Beiträge | Linker' ),
			'empty English journal' => array( true, 'post', '', 'All posts', '" " | Linker', 'All posts | Linker' ),
			'zero is a query'       => array( true, 'post', '0', 'Alle Beiträge', '0 | Linker', '0 | Linker' ),
			'normal journal'        => array( true, 'post', 'backup', 'All posts', 'backup | Linker', 'backup | Linker' ),
			'cleared site search'   => array( true, array( 'post', 'page', 'product' ), '', 'Search', '“” | Linker', 'Search | Linker' ),
			'not search'            => array( false, 'post', '', 'All posts', 'Page | Linker', 'Page | Linker' ),
		);
	}

	/**
	 * Both article templates use the accessible share links in the request language.
	 */
	public function test_the_share_row_carries_the_german_network_labels(): void {
		WP_Mock::userFunction(
			'shortcode_atts',
			array(
				'return' => static fn( array $defaults, array $given ): array => array_merge( $defaults, $given ),
			)
		);
		WP_Mock::userFunction( 'get_queried_object_id', array( 'return' => 551 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://linker.test/de/beitrag/' ) );
		WP_Mock::userFunction( 'get_the_title', array( 'return' => 'Ein Beitrag' ) );

		$html = ( new BlogShortcodes() )->share( array( 'class' => 'reader-share-links' ) );

		$this->assertStringContainsString( 'class="lc-sharing-buttons reader-share-links"', $html );
		$this->assertStringNotContainsString( 'btn-outline-dark', $html );
		$this->assertStringNotContainsString( 'd-lg-inline', $html );
		$this->assertStringContainsString( 'title="Share on LinkedIn"', $html );
		$this->assertSame( 1, substr_count( $html, 'rel="noopener noreferrer"' ) );
		$this->assertStringContainsString( 'rel="noopener noreferrer" title="Share on X"', $html );
		$this->assertLessThan( strpos( $html, 'www.facebook.com' ), strpos( $html, 'www.linkedin.com/sharing/share-offsite/?url=' ) );
		$this->assertStringContainsString( 'telegram.me/share/url?url=https%3A%2F%2Flinker.test%2Fde%2Fbeitrag%2F&text=Ein%20Beitrag', $html );
		$this->assertStringContainsString( 'title="Share on Facebook" aria-label="Share on Facebook"', $html );
		$this->assertStringContainsString( 'title="Share on WhatsApp" aria-label="Share on WhatsApp"', $html );
		$this->assertStringContainsString( 'title="Share on Telegram" aria-label="Share on Telegram"', $html );
		$this->assertStringContainsString( 'title="Share on X" aria-label="Share on X"', $html );
		$this->assertStringContainsString( 'https://www.facebook.com/sharer.php?u=https%3A%2F%2Flinker.test%2Fde%2Fbeitrag%2F', $html );
		$this->assertStringContainsString( 'https://x.com/intent/post?url=https%3A%2F%2Flinker.test%2Fde%2Fbeitrag%2F&text=Ein%20Beitrag', $html );
		// The unit process renders the English source; the German sentence the
		// instance prints is the catalog's (the coverage gate holds it).
		$catalog = (string) file_get_contents( \dirname( __DIR__, 4 ) . '/languages/linker-commerce-de_DE_formal.po' );
		$this->assertStringContainsString( "msgid \"Share on %s\"\nmsgstr \"Auf %s teilen\"", $catalog );
	}

	/**
	 * The sidebar directory lists indexable categories in the request's language
	 * and marks the article's own category.
	 */
	public function test_categories_nav_lists_indexable_localized_topics_and_marks_active_category(): void {
		$active        = $this->term( 15, 'Systemauslegung', 'system-design' );
		$storage       = $this->term( 16, 'Speicherlösungen', 'battery-storage' );
		$noindex       = $this->term( 17, 'Intern', 'intern' );
		$uncategorized = $this->term( 1, 'Uncategorized', 'uncategorized' );
		$blog          = $this->post( 700, 'Blog', 'blog' );
		$this->on_an_article( 6893, array( $active ) );
		$this->language( 'de' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction(
			'get_terms',
			array(
				'args'   => array(
					array(
						'taxonomy'   => 'category',
						'hide_empty' => true,
						'orderby'    => 'name',
						'order'      => 'ASC',
						'lang'       => 'de',
					),
				),
				'return' => array( $active, $storage, $noindex, $uncategorized ),
			)
		);
		WP_Mock::userFunction( 'get_term_meta' )->with( 15, '_seopress_robots_index', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_term_meta' )->with( 16, '_seopress_robots_index', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_term_meta' )->with( 17, '_seopress_robots_index', true )->andReturn( 'yes' );
		WP_Mock::userFunction( 'get_term_link' )->with( $active )->andReturn( 'https://linker.test/de/category/system-design/' );
		WP_Mock::userFunction( 'get_term_link' )->with( $storage )->andReturn( 'https://linker.test/de/category/battery-storage/' );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'blog' )->andReturn( $blog );
		WP_Mock::userFunction( 'pll_get_post' )->with( 700, 'de' )->andReturn( 701 );
		WP_Mock::userFunction( 'get_permalink' )->with( 701 )->andReturn( 'https://linker.test/de/blog/' );

		$html = ( new BlogShortcodes() )->categories_nav();

		$this->assertStringContainsString( '<nav class="tv-blog-single-map-nav reader-topics-nav" aria-label="Journal-Themen">', $html );
		$this->assertStringContainsString( '<a href="https://linker.test/de/category/system-design/" aria-current="true">Systemauslegung</a>', $html );
		$this->assertStringContainsString( '<a href="https://linker.test/de/category/battery-storage/">Speicherlösungen</a>', $html );
		$this->assertStringContainsString( '<a href="https://linker.test/de/blog/">Alle Beiträge ↗</a>', $html );
		$this->assertStringNotContainsString( 'Intern', $html );
		$this->assertStringNotContainsString( 'Uncategorized', $html );
		$this->assertConditionsMet();
	}

	/**
	 * An English article's category prints as a link to the English archive —
	 * the shape the face carries, `/category/<slug>/`.
	 */
	public function test_the_category_links_the_english_archive(): void {
		$term = $this->term( 10, 'System Design', 'system-design' );
		$this->on_an_article( 551, array( $term ) );
		$this->language( 'en' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction(
			'get_term_link',
			array(
				'args'   => array( $term ),
				'return' => 'https://linker.test/category/system-design/',
			)
		);

		$html = ( new BlogShortcodes() )->post_categories();

		$this->assertSame( '<a href="https://linker.test/category/system-design/">System Design</a>', $html );
	}

	/**
	 * A German article's category prints as a link to the German archive —
	 * `/de/category/<slug>/`, the address the German classifier answers.
	 */
	public function test_the_category_links_the_german_archive(): void {
		$english = $this->term( 10, 'System Design', 'system-design' );
		$german  = $this->term( 15, 'Systemauslegung', 'system-design' );
		$this->on_an_article( 6893, array( $english ) );
		$this->language( 'de' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction(
			'pll_get_term',
			array(
				'args'   => array( 10, 'de' ),
				'return' => 15,
			)
		);
		WP_Mock::userFunction(
			'get_term',
			array(
				'args'   => array( 15, 'category' ),
				'return' => $german,
			)
		);
		WP_Mock::userFunction(
			'get_term_link',
			array(
				'args'   => array( $german ),
				'return' => 'https://linker.test/de/category/system-design/',
			)
		);

		$html = ( new BlogShortcodes() )->post_categories();

		$this->assertSame( '<a href="https://linker.test/de/category/system-design/">Systemauslegung</a>', $html );
	}

	/**
	 * A German page never links an English archive: a term without a German
	 * twin prints nothing.
	 */
	public function test_a_category_without_a_twin_is_not_linked_on_the_german_page(): void {
		$this->on_an_article( 6893, array( $this->term( 10, 'System Design', 'system-design' ) ) );
		$this->language( 'de' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction(
			'pll_get_term',
			array(
				'args'   => array( 10, 'de' ),
				'return' => 0,
			)
		);

		$this->assertSame( '', ( new BlogShortcodes() )->post_categories() );
	}

	/**
	 * An article with no category prints no link — and no link either when the
	 * taxonomy query fails.
	 */
	public function test_an_article_without_categories_prints_no_link(): void {
		$this->on_an_article( 551, false );

		$this->assertSame( '', ( new BlogShortcodes() )->post_categories() );
	}

	/**
	 * The related grid holds the articles that share a category with the one
	 * on display: same taxonomy terms, the article itself excluded, newest
	 * first, at most three.
	 */
	public function test_related_posts_are_the_articles_sharing_a_category(): void {
		$related = $this->post( 552, 'What Installers Should Check', 'installer-checklist' );
		$term    = $this->term( 10, 'System Design', 'system-design' );
		$this->on_an_article( 551, array( $term ) );
		$this->language( 'en' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction(
			'get_posts',
			array(
				'args'   => array(
					array(
						'post_type'           => 'post',
						'post_status'         => 'publish',
						'category__in'        => array( 10 ),
						'post__not_in'        => array( 551 ),
						'posts_per_page'      => -1,
						'has_password'        => false,
						'lang'                => 'en',
						'suppress_filters'    => false,
						'orderby'             => 'date',
						'order'               => 'DESC',
						'ignore_sticky_posts' => true,
						'no_found_rows'       => true,
					),
				),
				'return' => array( $this->post( 9365, 'EcoFlow', 'withdrawn-guide' ), $related ),
			)
		);
		WP_Mock::userFunction(
			'get_post_thumbnail_id',
			array(
				'args'   => array( $related ),
				'return' => 700,
			)
		);
		$this->card_reads( $related, 'M j, Y', 'May 29, 2026' );

		$html = ( new BlogShortcodes() )->related_posts();

		$this->assertSame( 1, substr_count( $html, '<article class="lc-block">' ) );
		$this->assertStringContainsString( 'href="https://linker.test/installer-checklist/"', $html );
		$this->assertStringContainsString( 'What Installers Should Check', $html );
		$this->assertConditionsMet();
	}

	/**
	 * A large category rotates the recommended window around each article so
	 * every eligible guide gets recommended and comparative guides stay included.
	 */
	public function test_related_posts_rotates_deterministically_across_large_categories_without_orphans(): void {
		$comparative = $this->post( 501, 'Tesla Powerwall 3 alternatives in Europe', 'tesla-powerwall-3-alternatives-europe' );
		$neutral     = $this->post( 502, 'Home battery storage without solar', 'home-battery-storage-without-solar-europe' );
		$batteries   = $this->post( 503, 'Best solar batteries in Europe', 'best-solar-batteries-europe' );
		$backup      = $this->post( 504, 'Residential storage backup', 'residential-storage-backup-self-consumption' );
		$hybrid      = $this->post( 505, 'Hybrid inverter vs AC coupled storage', 'hybrid-inverter-vs-ac-coupled-storage' );
		$eligible    = array( $comparative, $neutral, $batteries, $backup, $hybrid );
		$dates       = array(
			501 => '2026-12-10 10:00:00',
			502 => '2026-12-09 10:00:00',
			503 => '2026-12-08 10:00:00',
			504 => '2026-12-07 10:00:00',
			505 => '2026-12-06 10:00:00',
		);
		foreach ( $eligible as $post ) {
			$post->post_date = $dates[ $post->ID ];
		}
		$withdrawn            = $this->post( 506, 'EcoFlow home battery review', 'ecoflow-home-battery-review' );
		$withdrawn->post_date = '2026-12-11 10:00:00';
		$candidates           = array_merge( array( $withdrawn ), $eligible );
		$by_id                = array_column( $candidates, null, 'ID' );
		$term                 = $this->term( 10, 'System Design', 'system-design' );
		$current_id           = 0;
		$this->language( 'en' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => static fn( $id ) => (int) $id ) );
		WP_Mock::userFunction(
			'get_the_ID',
			array(
				'return' => static function () use ( &$current_id ): int {
					return $current_id;
				},
			)
		);
		WP_Mock::userFunction( 'get_the_terms', array( 'return' => static fn() => array( $term ) ) );
		WP_Mock::userFunction(
			'get_posts',
			array(
				'return' => static function ( array $query ) use ( $candidates ): array {
					return array_values(
						array_filter(
							$candidates,
							static fn( WP_Post $post ): bool => ! in_array( $post->ID, $query['post__not_in'], true )
						)
					);
				},
			)
		);
		WP_Mock::userFunction( 'get_post', array( 'return' => static fn( int $id ) => $by_id[ $id ] ?? null ) );
		WP_Mock::userFunction( 'get_post_thumbnail_id', array( 'return' => static fn( WP_Post $post ): int => (int) $post->ID + 1000 ) );
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static function ( int $id, string $key ): string {
					if ( '_wp_attached_file' === $key ) {
						return 'guides/' . $id . '.jpg';
					}
					return '_wp_attachment_image_alt' === $key ? 'Guide cover ' . $id : '';
				},
			)
		);
		WP_Mock::userFunction( 'wp_get_attachment_image_src', array( 'return' => array( 'https://linker.test/up/card.jpg', 600, 400, false ) ) );
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset', array( 'return' => false ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => static fn( WP_Post $post ): string => 'https://linker.test/' . $post->post_name . '/' ) );
		WP_Mock::userFunction( 'get_the_date', array( 'return' => static fn( string $format ): string => 'c' === $format ? '2026-12-10T10:00:00+00:00' : 'Dec 10, 2026' ) );
		WP_Mock::userFunction( 'get_the_title', array( 'return' => static fn( WP_Post $post ): string => $post->post_title ) );
		WP_Mock::userFunction( 'get_the_excerpt', array( 'return' => 'A pre-installation checklist.' ) );

		$recommended = array();
		foreach ( $eligible as $post ) {
			$current_id = (int) $post->ID;
			$html       = ( new BlogShortcodes() )->related_posts();
			self::assertSame( 3, substr_count( $html, '<article class="lc-block">' ) );
			self::assertStringNotContainsString( 'https://linker.test/' . $withdrawn->post_name . '/', $html );
			foreach ( $eligible as $candidate ) {
				if ( str_contains( $html, 'href="https://linker.test/' . $candidate->post_name . '/"' ) ) {
					$recommended[ $candidate->ID ] = true;
				}
			}
		}
		foreach ( $eligible as $post ) {
			self::assertArrayHasKey( $post->ID, $recommended, $post->post_name );
		}
		self::assertArrayHasKey( $comparative->ID, $recommended );
	}

	/**
	 * An article without a category shares nothing: the grid stays empty and
	 * no query runs — never a fallback to the newest articles.
	 */
	public function test_an_article_without_a_category_prints_no_grid(): void {
		$this->on_an_article( 551, array() );

		$this->assertSame( '', ( new BlogShortcodes() )->related_posts() );
	}

	/**
	 * The card is the live card's anatomy — its classes, its image attributes,
	 * its excerpt and its own words — and carries no inline style, because
	 * every rule of the face lives in the WindPress volume.
	 */
	public function test_the_card_carries_the_live_anatomy(): void {
		$related = $this->post( 552, 'What Installers Should Check', 'installer-checklist' );
		$this->on_an_article( 551, array( $this->term( 10, 'System Design', 'system-design' ) ) );
		$this->language( 'en' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction( 'get_posts', array( 'return' => array( $related ) ) );
		$this->card_reads( $related, 'M j, Y', 'May 29, 2026' );
		WP_Mock::userFunction(
			'get_post_thumbnail_id',
			array(
				'args'   => array( $related ),
				'return' => 700,
			)
		);
		WP_Mock::userFunction(
			'wp_get_attachment_image_src',
			array(
				'args'   => array( 700, 'medium_large' ),
				'return' => array( 'https://linker.test/up/card.jpg', 600, 400, false ),
			)
		);
		WP_Mock::userFunction(
			'wp_get_attachment_image_srcset',
			array(
				'args'   => array( 700, 'medium_large' ),
				'return' => 'https://linker.test/up/card-300x200.jpg 300w, https://linker.test/up/card.jpg 600w',
			)
		);

		$html = ( new BlogShortcodes() )->related_posts();

		$this->assertStringContainsString( '<article class="lc-block"><a href="https://linker.test/installer-checklist/" class="tv-blog-single-related-card">', $html );
		$this->assertStringContainsString( '<div class="tv-blog-single-related-img">', $html );
		$this->assertStringContainsString(
			'<img src="https://linker.test/up/card.jpg" srcset="https://linker.test/up/card-300x200.jpg 300w, https://linker.test/up/card.jpg 600w" sizes="(max-width: 300px) 100vw, 300px" loading="lazy" alt="Planning a solar installation" width="600" height="400" decoding="async">',
			$html
		);
		$this->assertStringContainsString( '<time datetime="2026-05-29T00:00:00+00:00">May 29, 2026</time>', $html );
		$this->assertStringContainsString( '<span aria-hidden="true">&middot;</span>', $html );
		$this->assertStringContainsString( '<h3 class="tv-blog-single-related-card-title">What Installers Should Check</h3>', $html );
		$this->assertStringContainsString( '<div class="tv-blog-single-related-excerpt">A pre-installation checklist.</div>', $html );
		$this->assertStringContainsString( '<span class="tv-blog-single-related-arrow">Read the post<svg', $html );
		$this->assertStringNotContainsString( 'style="', $html );
	}

	/**
	 * A guide without a cover does not enter the related grid.
	 */
	public function test_the_grid_omits_a_guide_without_a_cover(): void {
		$related = $this->post( 552, 'What Installers Should Check', 'installer-checklist' );
		$this->on_an_article( 551, array( $this->term( 10, 'System Design', 'system-design' ) ) );
		$this->language( 'en' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction( 'get_posts', array( 'return' => array( $related ) ) );
		WP_Mock::userFunction(
			'get_post_thumbnail_id',
			array(
				'args'   => array( $related ),
				'return' => 0,
			)
		);
		$this->card_reads( $related, 'M j, Y', 'May 29, 2026' );

		$html = ( new BlogShortcodes() )->related_posts();

		$this->assertSame( '', $html );
	}

	/**
	 * The card's date is the page's date: the English format in English, the
	 * German one in German, the way the live face prints them.
	 */
	public function test_the_card_date_follows_the_page_language(): void {
		$related = $this->post( 552, 'Was Installateure prüfen sollten', 'hybridwechselrichter-pruefen' );
		$this->on_an_article( 6893, array( $this->term( 15, 'Systemauslegung', 'system-design' ) ) );
		$this->language( 'de' );
		WP_Mock::userFunction( 'pll_get_term_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction( 'get_posts', array( 'return' => array( $related ) ) );
		WP_Mock::userFunction(
			'get_post_thumbnail_id',
			array(
				'args'   => array( $related ),
				'return' => 700,
			)
		);
		$this->card_reads( $related, 'd.m.Y', '29.05.2026' );

		$html = ( new BlogShortcodes() )->related_posts();

		$this->assertStringContainsString( '<time datetime="2026-05-29T00:00:00+00:00">29.05.2026</time>', $html );
		$this->assertConditionsMet();
	}

	/**
	 * The article on display and the categories it carries, or the taxonomy
	 * query's failure.
	 *
	 * @param int                 $id    The article's id.
	 * @param list<WP_Term>|false $terms The categories.
	 */
	private function on_an_article( int $id, array|false $terms ): void {
		WP_Mock::userFunction( 'get_the_ID', array( 'return' => $id ) );
		WP_Mock::userFunction(
			'get_the_terms',
			array(
				'args'   => array( $id, 'category' ),
				'return' => $terms,
			)
		);
	}

	/**
	 * The request's language.
	 *
	 * @param string $language `en` or `de`.
	 */
	private function language( string $language ): void {
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => $language ) );
	}

	/**
	 * Everything the card reads off the related article: its date in the given
	 * format, and the words and link that do not depend on the language.
	 *
	 * @param WP_Post $related The related article.
	 * @param string  $format  The page language's date format.
	 * @param string  $date    The date that format produces.
	 */
	private function card_reads( WP_Post $related, string $format, string $date ): void {
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( $id ) => $id )->byDefault();
		WP_Mock::userFunction( 'get_post_meta' )->with( (int) $related->ID, CoverAlt::DISPLAY, true )->andReturn( '' )->byDefault();
		WP_Mock::userFunction( 'get_post_meta' )->with( 700, '_wp_attached_file', true )->andReturn( 'guides/card.jpg' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 700, '_wp_attachment_image_alt', true )->andReturn( 'Planning a solar installation' );
		WP_Mock::userFunction( 'wp_get_attachment_image_src' )->andReturn( array( 'https://linker.test/up/card.jpg', 600, 400, false ) )->byDefault();
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->andReturn( false )->byDefault();
		WP_Mock::userFunction(
			'get_the_date',
			array(
				'args'   => array( 'c', $related ),
				'return' => '2026-05-29T00:00:00+00:00',
			)
		);
		WP_Mock::userFunction(
			'get_the_date',
			array(
				'args'   => array( $format, $related ),
				'return' => $date,
			)
		);
		WP_Mock::userFunction(
			'get_the_title',
			array(
				'args'   => array( $related ),
				'return' => $related->post_title,
			)
		);
		WP_Mock::userFunction(
			'get_the_excerpt',
			array(
				'args'   => array( $related ),
				'return' => 'A pre-installation checklist.',
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( $related ),
				'return' => 'https://linker.test/installer-checklist/',
			)
		);
	}

	/**
	 * A category as WordPress hands it over.
	 *
	 * @param int    $id   Term id.
	 * @param string $name Term name.
	 * @param string $slug Term slug.
	 */
	private function term( int $id, string $name, string $slug ): WP_Term {
		return new WP_Term(
			(object) array(
				'term_id'  => $id,
				'name'     => $name,
				'slug'     => $slug,
				'taxonomy' => 'category',
			)
		);
	}

	/**
	 * An article as WordPress hands it over.
	 *
	 * @param int    $id    Post id.
	 * @param string $title Post title.
	 * @param string $name  Post name.
	 */
	private function post( int $id, string $title, string $name ): WP_Post {
		return new WP_Post(
			(object) array(
				'ID'         => $id,
				'post_title' => $title,
				'post_name'  => $name,
				'post_type'  => 'post',
			)
		);
	}
}
