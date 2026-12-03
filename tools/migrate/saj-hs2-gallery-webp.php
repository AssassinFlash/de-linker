<?php
/**
 * Convert the existing shared HS2 gallery attachment while preserving its eight crops.
 *
 * Run with WP-CLI.
 *
 * wp eval-file saj-hs2-gallery-webp.php snapshot /private/recovery-dir
 * wp eval-file saj-hs2-gallery-webp.php apply /private/recovery-dir /private/our-gen-saj-hs2-panel-night.webp
 * wp eval-file saj-hs2-gallery-webp.php verify /private/recovery-dir
 * wp eval-file saj-hs2-gallery-webp.php restore /private/recovery-dir
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Hs2Gallery;

use Linker\Commerce\Mail\NativeTransaction;
use RuntimeException;

const ATTACHMENT = 2320;
const ORIGINAL   = '2026/07/our-gen-saj-hs2-panel-night.png';
const PRODUCTS   = array( 1182, 6836, 1183, 6835, 1184, 6834, 4109, 6626 );

/**
 * Read the three fields that determine the image's public URLs and MIME.
 *
 * @return array{file:string,mime:string,meta:array<string,mixed>}
 * @throws RuntimeException The attachment is missing its registered file or metadata.
 */
function state(): array {
	clean_post_cache( ATTACHMENT );
	$file = get_post_meta( ATTACHMENT, '_wp_attached_file', true );
	$mime = get_post_mime_type( ATTACHMENT );
	$meta = wp_get_attachment_metadata( ATTACHMENT );
	if ( ! is_string( $file ) || ! is_string( $mime ) || ! is_array( $meta ) ) {
		throw new RuntimeException( 'Attachment 2320 is missing its media registration.' );
	}
	return array(
		'file' => $file,
		'mime' => $mime,
		'meta' => $meta,
	);
}

/**
 * Verify the full image or one crop before advertising it through WordPress.
 *
 * @param string $file Local image.
 * @param string $mime Expected image MIME.
 * @param int    $width Original width in pixels.
 * @param int    $height Original height in pixels.
 * @throws RuntimeException The image does not match the original dimensions and expected MIME.
 */
function image_size( string $file, string $mime, int $width, int $height ): int {
	$image = is_file( $file ) ? wp_getimagesize( $file ) : false;
	$bytes = $image ? filesize( $file ) : false;
	if ( ! $bytes || $image[0] !== $width || $image[1] !== $height || $image['mime'] !== $mime ) {
		throw new RuntimeException( esc_html( 'Missing or incorrect image: ' . basename( $file ) ) );
	}
	return $bytes;
}

/**
 * Read a private snapshot or image on the local filesystem.
 *
 * @param string $file Source path.
 * @throws RuntimeException The complete local file could not be read.
 */
function local_bytes( string $file ): string {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Compare local media and recovery files, including the complete image bytes.
	$bytes = file_get_contents( $file );
	if ( false === $bytes ) {
		throw new RuntimeException( esc_html( 'Cannot read ' . basename( $file ) ) );
	}
	return $bytes;
}

/**
 * Publish a completed local image without exposing a partial response or replacing another file.
 *
 * @param string $from Source image.
 * @param string $to Final filesystem path.
 * @throws RuntimeException A conflicting file or filesystem error prevents publication.
 */
function copy_image( string $from, string $to ): void {
	if ( is_file( $to ) ) {
		if ( local_bytes( $to ) !== local_bytes( $from ) ) {
			throw new RuntimeException( esc_html( 'Image destination changed: ' . basename( $to ) ) );
		}
		return;
	}
	$tmp = $to . '.m3-tmp';
	// phpcs:ignore WordPress.WP.AlternativeFunctions -- Install the local file by same-directory rename with public-read mode.
	if ( ! copy( $from, $tmp ) || ! chmod( $tmp, 0644 ) || ! rename( $tmp, $to ) ) {
		throw new RuntimeException( esc_html( 'Cannot publish image: ' . basename( $to ) ) );
	}
}

/**
 * Publish the original and prepared DB states without exposing a partial recovery file.
 *
 * @param string              $json Private recovery manifest.
 * @param array<string,mixed> $snapshot Original attachment and its prepared target.
 * @throws RuntimeException The recovery data could not be published atomically.
 */
