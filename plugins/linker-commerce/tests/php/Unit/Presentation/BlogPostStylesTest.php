<?php
/**
 * Tests for moving blog post CSS into post meta and printing it.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\BlogPostStyles;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Tests for BlogPostStyles.
 *
 * @covers \Linker\Commerce\Presentation\BlogPostStyles
 */
final class BlogPostStylesTest extends TestCase {

	/** The module registers its hook set once. */
	public function test_register_adds_hooks(): void {
		$styles = new BlogPostStyles();
		WP_Mock::expectActionAdded( 'init', array( $styles, 'register_meta' ) );
		WP_Mock::expectFilterAdded( 'wp_insert_post_data', array( $styles, 'extract_inline_styles' ), 5, 3 );
		WP_Mock::expectActionAdded( 'wp_after_insert_post', array( $styles, 'persist_extracted_styles' ), 5, 2 );
		WP_Mock::expectFilterAdded( 'pre_kses', array( $styles, 'filter_pre_kses_inputs' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'wp_kses_allowed_html', array( $styles, 'allowed_post_html' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'safe_style_css', array( $styles, 'allowed_inline_css' ) );
		WP_Mock::expectActionAdded( 'a!windpress/core/runtime:enqueue_css_cache.after', array( $styles, 'print_post_css' ), 20 );
		WP_Mock::expectActionAdded( 'a!windpress/core/runtime:enqueue_play_cdn.after', array( $styles, 'print_post_css' ), 20 );
		WP_Mock::expectActionAdded( 'wp_head', array( $styles, 'print_post_css' ), 1000010 );

		$styles->register();

		$this->assertConditionsMet();
	}

	/** Sanitizing removes CSS breakouts while keeping modern selectors intact. */
	public function test_sanitize_css_strips_breakouts_and_preserves_modern_selectors(): void {
		$wrapped  = '<style>.lk-brand-strip{display:grid;}</style>';
		$stripped = BlogPostStyles::sanitize_css( $wrapped );
		self::assertStringNotContainsString( '<style', $stripped );
		self::assertStringNotContainsString( '</style', $stripped );
		self::assertSame( '.lk-brand-strip{display:grid;}', $stripped );

		$breakout = BlogPostStyles::sanitize_css( '</style><script>alert(1)</script>' );
		self::assertStringNotContainsString( '</style', $breakout );
		self::assertStringNotContainsString( '</script', $breakout );

		self::assertStringNotContainsString( '</style', BlogPostStyles::sanitize_css( '.lk-inv-panel{display:none;}</style' ) );

		foreach ( array( '</styjavascript:le><img src=x onerror=alert(1)>', "</sty\x00le><script>alert(1)</script>", '</st</styleyle>', '</style >' ) as $reassembled ) {
			$cleaned = BlogPostStyles::sanitize_css( $reassembled );
			self::assertStringNotContainsString( '</style', $cleaned );
			self::assertStringNotContainsString( '</script', $cleaned );
		}

		$hostile = BlogPostStyles::sanitize_css( '.a{width:expression(alert(1));background:url(javascript:alert(2));}@import url("https://evil.test/x.css");.b{color:green;}' );
		self::assertStringNotContainsString( 'expression(', $hostile );
		self::assertStringNotContainsString( 'javascript:', $hostile );
		self::assertStringNotContainsString( '@import', $hostile );
		self::assertStringContainsString( '.b{color:green;}', $hostile );

		$modern = '#tv-blog-single-v1 .lk-inv-hub:has(#lk-inv-s1:checked) > .lk-inv-panels .lk-inv-panel[data-sc="1"]{display:block;}'
			. '@media (max-width:860px){.lk-inv-panel{display:none;}}'
			. '@supports selector(:has(*)){.lk-inv-hub{display:grid;}}'
			. '.linker-faq-icon::before{content:"+";}';
		self::assertSame( $modern, BlogPostStyles::sanitize_css( $modern ) );
	}

	/**
	 * A non-admin save whose content was already run through sanitize_post()
	 * still rescues the style block from the unsanitized post array.
	 */
	public function test_extract_inline_styles_rescues_css_from_unsanitized_postarr_and_persists_meta(): void {
		$raw         = '<style>.lk-brand-strip{display:grid;}</style><p>Hello</p><input type="radio" class="lk-inv-radio" checked><input type="text" name="phish"><input type="password" value="type=radio "><input type="text" type="radio">';
		$leaked      = '.lk-brand-strip{display:grid;}<p>Hello</p><input type="radio" class="lk-inv-radio" checked><input type="text" name="phish"><input type="password" value="type=radio "><input type="text" type="radio">';
		$clean       = '<p>Hello</p><input type="radio" class="lk-inv-radio" checked><input type="text" name="phish"><input type="password" value="type=radio "><input type="text" type="radio">';
		$data        = array(
			'post_type'    => 'post',
			'post_content' => $leaked,
		);
		$postarr     = array(
			'ID'           => 9807,
			'post_content' => $leaked,
		);
		$unsanitized = array( 'post_content' => $raw );

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'wp_slash' );
		WP_Mock::userFunction( 'current_user_can' )->with( 'edit_posts' )->andReturn( true );
		WP_Mock::userFunction( 'sanitize_post_field' )->with( 'post_content', $clean, 9807, 'db' )->andReturn( $clean );
		WP_Mock::userFunction( 'has_filter' )->with( 'content_save_pre', 'wp_filter_post_kses' )->andReturn( 10 );
		WP_Mock::userFunction( 'wp_is_post_revision' )->with( 9807 )->andReturn( false );
		WP_Mock::userFunction( 'wp_is_post_autosave' )->with( 9807 )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->with( 9807, BlogPostStyles::META_KEY, true )->andReturn( '' );
		WP_Mock::userFunction( 'update_post_meta' )->once()->with( 9807, BlogPostStyles::META_KEY, '.lk-brand-strip{display:grid;}' )->andReturn( true );

		$styles  = new BlogPostStyles();
		$result  = $styles->extract_inline_styles( $data, $postarr, $unsanitized );
		$content = (string) ( $result['post_content'] ?? '' );

		self::assertStringNotContainsString( '<style', $content );
		self::assertStringNotContainsString( '</style', $content );
		self::assertStringNotContainsString( '.lk-brand-strip{display:grid;}', $content );
		self::assertStringContainsString( '<input type="radio" class="lk-inv-radio" checked>', $content );
		self::assertSame( 1, substr_count( $content, '<input' ) );
		self::assertStringNotContainsString( '<input type="text" name="phish">', $content );
		self::assertStringNotContainsString( '<input type="password" value="type=radio ">', $content );
		self::assertStringNotContainsString( '<input type="text" type="radio">', $content );
		self::assertStringNotContainsString( 'phish', $content );

		$styles->persist_extracted_styles(
			9807,
			new WP_Post(
				(object) array(
					'ID'        => 9807,
					'post_type' => 'post',
				)
			)
		);

		$this->assertConditionsMet();
	}

	/** Only the post kses context strips disallowed inputs. */
	public function test_filter_pre_kses_inputs_runs_for_post_context_only(): void {
		$styles   = new BlogPostStyles();
		$html     = '<p>Hello</p><input type="radio" name="choice"><input type="password" value="type=radio "><input type="text" type="radio"><input value="x"type="password" type="radio"><input/type="password" type="radio">';
		$filtered = $styles->filter_pre_kses_inputs( $html, 'post' );

		self::assertStringContainsString( '<input type="radio" name="choice">', $filtered );
		self::assertStringNotContainsString( 'password', $filtered );
		self::assertStringNotContainsString( 'type="text"', $filtered );
		self::assertStringNotContainsString( '<input value="x"type="password" type="radio">', $filtered );
		self::assertStringNotContainsString( '<input/type="password" type="radio">', $filtered );
		self::assertSame( $html, $styles->filter_pre_kses_inputs( $html, 'strip' ) );
		self::assertSame( '<p>No inputs</p>', $styles->filter_pre_kses_inputs( '<p>No inputs</p>', 'post' ) );
		self::assertSame( '', BlogPostStyles::strip_disallowed_inputs( '<input type="radio"' ) );
		self::assertSame( '', BlogPostStyles::strip_disallowed_inputs( '<input value="x"type="password" type="radio">' ) );
		self::assertSame( '', BlogPostStyles::strip_disallowed_inputs( '<input/type="password" type="radio">' ) );
		self::assertSame( '', BlogPostStyles::strip_disallowed_inputs( '<inp<input>ut type="password" name="nested">' ) );
		self::assertSame( '', BlogPostStyles::strip_disallowed_inputs( '<input type="radio " name="space">' ) );
		self::assertSame(
			'<input type="radio" class="lk-inv-radio" id="lk-inv-s1" name="lk-inv-sc" checked>',
			BlogPostStyles::strip_disallowed_inputs( '<input type="radio" class="lk-inv-radio" id="lk-inv-s1" name="lk-inv-sc" checked>' )
		);
	}

	/** Revision saves do not write extracted CSS to post meta. */
	public function test_persist_extracted_styles_skips_revisions(): void {
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'wp_slash' );
		WP_Mock::userFunction( 'current_user_can' )->with( 'edit_posts' )->andReturn( true );
		WP_Mock::userFunction( 'sanitize_post_field' )->andReturnArg( 1 );
		WP_Mock::userFunction( 'has_filter' )->with( 'content_save_pre', 'wp_filter_post_kses' )->andReturn( 10 );
		WP_Mock::userFunction( 'wp_is_post_revision' )->andReturnUsing(
			static fn( int $post_id ): int|false => 9807 === $post_id ? 9807 : false
		);
		WP_Mock::userFunction( 'wp_is_post_autosave' )->andReturn( false );
		WP_Mock::userFunction( 'update_post_meta' )->never();

		$revision_post = new BlogPostStyles();
		$revision_post->extract_inline_styles(
			array( 'post_type' => 'post' ),
			array( 'ID' => 9806 ),
			array( 'post_content' => '<style>.revision{color:red;}</style><p>Revision</p>' )
		);
		$revision_post->persist_extracted_styles(
			9806,
			new WP_Post(
				(object) array(
					'ID'        => 9806,
					'post_type' => 'revision',
				)
			)
		);

		$revision_save = new BlogPostStyles();
		$revision_save->extract_inline_styles(
			array( 'post_type' => 'post' ),
			array( 'ID' => 9807 ),
			array( 'post_content' => '<style>.revision{color:red;}</style><p>Revision</p>' )
		);
		$revision_save->persist_extracted_styles(
			9807,
			new WP_Post(
				(object) array(
					'ID'        => 9807,
					'post_type' => 'post',
				)
			)
		);

		$this->assertConditionsMet();
	}

