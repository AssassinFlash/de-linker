<?php
/**
 * German answers can be verified before the product page has a translation.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products;

use Linker\Commerce\Presentation\LibraryIndexEndpoint;
use Linker\Commerce\Products\DocumentLibrary;
use Linker\Commerce\Products\Faqs;
use Linker\Commerce\Products\Publication\EvidenceBindings;
use Linker\Commerce\Tests\Support\BoundFaqFixture;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Publication, pairing, permission and pagination use the same ordered product list.
 *
 * @covers \Linker\Commerce\Products\DocumentLibrary
 */
final class LocalizedLibraryTest extends TestCase {
	use BoundFaqFixture;

	private const URL = 'https://linker.test/manual.pdf';

	/**
	 * All Polylang pairs, including an unpublished German page.
	 *
	 * @var array<int,int>
	 */
	private array $twins = array();

	/**
	 * Product IDs excluded by the native public query.
	 *
	 * @var list<int>
	 */
	private array $excluded = array();

	/**
	 * Products with a complete cited answer and one incomplete translation.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $faqs;

	/**
	 * The ordered public query and the publication assembly each run once per call.
	 *
	 * @var int
	 */
	private int $queries = 0;

	/**
	 * Fresh reads and a possible withdrawal after the initial query.
	 *
	 * @var int
	 */
	private int $refreshes = 0;

	/**
	 * Change the fixture when the second product's link is rendered.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $during_render = null;

	/**
	 * All active product IDs, in native title order.
	 *
	 * @var array<int,string>
	 */
	private array $editions = array( 11 => 'en' );

