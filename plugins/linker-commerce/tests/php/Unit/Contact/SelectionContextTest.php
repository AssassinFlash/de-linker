<?php
/**
 * Public source validation and the native Contact payload boundary.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );
namespace Linker\Commerce\Tests\Unit\Contact;

use Linker\Commerce\Account\AccountReturn;
use Linker\Commerce\Account\InquiryList;
use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Contact\Submission;
use Linker\Commerce\Protection\Fingerprint;
use Linker\Commerce\Protection\Identity;
use Linker\Commerce\Tests\TestCase;
use WP_Error;
use WP_Mock;
use WP_Post;
use WP_Term;

/**
 * Public selection normalization at the native Contact boundary.
 *
 * @covers \Linker\Commerce\Contact\SelectionContext
 */
final class SelectionContextTest extends TestCase {
	/**
	 * Native publication state may change before a POST.
	 *
	 * @var string
	 */
	private string $status = 'publish';
	/**
	 * Native password restriction.
	 *
	 * @var string
	 */
	private string $password = '';
	/**
	 * Native taxonomy public-view flag.
	 *
	 * @var bool
	 */
	private bool $viewable = true;
	/**
	 * Native static-front option; unrelated object tests keep their original fixture.
	 *
	 * @var bool
	 */
	private bool $static_front = false;
	/**
	 * The option may already be filtered to the request language.
	 *
	 * @var int
	 */
	private int $front_id = 14;
	/**
	 * Missing native home translation.
	 *
	 * @var bool
	 */
	private bool $missing_home = false;
	/**
	 * Native same-slug lookup may resolve either member of the product pair.
	 *
	 * @var int
	 */
	private int $product_lookup = 13;
	/**
	 * Publication is checked on the matched twin as well.
	 *
	 * @var string
	 */
	private string $twin_status = 'publish';
	/**
	 * The matched twin retains the native password restriction.
	 *
	 * @var string
	 */
	private string $twin_password = '';
	/** A library source can only restore the published material for the requested topic. */
	public function test_library_context_follows_the_language_of_the_verified_page(): void {
		$en       = 'https://site.test/faq-download/';
		$de       = 'https://site.test/de/faq-dokumente/';
		$question = 'Wie werden Garantieansprüche bearbeitet?';
		$this->assertSame( 'How are warranty claims processed?', SelectionContext::library_document( $en, 'support', $question ) );
		$this->assertSame( $question, SelectionContext::library_document( $de, 'support', $question ) );
		$this->assertSame( '', SelectionContext::library_document( $en, 'support', 'arbitrary text' ) );
		$this->assertSame( '', SelectionContext::library_document( $en, 'support', array( $question ) ) );
		$this->assertSame( '', SelectionContext::library_document( $de, 'support', 'Projekterfassungsbogen / 15-Min-Lastgang' ) );
		$this->assertSame( '', SelectionContext::library_document( $de, 'product', $question ) );
	}

