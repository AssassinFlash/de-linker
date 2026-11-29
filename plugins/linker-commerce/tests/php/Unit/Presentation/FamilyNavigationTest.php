<?php
/**
 * Native family paging addresses and metadata.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\FamilyNavigation;
use Linker\Commerce\Presentation\FamilyPage;
use Linker\Commerce\Presentation\ProductShortcodes;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * One family page controls aliases, head metadata and current page bounds.
 *
 * @covers \Linker\Commerce\Presentation\FamilyNavigation
 */
final class FamilyNavigationTest extends TestCase {

	/**
	 * The native path's individual-product page.
	 *
	 * @var int
	 */
	private int $native_page = 0;

	/**
	 * Current archive root and selections.
	 *
	 * @var string
	 */
	private string $base = 'http://linker.test/products/?q=SAJ&sort=name';

	/**
	 * Native request flags outside the family surface.
	 *
	 * @var array<string, bool>
	 */
	private array $excluded = array();

	/** Mock only the native request and URL seams. */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->native_page         = 0;
		$this->excluded            = array();
		foreach ( array( 'is_admin', 'wp_doing_ajax', 'is_404', 'is_feed', 'is_embed', 'is_preview', 'is_search' ) as $flag ) {
			WP_Mock::userFunction( $flag, array( 'return' => fn(): bool => $this->request_excluded( $flag ) ) );
		}
		WP_Mock::userFunction( 'is_main_query', array( 'return' => fn(): bool => ! $this->request_excluded( 'secondary' ) ) );
		WP_Mock::userFunction( 'is_shop', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_query_var', array( 'return' => fn(): int => $this->native_page ) );
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn( string $url, int $part ) => parse_url( $url, $part ) ) );
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn( $value ) => $value ) );
		WP_Mock::userFunction(
			'add_query_arg',
			array(
				'return' => static function ( string $key, int $value, string $base ): string {
					return $base . ( str_contains( $base, '?' ) ? '&' : '?' ) . $key . '=' . $value;
				},
			)
		);
	}

	/**
	 * Read the request flag when the native callback executes, after setup.
	 *
	 * @param string $flag Native request flag.
	 */
	private function request_excluded( string $flag ): bool {
		return $this->excluded[ $flag ] ?? false;
	}

	/**
	 * Build the actual data page from the current request.
	 *
	 * @param int $total Matching families.
	 */
	private function navigation( int $total = 65 ): FamilyNavigation {
		$rows = array();
		for ( $i = 1; $i <= $total; $i++ ) {
			$rows[] = array(
				'lead' => $i,
				'ids'  => array( $i, 1000 + $i ),
			);
		}
		return new FamilyNavigation(
			fn(): FamilyPage => new FamilyPage( $rows, wp_unslash( $_GET['product-page'] ?? $this->native_page ), ProductShortcodes::PER_PAGE_FAMILIES ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- fixture input, validated by FamilyPage.
			fn(): string => $this->base
		);
	}

	/** A duplicate native SAJ page resolves to its one valid family root. */
	public function test_native_product_page_does_not_create_a_second_saj_family_page(): void {
		$this->native_page = 2;
		self::assertSame( 'http://linker.test/products/?q=SAJ&sort=name', $this->navigation( 13 )->normalization_target() );
	}

	/** A real second family slice retains search and order on its native root. */
	public function test_native_alias_maps_to_the_real_family_slice(): void {
		$this->native_page = 2;
		self::assertSame( 'http://linker.test/products/?q=SAJ&sort=name&product-page=2', $this->navigation()->normalization_target() );
	}

	/** Explicit family input has deterministic precedence over a path alias. */
	public function test_explicit_page_takes_precedence_and_is_clamped(): void {
		$this->native_page    = 2;
		$_GET['product-page'] = str_repeat( '9', 100 );
		self::assertSame( 'http://linker.test/products/?q=SAJ&sort=name&product-page=3', $this->navigation()->normalization_target() );
	}

	/** A final normalized address does not redirect to itself. */
	public function test_normalized_later_page_has_no_redirect_loop(): void {
		$_GET['product-page'] = '2';
		self::assertSame( '', $this->navigation()->normalization_target() );
	}

	/**
	 * Invalid or root query aliases redirect once to the valid root.
	 *
	 * @dataProvider invalid_values
	 * @param mixed $value Public query page.
	 */
	public function test_invalid_query_pages_use_the_root( mixed $value ): void {
		$_GET['product-page'] = $value;
		self::assertSame( 'http://linker.test/products/?q=SAJ&sort=name', $this->navigation()->normalization_target() );
	}

	/**
	 * Representative invalid query shapes, including native arrays.
	 *
	 * @return array<string, array{mixed}>
	 */
	public function invalid_values(): array {
		return array(
			'page-one' => array( '1' ),
			'zero'     => array( '0' ),
			'negative' => array( '-2' ),
			'text'     => array( 'next' ),
			'array'    => array( array( '2' ) ),
		);
	}

	/** Native 404/feed/search/admin/secondary responses are not normalized. */
	public function test_other_native_consumers_are_not_redirected(): void {
		$this->native_page = 2;
		foreach ( array( 'is_admin', 'wp_doing_ajax', 'is_404', 'is_feed', 'is_embed', 'is_preview', 'is_search', 'secondary' ) as $flag ) {
			$this->excluded = array( $flag => true );
			self::assertSame( '', $this->navigation()->normalization_target(), $flag );
		}
		$this->excluded            = array();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		self::assertSame( '', $this->navigation()->normalization_target() );
	}

	/** Clean page URLs are canonical and query aliases redirect once. */
	public function test_clean_page_and_query_alias(): void {
		$this->base             = 'http://linker.test/de/produkte/';
		$this->native_page      = 2;
		$_SERVER['REQUEST_URI'] = '/de/produkte/seite/2/';
		$nav                    = $this->navigation();
		$url                    = $this->base . 'seite/2/';
		self::assertSame( '', $nav->normalization_target() );
		self::assertSame( '<link rel="canonical" href="' . $url . '">', $nav->canonical( '' ) );
		$_SERVER['REQUEST_URI'] = '/de/produkte/page/2/';
		self::assertSame( $url, $this->navigation()->normalization_target() );
		$this->native_page    = 0;
		$_GET['product-page'] = '2';
		self::assertSame( $url, $this->navigation()->normalization_target() );
		self::assertSame(
			array( 'de' => $url ),
			$nav->hreflangs(
				array(
					'de' => $url,
					'en' => 'http://linker.test/products/',
				)
			)
		);
		unset( $_SERVER['REQUEST_URI'] );
	}

	/** Selections have neither canonical nor translated indexing targets. */
	public function test_filtered_page_has_no_canonical_or_alternates(): void {
		$_GET['product-page'] = '2';
		self::assertSame( array(), $this->navigation()->hreflangs( array( 'en' => '/products/' ) ) );
		self::assertSame( '', $this->navigation()->canonical( '<link rel="canonical" href="/products/">' ) );
	}

	/** Page numbers use the current language and are added only once. */
	public function test_later_page_title_and_default_canonical(): void {
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'name' )->andReturn( 'Linker' );
		$nav                  = $this->navigation();
		$_GET['product-page'] = '2';
		$title                = 'Systems – Page 2 | Linker';
		self::assertSame( $title, $nav->paged_title( 'Systems | Linker' ) );
		self::assertSame( $title, $nav->paged_title( $title ) );
		self::assertSame( '', $nav->paged_title( '' ) );
		$_GET = array();
		self::assertSame( 'Systems | Linker', $nav->paged_title( 'Systems | Linker' ) );
	}

	/** SEOPress counts individual products; public paging groups them into families. */
	public function test_head_links_end_at_the_last_family_page(): void {
		$this->base        = 'http://linker.test/de/marke/goodwe/';
		$this->native_page = 1;
		$next              = '<link rel="next" href="http://linker.test/de/marke/goodwe/seite/2/">';
		$prev              = '<link rel="prev" href="http://linker.test/de/marke/goodwe/">';
		$navigation        = $this->navigation( ProductShortcodes::PER_PAGE_FAMILIES + 1 );
		self::assertSame( $next, $navigation->page_links( '' ) );
		self::assertSame( '', $this->navigation( 1 )->page_links( $next ) );
		$this->native_page = 2;
		self::assertSame( $prev, $navigation->page_links( $prev . $next ) );
		$this->excluded['is_search'] = true;
		self::assertSame( $next, $navigation->page_links( $next ) );
	}

	/** A clean first-page alias shares the Woo term's hierarchical canonical. */
	public function test_curated_term_alias_uses_the_term_link_without_redirecting(): void {
		$term       = new \WP_Term(
			(object) array(
				'taxonomy' => 'product_cat',
				'slug'     => 'backup-power',
			)
		);
		$this->base = 'http://linker.test/product-category/accessories/backup-power/';
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'seopress_titles_canonical_term_option' )->andReturn( '' );
		$native = '<link rel="canonical" href="http://linker.test/product-category/backup-power/">';
		self::assertSame( '<link rel="canonical" href="' . $this->base . '">', $this->navigation()->canonical( $native ) );
		self::assertSame( '', $this->navigation()->normalization_target() );
		$_GET['other'] = '1';
		self::assertSame( $native, $this->navigation()->canonical( $native ) );
	}

	/**
	 * SEOPress applies its explicit custom-term canonical to the first and later pages.
	 *
	 * @testWith [[]]
	 *           [{"product-page":"2"}]
	 * @param array<string, string> $query Archive request parameters.
	 */
	public function test_native_custom_term_canonical_remains_authoritative( array $query ): void {
		$_GET = $query;
		WP_Mock::userFunction( 'seopress_titles_canonical_term_option', array( 'return' => 'https://linker.test/preferred-products/' ) );
		$custom = '<link rel="canonical" href="https://linker.test/preferred-products/">';
		self::assertSame( $custom, $this->navigation()->canonical( $custom ) );
	}
}
