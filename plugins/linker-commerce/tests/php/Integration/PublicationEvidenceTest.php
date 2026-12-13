<?php
/**
 * Explicit document maintenance and cited answers against real Woo and files.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Abilities\GetProduct;
use Linker\Commerce\Presentation\Shortcodes;
use Linker\Commerce\Products\DocumentLibrary;
use Linker\Commerce\Products\EngineeringData;
use Linker\Commerce\Products\Faqs;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\DocumentAccess;
use Linker\Commerce\Products\Publication\DocumentFiles;
use Linker\Commerce\Products\Publication\EvidenceBindings;
use Linker\Commerce\Products\SelectionFacts;
use WC_Product_Simple;

/**
 * Withdrawal preserves source records while removing their current authority.
 *
 * @coversNothing
 */
final class PublicationEvidenceTest extends IntegrationTestCase {
	/**
	 * Stored legacy, figure and ACF values cannot undo a normal explicit list.
	 *
	 * @dataProvider last_relation_removals
	 * @param bool $delete_key Delete the key instead of maintaining an empty list.
	 */
	public function test_normal_list_supersedes_old_associations_and_final_removal( bool $delete_key ): void {
		$product    = $this->published_product();
		$id         = $product->get_id();
		$files      = $this->files( array( 'current', 'figure', 'legacy', 'acf' ) );
		$attachment = wp_insert_attachment(
			array(
				'post_title'     => 'Evidence fixture attachment',
				'post_mime_type' => 'application/pdf',
				'post_status'    => 'inherit',
			),
			$files['acf']['path']
		);
		$this->assertGreaterThan( 0, $attachment );
		update_attached_file( $attachment, $files['acf']['path'] );
		$this->later(
			static function () use ( $attachment ): void {
				wp_delete_attachment( $attachment, true );
			}
		);
		$figure = array(
			'rated_ac_power_kw' => array(
				'value'    => 7,
				'unit'     => 'kW',
				'citation' => array(
					'url'  => $files['figure']['url'],
					'page' => 1,
				),
			),
		);
		update_post_meta( $id, '_delinker_datasheet_url', $files['legacy']['url'] );
		update_post_meta(
			$id,
			'_tv_legacy_acf_json',
			array(
				'downloads' => array(
					array(
						'download_file'  => $attachment,
						'download_title' => 'Old explicit ACF source',
					),
				),
			)
		);
		update_post_meta( $id, SelectionFacts::FIGURES_META_KEY, $figure );
		$this->assertCount( 3, Publication::document_rows( $id ) );
		update_post_meta(
			$id,
			EngineeringData::DOCUMENTS_META_KEY,
			array(
				array(
					'url'  => $files['current']['url'],
					'type' => 'manual',
				),
			)
		);
		$this->assertSame( '1', get_post_meta( $id, '_linker_documents_managed', true ) );
		$this->assertSame( array( $files['current']['url'] ), array_column( Publication::document_rows( $id ), 'url' ) );
		$this->assertSame( 200, $this->download_status( $files['current']['url'] ) );
		foreach ( array( 'figure', 'legacy', 'acf' ) as $name ) {
			$this->assertSame( 410, $this->download_status( $files[ $name ]['url'] ), $name );
		}
		if ( $delete_key ) {
			delete_post_meta( $id, EngineeringData::DOCUMENTS_META_KEY );
		} else {
			update_post_meta( $id, EngineeringData::DOCUMENTS_META_KEY, array() );
		}
		$this->assertSame( array(), Publication::document_rows( $id ) );
		foreach ( $files as $file ) {
			$this->assertFileExists( $file['path'] );
			$this->assertSame( 410, $this->download_status( $file['url'] ) );
		}
		$this->assertSame( $figure, get_post_meta( $id, SelectionFacts::FIGURES_META_KEY, true ) );
		$this->assertSame( $files['legacy']['url'], get_post_meta( $id, '_delinker_datasheet_url', true ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$response = wp_remote_head(
			$files['current']['url'],
			array(
				'timeout'     => 10,
				'redirection' => 0,
			)
		);
		$this->assertIsArray( $response );
		$this->assertSame( 410, wp_remote_retrieve_response_code( $response ), 'The original public URL also refuses the final removed relation.' );
	}

	/**
	 * Native empty-list and deleted-key writes preserve the withdrawal decision.
	 *
	 * @return array<string,array{bool}>
	 */
	public static function last_relation_removals(): array {
		return array(
			'explicit empty list' => array( false ),
			'deleted last key'    => array( true ),
		);
	}

	/** The edge tags for a shared PDF are invalidated by each native writer. */
	public function test_shared_document_tags_follow_both_products_to_final_withdrawal(): void {
		$first  = $this->published_product();
		$second = $this->published_product();
		$url    = $this->files( array( 'shared' ) )['shared']['url'];
		$rows   = array( array( 'url' => $url ) );
		update_post_meta( $first->get_id(), EngineeringData::DOCUMENTS_META_KEY, $rows );
		update_post_meta( $second->get_id(), EngineeringData::DOCUMENTS_META_KEY, $rows );
		$response = ( new DocumentAccess() )->response( DocumentFiles::resolve( $url ), 'GET' );
		$this->assertTrue( $response['cacheable'] );
		$this->assertContains( 'LK.prod.' . $first->get_id(), $response['tags'] );
		$this->assertContains( 'LK.prod.' . $second->get_id(), $response['tags'] );
		$purges  = array();
		$observe = static function ( $tag ) use ( &$purges ): void {
			$purges[] = $tag;
		};
		add_action( 'litespeed_purge', $observe );
		try {
			$first->set_status( 'draft' );
			$first->save();
			$this->assertContains( 'LK.prod.' . $first->get_id(), $purges );
			$this->assertContains( 'LK.pdf.sitemap', $purges );
			$this->assertSame( 200, $this->download_status( $url ) );
			$purges = array();
			delete_post_meta( $second->get_id(), EngineeringData::DOCUMENTS_META_KEY );
			$this->assertContains( 'LK.prod.' . $second->get_id(), $purges );
			$this->assertContains( 'LK.pdf.sitemap', $purges );
			$this->assertSame( 410, $this->download_status( $url ) );
		} finally {
			remove_action( 'litespeed_purge', $observe );
		}
	}

	/** One full catalogue read primes the PDF batch. A subsequent read honors a native withdrawal. */
	public function test_full_catalog_primes_pdf_attachments_and_reads_current_permission(): void {
		$product = $this->product( '100' );
		$files   = $this->files( array( 'manual', 'other' ) );
		$ids     = array();
		foreach ( $files as $name => $file ) {
			$id = wp_insert_attachment( array( 'post_mime_type' => 'application/pdf' ), $file['path'], 0, true );
			$this->assertIsInt( $id );
			update_attached_file( $id, $file['path'] );
			$this->later(
				static function () use ( $id ): void {
					wp_delete_attachment( $id, true );
				}
			);
			$ids[ $name ] = $id;
		}
		$url = $files['manual']['url'];
		update_post_meta( $product->get_id(), EngineeringData::DOCUMENTS_META_KEY, array( array( 'url' => $url ) ) );
		wp_cache_delete( $ids['other'], 'posts' );
		wp_cache_delete( $ids['other'], 'post_meta' );

		$before = Publication::catalog();
		$this->assertContains( $url, array_column( $before['documents'], 'url' ) );
		$this->assertNotFalse( wp_cache_get( $ids['other'], 'posts' ) );
		$this->assertNotFalse( wp_cache_get( $ids['other'], 'post_meta' ) );
		$single = Publication::catalog( $product->get_id() );
		$this->assertContains( $url, array_column( $single['documents'], 'url' ) );
		$this->assertSame(
			array_column( $before['products'], 'product_revision', 'product_id' )[ $product->get_id() ],
			$single['products'][0]['product_revision']
		);

		update_post_meta( $ids['manual'], '_linker_document_public', '0' );
		$this->assertNotContains( $url, array_column( Publication::catalog( $product->get_id() )['documents'], 'url' ) );
		$after = Publication::catalog();
		$this->assertNotSame( $before['source_revision'], $after['source_revision'] );
		$this->assertNotContains( $url, array_column( $after['documents'], 'url' ) );
		$this->assertSame( 410, $this->download_status( $url ) );
	}

	/** Old text/page references cannot adopt replacement bytes through a routine save. */
	public function test_same_url_replacement_requires_a_changed_faq_to_bind_current_bytes(): void {
		$product = $this->published_product();
		$id      = $product->get_id();
		$file    = $this->files( array( 'manual' ) )['manual'];
		update_post_meta(
			$id,
			EngineeringData::DOCUMENTS_META_KEY,
			array(
				array(
					'url'  => $file['url'],
					'type' => 'manual',
				),
			)
		);
		$faqs = $this->answers( $file['url'] );
		update_post_meta( $id, Faqs::META_KEY, Faqs::encode( $faqs ) );
		update_post_meta(
			$id,
			'_linker_faq',
			array(
				array(
					'question'    => 'Old unbound question?',
					'answer'      => 'Unbound old answer',
					'question_de' => 'Alte Frage ohne Beleg?',
					'answer_de'   => 'Alte Antwort ohne Beleg',
				),
			)
		);
		$this->assertSame( '1', get_post_meta( $id, '_linker_faqs_managed', true ) );
		$this->assertCount( 2, Publication::faqs_for( $id ) );
		$this->assertSame( 'Old alpha answer', $this->ability_answers( $id, 'en' )[0]['answer'] );
		$this->assertSame( 'Alte Alpha-Antwort', $this->ability_answers( $id, 'de' )[0]['answer'] );
		$this->assertCount( 2, $this->library_answers( $product, 'en' ) );
		$this->assertStringContainsString( '#page=7', $this->library_answers( $product, 'en' )[0]['source_url'] );
		$this->product_context( $product );
		$this->assertTrue( linker_commerce_pdp_has_faqs() );
		$this->assertStringContainsString( 'Old alpha answer', ( new Shortcodes() )->faqs() );
		$original = get_post_meta( $id, EvidenceBindings::FAQ_META_KEY, true );
		file_put_contents( $file['path'], "%PDF-1.4\nReplacement evidence fixture\n%%EOF\n" );
		$this->assertCount( 2, Faqs::of( $id ), 'Stored source answers remain available to their editor.' );
		$this->assertSame( array(), Publication::faqs_for( $id ) );
		$this->assertSame( array(), $this->ability_answers( $id, 'en' ) );
		$this->assertSame( array(), $this->ability_answers( $id, 'de' ) );
		$this->assertSame( array(), $this->library_answers( $product, 'en' ) );
		$this->assertSame( array(), $this->library_answers( $product, 'de' ) );
		$this->assertSame( '', ( new Shortcodes() )->faqs() );
		$this->assertFalse( linker_commerce_pdp_has_faqs() );
		EvidenceBindings::capture_faqs( $id, true );
		update_post_meta( $id, Faqs::META_KEY, $faqs );
		$reordered = array_reverse( $faqs );
		update_post_meta( $id, Faqs::META_KEY, $reordered );
		$this->assertEqualsCanonicalizing( $original, get_post_meta( $id, EvidenceBindings::FAQ_META_KEY, true ) );
		$this->assertSame( array(), Publication::faqs_for( $id ), 'Adoption rerun, equivalent-content save and row reordering cannot renew stale evidence.' );
		$reordered[0]['answer']           = 'Current beta answer verified against replacement bytes.';
		$reordered[0]['answer_de']        = 'Aktuelle Beta-Antwort aus den neuen Unterlagen.';
		$reordered[0]['citation']['page'] = 21;
		update_post_meta( $id, Faqs::META_KEY, $reordered );
		$current = Publication::faqs_for( $id );
		$this->assertCount( 1, $current );
		$this->assertSame( 21, $current[0]['citation']['page'] );
		$this->assertSame( 'Current beta answer verified against replacement bytes.', $current[0]['answer'] );
		$this->assertStringContainsString( '#page=21', $this->library_answers( $product, 'en' )[0]['source_url'] );
		$this->assertStringContainsString( 'Aktuelle Beta-Antwort', $this->library_answers( $product, 'de' )[0]['answer'] );
		$this->assertTrue( linker_commerce_pdp_has_faqs() );
		$this->assertStringNotContainsString( 'Old alpha answer', ( new Shortcodes() )->faqs() );
		$this->assertFileExists( $file['path'] );
		update_post_meta(
			$id,
			'_tv_legacy_acf_json',
			array(
				'faqs' => array(
					array(
						'faq_question' => 'Old ACF question?',
						'faq_answer'   => 'Old ACF answer',
					),
				),
			)
		);
		delete_post_meta( $id, Faqs::META_KEY );
		$this->assertSame( '1', get_post_meta( $id, '_linker_faqs_managed', true ) );
		$this->assertSame( array(), $this->library_answers( $product, 'en' ), 'Deleting the final maintained FAQ cannot restore an old ACF answer.' );
		$this->assertSame( array(), $this->ability_answers( $id, 'en' ), 'The singular old field cannot restore a withdrawn answer.' );
		$this->assertNotEmpty( get_post_meta( $id, '_linker_faq', true ), 'The old editorial record was preserved.' );
	}

	/** A verified German FAQ follows a new public twin, but never a withdrawn one. */
	public function test_library_distinguishes_an_unpaired_source_from_a_withdrawn_translation(): void {
		$first                = $this->published_product();
		$second               = $this->published_product();
		$url                  = $this->files( array( 'shared-manual' ) )['shared-manual']['url'];
		$faqs                 = $this->answers( $url );
		$faqs[1]['answer_de'] = '';
		foreach ( array( $first, $second ) as $product ) {
			update_post_meta( $product->get_id(), EngineeringData::DOCUMENTS_META_KEY, array( array( 'url' => $url ) ) );
			update_post_meta( $product->get_id(), Faqs::META_KEY, Faqs::encode( $faqs ) );
		}
		$library = new DocumentLibrary();
		$rows    = static function () use ( $library, $url ): array {
			return array_values(
				array_filter(
					$library->entries( 'de' )['answers'],
					static fn ( array $answer ): bool => $answer['source_url'] === $url . '#page=7'
				)
			);
		};
		$this->assertEqualsCanonicalizing( array( $first->get_name(), $second->get_name() ), array_column( $rows(), 'product' ) );
		$this->assertCount( 1, $this->library_answers( $first, 'de' ) );
		$this->assertCount( 2, $this->library_answers( $first, 'en' ) );

		$twin = $this->product( '100' );
		$twin->set_name( 'Deutsches Testprodukt ' . self::tag() );
		$twin->save();
		pll_set_post_language( $twin->get_id(), 'de' );
		pll_save_post_translations(
			array(
				'en' => $first->get_id(),
				'de' => $twin->get_id(),
			)
		);
		$paired = array_column( $rows(), 'url', 'product' );
		$this->assertCount( 2, $paired );
		$this->assertSame( get_permalink( $twin->get_id() ), $paired[ $twin->get_name() ] );
		$this->assertArrayNotHasKey( $first->get_name(), $paired );

		$twin->set_status( 'draft' );
		$twin->save();
		$this->assertSame( array( $second->get_name() ), array_column( $rows(), 'product' ) );
		$this->assertCount( 2, $this->library_answers( $first, 'en' ) );
		$second->set_status( 'draft' );
		$second->save();
		$this->assertSame( array(), $rows() );
	}

	/** Equal document bytes do not grant a FAQ another URL's association. */
	public function test_equal_sha_unassociated_faq_source_is_not_public(): void {
		$product = $this->published_product();
		$id      = $product->get_id();
		$files   = $this->files( array( 'allowed', 'unassociated' ) );
		update_post_meta( $id, EngineeringData::DOCUMENTS_META_KEY, array( array( 'url' => $files['allowed']['url'] ) ) );
		$legacy = array(
			'faqs' => array(
				array(
					'faq_question' => 'Unbound old question?',
					'faq_answer'   => 'Unbound old answer',
				),
			),
		);
		update_post_meta( $id, '_tv_legacy_acf_json', $legacy );
		$this->assertSame( array(), $this->library_answers( $product, 'en' ), 'Even a never-maintained FAQ list cannot authorize an uncited old answer.' );
		$this->assertSame( $legacy, get_post_meta( $id, '_tv_legacy_acf_json', true ) );
		update_post_meta( $id, Faqs::META_KEY, $this->answers( $files['unassociated']['url'] ) );
		$this->assertSame( array(), Publication::faqs_for( $id ) );
		$this->assertSame( 410, $this->download_status( $files['unassociated']['url'] ) );
		$this->assertSame( 200, $this->download_status( $files['allowed']['url'] ) );
	}

	/** A product owned by this fixture, explicitly in the source language. */
	private function published_product(): WC_Product_Simple {
		$product = $this->product( '100' );
		pll_set_post_language( $product->get_id(), 'en' );
		return $product;
	}

	/**
	 * Unique hosted PDF files; no existing source path is edited.
	 *
	 * @param string[] $names Generated filenames.
	 * @phpstan-param list<string> $names
	 * @return array<string,array{path:string,url:string}>
	 */
	private function files( array $names ): array {
		$uploads   = wp_upload_dir();
		$relative  = 'publication-evidence-tests/' . self::tag();
		$directory = $uploads['basedir'] . '/' . $relative;
		$this->assertTrue( wp_mkdir_p( $directory ) );
		$files = array();
		foreach ( $names as $name ) {
			$path = $directory . '/' . $name . '.pdf';
			file_put_contents( $path, "%PDF-1.4\nOriginal evidence fixture\n%%EOF\n" );
			$files[ $name ] = array(
				'path' => $path,
				'url'  => $uploads['baseurl'] . '/' . $relative . '/' . $name . '.pdf',
			);
		}
		$this->later(
			static function () use ( $files, $directory ): void {
				foreach ( $files as $file ) {
					wp_delete_file( $file['path'] ); }
				rmdir( $directory );
			}
		);
		return $files;
	}

	/**
	 * Current permission of the exact original hosted URL.
	 *
	 * @param string $url Original source.
	 */
	private function download_status( string $url ): int {
		return ( new DocumentAccess() )->response( DocumentFiles::resolve( $url ), 'HEAD' )['status'];
	}

	/**
	 * Two distinct answers with their historical page numbers.
	 *
	 * @param string $url Explicit Woo source.
	 * @return list<array{question:string,answer:string,question_de:string,answer_de:string,citation:array{url:string,page:int,title:string}}>
	 */
	private function answers( string $url ): array {
		return array(
			array(
				'question'    => 'Fixture alpha question?',
				'answer'      => 'Old alpha answer',
				'question_de' => 'Alpha-Frage der Testdaten?',
				'answer_de'   => 'Alte Alpha-Antwort',
				'citation'    => array(
					'url'   => $url,
					'page'  => 7,
					'title' => 'Fixture manual',
				),
			),
			array(
				'question'    => 'Fixture beta question?',
				'answer'      => 'Old beta answer',
				'question_de' => 'Beta-Frage der Testdaten?',
				'answer_de'   => 'Alte Beta-Antwort',
				'citation'    => array(
					'url'   => $url,
					'page'  => 19,
					'title' => 'Fixture manual',
				),
			),
		);
	}

	/**
	 * Only this synthetic product's actual library output.
	 *
	 * @param WC_Product_Simple $product Fixture product.
	 * @param 'en'|'de'         $lang Output language.
	 * @return list<array{question:string,answer:string,product:string,brand:string,url:string,source:string,source_url:string}>
	 */
	private function library_answers( WC_Product_Simple $product, string $lang ): array {
		return array_values( array_filter( ( new DocumentLibrary() )->answers( $lang ), static fn ( array $answer ): bool => $product->get_name() === $answer['product'] ) );
	}

	/**
	 * The same native metadata through Genie's current product ability.
	 *
	 * @param int       $id Fixture product.
	 * @param 'en'|'de' $lang Requested language.
	 * @return list<array{question:string,answer:string}>
	 */
	private function ability_answers( int $id, string $lang ): array {
		$result = ( new GetProduct() )->execute(
			array(
				'product_id' => $id,
				'lang'       => $lang,
			)
		);
		return $result['faq'];
	}

	/**
	 * Install the normal Woo product context and restore the caller's afterward.
	 *
	 * @param WC_Product_Simple $product Fixture product.
	 */
	private function product_context( WC_Product_Simple $product ): void {
		$present            = array_key_exists( 'product', $GLOBALS );
		$previous           = $GLOBALS['product'] ?? null;
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Native Woo rendering context, restored on exit.
		$this->later(
			static function () use ( $present, $previous ): void {
				if ( $present ) {
					$GLOBALS['product'] = $previous; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore the caller's native Woo rendering context.
				} else {
					unset( $GLOBALS['product'] ); }
			}
		);
	}
}
