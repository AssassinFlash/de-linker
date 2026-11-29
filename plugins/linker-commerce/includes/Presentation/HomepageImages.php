<?php
/**
 * Responsive image attributes for the authored English and German homepages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** Update the homepage hero and cards using their published WebP sizes. */
final class HomepageImages {
	private const CARD_SIZE = '(max-width: 600px) calc(100vw - 36px), (max-width: 768px) 45vw, 380px';

	private const SIZES = array(
		'linker-linking-value-serving-you'               => '(max-width: 600px) 384px, 100vw',
		'linker-commercial-storage-for-contractors-1'    => '(max-width: 600px) calc(100vw - 36px), (max-width: 768px) 92vw, (max-width: 1024px) 55vw, 720px',
		'linker-source-solar-and-storage-in-one-place-1' => '(max-width: 600px) 260px, (max-width: 768px) 60vw, (max-width: 1024px) 45vw, 460px',
		'linker-installers-buy-through-linker'           => self::CARD_SIZE,
		'linker-contractors-buy-through-linker'          => self::CARD_SIZE,
		'linker-grid-projects-buy-through-linker'        => self::CARD_SIZE,
	);

	/** Width => height for each variant. The last width uses the original file. */
	private const CANDIDATES = array(
		'linker-linking-value-serving-you'        => array(
			600  => 450,
			768  => 576,
			1024 => 0,
		),
		'linker-installers-buy-through-linker'    => array(
			600  => 398,
			768  => 510,
			1024 => 680,
			1536 => 1020,
			2048 => 0,
		),
		'linker-contractors-buy-through-linker'   => array(
			600  => 400,
			768  => 512,
			1024 => 683,
			1536 => 1024,
			2400 => 0,
		),
		'linker-grid-projects-buy-through-linker' => array(
			600  => 398,
			768  => 510,
			1024 => 680,
			1536 => 1020,
			2048 => 0,
		),
	);

	/**
	 * Apply the responsive settings to the existing homepage markup.
	 *
	 * @param string $content Stored homepage content.
	 */
	public static function responsive_content( string $content ): string {
		$images = new \WP_HTML_Tag_Processor( $content );
		while ( $images->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			$src  = (string) $images->get_attribute( 'src' );
			$name = basename( $src, '.webp' );
			if ( ! isset( self::SIZES[ $name ] ) ) {
				continue;
			}
			$attributes = array( 'sizes' => self::SIZES[ $name ] );
			if ( isset( self::CANDIDATES[ $name ] ) ) {
				$srcset = array();
				foreach ( self::CANDIDATES[ $name ] as $width => $height ) {
					$file     = $height ? substr( $src, 0, -5 ) . "-{$width}x{$height}.webp" : $src;
					$srcset[] = $file . " {$width}w";
				}
				$attributes['srcset'] = implode( ', ', $srcset );
			}
			if ( self::CARD_SIZE === $attributes['sizes'] ) {
				$attributes['loading'] = 'lazy';
			}
			foreach ( $attributes as $key => $value ) {
				if ( $images->get_attribute( $key ) !== $value ) {
					$images->set_attribute( $key, $value );
				}
			}
		}
		return $images->get_updated_html();
	}
}