function save_snapshot( string $json, array $snapshot ): void {
	$body = wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
	$tmp  = $json . '.tmp';
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Publish the complete private manifest with a same-directory atomic rename.
		if ( false === $body || strlen( $body ) !== file_put_contents( $tmp, $body ) || ! rename( $tmp, $json ) ) {
			throw new RuntimeException( 'Cannot save the attachment recovery metadata.' );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * New metadata retains the original dimensions, crop names, and image metadata.
 *
 * @param array<string,mixed> $original Original attachment state.
 * @param string              $dir Upload directory containing the new files.
 * @return array{file:string,mime:string,meta:array<string,mixed>}
 * @throws RuntimeException The full image exceeds its transfer budget.
 */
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
	return array(
		'file' => $meta['file'],
		'mime' => 'image/webp',
		'meta' => $meta,
	);
}

/**
 * Switch the one attachment and verify the stored values inside the DB transaction.
 *
 * @param array<string,mixed> $before Expected current attachment state.
 * @param array<string,mixed> $after Destination state of the attachment.
 * @throws RuntimeException The attachment changed or could not be switched.
 */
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
			$post = wp_update_post(
				array(
					'ID'             => ATTACHMENT,
					'post_mime_type' => $after['mime'],
				),
				true
			);
			if ( is_wp_error( $post ) || state() !== $after ) {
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
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed's native post purge hook.
		do_action( 'litespeed_purge_post', $id );
	}
	foreach ( array( ORIGINAL, substr( ORIGINAL, 0, -4 ) . '.webp' ) as $file ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed's native individual URL purge hook.
		do_action( 'litespeed_purge_url', $base . $file );
	}
}

/**
 * Run with a recovery directory outside the current WordPress installation.
 *
 * @param string[] $args WP-CLI mode, recovery directory and optional WebP.
 * @return array<string,mixed> Local migration readback.
 * @throws RuntimeException An input, recovery step or readback failed.
 */
function run( array $args ): array {
	$mode     = $args[0] ?? '';
	$recovery = isset( $args[1] ) ? realpath( $args[1] ) : false;
	$webroot  = realpath( ABSPATH );
	if ( ! in_array( $mode, array( 'snapshot', 'apply', 'verify', 'restore' ), true ) || ! $recovery || ! is_dir( $recovery ) || false === $webroot || str_starts_with( $recovery . '/', trailingslashit( $webroot ) ) ) {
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
		save_snapshot(
			$json,
			array(
				'site'     => home_url(),
				'original' => $original,
			)
		);
	}
	if ( ! is_file( $json ) || 1279753 !== image_size( $backup, 'image/png', 1672, 941 ) ) {
		throw new RuntimeException( 'Take the original attachment snapshot first.' );
	}
	$snapshot = json_decode( local_bytes( $json ), true, 512, JSON_THROW_ON_ERROR );
	$original = $snapshot['original'];
	if ( home_url() !== $snapshot['site'] || ORIGINAL !== $original['file'] ) {
		throw new RuntimeException( 'The recovery snapshot belongs to another attachment or site.' );
	}
	if ( 'snapshot' === $mode ) {
		if ( state() !== $original || ! is_file( $png ) || local_bytes( $png ) !== local_bytes( $backup ) ) {
			throw new RuntimeException( 'Current attachment differs from its saved snapshot.' );
		}
		return array(
			'snapshot' => $json,
			'bytes'    => filesize( $png ),
		);
	}
	if ( 'restore' === $mode ) {
		$current = state();
		if ( $current !== $original && ( $snapshot['target'] ?? null ) !== $current ) {
			throw new RuntimeException( 'Attachment 2320 was edited since the snapshot.' );
		}
		copy_image( $backup, $png );
		switch_attachment( $current, $original );
		purge();
		return array(
			'restored' => wp_get_attachment_url( ATTACHMENT ),
			'bytes'    => filesize( $png ),
		);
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
					throw new RuntimeException( esc_html( 'Cannot convert the existing crop: ' . $size['file'] ) );
				}
			}
			image_size( $staged, 'image/webp', $size['width'], $size['height'] );
			copy_image( $staged, $dir . '/' . $name );
		}
		$target = webp_state( $original, $dir );
		if ( ! isset( $snapshot['target'] ) ) {
			if ( state() !== $original ) {
				throw new RuntimeException( 'Attachment 2320 was edited since the snapshot.' );
			}
			$snapshot['target'] = $target;
			save_snapshot( $json, $snapshot );
		} elseif ( $snapshot['target'] !== $target ) {
			throw new RuntimeException( 'Prepared WebP metadata differs from the saved target.' );
		}
		switch_attachment( $original, $target );
		if ( is_file( $png ) && ( local_bytes( $png ) !== local_bytes( $backup ) || ! wp_delete_file( $png ) ) ) {
			throw new RuntimeException( 'Could not retire the backed-up original PNG.' );
		}
		purge();
	}
	$after = webp_state( $original, $dir );
	$url   = wp_get_attachment_url( ATTACHMENT );
	if ( state() !== $after || is_file( $png ) || false === $url || ! str_ends_with( $url, $after['file'] ) ) {
		throw new RuntimeException( 'The live attachment or its old static path did not switch.' );
	}
	return array(
		'attachment' => ATTACHMENT,
		'file'       => $after['file'],
		'bytes'      => $after['meta']['filesize'],
		'sizes'      => array_keys( $after['meta']['sizes'] ),
		'products'   => PRODUCTS,
	);
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	$linker_commerce_receipt = wp_json_encode( run( $args ?? array() ), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
	if ( false === $linker_commerce_receipt ) {
		throw new RuntimeException( 'Cannot encode the attachment readback.' );
	}
	\WP_CLI::log( $linker_commerce_receipt );
}
