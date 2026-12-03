<?php
/**
 * Publication cache policy for full, partial and withdrawn document URLs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products\Publication;

use Linker\Commerce\Products\EngineeringData;
use Linker\Commerce\Products\Publication\DocumentAccess;
use Linker\Commerce\Products\Publication\DocumentCache;
use Linker\Commerce\Products\Publication\DocumentFiles;
use Linker\Commerce\Tests\Support\CurrentFaqProduct;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Original PDF URLs and byte ranges follow current native permissions.
 *
 * @covers \Linker\Commerce\Products\Publication\DocumentAccess
 */
final class DocumentAccessCacheTest extends TestCase {
	use CurrentFaqProduct;

	/** Release this test's generated upload directory. */
	public function tearDown(): void {
		$this->remove_managed_documents();
		parent::tearDown();
	}

	/** Only document HEAD and Range requests bypass the cached full GET. */
	public function test_method_block_precedes_cache_lookup_and_preserves_other_rules(): void {
		$original = "RewriteEngine On\nRewriteRule ^wp-content/uploads/(.+\\.pdf)$ index.php?linker_public_document=\$1 [END,NC,QSA]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteRule . /index.php [L]\n";
		$updated  = DocumentCache::request_rules( $original );
		self::assertLessThan( strpos( $updated, 'linker_public_document=' ), strpos( $updated, 'Cache-Control:no-cache' ) );
		self::assertStringContainsString( 'CacheMaxFileSize 67108864', $updated );
		self::assertSame( $original, preg_replace( '~<IfModule LiteSpeed>.*?</IfModule>\n~s', '', $updated ) );
		self::assertStringContainsString( "RewriteCond %{REQUEST_METHOD} ^HEAD$ [OR]\nRewriteCond %{HTTP:Range} !^$", $updated );
		if ( 1 !== preg_match( '/^RewriteRule (.+) - \[E=Cache-Control:no-cache,NC\]$/m', $updated, $rule ) ) {
			self::fail( 'Missing document method rule.' );
		}
		foreach ( array( 'wp-content/uploads/2026/manual.pdf', 'downloads/engineering-toolkit/workbook.csv', 'downloads/engineering-toolkit/guide.pdf' ) as $path ) {
			self::assertMatchesRegularExpression( '~' . $rule[1] . '~i', $path );
		}
		foreach ( array( 'wp-content/uploads/2026/photo.webp', 'downloads/engineering-toolkit/', 'wp-content/report/test.pdf', 'faq-download/' ) as $path ) {
			self::assertDoesNotMatchRegularExpression( '~' . $rule[1] . '~i', $path );
		}
	}

	/** Published metadata and validators describe the bytes behind this URL. */
	public function test_full_file_is_cacheable_and_partial_or_pinned_results_are_not(): void {
		$this->current_faq_product( 12, array() );
		$url  = home_url() . '/wp-content/uploads/2026/manual.pdf';
		$file = DocumentFiles::resolve( $url );
		self::assertNotNull( $file );
		WP_Mock::userFunction( 'attachment_url_to_postid' )->with( $url )->andReturn( 31 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 31, '_linker_document_public', true )->andReturn( '1' );
		$this->current_faq_meta[ EngineeringData::DOCUMENTS_META_KEY ][0]['lang'] = 'DE/EN';
		$access = new DocumentAccess();
		$full   = $access->response( $file, 'GET' );
		self::assertTrue( $full['cacheable'] );
		self::assertSame( 200, $full['status'] );
		self::assertEqualsCanonicalizing( array( 'LK.pdf', 'LK.prod.12', 'LK.att.31', 'LK.pdf.' . substr( hash( 'sha256', '2026/manual.pdf' ), 0, 12 ) ), $full['tags'] );
		self::assertSame( 'en, de-DE', $full['headers']['Content-Language'] );
		self::assertSame( '"' . substr( $file['blob_sha256'], 0, 16 ) . '"', $full['headers']['ETag'] );
		self::assertSame( gmdate( 'D, d M Y H:i:s', (int) filemtime( $file['path'] ) ) . ' GMT', $full['headers']['Last-Modified'] );
		self::assertSame( 'public, max-age=86400, stale-while-revalidate=3600', $full['headers']['Cache-Control'] );
		$head = $access->response( $file, 'HEAD' );
		self::assertFalse( $head['cacheable'] );
		self::assertSame( $full['headers'], $head['headers'] );
		foreach ( array( $access->response( $file, 'GET', '', $file['blob_sha256'] ), $access->response( $file, 'GET', '', '', false ) ) as $pinned ) {
			self::assertSame( 200, $pinned['status'] );
			self::assertFalse( $pinned['cacheable'] );
			self::assertSame( array(), $pinned['tags'] );
			self::assertSame( 'no-store, private, max-age=0', $pinned['headers']['Cache-Control'] );
		}
		$partial = $access->response( $file, 'GET', 'bytes=3-8' );
		self::assertSame( 206, $partial['status'] );
		self::assertFalse( $partial['cacheable'] );
		self::assertSame( 3, $partial['start'] );
		self::assertSame( 6, $partial['length'] );
	}

