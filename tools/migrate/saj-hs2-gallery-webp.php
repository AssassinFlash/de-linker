<?php
/**
 * Convert the existing shared HS2 gallery attachment while preserving its eight crops.
 *
 * wp eval-file saj-hs2-gallery-webp.php snapshot /private/recovery-dir
 * wp eval-file saj-hs2-gallery-webp.php apply /private/recovery-dir /private/our-gen-saj-hs2-panel-night.webp
 * wp eval-file saj-hs2-gallery-webp.php verify /private/recovery-dir
 * wp eval-file saj-hs2-gallery-webp.php restore /private/recovery-dir
 *
 * @package Linker\Migrate
 */

namespace Linker\Migrate\Hs2Gallery;

use Linker\Commerce\Mail\NativeTransaction;
use RuntimeException;

const ATTACHMENT = 2320;
const ORIGINAL   = '2026/07/our-gen-saj-hs2-panel-night.png';
const PRODUCTS   = array( 1182, 6836, 1183, 6835, 1184, 6834, 4109, 6626 );

/** Read only the three fields that determine the image's public URLs and MIME. */
function state(): array {
	clean_post_cache( ATTACHMENT );
	return array(
		'file' => get_post_meta( ATTACHMENT, '_wp_attached_file', true ),
		'mime' => get_post_mime_type( ATTACHMENT ),
		'meta' => wp_get_attachment_metadata( ATTACHMENT ),
	);
}

/** Verify the full image or one crop before advertising it through WordPress. */
function image_size( string $file, string $mime, int $width, int $height ): int {
	$image = is_file( $file ) ? wp_getimagesize( $file ) : false;
	$bytes = $image ? filesize( $file ) : false;
	if ( ! $bytes || $image[0] !== $width || $image[1] !== $height || $image['mime'] !== $mime ) {
		throw new RuntimeException( 'Missing or incorrect image: ' . basename( $file ) );
	}
	return $bytes;
}

/** Publish a completed local image without exposing a partial response or replacing another file. */
function copy_image( string $from, string $to ): void {
	if ( is_file( $to ) ) {
		if ( file_get_contents( $to ) !== file_get_contents( $from ) ) {
			throw new RuntimeException( 'Image destination changed: ' . basename( $to ) );
		}
		return;
	}
	$tmp = $to . '.m3-tmp';
	if ( ! copy( $from, $tmp ) || ! chmod( $tmp, 0644 ) || ! rename( $tmp, $to ) ) {
		throw new RuntimeException( 'Cannot publish image: ' . basename( $to ) );
	}
}

/** New metadata retains the original dimensions, crop names, and image metadata. */
function webp_state( array $original, string $dir ): array {
	$meta             = $original['meta'];
	$meta['file']     = substr( ORIGINAL, 0, -4 ) . '.webp';
	$meta['filesize'] = image_size( $dir . '/' . basename( $meta['file'] ), 'image/webp', $meta['width'], $meta['height'] );
	if ( $meta['filesize'] >= 180000 ) {
		throw new RuntimeException( 'Full WebP exceeds the HS2 transfer budget.' );
	}
	foreach ( $meta['sizes'] as &$size ) {
		$size['file']      = substr( $size['file'], 0, -4 ) . '.webp';
		$size['mime-type'] = 'image/webp';
		$size['filesize']  = image_size( $dir . '/' . $size['file'], 'image/webp', $size['width'], $size['height'] );
	}
	unset( $size );
	return array( 'file' => $meta['file'], 'mime' => 'image/webp', 'meta' => $meta );
}

/** Switch the one attachment and verify the stored values inside the DB transaction. */
function switch_attachment( array $before, array $after ): void {
	NativeTransaction::run(
		static function () use ( $before, $after ): void {
			$current = state();
			if ( $after === $current ) {
				return;
			}
			if ( $before !== $current ) {
				throw new RuntimeException( 'Attachment 2320 was edited since the snapshot.' );
			}
			update_attached_file( ATTACHMENT, $after['file'] );
			wp_update_attachment_metadata( ATTACHMENT, $after['meta'] );
			$post = wp_update_post( array( 'ID' => ATTACHMENT, 'post_mime_type' => $after['mime'] ), true );
			if ( is_wp_error( $post ) || $after !== state() ) {
				throw new RuntimeException( 'Attachment 2320 readback failed.' );
			}
		}
	);
}

/** Invalidate the actual attachment, all eight bilingual PDPs and both public full-size paths. */
function purge(): void {
	$base = trailingslashit( wp_get_upload_dir()['baseurl'] );
	foreach ( PRODUCTS as $id ) {
		clean_post_cache( $id );
		wc_delete_product_transients( $id );
		do_action( 'litespeed_purge_post', $id );
	}
	foreach ( array( ORIGINAL, substr( ORIGINAL, 0, -4 ) . '.webp' ) as $file ) {
		do_action( 'litespeed_purge_url', $base . $file );
	}
}

