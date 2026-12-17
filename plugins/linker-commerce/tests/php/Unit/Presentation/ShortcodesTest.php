<?php
/**
 * Tests for the presentation shortcodes.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\Shortcodes;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

require_once dirname( __DIR__, 4 ) . '/includes/Presentation/template-functions.php';

/**
 * Tests for Shortcodes.
 *
 * @covers \Linker\Commerce\Presentation\Shortcodes
 */
final class ShortcodesTest extends TestCase {
	use \Linker\Commerce\Tests\Support\CurrentFaqProduct;

	/** Remove only the generated hosted fixture bytes. */
	public function tearDown(): void {
		$this->remove_managed_documents();
		parent::tearDown();
	}


	/**
	 * Translation and escaping return their input.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( 'is_product', array( 'return' => false ) );
	}

	/**
	 * The shortcodes this plugin adds. The cart template's conditions are the
	 * global functions in template-functions.php; no filter under a condition
	 * name exists, because LiveCanvas resolves lc_if with function_exists().
	 */
	public function test_register_adds_the_shortcodes(): void {
		$codes = $this->shortcodes();
		foreach (
		array(
			'linker_checkout'           => 'checkout',
			'linker_draft_empty'        => 'draft_empty',
			'linker_faqs'               => 'faqs',
			'linker_faq_rows'           => 'faq_rows',
			'linker_contact_link'       => 'contact_link',
			'linker_contact_invitation' => 'contact_invitation',
			'linker_team_email'         => 'team_email',
			'linker_site_url'           => 'site_url',
		) as $tag => $method
		) {
			WP_Mock::userFunction(
				'add_shortcode',
				array(
					'times' => 1,
					'args'  => array( $tag, array( $codes, $method ) ),
				)
			);
		}

		foreach ( array(
			'linker_contact'        => 'value',
			'linker_whatsapp'       => 'shortcode',
			'linker_social_links'   => 'social_shortcode',
			'linker_form_assistant' => 'form_assistant',
		) as $tag => $method ) {
			WP_Mock::userFunction(
				'add_shortcode',
				array(
					'args'  => array( $tag, array( \Linker\Commerce\Presentation\ContactChannels::class, $method ) ),
					'times' => 1,
				)
			);
		}
		WP_Mock::expectFilterAdded( 'the_content', array( \Linker\Commerce\Presentation\CommercialUtilityRouting::class, 'inject' ), 9 );
		$codes->register();

		$this->assertConditionsMet();
	}

