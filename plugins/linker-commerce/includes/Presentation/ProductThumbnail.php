<?php
/**
 * Native decorative Woo thumbnails for model links and comparison tables.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** Adjacent model names supply the accessible description. */
final class ProductThumbnail {

	/**
	 * Use the localized product's featured image, with an optional table frame.
	 *
	 * @param int    $id    Localized product ID.
	 * @param string $frame Class for the frame around an available image.
	 */
	public static function render( int $id, string $frame = '' ): string {
		$image = get_the_post_thumbnail(
			$id,
			'woocommerce_thumbnail',
			array(
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
		if ( '' === $image || '' === $frame ) {
			return $image;
		}
		return '<span class="' . esc_attr( $frame ) . '">' . $image . '</span>';
	}
}
