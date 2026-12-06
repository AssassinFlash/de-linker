<?php
/**
 * Native Woo thumbnails for model links and comparison tables.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** Product thumbnails labeled with the displayed model or localized product title. */
final class ProductThumbnail {

	/**
	 * Use the localized product's featured image, with an optional table frame.
	 *
	 * @param int    $id    Localized product ID.
	 * @param string $frame Class for the frame around an available image.
	 * @param string $alt   Displayed model or product name.
	 */
	public static function render( int $id, string $frame = '', string $alt = '' ): string {
		$label = trim( wp_strip_all_tags( $alt ) );
		if ( '' === $label ) {
			$label = trim( wp_strip_all_tags( (string) get_the_title( $id ) ) );
		}
		$image = get_the_post_thumbnail(
			$id,
			'woocommerce_thumbnail',
			array(
				'alt'      => $label,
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
