<?php
/**
 * Page previews must follow current Woo permission and the original bytes.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products\Publication;

use Linker\Commerce\Products\Publication\DocumentAccess;
use Linker\Commerce\Products\Publication\DocumentCache;
use Linker\Commerce\Products\Publication\DocumentFiles;
use Linker\Commerce\Products\Publication\DocumentPreview;
use Linker\Commerce\Tests\Support\CurrentFaqProduct;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Page previews must not change the original PDF response.
 *
 * @covers \Linker\Commerce\Products\Publication\DocumentPreview
 * @covers \Linker\Commerce\Products\Publication\DocumentAccess
 */
final class DocumentPreviewTest extends TestCase {
	use CurrentFaqProduct;

	/** Release the temporary uploads and preview index. */
	public function tearDown(): void {
		$this->remove_managed_documents();
		parent::tearDown();
	}

	/** A first page keeps its own bounded cache slot when readers follow citations. */
	public function test_first_pages_do_not_evict_each_other_or_citations(): void {
		$this->current_faq_product( 12, array() );
		$file = DocumentFiles::resolve( home_url() . '/wp-content/uploads/2026/manual.pdf' );
		self::assertNotNull( $file );
		$index = dirname( $file['path'] ) . '/pages.json';
		$pages = array();
		for ( $i = 0; $i < 47; ++$i ) {
			$pages[ hash( 'sha256', (string) $i ) ] = 59;
		}
		$pages[ $file['blob_sha256'] ] = 59;
		file_put_contents( $index, json_encode( array( 'pages' => $pages ), JSON_THROW_ON_ERROR ) );
		$reader = new DocumentPreview( $index );
		foreach ( array( 'esc_html', 'esc_attr', 'esc_url' ) as $escape ) {
			WP_Mock::userFunction( $escape )->andReturnUsing( 'htmlspecialchars' );
		}
		$key = $file['blob_sha256'] . ':1';
		WP_Mock::userFunction( 'wp_cache_get' )->once()->with( 'page-47', 'linker_pdf_page_v1' )->andReturn(
			array(
				'id'   => $key,
				'webp' => 'first',
			)
		);
		$key = $file['blob_sha256'] . ':39';
		WP_Mock::userFunction( 'wp_cache_get' )->once()->with( 'page-' . ( 48 + crc32( $key ) % 36 ), 'linker_pdf_page_v1' )->andReturn(
			array(
				'id'   => $key,
				'webp' => 'later',
			)
		);
		self::assertIsArray( $reader->read( $file, 'de-1' ) );
		self::assertIsArray( $reader->read( $file, 'en-39' ) );
	}

	/** A cached page remains subject to current attachment access. */
	public function test_only_the_authorized_page_is_delivered_before_and_after_withdrawal(): void {
		$this->current_faq_product( 12, array() );
		$url  = home_url() . '/wp-content/uploads/2026/manual.pdf';
		$file = DocumentFiles::resolve( $url );
		self::assertNotNull( $file );
		$allowed = '1';
		WP_Mock::userFunction( 'attachment_url_to_postid' )->with( $url )->andReturn( 31 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 31, '_linker_document_public', true )->andReturnUsing(
			static function () use ( &$allowed ): string {
				return $allowed;
			}
		);
		foreach ( array( 'esc_html', 'esc_attr', 'esc_url' ) as $escape ) {
			WP_Mock::userFunction( $escape )->andReturnUsing( 'htmlspecialchars' );
		}
		$index = dirname( $file['path'] ) . '/pages.json';
		file_put_contents( $index, json_encode( array( 'pages' => array( $file['blob_sha256'] => 59 ) ), JSON_THROW_ON_ERROR ) );
		$access = new DocumentAccess( new DocumentPreview( $index ) );
		$webp   = 'RIFF fixture WEBP page ten';
		WP_Mock::userFunction( 'wp_cache_get' )->andReturn(
			array(
				'id'   => $file['blob_sha256'] . ':10',
				'webp' => $webp,
			)
		);
		$page = $access->response( $file, 'GET', '', '', false, $url, 'de-10' );
		self::assertSame( 200, $page['status'] );
		self::assertSame( 'text/html; charset=UTF-8', $page['headers']['Content-Type'] );
		self::assertSame( 'de', $page['headers']['Content-Language'] );
		self::assertSame( DocumentCache::PRIVATE_CONTROL, $page['headers']['Cache-Control'] );
		self::assertSame( 'noindex, follow, noarchive', $page['headers']['X-Robots-Tag'] );
		self::assertFalse( $page['cacheable'] );
		self::assertArrayNotHasKey( 'Accept-Ranges', $page['headers'] );
		self::assertArrayNotHasKey( 'ETag', $page['headers'] );
		$html = $page['body'] ?? '';
		self::assertStringContainsString( 'data-page="10"', $html );
		self::assertStringContainsString( 'data:image/webp;base64,UklGRiBmaXh0dXJlIFdFQlAgcGFnZSB0ZW4=', $html );
		self::assertStringContainsString( 'max="59"', $html );
		self::assertStringContainsString( 'Seite', $html );
		self::assertStringContainsString( $url . '?linker_preview=de-11#page=11', $html );
		self::assertStringContainsString( $url . '#page=10', $html );
		self::assertStringContainsString( 'href="' . $url . '" download', $html );
		$english = $access->response( $file, 'GET', '', '', false, $url, 'en-10' );
		self::assertSame( 'en', $english['headers']['Content-Language'] );
		self::assertStringContainsString( 'Open or print PDF', $english['body'] ?? '' );
		self::assertStringContainsString( '?linker_preview=en-9#page=9', $english['body'] ?? '' );
		$allowed = '0';
		$denied  = $access->response( $file, 'GET', '', '', false, $url, 'de-10' );
		self::assertSame( 410, $denied['status'] );
		self::assertArrayNotHasKey( 'body', $denied );
	}

