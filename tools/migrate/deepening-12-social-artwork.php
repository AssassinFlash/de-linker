<?php
/**
 * Replace the two registered preview images, including their published thumbnail URLs.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Deepening12;

use RuntimeException;

// phpcs:disable WordPress.WP.AlternativeFunctions -- WP-CLI reads and atomically replaces the original media files on the local filesystem.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary images are stored in the private JSON recovery file.

/**
 * Read a registered local JPEG without silently accepting an unreadable file.
 *
 * @param string $path Absolute local file path.
 * @throws RuntimeException When the file cannot be read.
 */
function image_bytes( string $path ): string {
	$bytes = file_get_contents( $path );
	if ( false === $bytes ) {
		throw new RuntimeException( 'Cannot read ' . esc_html( $path ) );
	}
	return $bytes;
}

/**
 * Render an existing WordPress size from the new master, retaining its URL and pixel dimensions.
 *
 * @param string $master New 1200 × 630 image.
 * @param int    $width Width of the registered size.
 * @param int    $height Height of the registered size.
 * @throws RuntimeException When the native image editor cannot reproduce the dimensions.
 */
function render_size( string $master, int $width, int $height ): string {
	$image = wp_get_image_editor( $master );
	if ( is_wp_error( $image ) ) {
		throw new RuntimeException( esc_html( $image->get_error_message() ) );
	}
	$result = $image->resize( $width, $height, true );
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( esc_html( $result->get_error_message() ) );
	}
	$temp = wp_tempnam( 'linker-preview.jpg' );
	try {
		$saved = $image->save( $temp . '.jpg', 'image/jpeg' );
		if ( is_wp_error( $saved ) || $width !== $saved['width'] || $height !== $saved['height'] ) {
			throw new RuntimeException( 'Cannot render the registered preview size.' );
		}
		return image_bytes( $saved['path'] );
	} finally {
		wp_delete_file( $temp . '.jpg' );
		wp_delete_file( $temp );
	}
}

/**
 * Capture original bytes and prepare the exact replacements before publishing any changes.
 *
 * @return array<string,array<string,mixed>>
 * @throws RuntimeException When the registered images differ from the expected attachment bindings.
 */
function artwork_snapshot(): array {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$media = array();
	foreach ( array( 'default', 'blog' ) as $kind ) {
		$key      = 'linker_social_' . $kind . '_og_attachment_id';
		$id       = (int) get_option( $key );
		$relative = 'linker-social/og-linker-' . $kind . '-1200x630.jpg';
		if ( ! $id || get_post_meta( $id, '_wp_attached_file', true ) !== $relative ) {
			throw new RuntimeException( 'Unexpected media binding for ' . esc_html( $kind ) );
		}
		$metadata = wp_get_attachment_metadata( $id );
		if ( ! is_array( $metadata ) || ! isset( $metadata['sizes'] ) ) {
			throw new RuntimeException( 'Missing registered image sizes.' );
		}
		$files = array( basename( $relative ) => array( 1200, 630 ) );
		foreach ( $metadata['sizes'] as $size ) {
			$files[ $size['file'] ] = array( $size['width'], $size['height'] );
		}
		$master = WP_PLUGIN_DIR . '/linker-commerce/assets/social/cards/hubs/' . $kind . '-en.jpg';
		$after  = $metadata;
		$images = array();
		foreach ( $files as $name => list( $width, $height ) ) {
			$bytes           = basename( $relative ) === $name ? image_bytes( $master ) : render_size( $master, $width, $height );
			$old             = image_bytes( wp_get_upload_dir()['basedir'] . '/linker-social/' . $name );
			$images[ $name ] = array(
				'before' => base64_encode( $old ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'after'  => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			);
		}
		$after['filesize'] = strlen( base64_decode( $images[ basename( $relative ) ]['after'] ) );
		foreach ( $after['sizes'] as &$size ) {
			$size['filesize'] = strlen( base64_decode( $images[ $size['file'] ]['after'] ) );
		}
		unset( $size );
		$media[ $key ] = array(
			'id'     => $id,
			'file'   => $relative,
			'before' => $metadata,
			'after'  => $after,
			'images' => $images,
		);
	}
	return $media;
}

/**
 * Replace one media file by rename within its own directory, preserving its access mode.
 *
 * @param string $path Original pathname in the uploads directory.
 * @param string $bytes New image bytes.
 * @throws RuntimeException When the image cannot be installed.
 */
function replace_image( string $path, string $bytes ): void {
	$temp = tempnam( dirname( $path ), '.linker-preview-' );
	if ( false === $temp ) {
		throw new RuntimeException( 'Cannot stage a preview image.' );
	}
	try {
		if ( strlen( $bytes ) !== file_put_contents( $temp, $bytes ) || ! chmod( $temp, fileperms( $path ) & 0777 ) || ! rename( $temp, $path ) ) {
			throw new RuntimeException( 'Cannot install ' . esc_html( basename( $path ) ) );
		}
	} finally {
		if ( file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}
	}
}

/**
 * Replace the media files and their native image sizes, leaving every attachment reference valid.
 *
 * @param array<string,array<string,mixed>> $records Original and replacement media records indexed by option.
 * @param string                            $target Before or after state.
 * @param array<string,string>              $undo Exact originals for files replaced in the active transaction.
 * @throws RuntimeException When the attachment or a published image has been edited independently.
 */
function write_artwork( array $records, string $target, array &$undo ): int {
	$count = 0;
	$other = 'after' === $target ? 'before' : 'after';
	foreach ( $records as $option => $record ) {
		$id = $record['id'];
		if ( (int) get_option( $option ) !== $id || get_post_meta( $id, '_wp_attached_file', true ) !== $record['file'] ) {
			throw new RuntimeException( 'The social image attachment changed since the snapshot.' );
		}
		$directory = wp_get_upload_dir()['basedir'] . '/linker-social';
		foreach ( $record['images'] as $name => $pair ) {
			$path    = $directory . '/' . $name;
			$current = image_bytes( $path );
			$wanted  = base64_decode( $pair[ $target ] );
			if ( $current === $wanted ) {
				continue;
			}
			if ( base64_decode( $pair[ $other ] ) !== $current ) {
				throw new RuntimeException( 'Image changed since the snapshot: ' . esc_html( $name ) );
			}
			replace_image( $path, $wanted );
			$undo[ $path ] = $current;
			++$count;
		}
		$current = wp_get_attachment_metadata( $id );
		if ( $current !== $record[ $target ] ) {
			if ( $current !== $record[ $other ] || ! wp_update_attachment_metadata( $id, $record[ $target ] ) ) {
				throw new RuntimeException( 'Cannot update the registered preview sizes.' );
			}
		}
	}
	return $count;
}