/** Run with a recovery directory outside the current WordPress installation. */
function run( array $args ): array {
	$mode     = $args[0] ?? '';
	$recovery = isset( $args[1] ) ? realpath( $args[1] ) : false;
	if ( ! in_array( $mode, array( 'snapshot', 'apply', 'verify', 'restore' ), true ) || ! $recovery || ! is_dir( $recovery ) || str_starts_with( $recovery . '/', trailingslashit( realpath( ABSPATH ) ) ) ) {
		throw new RuntimeException( 'Choose snapshot/apply/verify/restore and an existing private directory outside WordPress.' );
	}
	$png    = trailingslashit( wp_get_upload_dir()['basedir'] ) . ORIGINAL;
	$dir    = dirname( $png );
	$backup = $recovery . '/' . basename( $png );
	$json   = $recovery . '/attachment-2320.json';
	if ( 'snapshot' === $mode && ! is_file( $json ) ) {
		$original = state();
		if ( 'attachment' !== get_post_type( ATTACHMENT ) || ORIGINAL !== $original['file'] || 'image/png' !== $original['mime'] || ORIGINAL !== ( $original['meta']['file'] ?? '' ) || 1279753 !== image_size( $png, 'image/png', 1672, 941 ) ) {
			throw new RuntimeException( 'The current asset is not the reviewed HS2 PNG.' );
		}
		$names = array( basename( $png ) );
		foreach ( $original['meta']['sizes'] as $size ) {
			$name = $size['file'];
			if ( basename( $name ) !== $name || ! str_starts_with( $name, basename( $png, '.png' ) . '-' ) || ! str_ends_with( $name, '.png' ) ) {
				throw new RuntimeException( 'Unexpected source crop name.' );
			}
			image_size( $dir . '/' . $name, 'image/png', $size['width'], $size['height'] );
			$names[] = $name;
		}
		foreach ( $names as $name ) {
			if ( file_exists( $dir . '/' . substr( $name, 0, -4 ) . '.webp' ) ) {
				throw new RuntimeException( 'A target WebP already exists before migration.' );
			}
		}
		copy_image( $png, $backup );
		$body = wp_json_encode( array( 'site' => home_url(), 'original' => $original ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
		if ( false === file_put_contents( $json . '.tmp', $body ) || ! rename( $json . '.tmp', $json ) ) {
			throw new RuntimeException( 'Cannot save the attachment recovery metadata.' );
		}
	}
	if ( ! is_file( $json ) || 1279753 !== image_size( $backup, 'image/png', 1672, 941 ) ) {
		throw new RuntimeException( 'Take the original attachment snapshot first.' );
	}
	$snapshot = json_decode( file_get_contents( $json ), true, 512, JSON_THROW_ON_ERROR );
	$original = $snapshot['original'];
	if ( home_url() !== $snapshot['site'] || ORIGINAL !== $original['file'] ) {
		throw new RuntimeException( 'The recovery snapshot belongs to another attachment or site.' );
	}
	if ( 'snapshot' === $mode ) {
		if ( $original !== state() || ! is_file( $png ) || file_get_contents( $png ) !== file_get_contents( $backup ) ) {
			throw new RuntimeException( 'Current attachment differs from its saved snapshot.' );
		}
		return array( 'snapshot' => $json, 'bytes' => filesize( $png ) );
	}
	if ( 'restore' === $mode ) {
		copy_image( $backup, $png );
		if ( $original !== state() ) {
			switch_attachment( webp_state( $original, $dir ), $original );
		}
		purge();
		return array( 'restored' => wp_get_attachment_url( ATTACHMENT ), 'bytes' => filesize( $png ) );
	}
	if ( 'apply' === $mode ) {
		$asset = $args[2] ?? '';
		if ( image_size( $asset, 'image/webp', 1672, 941 ) >= 180000 ) {
			throw new RuntimeException( 'The supplied WebP exceeds the HS2 transfer budget.' );
		}
		copy_image( $asset, substr( $png, 0, -4 ) . '.webp' );
		foreach ( $original['meta']['sizes'] as $size ) {
			// Transcode each actual WP crop. Today's Woo settings would change the historical 300×300 crop.
			$name   = substr( $size['file'], 0, -4 ) . '.webp';
			$staged = $recovery . '/' . $name;
			if ( ! is_file( $staged ) ) {
				$editor = wp_get_image_editor( $dir . '/' . $size['file'] );
				if ( is_wp_error( $editor ) || is_wp_error( $editor->set_quality( 95 ) ) || is_wp_error( $editor->save( $staged, 'image/webp' ) ) ) {
					throw new RuntimeException( 'Cannot convert the existing crop: ' . $size['file'] );
				}
			}
			image_size( $staged, 'image/webp', $size['width'], $size['height'] );
			copy_image( $staged, $dir . '/' . $name );
		}
		switch_attachment( $original, webp_state( $original, $dir ) );
		if ( is_file( $png ) && ( file_get_contents( $png ) !== file_get_contents( $backup ) || ! unlink( $png ) ) ) {
			throw new RuntimeException( 'Could not retire the backed-up original PNG.' );
		}
		purge();
	}
	$after = webp_state( $original, $dir );
	if ( state() !== $after || is_file( $png ) || ! str_ends_with( wp_get_attachment_url( ATTACHMENT ), $after['file'] ) ) {
		throw new RuntimeException( 'The live attachment or its old static path did not switch.' );
	}
	return array( 'attachment' => ATTACHMENT, 'file' => $after['file'], 'bytes' => $after['meta']['filesize'], 'sizes' => array_keys( $after['meta']['sizes'] ), 'products' => PRODUCTS );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::line( wp_json_encode( run( $args ), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) );
}