	/** Range, digest, HEAD, invalid pages and replaced contents preserve native PDF behavior. */
	public function test_reader_never_substitutes_for_a_versioned_or_partial_download(): void {
		$this->current_faq_product( 12, array() );
		$url  = home_url() . '/wp-content/uploads/2026/manual.pdf';
		$file = DocumentFiles::resolve( $url );
		self::assertNotNull( $file );
		$index = dirname( $file['path'] ) . '/pages.json';
		file_put_contents( $index, json_encode( array( 'pages' => array( $file['blob_sha256'] => 59 ) ), JSON_THROW_ON_ERROR ) );
		$access = new DocumentAccess( new DocumentPreview( $index ) );
		foreach ( array( 'de-0', 'en-60', 'en-1000', '../2', 'fr-10', 'en-10#page=12' ) as $invalid ) {
			$response = $access->response( $file, 'GET', '', '', false, $url, $invalid );
			self::assertSame( 'application/pdf', $response['headers']['Content-Type'] );
			self::assertArrayNotHasKey( 'body', $response );
		}
		foreach ( array( 'GET', 'HEAD' ) as $method ) {
			$original = $access->response( $file, $method, '', '', true, $url );
			self::assertSame( 'application/pdf', $original['headers']['Content-Type'] );
			self::assertSame( filesize( $file['path'] ), $original['length'] );
		}
		$pinned = $access->response( $file, 'GET', '', $file['blob_sha256'], false, $url, 'en-10' );
		self::assertSame( 'application/pdf', $pinned['headers']['Content-Type'] );
		$range = $access->response( $file, 'GET', 'bytes=1-2', '', false, $url, 'en-10' );
		self::assertSame( 206, $range['status'] );
		self::assertSame( 'application/pdf', $range['headers']['Content-Type'] );
		self::assertSame( 2, $range['length'] );
		file_put_contents( $file['path'], "%PDF-1.4\nnew edition\n%%EOF" );
		$latest = DocumentFiles::resolve( $url );
		self::assertSame( 410, $access->response( $latest, 'GET', '', $file['blob_sha256'], false, $url, 'en-10' )['status'] );
		self::assertSame( 'application/pdf', $access->response( $latest, 'GET', '', '', false, $url, 'en-10' )['headers']['Content-Type'] );
	}

	/** A slot containing a different page must not authorize a stale fallback. */
	public function test_cache_miss_rechecks_woo_if_an_attachment_was_withdrawn_during_the_read(): void {
		$this->current_faq_product( 12, array() );
		$url  = home_url() . '/wp-content/uploads/2026/manual.pdf';
		$file = DocumentFiles::resolve( $url );
		self::assertNotNull( $file );
		$index = dirname( $file['path'] ) . '/pages.json';
		file_put_contents( $index, json_encode( array( 'pages' => array( $file['blob_sha256'] => 59 ) ), JSON_THROW_ON_ERROR ) );
		$access  = new DocumentAccess( new DocumentPreview( $index ) );
		$allowed = '1';
		WP_Mock::userFunction( 'attachment_url_to_postid' )->with( $url )->andReturn( 31 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 31, '_linker_document_public', true )->andReturnUsing(
			static function () use ( &$allowed ): string {
				return $allowed;
			}
		);
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( false )->byDefault();
		WP_Mock::userFunction( 'wp_cache_get' )->andReturnUsing(
			static function () use ( &$allowed, $file ): array {
				$allowed = '0';
				return array(
					'id'   => $file['blob_sha256'] . ':11',
					'webp' => 'wrong page',
				);
			}
		);
		$response = $access->response( $file, 'GET', '', '', false, $url, 'en-10' );
		self::assertSame( 410, $response['status'] );
		self::assertArrayNotHasKey( 'body', $response );
	}
}