	/** Only a published, unversioned original URL may redirect to its on-disk spelling. */
	public function test_filename_case_redirect_rechecks_current_publication(): void {
		$this->current_faq_product( 12, array() );
		$url     = home_url() . '/wp-content/uploads/2026/manual.pdf';
		$variant = home_url() . '/wp-content/uploads/2026/Manual.PDF';
		$file    = DocumentFiles::resolve( $variant );
		$public  = '1';
		WP_Mock::userFunction( 'attachment_url_to_postid' )->with( $url )->andReturn( 31 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 31, '_linker_document_public', true )->andReturnUsing(
			static function () use ( &$public ): string {
				return $public;
			}
		);
		$access = new DocumentAccess();
		foreach ( array( 'GET', 'HEAD' ) as $method ) {
			$redirect = $access->response( $file, $method, '', '', true, $variant );
			self::assertSame( 301, $redirect['status'] );
			self::assertSame( $url, $redirect['headers']['Location'] );
			self::assertSame( 0, $redirect['length'] );
			self::assertFalse( $redirect['cacheable'] );
			self::assertSame( 200, $access->response( DocumentFiles::resolve( $url ), $method )['status'] );
		}
		self::assertSame( 410, $access->response( $file, 'GET', '', str_repeat( '0', 64 ), false, $variant )['status'] );
		$public = '0';
		$denied = $access->response( $file, 'HEAD', '', '', true, $variant );
		self::assertSame( 410, $denied['status'] );
		self::assertArrayNotHasKey( 'Location', $denied['headers'] );
	}

	/** Native release metadata, not an earlier successful response, decides the next result. */
	public function test_withdrawal_blocks_alias_and_primary_and_does_not_publish_denial(): void {
		$this->current_faq_product( 12, array() );
		$url       = home_url() . '/wp-content/uploads/2026/manual.pdf';
		$alias_url = home_url() . '/wp-content/uploads/2026/manual-alias.pdf';
		$file      = DocumentFiles::resolve( $url );
		self::assertNotNull( $file );
		copy( $file['path'], dirname( $file['path'] ) . '/manual-alias.pdf' );
		$alias = DocumentFiles::resolve( $alias_url );
		self::assertNotNull( $alias );
		$this->current_faq_meta[ EngineeringData::DOCUMENTS_META_KEY ][0]['aliases'] = array( $alias_url );
		$visible = '1';
		WP_Mock::userFunction( 'attachment_url_to_postid' )->with( $url )->andReturn( 51 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 51, '_linker_document_public', true )->andReturnUsing(
			static function () use ( &$visible ): string {
				return $visible;
			}
		);
		$access = new DocumentAccess();
		self::assertContains( 'LK.att.51', $access->response( $alias, 'GET' )['tags'] );
		$visible = '0';
		foreach ( array( $file, $alias ) as $requested ) {
			$denied = $access->response( $requested, 'GET' );
			self::assertSame( 410, $denied['status'] );
			self::assertSame( 'no-store, private, max-age=0', $denied['headers']['Cache-Control'] );
			self::assertSame( 'noindex, nofollow', $denied['headers']['X-Robots-Tag'] );
			self::assertFalse( $denied['cacheable'] );
			self::assertSame( array(), $denied['tags'] );
		}
	}
}