	/** Extracted banner CSS merges without repeating. */
	public function test_persist_extracted_styles_appends_non_duplicate_banner_css(): void {
		$state      = new \stdClass();
		$state->css = '.linker-faq-list{display:flex;}';

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'wp_slash' );
		WP_Mock::userFunction( 'current_user_can' )->with( 'edit_posts' )->andReturn( true );
		WP_Mock::userFunction( 'sanitize_post_field' )->andReturnArg( 1 );
		WP_Mock::userFunction( 'has_filter' )->with( 'content_save_pre', 'wp_filter_post_kses' )->andReturn( 10 );
		WP_Mock::userFunction( 'wp_is_post_revision' )->with( 9808 )->andReturn( false );
		WP_Mock::userFunction( 'wp_is_post_autosave' )->with( 9808 )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->with( 9808, BlogPostStyles::META_KEY, true )->andReturnUsing(
			static function () use ( $state ): string {
				return (string) $state->css;
			}
		);

		$existing = '.linker-faq-list{display:flex;}';
		$banner   = '.linker-hub-banner{border:1px solid #0c7f73;}';
		$merged   = $existing . "\n" . $banner;
		$content  = '<style>' . $banner . '</style><p>Backlink</p>';

		WP_Mock::userFunction( 'update_post_meta' )->twice()->with( 9808, BlogPostStyles::META_KEY, $merged )->andReturnUsing(
			static function ( int $post_id, string $key, mixed $value ) use ( $state ): bool {
				unset( $post_id, $key );
				$state->css = (string) $value;
				return true;
			}
		);