	/** Current native public object answers, not a proposed browser title. */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://site.test/' ) );
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( string $url, int $component = -1 ) => parse_url( $url, $component ) ) );
		WP_Mock::userFunction( 'url_to_postid', array( 'return' => fn ( string $url ): int => str_contains( $url, '/products/' ) ? 12 : ( str_contains( $url, '/product/model/' ) || str_contains( $url, '/de/produkt/modell/' ) ? $this->product_lookup : 0 ) ) );
		WP_Mock::userFunction(
			'get_post',
			array(
				'return' => fn ( int $id ): WP_Post => new WP_Post(
					(object) array(
						'ID'            => $id,
						'post_type'     => in_array( $id, array( 12, 14, 15 ), true ) ? 'page' : 'product',
						'post_title'    => array(
							12 => 'Current products',
							14 => 'Home',
							15 => 'Startseite',
							16 => 'Aktuelles Modell',
						)[ $id ] ?? 'Current model',
						'post_status'   => 16 === $id ? $this->twin_status : $this->status,
						'post_password' => 16 === $id ? $this->twin_password : $this->password,
					)
				),
			)
		);
		WP_Mock::userFunction( 'wc_get_page_id', array( 'return' => 12 ) );
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'return' => static fn ( $post ): string => array(
					12 => 'https://site.test/products/',
					18 => 'https://site.test/contact/',
					14 => 'https://site.test/',
					15 => 'https://site.test/de/home/',
					16 => 'https://site.test/de/produkt/modell/',
				)[ $post instanceof WP_Post ? $post->ID : $post ] ?? 'https://site.test/product/model/',
			)
		);
		WP_Mock::userFunction( 'get_the_title', array( 'return' => static fn ( WP_Post $post ): string => $post->post_title ) );
		WP_Mock::userFunction( 'get_object_taxonomies', array( 'return' => array( 'product_cat', 'language' ) ) );
		WP_Mock::userFunction( 'is_taxonomy_viewable', array( 'return' => fn (): bool => $this->viewable ) );
		WP_Mock::userFunction(
			'get_term_by',
			array(
				'return' => static fn ( string $field, string $slug, string $taxonomy ) => in_array( $slug, array( 'batteries', 'de' ), true ) ? new WP_Term(
					(object) array(
						'term_id'  => 'de' === $slug ? 528 : 8,
						'name'     => 'de' === $slug ? 'Deutsch' : 'Battery systems',
						'slug'     => $slug,
						'taxonomy' => $taxonomy,
					)
				) : false,
			)
		);
		WP_Mock::userFunction( 'get_term_link', array( 'return' => static fn ( $term ): string => 528 === ( $term instanceof WP_Term ? $term->term_id : $term ) ? 'https://site.test/de/' : 'https://site.test/product-category/batteries/' ) );
		WP_Mock::userFunction( 'sanitize_key', array( 'return' => static fn ( string $value ): string => strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $value ) ?? '' ) ) );
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return' => static fn ( string $value ): string => trim( strip_tags( $value ) ) ) );
		WP_Mock::userFunction( 'sanitize_textarea_field', array( 'return' => static fn ( string $value ): string => trim( strip_tags( $value ) ) ) );
		// New native add_query_arg values arrive encoded, unlike http_build_query inputs.
		WP_Mock::userFunction( 'add_query_arg', array( 'return' => static fn ( array $query, string $url ): string => $url . ( array() === $query ? '' : '?' . implode( '&', array_map( static fn ( $key, $value ): string => $key . '=' . $value, array_keys( $query ), $query ) ) ) ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn ( $value ) => json_encode( $value ) ) );
		WP_Mock::userFunction( 'is_email', array( 'return' => static fn ( string $email ): bool => false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ) );
		WP_Mock::userFunction( 'determine_locale', array( 'return' => 'en_US' ) );
		WP_Mock::userFunction( 'get_option', array( 'return' => fn ( string $key ) => 'show_on_front' === $key ? ( $this->static_front ? 'page' : 'posts' ) : ( 'page_on_front' === $key ? $this->front_id : false ) ) );
		WP_Mock::userFunction( 'pll_languages_list', array( 'return' => array( 'en', 'de' ) ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => fn ( int $id, string $language ): int => ! $this->missing_home && in_array( $id, array( 14, 15 ), true ) ? ( 'de' === $language ? 15 : 14 ) : 0 ) );
		WP_Mock::userFunction( 'trailingslashit', array( 'return' => static fn ( string $url ): string => rtrim( $url, '/' ) . '/' ) );
		WP_Mock::userFunction(
			'PLL',
			array(
				'return' => (object) array(
					'links_model' => new class() {
						/**
						 * Native links-model home URLs do not depend on the current request.
						 *
						 * @param string $language Requested language slug.
						 */
						public function home_url( string $language ): string {
							return 'https://site.test/' . ( 'de' === $language ? 'de/' : '' );
						}
					},
				),
			)
		);
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'private-test-salt' ) );
	}

	/**
	 * The owner can revisit an attached model without replaying old customer input.
	 *
	 * @testWith ["product", "Product guidance"]
	 *           ["support", "Support after delivery"]
	 *
	 * @param string $topic Contact topic.
	 * @param string $label Topic when no product is displayed.
	 */
	public function test_product_message_uses_only_the_matching_public_source( string $topic, string $label ): void {
		$url    = 'https://site.test/product/model/';
		$stored = array(
			'type'      => 'product',
			'id'        => 13,
			'title'     => 'Old title',
			'source'    => $url,
			'selection' => array( 'q' => 'old question' ),
		);
		$order  = \Mockery::mock( \WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 123 );
		WP_Mock::userFunction( 'wc_get_orders' )->andReturn( array() );
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 6 );
		$order->allows( 'get_customer_id' )->andReturn( 6 );
		$order->allows( 'get_status' )->andReturn( 'inquiry-received' );
		foreach ( array( \Linker\Commerce\Quotation\Issuer::NUMBER_META, '_linker_previous_inquiry_id', '_linker_customer_evidence_erased', '_linker_erased_submission' ) as $key ) {
			$order->allows( 'get_meta' )->with( $key )->andReturn( '' );
		}
		$order->allows( 'get_items' )->andReturn( array() );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_source' )->andReturn( 'contact' );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_topic' )->andReturn( $topic );
		$order->allows( 'get_meta' )->with( SelectionContext::META )->andReturnUsing(
			static function () use ( &$stored ): string {
				return (string) wp_json_encode( $stored );
			}
		);
		$product = \Mockery::mock( \WC_Product::class );
		$product->allows( 'is_visible' )->andReturn( true );
		WP_Mock::userFunction( 'wc_get_product' )->with( 13 )->andReturn( $product );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing( fn (): string => $this->status );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'contact' )->andReturn( new WP_Post( (object) array( 'ID' => 18 ) ) );
		WP_Mock::expectFilterAdded( 'woocommerce_valid_order_statuses_for_order_again', \Closure::class, PHP_INT_MAX );
		WP_Mock::expectAction( 'woocommerce_view_order', 123 );
		WP_Mock::userFunction( 'remove_filter' )->andReturn( true );

		$this->assertStringContainsString( 'support' === $topic ? $label : 'Current model', InquiryList::items_summary( $order ) );
		ob_start();
		InquiryList::details( $order );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'href="' . $url . '"', $html );
		$this->assertStringContainsString( 'href="' . $url . '#downloads"', $html );
		$this->assertStringContainsString( '?intent=' . $topic . '&regarding=123&source=' . rawurlencode( $url ), $html );
		if ( 'support' === $topic ) {
			$this->assertStringContainsString( $label, $html );
		}
		$this->assertStringNotContainsString( 'Old title', $html );
		$this->assertStringNotContainsString( 'question', $html );

		$unavailable = array(
			array( 12, $url, 'publish' ),
			array( 13, 'https://other.test/product/model/', 'publish' ),
			array( 13, $url, 'draft' ),
		);
		foreach ( $unavailable as $case ) {
			list( $stored['id'], $stored['source'], $this->status ) = $case;
			$this->assertSame( $label, InquiryList::items_summary( $order ) );
		}
	}

	/**
	 * A login return carries only the published product's canonical site URL.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_login_preserves_the_exact_product_language(): void {
		$this->native_product_pair();
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'genie' )->andReturn( null );
		$account = 'https://site.test/my-account/';
		$auth    = new \Linker\Commerce\Account\AuthTemplates();
		WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing( 'stripslashes' );
		WP_Mock::userFunction( 'esc_url_raw' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wc_get_page_permalink' )->with( 'myaccount' )->andReturn( $account );
		$product = \Mockery::mock( \WC_Product::class );
		$product->shouldReceive( 'is_visible' )->andReturn( true );
		WP_Mock::userFunction( 'wc_get_product' )->andReturn( $product );
		$before = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the read-only login query after this fixture.
		try {
			foreach ( array( 'https://site.test/product/model/', 'https://site.test/de/produkt/modell/' ) as $url ) {
				$_GET['redirect_to'] = $url;
				$this->assertSame( $url, $auth->login_destination( $account ) );
				$this->assertSame( array( 'redirect_to' => rawurlencode( $url ) ), AccountReturn::query() );
				$_GET['linker_quotation'] = '38';
				$this->assertSame( array(), AccountReturn::query() );
				unset( $_GET['linker_quotation'] );
			}
			foreach ( array( 'https://other.test/product/model/', 'https://site.test/products/', 'https://site.test/product/model/?next=elsewhere' ) as $url ) {
				$_GET['redirect_to'] = $url;
				$this->assertSame( $account, $auth->login_destination( $account ) );
				$this->assertSame( array(), AccountReturn::query() );
			}
			$this->assertSame( 'https://site.test/de/produkt/modell/', AccountReturn::validated( 'https://site.test/product/model/', 'de' ) );
			$this->assertSame( 'https://site.test/product/model/', AccountReturn::validated( 'https://site.test/de/produkt/modell/', 'en' ) );
			$this->assertSame( '', AccountReturn::validated( 'https://other.test/product/model/', 'de' ) );
			$this->twin_status = 'private';
			$this->assertSame( '', AccountReturn::validated( 'https://site.test/product/model/', 'de' ) );
		} finally {
			$_GET = $before;
		}
	}

	/**
	 * A same-slug language lookup must identify the object at the requested canonical URL.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_wrong_language_product_lookup_uses_the_exact_public_twin(): void {
		$this->native_product_pair();
		$context = SelectionContext::normalize(
			array(
				'source' => 'https://site.test/de/produkt/modell/',
				'title'  => 'Forged title',
			)
		);
		$this->assertSame( 16, $context['id'] );
		$this->assertSame( 'Aktuelles Modell', $context['title'] );
		$this->assertSame( 'https://site.test/de/produkt/modell/', $context['source'] );
		$this->product_lookup = 16;
		$context              = SelectionContext::normalize( array( 'source' => 'https://site.test/product/model/' ) );
		$this->assertSame( 13, $context['id'] );
		$this->assertSame( 'Current model', $context['title'] );
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/fake/de/produkt/modell/' ) ) );
	}

	/**
	 * A public counterpart never makes a private or protected source acceptable.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_language_pair_lookup_keeps_publication_and_password_boundaries(): void {
		$this->native_product_pair();
		$this->twin_status = 'private';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/de/produkt/modell/' ) ) );
		$this->twin_status   = 'publish';
		$this->twin_password = 'restricted';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/de/produkt/modell/' ) ) );
		$this->twin_password = '';
		$this->status        = 'private';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/product/model/' ) ) );
	}

	/** The optional API exists only inside the two isolated pair fixtures. */
	private function native_product_pair(): void {
		WP_Mock::userFunction(
			'pll_get_post_translations',
			array(
				'return' => static fn ( int $id ): array => in_array( $id, array( 13, 16 ), true ) ? array(
					'en' => 13,
					'de' => 16,
				) : array(),
			)
		);
	}

	/** All public object types keep canonical title and only selected navigation fields. */
	public function test_resolves_shop_product_and_category_and_strips_transport(): void {
		foreach ( array( 'products', 'product/model', 'product-category/batteries' ) as $path ) {
			$context = SelectionContext::normalize(
				array(
					'source'    => 'https://site.test/' . $path . '/?token=secret#x',
					'title'     => 'FORGED',
					'selection' => array(
						'q'           => 'SAJ',
						'brand'       => 'SAJ',
						'kw_min'      => '5,5',
						'sort'        => 'power-desc',
						'token'       => 'secret',
						'application' => array( 'bad' ),
						'kw_max'      => 'INF',
					),
				)
			);
			$this->assertNotEmpty( $context );
			$this->assertNotSame( 'FORGED', $context['title'] );
			$this->assertSame(
				array(
					'brand'  => 'saj',
					'kw_min' => 5.5,
					'q'      => 'SAJ',
					'sort'   => 'power-desc',
				),
				$context['selection']
			);
			$this->assertStringNotContainsString( 'secret', $context['url'] );
		}
	}

	/** Origin, canonical path and current public object are required on GET and POST. */
	public function test_rejects_foreign_or_noncanonical_sources(): void {
		foreach ( array( 'https://evil.test/products/', 'http://site.test/products/', 'https://site.test:444/products/', 'https://user@site.test/products/', '//site.test/products/', 'javascript:alert(1)', 'https://site.test/fake/products/', 'https://site.test/unknown/', array( 'https://site.test/products/' ) ) as $source ) {
			$this->assertSame( array(), SelectionContext::normalize( array( 'source' => $source ) ) );
		}
		$this->assertSame( array(), SelectionContext::query( array( SelectionContext::FIELD => '{broken' ) ) );
	}

	/** A formerly public object must still be public when the form is submitted. */
	public function test_no_longer_public_sources_are_rejected(): void {
		$this->status = 'private';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/product/model/' ) ) );
		$this->status   = 'publish';
		$this->password = 'restricted';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/product/model/' ) ) );
		$this->viewable = false;
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/product-category/batteries/' ) ) );
	}

	/** Long real searches retain their value; exceeding native recovery capacity is explicit invalidity. */
	public function test_search_is_not_silently_truncated_to_a_short_contact_field(): void {
		$q       = str_repeat( 'x', 250 );
		$context = SelectionContext::normalize(
			array(
				'source'    => 'https://site.test/products/',
				'selection' => array( 'q' => $q ),
			)
		);
		$this->assertSame( $q, $context['selection']['q'] );
		$this->assertSame(
			array(),
			SelectionContext::normalize(
				array(
					'source'    => 'https://site.test/products/',
					'selection' => array( 'q' => str_repeat( 'x', Submission::MAX_MESSAGE ) ),
				)
			)
		);
	}

	/** Existing links arrive, while their browser title is never authoritative. */
	public function test_existing_contact_link_shape_is_consumed(): void {
		$context = SelectionContext::query(
			array(
				'source'  => 'https://site.test/products/',
				'title'   => 'Forged title',
				'search'  => 'No matching model',
				'filters' => array( 'phase' => '3' ),
				'sort'    => 'name',
			)
		);
		$this->assertSame( 'Current products', $context['title'] );
		$this->assertSame(
			array(
				'phase' => '3',
				'q'     => 'No matching model',
				'sort'  => 'name',
			),
			$context['selection']
		);
	}

	/** A platform/documents CTA carries the customer's request through the native form boundary. */
	public function test_platform_and_documents_survive_the_contact_submission(): void {
		$query     = array(
			'source'    => 'https://site.test/products/',
			'title'     => 'FORGED PAGE TITLE',
			'platform'  => 'CRRC 6.X Liquid-Cooled CESS',
			'document'  => 'Datasheets & certificates',
			'entry_ref' => 'untrusted-reference',
			'token'     => 'secret',
		);
		$context   = SelectionContext::query( $query );
		$selection = array(
			'platform' => $query['platform'],
			'document' => $query['document'],
		);
		$this->assertSame( 'Current products', $context['title'] );
		$this->assertSame( $selection, $context['selection'] );
		$post       = array(
			'name'                  => 'Maria',
			'email'                 => 'maria@example.test',
			'message'               => 'Please send the listed documents.',
			'consent'               => '1',
			'intent'                => 'document',
			SelectionContext::FIELD => json_encode(
				array(
					'source'    => $context['source'],
					'selection' => $context['selection'],
				)
			),
		);
		$submission = Submission::from_post( $post );
		$this->assertInstanceOf( Submission::class, $submission );
		$this->assertSame( $selection, $submission->selection()['selection'] );
		$this->assertSame( $post['message'], $submission->message );
		$this->assertStringNotContainsString( 'secret', $context['url'] );
		$this->assertStringNotContainsString( 'untrusted-reference', $context['url'] );
		$invalid = SelectionContext::query(
			array_replace(
				$query,
				array(
					'platform' => array( 'invalid' ),
					'document' => array( 'invalid' ),
				)
			)
		);
		$this->assertSame( array(), $invalid['selection'] );
	}

	/** A language-root collision must resolve the native static page and its actual title. */
	public function test_static_home_pair_precedes_url_to_postid_and_language_taxonomy(): void {
		require_once dirname( __DIR__, 5 ) . '/linker-i18n/includes/Languages.php';
		$this->static_front = true;
		foreach ( array( 14, 15 ) as $front ) {
			$this->front_id = $front;
			foreach ( array( 'en', 'de' ) as $language ) {
				$url     = 'https://site.test/' . ( 'de' === $language ? 'de/' : '' );
				$context = SelectionContext::normalize(
					array(
						'source' => $url . '?token=discard#old',
						'title'  => 'Forged',
					)
				);
				$this->assertSame( 'page', $context['type'] );
				$this->assertSame( 'de' === $language ? 15 : 14, $context['id'] );
				$this->assertSame( 'de' === $language ? 'Startseite' : 'Home', $context['title'] );
				$this->assertSame( $url, $context['source'] );
			}
		}
	}

	/** Unpublished, protected and missing homes cannot fall back to the public language term. */
	public function test_unavailable_static_home_does_not_become_a_taxonomy_source(): void {
		require_once dirname( __DIR__, 5 ) . '/linker-i18n/includes/Languages.php';
		$this->static_front = true;
		$this->status       = 'private';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/de/' ) ) );
		$this->status   = 'publish';
		$this->password = 'restricted';
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/de/' ) ) );
		$this->password     = '';
		$this->missing_home = true;
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/de/' ) ) );
		$this->missing_home = false;
		$this->front_id     = 0;
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/de/' ) ) );
	}

	/** Contact language switching preserves a verified homepage and the selected search. */
	public function test_home_language_switch_uses_the_root_instead_of_the_front_page_slug(): void {
		require_once dirname( __DIR__, 5 ) . '/linker-i18n/includes/Languages.php';
		$this->static_front = true;
		foreach ( array( 'en', 'de' ) as $language ) {
			$source = 'https://site.test/' . ( 'de' === $language ? 'de/' : '' );
			WP_Mock::expectFilter( 'pll_translation_url', $source, $language );
			$result = SelectionContext::language_query(
				array(
					'source'   => 'https://site.test/',
					'intent'   => 'offer',
					'search'   => 'SAJ + 5',
					'platform' => 'CRRC 6.X Liquid-Cooled CESS',
					'document' => 'Datasheets & certificates',
				),
				$language
			);
			$this->assertSame( 'offer', $result['intent'] );
			$transport = json_decode( $result[ SelectionContext::FIELD ], true );
			$this->assertSame( $source, $transport['source'] );
			$this->assertSame(
				array(
					'q'        => 'SAJ + 5',
					'platform' => 'CRRC 6.X Liquid-Cooled CESS',
					'document' => 'Datasheets & certificates',
				),
				$transport['selection']
			);
			$this->assertSame( 'page', SelectionContext::normalize( $transport )['type'] );
		}
	}

	/**
	 * The companion plugin is optional, including on a site with a static front page.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_sources_remain_available_without_the_language_plugin(): void {
		$this->assertFalse( class_exists( \Linker\I18n\Languages::class ) );
		$this->static_front = true;
		$home               = SelectionContext::normalize( array( 'source' => 'https://site.test/' ) );
		$this->assertSame( 14, $home['id'] );
		$this->assertSame( 'Home', $home['title'] );
		$product = SelectionContext::normalize( array( 'source' => 'https://site.test/product/model/' ) );
		$this->assertSame( 13, $product['id'] );
		$this->assertSame( 'Current model', $product['title'] );
		$this->front_id = 13;
		$this->assertSame( array(), SelectionContext::normalize( array( 'source' => 'https://site.test/' ) ) );
	}

	/** Message stays independent; exclusion changes the normalized protected fingerprint. */
	public function test_submission_separates_context_and_fingerprints_the_choice(): void {
		$post     = array(
			'name'                          => 'Maria',
			'email'                         => 'maria@example.test',
			'message'                       => "My own question\nWith a second line",
			'consent'                       => '1',
			SelectionContext::FIELD         => json_encode(
				array(
					'source'    => 'https://site.test/products/',
					'selection' => array(
						'q'    => 'SAJ',
						'sort' => 'name',
					),
				)
			),
			SelectionContext::INCLUDE_FIELD => '1',
		);
		$included = Submission::from_post( $post );
		$removed  = $post;
		unset( $removed[ SelectionContext::FIELD ] );
		$excluded = Submission::from_post( $removed );
		$this->assertInstanceOf( Submission::class, $included );
		$this->assertInstanceOf( Submission::class, $excluded );
		$this->assertSame( $post['message'], $included->message );
		$this->assertSame( $post['message'], $excluded->message );
		$this->assertSame( array(), $excluded->selection() );
		$this->assertArrayNotHasKey( 'selection', get_object_vars( $excluded ), 'Existing empty-context fingerprints retain their exact semantic shape.' );
		$this->assertSame( get_object_vars( $included ), get_object_vars( $excluded ) );
		$identity = new Identity( hash( 'sha256', 'synthetic-browser' ), '' );
		$this->assertNotSame( Fingerprint::make( $identity, 'contact', array_merge( get_object_vars( $included ), array( 'selection' => $included->selection() ) ) ), Fingerprint::make( $identity, 'contact', get_object_vars( $excluded ) ) );
		$this->assertInstanceOf( WP_Error::class, Submission::from_post( array_replace( $post, array( SelectionContext::FIELD => '{bad' ) ) ) );
		$this->assertInstanceOf( Submission::class, Submission::from_post( $removed ) );
		$inquiry = Submission::from_post( $post, false );
		$handoff = Submission::from_handoff( $post );
		$this->assertInstanceOf( Submission::class, $inquiry );
		$this->assertInstanceOf( Submission::class, $handoff );
		$this->assertSame( array(), $inquiry->selection(), 'The inquiry door does not import Contact context.' );
		$this->assertSame( array(), $handoff->selection(), 'The Genie door does not import Contact context.' );
	}
}