	/** The inquiry groups both links, while other forms use only the Genie trigger. */
	public function test_form_assistant_groups_only_the_requested_contact_links(): void {
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'genie' )->andReturn( new \WP_Post( (object) array( 'ID' => 17 ) ) );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'get_permalink' )->with( 17 )->andReturn( 'https://example.test/genie/' );

		$genie = \Linker\Commerce\Presentation\ContactChannels::form_assistant();
		$this->assertStringStartsWith( '<a class="linker-form-assistant"', $genie );
		$this->assertStringContainsString( 'href="https://example.test/genie/" data-linker-genie-open', $genie );
		$this->assertStringEndsWith( '>Ask Genie</a>', $genie );
		$this->assertSame(
			'<span class="linker-form-helpers">' . $genie . '<span aria-hidden="true">·</span>' . ContactChannels::link() . '</span>',
			\Linker\Commerce\Presentation\ContactChannels::form_assistant( array( 'whatsapp' => '1' ) )
		);
	}

	/**
	 * The site origin is the data the blog index's JSON-LD composes: every
	 * instance answers with its own address, so no repository file carries a
	 * host.
	 */
	public function test_site_url_is_the_home_url(): void {
		$codes = new Shortcodes();
		WP_Mock::userFunction(
			'home_url',
			array(
				'args'   => array( '/' ),
				'return' => 'https://example.test/',
			)
		);
		WP_Mock::userFunction(
			'esc_url',
			array(
				'return' => static fn( string $url ): string => $url,
			)
		);

		$this->assertSame( 'https://example.test/', $codes->site_url() );
	}

	/** All account states use the public form, including an empty draft. */
	public function test_request_uses_the_public_form(): void {
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => false ) );
		WP_Mock::userFunction(
			'do_shortcode',
			array(
				'args'   => array( '[linker_inquiry_form]' ),
				'return' => '<form>inquiry</form>',
			)
		);
		$this->assertSame( '<form>inquiry</form>', $this->shortcodes()->checkout() );
	}

	/** The confirmation retains Woo's key-checked receipt route. */
	public function test_confirmation_uses_woocommerce(): void {
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => true ) );
		WP_Mock::userFunction(
			'get_query_var',
			array(
				'args'   => array( 'order-received' ),
				'return' => 0,
			)
		);
		WP_Mock::userFunction(
			'absint',
			array(
				'args'   => array( 0 ),
				'return' => 0,
			)
		);
		WP_Mock::userFunction(
			'do_shortcode',
			array(
				'args'   => array( '[woocommerce_checkout]' ),
				'return' => '<section>received</section>',
			)
		);
		$this->assertSame( '<section>received</section>', $this->shortcodes()->checkout() );
	}

		/**
		 * An empty solution draft is the designed empty state: icon, title,
		 * the review note, and the two ways back that still have a page.
		 * The retired batch import is neither a button nor a promise in the
		 * note (GAP-11, owner 2026-10-11).
		 */
	public function test_empty_draft_is_the_designed_empty_state(): void {
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => false ) );
		WP_Mock::userFunction( 'wc_get_page_id', array( 'return' => 12 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/products/' ) );
		WP_Mock::userFunction( 'wc_get_page_permalink', array( 'return' => 'https://example.test/my-account/' ) );
		WP_Mock::userFunction( 'is_user_logged_in', array( 'return' => false ) );
		$this->options( array( 'woocommerce_enable_myaccount_registration' => 'yes' ) );
		WP_Mock::userFunction( 'wc_get_account_endpoint_url', array( 'return' => 'https://example.test/my-account/register/' ) );
		WP_Mock::userFunction( 'wc_get_checkout_url', array( 'return' => 'https://example.test/proforma-request/' ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		$this->cart_is( true );

		$html = $this->shortcodes()->draft_empty();

		$this->assertStringContainsString( 'sf-cart-empty__icon', $html );
		$this->assertStringContainsString( '<h1>Your solution draft is empty.</h1>', $html );
		$this->assertStringContainsString( 'Browse products and add them', $html );
		$this->assertStringContainsString( 'href="https://example.test/products/"', $html );
		$this->assertStringContainsString( 'href="https://example.test/my-account/"', $html );
		$this->assertStringContainsString( '>Sign in</a>', $html );
		$this->assertStringContainsString( '>Create account</a>', $html );
		$this->assertStringContainsString( 'href="https://example.test/my-account/register/"', $html );
		$this->assertStringNotContainsString( 'bulk-order', $html );
		$this->assertStringNotContainsString( 'Batch item-number import', $html );
		$this->assertStringNotContainsString( 'item-number', $html );
		$this->assertStringContainsString( 'href="https://example.test/proforma-request/" data-linker-direct-inquiry=', $html );
		$this->assertStringContainsString( '>Send an inquiry</a>', $html );
		$this->assertStringContainsString( ContactChannels::WHATSAPP_BASE, $html );
		$this->assertStringNotContainsString( 'style=', $html );
	}

	/** The account link returns a signed-in buyer to the workspace. */
	public function test_empty_draft_recognizes_the_signed_in_buyer(): void {
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => false ) );
		WP_Mock::userFunction( 'wc_get_page_id', array( 'return' => 12 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/products/' ) );
		WP_Mock::userFunction( 'wc_get_page_permalink', array( 'return' => 'https://example.test/my-account/' ) );
		WP_Mock::userFunction( 'is_user_logged_in', array( 'return' => true ) );
		$this->options( array( 'woocommerce_enable_myaccount_registration' => 'yes' ) );
		WP_Mock::userFunction( 'wc_get_checkout_url', array( 'return' => 'https://example.test/proforma-request/' ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		$this->cart_is( true );

		$html = $this->shortcodes()->draft_empty();

		$this->assertStringContainsString( 'href="https://example.test/my-account/">My account</a>', $html );
		$this->assertStringContainsString( 'You can send a message without products.', $html );
		$this->assertStringNotContainsString( 'without an account', $html );
		$this->assertStringNotContainsString( 'Sign in', $html );
		$this->assertStringNotContainsString( 'Create account', $html );
		$this->assertStringContainsString( 'href="https://example.test/proforma-request/" data-linker-direct-inquiry=', $html );
		$this->assertStringContainsString( '>Send an inquiry</a>', $html );
		$this->assertStringContainsString( ContactChannels::WHATSAPP_BASE, $html );
	}





	/**
	 * The product FAQ lists the English question, answer and citation.
	 */
	public function test_faqs_lists_the_english_question_and_citation(): void {
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 1178 );
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 1178, '_linker_faqs', true ),
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WP's wrapper is not loaded in the unit tests.
				'return' => (string) json_encode(
					array(
						array(
							'question'    => 'What current does the ATS1-T63-A carry?',
							'answer'      => 'Rated current is 50 A. Mounting screw M10*80 (footnote *5).',
							'question_de' => 'Welchen Strom führt die ATS1-T63-A?',
							'answer_de'   => 'Der Nennstrom beträgt 50 A.',
							'citation'    => array(
								'url'   => 'https://de-linker.com/wp-content/uploads/2026/manual.pdf',
								'page'  => 31,
								'title' => 'ATS1 manual',
							),
						),
					)
				),
			)
		);
		$this->current_faq_product( 1178, \Linker\Commerce\Products\Faqs::of( 1178 ) );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'en' ) );
		WP_Mock::passthruFunction( 'wpautop' );

		$html = $this->shortcodes()->faqs();

		$this->assertStringContainsString( '<details class="pdp-disclose"><summary>What current does the ATS1-T63-A carry?', $html );
		$this->assertStringContainsString( 'Rated current is 50 A. Mounting screw M10 × 80 (footnote *5).', $html );
		$this->assertStringContainsString( '<div class="pdp-disclose-body pdp-reading">', $html );
		$this->assertStringNotContainsString( 'Welchen Strom', $html );
		$this->assertStringNotContainsString( '<section', $html );
		unset( $GLOBALS['product'] );
	}

	/**
	 * One authorized read gates LC content and supplies its native nested rows.
	 *
	 * @dataProvider faq_section_languages
	 * @param string $language Page language.
	 * @param string $question Expected original question.
	 */
	public function test_faq_section_reads_once_and_keeps_rows_scoped( string $language, string $question ): void {
		$codes = $this->section_faq_product( $language );
		WP_Mock::userFunction( 'get_posts' )->once()->andReturn( array( 1178 ) );
		WP_Mock::userFunction( 'do_shortcode' )->once()->andReturnUsing(
			function ( string $content ) use ( $codes, $question ): string {
				$this->assertSame( '<section>[linker_faq_rows]</section>', $content );
				$this->assertStringContainsString( $question, $codes->faq_rows() );
				return '<section>' . $codes->faq_rows() . '</section>';
			}
		);
		$this->assertSame( '', $codes->faq_rows() );
		$html = $codes->faqs( array(), '<section>[linker_faq_rows]</section>' );
		$this->assertStringContainsString( '<section><details', $html );
		$this->assertStringContainsString( $question, $html );
		$this->assertSame( '', $codes->faq_rows() );
		unset( $GLOBALS['product'] );
	}

	/**
	 * Both independently authored language rows.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function faq_section_languages(): array {
		return array(
			'English' => array( 'en', 'Current question?' ),
			'German'  => array( 'de', 'Aktuelle Frage?' ),
		);
	}

	/**
	 * A later rendering always reauthorizes current permission and source bytes.
	 *
	 * @dataProvider faq_section_revocations
	 * @param string $change Permission/source change.
	 * @param int    $downloads Remaining current document links.
	 */
	public function test_faq_section_does_not_reuse_revoked_rows( string $change, int $downloads ): void {
		$codes = $this->section_faq_product( 'en' );
		WP_Mock::userFunction( 'do_shortcode' )->once()->andReturnUsing( static fn (): string => $codes->faq_rows() );
		$this->assertNotSame( '', $codes->faqs( array(), '[linker_faq_rows]' ) );
		if ( 'withdrawn' === $change ) {
			WP_Mock::userFunction( 'get_post_status' )->with( 1178 )->andReturn( 'draft' );
		} elseif ( 'missing' === $change ) {
			unlink( $this->publication_uploads . '/2026/manual.pdf' );
		} else {
			file_put_contents( $this->publication_uploads . '/2026/manual.pdf', "%PDF-1.4\nCurrent replacement with different source bytes.\n%%EOF" );
		}
		clearstatcache();
		$this->assertSame( '', $codes->faqs( array(), '<section>[linker_faq_rows]</section>' ) );
		$this->assertSame( '', $codes->faq_rows() );
		$this->assertCount( $downloads, ( new \Linker\Commerce\Storefront\ProductView() )->downloads( 1178 ) );
		unset( $GLOBALS['product'] );
	}

	/**
	 * Permission and source mutations after a successful page rendering.
	 *
	 * @return array<string,array{string,int}>
	 */
	public static function faq_section_revocations(): array {
		return array(
			'withdrawn'            => array( 'withdrawn', 0 ),
			'missing file'         => array( 'missing', 0 ),
			'same URL replacement' => array( 'replacement', 1 ),
		);
	}

	/** An exception in another LC data fragment cannot retain the authorized rows. */
	public function test_faq_section_releases_rows_when_nested_rendering_fails(): void {
		$codes = $this->section_faq_product( 'en' );
		WP_Mock::userFunction( 'do_shortcode' )->once()->andThrow( new \RuntimeException( 'Fragment failed' ) );
		try {
			$codes->faqs( array(), '[linker_faq_rows]' );
			$this->fail( 'The fragment exception must remain visible.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'Fragment failed', $error->getMessage() );
		} finally {
			$this->assertSame( '', $codes->faq_rows() );
			unset( $GLOBALS['product'] );
		}
	}

	/** WordPress can pass empty content for the original standalone shortcode. */
	public function test_standalone_faqs_accepts_native_empty_content(): void {
		$codes = $this->section_faq_product( 'en' );
		$this->assertStringContainsString( 'Current question?', $codes->faqs( array(), '' ) );
		$this->assertSame( '', $codes->faq_rows() );
		unset( $GLOBALS['product'] );
	}

	/**
	 * Current original bytes and EN/DE content, owned by this presentation test.
	 *
	 * @param string $language Page language.
	 */
	private function section_faq_product( string $language ): Shortcodes {
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 1178 );
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.
		$this->current_faq_product(
			1178,
			array(
				array(
					'question'    => 'Current question?',
					'answer'      => 'Current answer.',
					'question_de' => 'Aktuelle Frage?',
					'answer_de'   => 'Aktuelle Antwort.',
					'citation'    => array(
						'url'  => 'https://de-linker.com/wp-content/uploads/2026/manual.pdf',
						'page' => 1,
					),
				),
			)
		);
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $language );
		WP_Mock::passthruFunction( 'wpautop' );
		return $this->shortcodes();
	}

	/**
	 * A German request uses the German question and answer.
	 */
	public function test_faqs_uses_german_on_a_german_request(): void {
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 1178 );
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 1178, '_linker_faqs', true ),
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WP's wrapper is not loaded in the unit tests.
				'return' => (string) json_encode(
					array(
						array(
							'question'    => 'What current does the ATS1-T63-A carry?',
							'answer'      => 'Rated current is 50 A.',
							'question_de' => 'Welchen Strom führt die ATS1-T63-A?',
							'answer_de'   => 'Der Nennstrom beträgt 50 A.',
							'citation'    => array(
								'url'  => 'https://de-linker.com/wp-content/uploads/2026/manual.pdf',
								'page' => 31,
							),
						),
					)
				),
			)
		);
		$this->current_faq_product( 1178, \Linker\Commerce\Products\Faqs::of( 1178 ) );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::passthruFunction( 'wpautop' );

		$html = $this->shortcodes()->faqs();

		$this->assertStringContainsString( 'Welchen Strom führt die ATS1-T63-A?', $html );
		$this->assertStringContainsString( 'Der Nennstrom beträgt 50 A.', $html );
		$this->assertStringNotContainsString( 'What current', $html );
		unset( $GLOBALS['product'] );
	}

	/**
	 * A German request with an empty German answer falls back to the English
	 * answer: the paragraph is never empty.
	 */
	public function test_faqs_falls_back_to_the_english_answer_when_the_german_one_is_empty(): void {
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 1178 );
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 1178, '_linker_faqs', true ),
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WP's wrapper is not loaded in the unit tests.
				'return' => (string) json_encode(
					array(
						array(
							'question'    => 'What current does the ATS1-T63-A carry?',
							'answer'      => 'Rated current is 50 A.',
							'question_de' => 'Welchen Strom führt die ATS1-T63-A?',
							'answer_de'   => '',
							'citation'    => array(
								'url'  => 'https://de-linker.com/wp-content/uploads/2026/manual.pdf',
								'page' => 31,
							),
						),
					)
				),
			)
		);
		$this->current_faq_product( 1178, \Linker\Commerce\Products\Faqs::of( 1178 ) );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::passthruFunction( 'wpautop' );

		$html = $this->shortcodes()->faqs();

		$this->assertStringContainsString( 'Welchen Strom führt die ATS1-T63-A?', $html );
		$this->assertStringContainsString( 'Rated current is 50 A.', $html );
		unset( $GLOBALS['product'] );
	}

	/**
	 * Each surface prints the live band's English words, the button and the
	 * team mailbox. Words read off the old live pages (2026-10-12/13 captures).
	 *
	 * @dataProvider invitation_surfaces_english
	 * @param string $surface The shortcode's surface.
	 * @param string $eyebrow The band's eyebrow.
	 * @param string $heading The band's heading.
	 * @param string $button  The band's button.
	 */
	public function test_invitation_prints_the_english_band( string $surface, string $eyebrow, string $heading, string $button ): void {
		$this->invitation_page( 'en' );

		$html = $this->shortcodes()->contact_invitation( array( 'surface' => $surface ) );

		$this->assertStringContainsString( 'linker-contact-invitation linker-contact-' . $surface, $html );
		if ( '' !== $eyebrow ) {
			$this->assertStringContainsString( $eyebrow, $html );
		} else {
			$this->assertStringNotContainsString( 'linker-contact-eyebrow', $html );
		}
		$this->assertStringContainsString( $heading, $html );
		$this->assertStringContainsString( '>' . $button . '</a>', $html );
		$this->assertStringContainsString( 'href="mailto:sales@de-linker.com"', $html );
		$this->assertStringContainsString( 'sales@de-linker.com', $html );
		$this->assertStringNotContainsString( '<style', $html );
		$this->assertStringNotContainsString( 'style=', $html );
	}

	/**
	 * Each surface prints the live band's German words on a German page.
	 *
	 * @dataProvider invitation_surfaces_german
	 * @param string $surface The shortcode's surface.
	 * @param string $eyebrow The band's eyebrow.
	 * @param string $heading The band's heading.
	 * @param string $button  The band's button.
	 */
	public function test_invitation_prints_the_german_band( string $surface, string $eyebrow, string $heading, string $button ): void {
		$this->invitation_page( 'de' );

		$html = $this->shortcodes()->contact_invitation( array( 'surface' => $surface ) );

		if ( '' !== $eyebrow ) {
			$this->assertStringContainsString( $eyebrow, $html );
		} else {
			$this->assertStringNotContainsString( 'linker-contact-eyebrow', $html );
		}
		$this->assertStringContainsString( $heading, $html );
		$this->assertStringContainsString( '>' . $button . '</a>', $html );
		$this->assertStringNotContainsString( 'A storage solution built around the whole project.', $html );
		$this->assertStringNotContainsString( 'Discuss an EPC requirement', $html );
		$this->assertStringNotContainsString( 'Talk to our technical team', $html );
		$this->assertStringNotContainsString( 'Talk through your storage options', $html );
		$this->assertStringNotContainsString( 'Discuss your project', $html );
	}

	/**
	 * The five surfaces the live pages print, parsed by WordPress's own
	 * shortcode_parse_atts and sanitize_html_class — not by the identity
	 * stand-ins invitation_page() installs for the copy tests.
	 *
	 * The stored form is straight quotes (the EPC page). The form the
	 * current live HTML shows for an unregistered tag is wptexturize's
	 * &#8221; (services and solution, fetched 2026-10-14). Both must
	 * render. A stored entity that survives into the attribute value must
	 * not come back empty.
	 *
	 * @dataProvider invitation_sources_wordpress_parses
	 * @param string $source  The attribute source, as stored or as texturized.
	 * @param string $surface The class the band must carry.
	 * @param string $heading A word only that surface prints.
	 */
	public function test_invitation_renders_after_wordpress_parses_the_attribute( string $source, string $surface, string $heading ): void {
		$this->invitation_page( 'en' );
		WP_Mock::userFunction( 'sanitize_html_class' )->andReturnUsing(
			static function ( string $classname ): string {
				$sanitized = preg_replace( '|%[a-fA-F0-9][a-fA-F0-9]|', '', $classname );
				$sanitized = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $sanitized );
				return (string) $sanitized;
			}
		);
		WP_Mock::userFunction( 'shortcode_atts' )->andReturnUsing(
			static function ( array $pairs, array $atts ): array {
				$out = array();
				foreach ( $pairs as $name => $default ) {
					$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
				}
				return $out;
			}
		);

		$parsed = $this->wordpress_shortcode_atts( $source );
		$html   = $this->shortcodes()->contact_invitation( $parsed );

		$this->assertNotSame( '', $html, $source );
		$this->assertStringContainsString( 'linker-contact-' . $surface, $html );
		$this->assertStringContainsString( $heading, $html );
		$this->assertStringContainsString( 'href="mailto:sales@de-linker.com"', $html );
	}

	/**
	 * Attribute sources. The texturized ones are the bytes on the current
	 * live pages; the straight-quote ones are the stored EPC tags.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function invitation_sources_wordpress_parses(): array {
		return array(
			'solution straight'   => array( 'surface="solution"', 'solution', 'A storage solution built around the whole project.' ),
			'solution texturized' => array( 'surface=&#8221;solution&#8221;', 'solution', 'A storage solution built around the whole project.' ),
			'epc straight'        => array( 'surface="epc"', 'epc', 'Discuss the project before preparing the full brief.' ),
			'epc intake'          => array( 'surface="epc-intake" compact="1"', 'epc-intake', 'An early question is enough.' ),
			'services texturized' => array( 'surface=&#8221;services&#8221;', 'services', 'A technical partner, wherever your project stands.' ),
			'article straight'    => array( 'surface="article"', 'article', 'What could the right storage solution do for your site?' ),
		);
	}

	/**
	 * WordPress's shortcode_parse_atts (wp-includes/shortcodes.php). The
	 * unit double of that function is an identity, so this copies the
	 * real attribute regex and runs it here.
	 *
	 * @param string $text The inside of the shortcode tag.
	 * @return array<string, string>
	 */
	private function wordpress_shortcode_atts( string $text ): array {
		$pattern = '/([\w-]+)\s*=\s*"([^"]*)"(?:\s|$)|([\w-]+)\s*=\s*\'([^\']*)\'(?:\s|$)|([\w-]+)\s*=\s*([^\s\'"]+)(?:\s|$)|"([^"]*)"(?:\s|$)|\'([^\']*)\'(?:\s|$)|(\S+)(?:\s|$)/';
		$text    = preg_replace( "/[\x{00a0}\x{200b}]+/u", ' ', $text );
		$atts    = array();
		if ( is_string( $text ) && preg_match_all( $pattern, $text, $match, PREG_SET_ORDER ) ) {
			foreach ( $match as $m ) {
				$parts = array_pad( array_values( $m ), 7, '' );
				$name  = '';
				$value = '';
				if ( '' !== $parts[1] ) {
					$name  = strtolower( $parts[1] );
					$value = stripcslashes( $parts[2] );
				} elseif ( '' !== $parts[3] ) {
					$name  = strtolower( $parts[3] );
					$value = stripcslashes( $parts[4] );
				} elseif ( '' !== $parts[5] ) {
					$name  = strtolower( $parts[5] );
					$value = stripcslashes( $parts[6] );
				}
				if ( '' !== $name ) {
					$atts[ $name ] = $value;
				}
			}
		}
		return $atts;
	}

		/**
		 * An unknown surface prints nothing. It must not borrow another
		 * surface's words — that is how the EPC intake was rendered as the
		 * solution band.
		 */
	public function test_invitation_of_an_unknown_surface_is_empty(): void {
		$this->invitation_page( 'en' );

		$html = $this->shortcodes()->contact_invitation( array( 'surface' => 'not-a-surface' ) );

		$this->assertSame( '', $html );
	}

	/**
	 * An omitted surface is not the solution band. The pages that want
	 * that band pass surface="solution".
	 */
	public function test_invitation_without_a_surface_is_empty(): void {
		$this->invitation_page( 'en' );

		$this->assertSame( '', $this->shortcodes()->contact_invitation() );
	}

	/**
	 * The EPC page's second band is its own surface with no eyebrow. Its
	 * shape comes from the page's own `.lk-bottom-cta` rule, so the markup
	 * carries no shape class: the template's stray compact="1" is ignored
	 * by shortcode_atts, not turned into a class. Words read off
	 * epc-en/de-1440-live.png above the footer.
	 */
	public function test_invitation_epc_intake_is_the_intake_band(): void {
		$this->invitation_page( 'en' );

		$html = $this->shortcodes()->contact_invitation(
			array(
				'surface' => 'epc-intake',
				'compact' => '1',
			)
		);

		$this->assertStringContainsString( 'linker-contact-epc-intake', $html );
		$this->assertStringContainsString( 'An early question is enough.', $html );
		$this->assertStringContainsString( 'Share what you already know. Project location and timing are optional in the short form.', $html );
		$this->assertStringContainsString( '>Discuss your project</a>', $html );
		$this->assertStringNotContainsString( 'linker-contact-compact', $html );
		$this->assertStringNotContainsString( 'linker-contact-eyebrow', $html );
		$this->assertStringNotContainsString( 'A storage solution built around the whole project.', $html );
	}

	/**
	 * The German intake band is the live page's own wording, not the English band.
	 */
	public function test_invitation_epc_intake_uses_the_german_words(): void {
		$this->invitation_page( 'de' );

		$html = $this->shortcodes()->contact_invitation(
			array(
				'surface' => 'epc-intake',
				'compact' => '1',
			)
		);

		$this->assertStringContainsString( 'Eine frühe Frage reicht aus.', $html );
		$this->assertStringContainsString( 'Teilen Sie mit, was bereits feststeht. Projektstandort und Zeitraum sind im Kurzformular optional.', $html );
		$this->assertStringContainsString( '>Projekt besprechen</a>', $html );
		$this->assertStringNotContainsString( 'An early question is enough.', $html );
	}

	/**
	 * The article band opens a product request and carries its surface
	 * class; the others open a project request and carry the page as
	 * context.
	 */
	public function test_invitation_carries_the_page_and_the_request_kind(): void {
		$this->invitation_page( 'en' );

		$article = $this->shortcodes()->contact_invitation( array( 'surface' => 'article' ) );
		$epc     = $this->shortcodes()->contact_invitation( array( 'surface' => 'epc' ) );

		$this->assertStringContainsString( 'linker-contact-article', $article );
		$this->assertStringContainsString( 'intent=product', $article );
		$this->assertStringContainsString( 'intent=project', $epc );
		$this->assertStringContainsString( 'Utility storage', $epc );
		$this->assertStringContainsString( 'source=https%3A%2F%2Fexample.test%2Fsolutions%2Futility-storage%2F', $epc );
		$this->assertStringContainsString( 'source_id=746', $epc );
		$this->assertStringContainsString( 'linker-contact-epc', $epc );
	}

	/**
	 * The band stylesheet claims the article surface and nothing else.
	 *
	 * The band's markup lands inside the article template's prose rules,
	 * which are (1,1,1) — #tv-blog-single-v1 .tv-blog-single-content h2,
	 * p and a — and would otherwise take the band over: under them the
	 * heading renders at the page's 32px and the button's label is teal on
	 * the teal fill. Every selector here carries that wrapper's id and its
	 * two classes, so every one of them is (1,3,0) or higher and wins; the
	 * same wrapper is what keeps the file off the four surfaces the page
	 * styles itself, and off .linker-contact-products, which
	 * products-mounts.css styles with its container.
	 */
	public function test_the_band_stylesheet_claims_the_article_surface_only(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/contact-invitation.css' );
		$css = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		preg_match_all( '/^([^\{\}\s@][^\{\}]*?)\s*\{/m', $css, $matches );

		$this->assertNotEmpty( $matches[1], 'the stylesheet should still declare selectors' );
		foreach ( $matches[1] as $selector ) {
			$selector = trim( (string) preg_replace( '/\s+/', ' ', $selector ) );
			foreach ( array(
				'#tv-blog-single-v1',
				'.tv-blog-single-content',
				'>',
				'.linker-contact-invitation',
				'.linker-contact-article',
			) as $part ) {
				$this->assertStringContainsString( $part, $selector, $selector );
			}
			$this->assertSame( 1, substr_count( $selector, '#' ), $selector );
			$this->assertGreaterThanOrEqual( 3, substr_count( $selector, '.' ), $selector );
			$this->assertStringNotContainsString( '.linker-contact-products', $selector );
		}
	}

	/**
	 * The blog band's contact button prints the words its template passes.
	 *
	 * The live band's words are "Request a project quote →"; the live search
	 * face calls the same shortcode with the same attribute. The shortcode
	 * used to print the chrome's own words for every call, which is how the
	 * live band came to read "Contact Linker".
	 */
	public function test_the_contact_link_prints_the_label_the_template_passes(): void {
		$this->contact_page( 'en' );

		$html = $this->shortcodes()->contact_link(
			array(
				'class' => 'tv-blog-single-btn-primary-lg',
				'label' => 'Request a project quote →',
			)
		);

		$this->assertSame(
			'<a class="tv-blog-single-btn-primary-lg" href="https://example.test/contact/">Request a project quote →</a>',
			$html
		);
	}

	/**
	 * On a German page the same call prints the German label.
	 */
	public function test_the_contact_link_prints_the_german_label_on_a_german_page(): void {
		$this->contact_page( 'de' );

		$html = $this->shortcodes()->contact_link(
			array(
				'class'    => 'tv-blog-single-btn-primary-lg',
				'label'    => 'Request a project quote →',
				'label_de' => 'Projektangebot anfragen →',
			)
		);

		$this->assertSame(
			'<a class="tv-blog-single-btn-primary-lg" href="https://example.test/de/kontakt/">Projektangebot anfragen →</a>',
			$html
		);
	}

	/**
	 * A call without a label — the header and footer partials' — keeps the
	 * chrome's own words, in both languages.
	 */
	public function test_the_contact_link_without_a_label_keeps_the_chrome_words(): void {
		$this->contact_page( 'en' );

		$link = $this->shortcodes()->contact_link();
		$this->assertStringStartsWith( '<a class="tv-header-cta" href="https://example.test/contact/" data-linker-direct-inquiry="', $link );
		$this->assertStringContainsString( '"surface":"header"', $link );
		$this->assertStringEndsWith( '>Get a quote</a>', $link );
	}

	/**
	 * LiveCanvas renders a template's HTML through wptexturize, so an arrow
	 * reaches the shortcode as an entity; it is printed as the character the
	 * live band shows.
	 */
	public function test_the_contact_link_decodes_a_texturized_arrow(): void {
		$this->contact_page( 'en' );

		$html = $this->shortcodes()->contact_link(
			array(
				'class' => 'tv-blog-single-btn-primary-lg',
				'label' => 'Request a project quote &rarr;',
			)
		);

		$this->assertStringContainsString( '>Request a project quote →</a>', $html );
	}

	/**
	 * A request with the contact page present: the link is its address in the
	 * page's language (ticket #263, H1's sibling on the site chrome).
	 *
	 * @param string $language `en` or `de`.
	 */
	private function contact_page( string $language ): void {
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'shortcode_atts', array( 'return' => fn ( array $pairs, array $atts ): array => array_merge( $pairs, $atts ) ) );
		WP_Mock::userFunction(
			'get_page_by_path',
			array(
				'args'   => array( 'contact' ),
				'return' => new \WP_Post( (object) array( 'ID' => 5 ) ),
			)
		);
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => $language ) );
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 5, 'de' ),
				'return' => 6,
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'return' => static fn ( int $id ): string => 6 === $id ? 'https://example.test/de/kontakt/' : 'https://example.test/contact/',
			)
		);
	}

	/**
	 * English bands, verbatim from the old live pages.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function invitation_surfaces_english(): array {
		return array(
			'solution'   => array( 'solution', 'UTILITY-SCALE SOLUTIONS', 'A storage solution built around the whole project.', 'Explore your project with us' ),
			'epc'        => array( 'epc', 'CONTACT LINKER', 'Discuss the project before preparing the full brief.', 'Discuss an EPC requirement' ),
			'services'   => array( 'services', 'TECHNICAL PARTNERSHIP', 'A technical partner, wherever your project stands.', 'Talk to our technical team' ),
			'article'    => array( 'article', 'YOUR PROJECT, IN PRACTICE', 'What could the right storage solution do for your site?', 'Talk through your storage options' ),
			'epc-intake' => array( 'epc-intake', '', 'An early question is enough.', 'Discuss your project' ),
		);
	}

	/**
	 * German bands, the live page's own wording.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function invitation_surfaces_german(): array {
		return array(
			'solution'   => array( 'solution', 'LÖSUNGEN FÜR GROSSSPEICHER', 'Ihr Großspeicherprojekt als Gesamtlösung gedacht.', 'Ihr Projekt gemeinsam entwickeln' ),
			'epc'        => array( 'epc', 'KONTAKT ZU LINKER', 'Das Projekt vor dem vollständigen Briefing besprechen.', 'EPC-Anforderung besprechen' ),
			'services'   => array( 'services', 'TECHNISCHE ZUSAMMENARBEIT', 'Ein technischer Partner in jeder Projektphase.', 'Mit unserem Technikteam sprechen' ),
			'article'    => array( 'article', 'IHR PROJEKT IN DER PRAXIS', 'Was kann die passende Speicherlösung an Ihrem Standort leisten?', 'Ihre Speicheroptionen besprechen' ),
			'epc-intake' => array( 'epc-intake', '', 'Eine frühe Frage reicht aus.', 'Projekt besprechen' ),
		);
	}

	/**
	 * A page the band can name, in the given language.
	 *
	 * @param string $language `en` or `de`.
	 */
	private function invitation_page( string $language ): void {
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => $language ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn(
			new \WP_Post(
				(object) array(
					'ID'         => 746,
					'post_type'  => 'page',
					'post_title' => 'Utility storage',
				)
			)
		);
		WP_Mock::userFunction( 'get_queried_object_id', array( 'return' => 746 ) );
		WP_Mock::userFunction( 'get_the_title', array( 'return' => 'Utility storage' ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/solutions/utility-storage/' ) );
		WP_Mock::userFunction( 'is_singular', array( 'return' => false ) );
		WP_Mock::userFunction( 'wp_strip_all_tags', array( 'return' => fn ( string $text ): string => $text ) );
		WP_Mock::userFunction( 'sanitize_html_class', array( 'return' => fn ( string $value ): string => $value ) );
		WP_Mock::userFunction( 'shortcode_atts', array( 'return' => fn ( array $pairs, array $atts ): array => array_merge( $pairs, $atts ) ) );
		WP_Mock::userFunction(
			'add_query_arg',
			array(
				'return' => function ( array $args, string $url ): string {
					return $url . '?' . implode( '&', array_map( static fn( $key, $value ) => $key . '=' . $value, array_keys( $args ), $args ) );
				},
			)
		);
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => fn ( $value ): string => (string) json_encode( $value ) ) );
		WP_Mock::userFunction( 'get_option', array( 'return' => '' ) );
		WP_Mock::userFunction( 'sanitize_email', array( 'return' => fn ( string $email ): string => $email ) );
		WP_Mock::userFunction( 'get_page_by_path', array( 'return' => null ) );
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://example.test/contact/' ) );
	}

	/**
	 * Shortcodes under test.
	 */



		/**
		 * The shortcodes under test.
		 */
	private function shortcodes(): Shortcodes {
		return new Shortcodes();
	}
}