	/** Simulate Polylang and Woo filtering the public query before pagination. */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		$this->faqs = array(
			array(
				'question'    => 'Which connection?',
				'answer'      => 'See the current manual.',
				'question_de' => 'Welcher Anschluss?',
				'answer_de'   => 'Siehe aktuelle Anleitung.',
				'citation'    => array(
					'url'  => self::URL,
					'page' => 21,
				),
			),
		);
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'get_option' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturnUsing(
			function (): bool {
				++$this->refreshes;
				return true;
			}
		);
		WP_Mock::userFunction( 'has_filter' )->andReturn( true );
		$ids = range( 11, 213 );
		$this->english_products(
			array(
				111 => 11,
				112 => 12,
				113 => 13,
			) + array_combine( $ids, $ids )
		);
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( fn( int $id ): int => $this->twins[ $id ] ?? 0 );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing( fn( int $id ): string => isset( $this->editions[ $id ] ) ? 'publish' : 'draft' );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing( static fn( int $id ): string => "Model $id" );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			function ( int $id ): string {
				if ( 12 === $id && null !== $this->during_render ) {
					( $this->during_render )();
				}
				return "https://linker.test/product/$id/";
			}
		);
		WP_Mock::userFunction( 'wp_specialchars_decode' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array( (object) array( 'name' => 'Fixture' ) ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			fn( int $id, string $key ): mixed => match ( $key ) {
				Faqs::META_KEY => $this->faqs,
				EvidenceBindings::FAQ_META_KEY => self::bound_faqs( $this->faqs, 'manual', 'original' ),
				default => '',
			}
		);
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			function ( array $args ): array {
				++$this->queries;
				self::assertFalse( $args['suppress_filters'] );
				self::assertSame( 'publish', $args['post_status'] );
				self::assertSame( -1, $args['posts_per_page'] );
				self::assertSame( 'title', $args['orderby'] );
				$ids = array();
				foreach ( $this->editions as $id => $lang ) {
					if ( ( '' === $args['lang'] || $args['lang'] === $lang ) && ! in_array( $id, $this->excluded, true ) && ( empty( $args['post__in'] ) || in_array( $id, $args['post__in'], true ) ) ) {
						$ids[] = $id;
					}
				}
				return $ids;
			}
		);
	}

	/**
	 * Product relations from one publication read, including one shared manual.
	 *
	 * @return array<string,mixed>
	 */
	private function manifest(): array {
		$products = array();
		foreach ( $this->editions as $id => $lang ) {
			$source = 'de' === $lang ? $id - 100 : $id;
			if ( ! isset( $this->editions[ $source ] ) ) {
				continue;
			}
			$products[ $source ]['product_id']                  = $source;
			$products[ $source ]['published_locale_ids'][]      = $id;
			$products[ $source ]['locale_product_ids'][ $lang ] = $id;
		}
		return array(
			'products'  => array_values( $products ),
			'documents' => array(
				array(
					'product_ids' => array_keys( $products ),
					'document_id' => 'manual',
					'blob_sha256' => 'original',
					'aliases'     => array( self::URL ),
					'url'         => self::URL,
					'title'       => 'Fixture manual',
					'type'        => 'manual',
					'lang'        => 'DE',
				),
			),
		);
	}

	/** Follow the same source before, during and after publication of its translated page. */
	public function test_source_only_then_translated_then_withdrawn(): void {
		$library = new DocumentLibrary( publication: fn(): array => $this->manifest() );
		$first   = $library->entries( 'de' );
		self::assertSame( array( 'Siehe aktuelle Anleitung.' ), array_column( $first['answers'], 'answer' ) );
		self::assertSame( self::URL . '#page=21', $first['answers'][0]['source_url'] );
		self::assertSame( 'https://linker.test/product/11/', $first['answers'][0]['url'] );
		self::assertSame( array(), $first['documents'] );
		self::assertSame( 1, $this->queries );
		$this->twins[11]     = 111;
		$this->editions[111] = 'de';
		$paired              = $library->entries( 'de' );
		self::assertSame( array( 'Model 111' ), array_column( $paired['answers'], 'product' ) );
		self::assertSame( 'https://linker.test/product/111/', $paired['answers'][0]['url'] );
		self::assertSame( array( 'Model 111' ), $paired['documents'][0]['covers'] );
		unset( $this->editions[111] );
		self::assertSame( array(), $library->answers( 'de' ) );
		self::assertSame( array( 'Model 11' ), array_column( $library->answers( 'en' ), 'product' ) );
		$this->editions = array( 111 => 'de' );
		self::assertSame( array(), $library->answers( 'de' ) );
	}

	/** Neither a partial translation nor a replaced document can enable a missing edition. */
	public function test_source_only_requires_complete_current_german_evidence(): void {
		$manifest = $this->manifest();
		$library  = new DocumentLibrary(
			publication: static function () use ( &$manifest ): array {
				return $manifest;
			}
		);
		$complete = $this->faqs[0];
		foreach ( array( 'answer_de', 'question_de' ) as $field ) {
			$this->faqs[0] = array_replace( $complete, array( $field => ' ' ) );
			self::assertSame( array(), $library->answers( 'de' ) );
		}
		$this->faqs[0] = $complete;
		self::assertCount( 1, $library->answers( 'de' ) );
		$manifest['documents'][0]['blob_sha256'] = 'replacement';
		self::assertSame( array(), $library->answers( 'de' ) );
	}

	/** A translation or its canonical source can disappear while another product renders. */
	public function test_in_flight_withdrawal_blocks_only_the_affected_answer(): void {
		$this->twins = array( 11 => 111 );
		$library     = new DocumentLibrary( publication: fn(): array => $this->manifest() );
		foreach ( array( 11, 111 ) as $id ) {
			$this->editions      = array(
				11  => 'en',
				111 => 'de',
				12  => 'en',
			);
			$this->during_render = function () use ( $id ): void {
				unset( $this->editions[ $id ] );
			};
			self::assertSame( array( 'Model 12' ), array_column( $library->answers( 'de' ), 'product' ) );
		}
	}

	/** A fresh invocation reads the updated text and its new bindings. */
	public function test_replaced_answer_during_rendering_cannot_escape_on_old_evidence(): void {
		$this->editions[12]  = 'en';
		$this->during_render = function (): void {
			$this->faqs[0]['answer_de'] = 'Aktualisierte Antwort.';
		};
		$library             = new DocumentLibrary( publication: fn(): array => $this->manifest() );
		self::assertSame( array(), $library->answers( 'de' ) );
		self::assertCount( 2, $library->answers( 'de' ) );
	}

	/** Filtering happens before page slicing. Equal questions still belong to distinct products. */
	public function test_shared_question_and_filtered_pages_use_one_native_query(): void {
		$this->twins    = array(
			11 => 111,
			12 => 112,
			13 => 113,
		);
		$this->editions = array(
			111 => 'de',
			11  => 'en',
			12  => 'en',
			112 => 'de',
			13  => 'en',
			113 => 'de',
		);
		foreach ( range( 14, 213 ) as $id ) {
			if ( ! isset( $this->editions[ $id ] ) ) {
				$this->editions[ $id ] = 'en';
			}
		}
		$this->excluded = array( 112, 14 );
		$reads          = 0;
		$library        = new DocumentLibrary(
			publication: function () use ( &$reads ): array {
				++$reads;
				return $this->manifest();
			}
		);
		$rows           = $library->entries( 'de' )['answers'];
		$products       = array_column( $rows, 'product' );
		self::assertSame( 1, $reads );
		self::assertSame( 1, $this->queries );
		self::assertLessThanOrEqual( 2, $this->refreshes );
		self::assertCount( 198, $products );
		self::assertSame( array( 'Model 111', 'Model 113', 'Model 15' ), array_slice( $products, 0, LibraryIndexEndpoint::FAQ_SSR_PAGE_SIZE ) );
		self::assertSame( 'Model 16', $products[ LibraryIndexEndpoint::FAQ_SSR_PAGE_SIZE ] );
		self::assertCount( 1, array_unique( array_column( $rows, 'question' ) ) );
		self::assertSame( $products, array_unique( $products ) );
	}
}
