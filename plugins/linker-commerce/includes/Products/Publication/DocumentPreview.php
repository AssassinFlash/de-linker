<?php
/**
 * A single page of an authorized original, with direct access to the entire PDF.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

use Linker\Commerce\Products\Publication;

/** Cache only raster data, never public permission, HTML, or the user's language. */
final class DocumentPreview {
	private const CACHE = 'linker_pdf_page_v1';
	private const INDEX = __DIR__ . '/../../../data/document-pages.json';

	/**
	 * Use the deployed page counts or a fixture.
	 *
	 * @param string $index Page counts from tools/faq/previews.py.
	 */
	public function __construct( private readonly string $index = self::INDEX ) {}

	/** Inline the list of large-file hints alongside the click handler. */
	public static function enqueue(): void {
		$script = __DIR__ . '/../../../assets/document-preview.js';
		if ( ! is_readable( self::INDEX ) || ! is_readable( $script ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Only local files shipped with the plugin.
		$index = json_decode( (string) file_get_contents( self::INDEX ), true );
		$hints = wp_json_encode( $index['paths'] ?? array() );
		wp_register_script( 'linker-document-preview', false, array(), substr( (string) md5_file( $script ), 0, 12 ), true );
		wp_add_inline_script( 'linker-document-preview', 'window.linkerPreviewPaths=' . $hints . ";\n" . file_get_contents( $script ) );
		wp_enqueue_script( 'linker-document-preview' );
		// phpcs:enable
	}

	/**
	 * Read a single page for this request.
	 *
	 * @param array<string,string> $file Original authorized by DocumentAccess.
	 * @param string               $request Requested language and one-based page.
	 * @return array{language:string,html:string}|false|null Null for native PDF fallback, false for a mid-render withdrawal.
	 */
	public function read( array $file, string $request ): array|false|null {
		if ( ! preg_match( '/\A(en|de)-([1-9][0-9]{0,2})\z/', $request, $match ) || ! is_readable( $this->index ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Small local metadata, never a caller-provided URL.
		$index    = json_decode( (string) file_get_contents( $this->index ), true );
		$total    = $index['pages'][ $file['blob_sha256'] ] ?? 0;
		$language = $match[1];
		$page     = (int) $match[2];
		if ( ! is_int( $total ) || $page > $total ) {
			return null;
		}
		$id = $file['blob_sha256'] . ':' . $page;
		// The 46 opening pages have distinct slots. Following a citation
		// cannot evict a cover. A changed manifest still needs the full ID.
		// 48 × 320 KiB + 36 × 256 KiB keeps the same 24 MiB payload limit.
		$first    = 1 === $page;
		$position = $first ? (int) array_search( $file['blob_sha256'], array_keys( $index['pages'] ), true ) : 0;
		$slot     = 'page-' . ( $first ? $position % 48 : 48 + crc32( $id ) % 36 );
		$cached   = wp_cache_get( $slot, self::CACHE );
		$rendered = ! is_array( $cached ) || ( $cached['id'] ?? '' ) !== $id;
		$webp     = $rendered ? $this->render( $file['path'], $page ) : ( $cached['webp'] ?? null );
		if ( $rendered ) {
			// A product save or file replacement during rasterization must
			// neither release this result nor populate a stale cache slot.
			$current = DocumentFiles::resolve( $file['url'] );
			if ( null === $current || $current['blob_sha256'] !== $file['blob_sha256'] || ! Publication::allows_document( $current ) ) {
				return false;
			}
		}
		if ( ! is_string( $webp ) || '' === $webp ) {
			return null;
		}
		if ( $rendered && strlen( $webp ) <= ( $first ? 327680 : 262144 ) ) {
			wp_cache_set( $slot, compact( 'id', 'webp' ), self::CACHE, $first ? WEEK_IN_SECONDS : DAY_IN_SECONDS );
		}
		$url = $file['url'];
		ob_start();
		include __DIR__ . '/../../../templates/document-preview.php';
		return array(
			'language' => $language,
			'html'     => (string) ob_get_clean(),
		);
	}

	/**
	 * Only known, size-checked PDF pages reach the renderer. If both workers
	 * are busy or this host has no shared cache, use the native PDF.
	 *
	 * @param string $path Real local file.
	 * @param int    $page Validated PDF page.
	 */
	private function render( string $path, int $page ): ?string {
		if ( ! class_exists( \Imagick::class ) || ! wp_using_ext_object_cache() ) {
			return null;
		}
		foreach ( array( 'render-1', 'render-2' ) as $worker ) {
			if ( ! wp_cache_add( $worker, true, self::CACHE, 20 ) ) {
				continue;
			}
			try {
				$image = new \Imagick();
				$image->setResolution( 132, 132 );
				$image->readImage( $path . '[' . ( $page - 1 ) . ']' );
				$image->setImageBackgroundColor( 'white' );
				$image->setImageAlphaChannel( \Imagick::ALPHACHANNEL_REMOVE );
				$image->stripImage();
				$image->setImageFormat( 'webp' );
				$image->setImageCompressionQuality( 84 );
				$webp = $image->getImageBlob();
				if ( strlen( $webp ) > 262144 ) {
					// Dense engineering line art can be much smaller losslessly.
					// Reuse the same full-resolution raster without a second PDF read.
					try {
						$image->setOption( 'webp:lossless', 'true' );
						$image->setImageCompressionQuality( 100 );
						$lossless = $image->getImageBlob();
						if ( '' !== $lossless && strlen( $lossless ) < strlen( $webp ) ) {
							return $lossless;
						}
					} catch ( \ImagickException $error ) {
						return $webp;
					}
				}
				return $webp;
			} catch ( \ImagickException $error ) {
				return null;
			} finally {
				wp_cache_delete( $worker, self::CACHE );
			}
		}
		return null;
	}
}