		$styles = new BlogPostStyles();
		$styles->extract_inline_styles(
			array( 'post_type' => 'post' ),
			array( 'ID' => 9808 ),
			array( 'post_content' => $content )
		);
		$styles->persist_extracted_styles(
			9808,
			new WP_Post(
				(object) array(
					'ID'        => 9808,
					'post_type' => 'post',
				)
			)
		);

		$repeat = new BlogPostStyles();
		$repeat->extract_inline_styles(
			array( 'post_type' => 'post' ),
			array( 'ID' => 9808 ),
			array( 'post_content' => $content )
		);
		$repeat->persist_extracted_styles(
			9808,
			new WP_Post(
				(object) array(
					'ID'        => 9808,
					'post_type' => 'post',
				)
			)
		);
		self::assertSame( $merged, $state->css );

		$this->assertConditionsMet();
	}

	/** Editorial markup and CSS properties are allowed for post content only. */
	public function test_allowed_post_html_and_inline_css_whitelist_editorial_components_for_post_context_only(): void {
		$styles   = new BlogPostStyles();
		$original = array( 'p' => array( 'class' => true ) );

		self::assertSame( $original, $styles->allowed_post_html( $original, 'strip' ) );

		$tags = $styles->allowed_post_html( $original, 'post' );
		self::assertSame( array( 'class' => true ), $tags['p'] ?? null );
		$this->assert_tag_allows( $tags, 'svg', array( 'viewbox', 'stroke-width', 'aria-hidden', 'data-*' ) );
		$this->assert_tag_allows( $tags, 'path', array( 'd' ) );
		$this->assert_tag_allows( $tags, 'circle', array( 'cx', 'cy', 'r' ) );
		$this->assert_tag_allows( $tags, 'rect', array( 'rx' ) );
		$this->assert_tag_allows( $tags, 'input', array( 'checked', 'class', 'id', 'name', 'data-*' ) );
		self::assertSame(
			array(
				'required' => true,
				'values'   => array( 'radio', 'checkbox' ),
			),
			$tags['input']['type'] ?? null
		);
		$this->assert_tag_allows( $tags, 'img', array( 'decoding', 'fetchpriority' ) );
		$this->assert_tag_allows( $tags, 'details', array( 'open' ) );
		$this->assert_tag_allows( $tags, 'label', array( 'for' ) );

		self::assertSame(
			array(
				'color',
				'list-style',
				'overflow-wrap',
				'overflow-x',
				'table-layout',
				'text-decoration-thickness',
				'text-underline-offset',
				'word-break',
			),
			$styles->allowed_inline_css( array( 'color' ) )
		);
	}

	/** The stored CSS prints once even when both WindPress and wp_head call the hook. */
	public function test_print_post_css_outputs_once_on_singular_post(): void {
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->once()->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->once()->andReturn( 9807 );
		WP_Mock::userFunction( 'get_post_meta' )->once()->with( 9807, BlogPostStyles::META_KEY, true )->andReturn( '.lk-takeaways{background:#f0fdfa;}' );

		$styles = new BlogPostStyles();
		ob_start();
		$styles->print_post_css();
		$styles->print_post_css();
		$output = (string) ob_get_clean();

		self::assertSame( "<style id=\"linker-post-css\">.lk-takeaways{background:#f0fdfa;}</style>\n", $output );
		self::assertSame( 1, substr_count( $output, '<style id="linker-post-css">' ) );

		$this->assertConditionsMet();
	}

	/**
	 * Asserts a kses tag entry allows the given attributes.
	 *
	 * @param array<string, mixed> $tags       Allowed tags and attributes.
	 * @param string               $tag        Tag name.
	 * @param string[]             $attributes Attribute names.
	 * @phpstan-param list<string> $attributes
	 */
	private function assert_tag_allows( array $tags, string $tag, array $attributes ): void {
		self::assertArrayHasKey( $tag, $tags );
		$allowed = $tags[ $tag ] ?? null;
		self::assertIsArray( $allowed );
		foreach ( $attributes as $attribute ) {
			self::assertSame( true, $allowed[ $attribute ] ?? null );
		}
	}
}
