<?php
/**
 * Staff access to a paid landing inquiry's own upload.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Landing;

use Linker\Commerce\Landing\AttachmentReview;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;

/**
 * Staff can retrieve an upload only from its original inquiry.
 *
 * @covers \Linker\Commerce\Landing\AttachmentReview
 * @covers \Linker\Commerce\Landing\InquiryUpload
 */
final class AttachmentReviewTest extends TestCase {
	private const REF = 'DLK-LP-20261215-ABCD';

	/** A selection is not a drawing. Mail carries the review link, never a download grant. */
	public function test_staff_notice_separates_selection_and_file(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'admin_url', array( 'return' => static fn( string $path ): string => 'https://example.test/wp-admin/' . $path ) );
		WP_Mock::passthruFunction( 'sanitize_file_name' );
		WP_Mock::userFunction( 'size_format', array( 'return' => '2 KB' ) );
		$row       = array(
			'reference_code'     => self::REF,
			'attached_blueprint' => 'H2-10K-T3',
			'attachment_meta'    => '',
		);
		$selection = AttachmentReview::notice( $row );
		self::assertStringContainsString( 'Product selection', $selection );
		self::assertStringContainsString( 'H2-10K-T3', $selection );
		self::assertStringNotContainsString( 'linker-lp-attachment', $selection );
		$row['attachment_meta'] = '{"name":"roof.pdf","size":2048,"path":"/private/customer/file.bin"}';
		$notice                 = AttachmentReview::notice( $row );
		self::assertStringContainsString( 'roof.pdf', $notice );
		self::assertStringContainsString( '2 KB', $notice );
		self::assertStringContainsString( 'admin.php?page=linker-lp-attachment&ref=' . self::REF, $notice );
		self::assertStringNotContainsString( '/private', $notice );
		self::assertStringNotContainsString( '_wpnonce', $notice );
	}

	/** A staff-only reference cannot reveal the original row to other accounts. */
	public function test_non_staff_cannot_review_or_download(): void {
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_woocommerce' )->andReturn( false );
		WP_Mock::userFunction( 'wp_die' )->with( '', '', array( 'response' => 403 ) )->twice()->andThrow( new \RuntimeException( 'denied' ) );
		$review = new AttachmentReview();
		foreach ( array( 'render', 'download' ) as $action ) {
			try {
				$review->$action();
				self::fail( 'Expected refusal.' );
			} catch ( \RuntimeException $failure ) {
				self::assertSame( 'denied', $failure->getMessage() );
			}
		}
	}

	/** The document is resolved by the inquiry's stored ID. No client-supplied filename is used. */
	public function test_only_the_matching_uploaded_file_reaches_the_review(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_woocommerce' )->andReturn( true );
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::passthruFunction( 'sanitize_file_name' );
		WP_Mock::passthruFunction( 'admin_url' );
		WP_Mock::userFunction( 'size_format' )->andReturn( '6 B' );
		WP_Mock::userFunction( 'wp_nonce_field' )->once()->with( 'linker_lp_attachment_' . self::REF, '_wpnonce', false )->andReturn( '' );

		global $wpdb;
		$previous = $wpdb;
		$get      = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the test request.
		$base     = sys_get_temp_dir() . '/linker-lp-' . bin2hex( random_bytes( 6 ) );
		$dir      = $base . '/linker-lp-attachments/25';
		$path     = $dir . '/' . str_repeat( 'a', 32 ) . '.bin';
		$link     = $dir . '/' . str_repeat( 'b', 32 ) . '.bin';
		$bytes    = "a,b,c\n";
		$review   = new AttachmentReview( $base );
		try {
			mkdir( $dir, 0700, true );
			file_put_contents( $path, $bytes );
			symlink( $path, $link );
			$_GET         = array( 'ref' => self::REF );
			$row          = (object) array(
				'id'                 => '25',
				'reference_code'     => self::REF,
				'attached_blueprint' => 'H2-10K-T3',
				'attachment_meta'    => '',
			);
			$wpdb         = Mockery::mock( \wpdb::class );
			$wpdb->prefix = 'wp_';
			$wpdb->allows( 'prepare' )->with( Mockery::type( 'string' ), 'wp_linker_lp_inquiries', self::REF )->andReturn( 'by-reference' );
			$wpdb->allows( 'get_row' )->with( 'by-reference' )->andReturn( $row );

			$meta                 = array(
				'name' => 'roof.csv',
				'size' => strlen( $bytes ),
				'path' => $path,
			);
			$row->attachment_meta = json_encode( $meta );
			$html                 = $this->page( $review );
			self::assertStringContainsString( 'roof.csv', $html );
			self::assertStringContainsString( '6 B', $html );
			self::assertStringContainsString( self::REF, $html );
			self::assertStringContainsString( 'H2-10K-T3', $html );
			self::assertStringContainsString( 'data-lp-download', $html );
			self::assertStringNotContainsString( $base, $html );

			$row->id = '99';
			self::assertStringNotContainsString( 'data-lp-download', $this->page( $review ) );
			$row->id              = '25';
			$row->attachment_meta = json_encode( array( 'path' => $link ) + $meta );
			self::assertStringNotContainsString( 'data-lp-download', $this->page( $review ) );
			$row->attachment_meta = json_encode( array( 'size' => 8 ) + $meta );
			self::assertStringNotContainsString( 'data-lp-download', $this->page( $review ) );
			$row->attachment_meta = '';
			self::assertStringNotContainsString( 'data-lp-download', $this->page( $review ) );
		} finally {
			$_GET = $get;
			$wpdb = $previous;
			unlink( $link );
			unlink( $path );
			rmdir( $dir );
			rmdir( dirname( $dir ) );
			rmdir( $base );
		}
	}

	/**
	 * Capture the rendered staff review.
	 *
	 * @param AttachmentReview $review Staff attachment page.
	 */
	private function page( AttachmentReview $review ): string {
		ob_start();
		try {
			$review->render();
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}
}
