<?php
/**
 * Localized engineering schematics and hardware clips.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\AssetVersion;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;

/** Resolve the editorial media published for an individual model. */
final class PdpMultimodal {
	/**
	 * The selected edition of the product's media and captions.
	 *
	 * @param int $product_id Product in the requested language.
	 * @return array<string,string>|null
	 */
	public static function for_product( int $product_id ): ?array {
		if ( $product_id <= 0 ) {
			return null;
		}
		$lang = ProductLanguage::locale();
		$id   = 'de' === $lang ? Materials::source_product_id( $product_id ) : $product_id;

		static $models = null;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The editorial selections ship with their media.
		$models ??= json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pdp-multimodal-35.json' ), true, 512, JSON_THROW_ON_ERROR );
		if ( ! isset( $models[ $id ] ) ) {
			return null;
		}
		$model = $models[ $id ];
		$media = $model['multimodal'];
		$loop  = 'loops/' . $media['loop_dir'] . '/';
		return array(
			'kicker'       => $media[ 'section_kicker_' . $lang ],
			'title'        => $media[ 'section_title_' . $lang ],
			'card_url'     => self::asset( 'cards/' . $media[ 'card_' . $lang ] ),
			'card_title'   => $media[ 'card_title_' . $lang ],
			'card_caption' => $media[ 'card_caption_' . $lang ],
			'card_alt'     => $media[ 'card_alt_' . $lang ],
			'zoom_hint'    => $model[ 'zoom_hint_' . $lang ],
			'webm_url'     => self::asset( $loop . 'loop.webm' ),
			'mp4_url'      => self::asset( $loop . 'loop.mp4' ),
			'poster_url'   => self::asset( $loop . 'poster.webp' ),
			'loop_badge'   => $media[ 'loop_badge_' . $lang ],
			'loop_title'   => $media[ 'loop_title_' . $lang ],
			'loop_caption' => $media[ 'loop_caption_' . $lang ],
		);
	}

	/**
	 * Version the URL with the media content.
	 *
	 * @param string $path File within the multimodal asset directory.
	 */
	private static function asset( string $path ): string {
		$root = dirname( __DIR__, 2 );
		$file = 'assets/pdp-multimodal/' . $path;
		$url  = plugins_url( $file, $root . '/linker-commerce.php' );
		$ver  = AssetVersion::of( $root . '/' . $file );
		return '' !== $ver ? add_query_arg( 'ver', $ver, $url ) : $url;
	}
}
