<?php
/**
 * Gallery, product illustrations and feature blocks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Storefront\GridThresholdPairs;
use Linker\Commerce\Storefront\ProductImageAlt;
use Linker\Commerce\Storefront\ProductView;
use WC_Product;

/** Gallery, product illustrations and feature blocks. */
final class ProductMedia {

	/**
	 * Use the current request's catalogue data.
	 *
	 * @param ActiveProduct $product Request-local published product view.
	 */
	public function __construct( private readonly ActiveProduct $product ) {}

	/**
	 * The gallery's image pair: the featured image and the first gallery
	 * image side by side, each opening the viewer.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_gallery_pair( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product = wc_get_product( (int) $view['id'] );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$ids  = Materials::gallery_ids( $product, Materials::acf( (int) $view['id'] ) );
		$html = '<div class="pdp-gallery-pair">';
		if ( array() === $ids ) {
			return $html . '<div class="pdp-gallery-main-wrap pdp-gallery-empty">'
				. '<p class="tv-empty-state">' . esc_html__( 'Product photography for this model is in preparation.', 'linker-commerce' ) . '</p>'
				. '</div></div>';
		}
		$main_alt = ProductImageAlt::main( (int) $view['id'], (string) $view['title'] );
		$html    .= '<button type="button" class="pdp-gallery-main-wrap" aria-label="' . esc_attr( sprintf( /* translators: %s: product name. */ __( 'Enlarge the product image: %s', 'linker-commerce' ), (string) $view['title'] ) ) . '" data-pdp-image data-pdp-main data-src="' . esc_url( self::image_url( $ids[0] ) ) . '" data-caption="' . esc_attr( self::image_note( (string) $view['intro'] ) ) . '">'
			. self::image_tag(
				$ids[0],
				'full',
				array(
					'class'         => 'pdp-gallery-main',
					'fetchpriority' => 'high',
					'loading'       => 'eager',
					'decoding'      => 'async',
					'alt'           => $main_alt,
					// The main picture is the largest image on a product page and
					// the box it fills is fixed by the gallery layout, so a
					// responsive candidate list is stated from the measured box
					// rather than suppressed. Measured on production at
					// 390/768/1024/1280/1440/1920 the box is 332, 689, 493, 627,
					// 667 and 663 CSS px wide; the picture is painted with
					// object-fit: contain, so the box is an upper bound of the
					// painted width for every product aspect ratio.
					'sizes'         => '(max-width: 768px) 100vw, (max-width: 1024px) 493px, (max-width: 1280px) 627px, 667px',
				)
			) . '</button>';
		if ( isset( $ids[1] ) ) {
			// This secondary image is hidden in the current gallery layout.
			// Defer its full file; the thumbnail remains available and selects
			// the full image when a visitor asks to see it.
			$html .= '<button type="button" class="pdp-gallery-secondary" data-pdp-image data-src="' . esc_url( self::image_url( $ids[1] ) ) . '" data-caption="' . esc_attr( self::image_note( (string) $view['intro'] ) ) . '" aria-label="' . esc_attr__( 'Product image 2', 'linker-commerce' ) . '">'
				. self::image_tag(
					$ids[1],
					'full',
					array(
						'alt'     => sprintf( /* translators: %s: product image description. */ __( '%s — alternate product view', 'linker-commerce' ), $main_alt ),
						'loading' => 'lazy',
					)
				) . '</button>';
		}
		return $html . '</div>';
	}

	/**
	 * Read the product's optional image note from its native short description.
	 *
	 * @param string $intro Localized product short description.
	 */
	private static function image_note( string $intro ): string {
		return 1 === preg_match( '/<p class="product-image-note">([^<]*)<\/p>/', $intro, $match )
			? html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * The gallery's thumbnail column: one button per image, the first pressed.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_gallery_thumbs( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product = wc_get_product( (int) $view['id'] );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$ids = Materials::gallery_ids( $product, Materials::acf( (int) $view['id'] ) );
		if ( \count( $ids ) < 2 ) {
			return '';
		}
		$base_alt = trim( (string) $view['title'] );
		if ( '' === $base_alt ) {
			$base_alt = get_the_title( (int) $view['id'] );
		}
		$html = '<div class="pdp-thumbs">';
		foreach ( $ids as $index => $id ) {
			// The live page renders the 300w candidate at `sizes="72px"`, i.e.
			// at density 300/72 — and that density is visible: the same file at
			// density 1 rasterises differently on this strip. Measured
			// 2026-10-11: with the full srcset the browser re-selects the
			// original file (naturalWidth 72, as live's own re-selection does),
			// so the tag offers exactly the candidate the live page renders —
			// same decoded bitmap as live, strip 0/48640 pixels.
			$medium     = wp_get_attachment_image_src( $id, 'medium' );
			$attributes = array(
				'class'    => 'attachment-medium size-medium',
				'alt'      => sprintf( /* translators: 1: product name, 2: view number. */ __( '%1$s — view %2$d', 'linker-commerce' ), $base_alt, $index + 1 ),
				'sizes'    => '72px',
				'decoding' => 'async',
				// On phones the controls are dots and the thumbnail images are hidden.
				'loading'  => 'lazy',
			);
			if ( \is_array( $medium ) ) {
				$attributes['srcset'] = $medium[0] . ' ' . (int) $medium[1] . 'w';
			}
			$html .= '<button type="button" data-pdp-thumb data-src="' . esc_url( self::image_url( $id ) ) . '" data-caption="' . esc_attr( self::image_note( (string) $view['intro'] ) ) . '"'
				. ' aria-label="' . esc_attr( sprintf( /* translators: %d: image number. */ __( 'Product image %d', 'linker-commerce' ), $index + 1 ) ) . '"'
				. ' aria-pressed="' . ( 0 === $index ? 'true' : 'false' ) . '" class="pdp-thumb">'
				. self::image_tag( $id, 'medium', $attributes ) . '</button>';
		}
		return $html . '</div>';
	}

	/**
	 * The description panel's introduction paragraphs.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_intro( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		if ( '' !== (string) $view['intro'] ) {
			return wp_kses_post( wpautop( (string) $view['intro'] ) ) . SeriesMatrix::intro( get_queried_object_id() );
		}
		if ( '' !== (string) $view['body'] ) {
			return wp_kses_post( wpautop( (string) $view['body'] ) ) . SeriesMatrix::intro( get_queried_object_id() );
		}
		return '<p class="tv-empty-state">' . esc_html__( 'Introduction in preparation. The specification below carries the values from the datasheet on file.', 'linker-commerce' ) . '</p>';
	}

	/** The current unit and its published grid-connection counterpart. */
	public function pdp_grid_threshold(): string {
		$view = $this->product->current_view();
		return GridThresholdPairs::render( (string) ( $view['sku'] ?? '' ), ProductLanguage::locale() );
	}

	/**
	 * The description panel's benefit cards, two at most.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_benefits( $atts = array() ): string {
		unset( $atts );
		$view  = $this->product->current_view();
		$items = array();
		foreach ( \is_array( $view['benefits'] ?? null ) ? $view['benefits'] : array() as $line ) {
			if ( '' !== $line ) {
				$items[] = '<li class="pdp-benefit">' . CatalogueLinks::icon( 'check' ) . '<div><p>' . esc_html( $line ) . '</p></div></li>';
			}
		}
		if ( array() === $items ) {
			return '';
		}
		return '<ul class="pdp-benefits">' . implode( '', $items ) . '</ul>';
	}

	/**
	 * The disclosure rows under the description panel: the product's feature
	 * cards as closed rows.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_disclosures( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$html = '';
		foreach ( \is_array( $view['features'] ) ? $view['features'] : array() as $feature ) {
			if ( '' === trim( (string) $feature['body'] ) || (int) ( $feature['image'] ?? 0 ) > 0 ) {
				continue;
			}
			$html .= '<details class="pdp-disclose"><summary>' . esc_html( (string) $feature['title'] ) . CatalogueLinks::icon( 'chevron' ) . '</summary>'
				. '<div class="pdp-disclose-body pdp-reading"><p>' . esc_html( (string) $feature['body'] ) . '</p></div></details>';
		}
		return $html;
	}

	/**
	 * The FAQ block's side panel: the product's gallery photo the accepted
	 * prototype carries there (prototype/pdp-redesign: docs/design/2026-10-15-pdp-prototype/index.html,
	 * variant A — `.faq-side` next to the accordion). The image is the last
	 * gallery picture not already shown as the featured image or a feature or
	 * scenario block image — for the prototype's own reference product
	 * GW60K-STS-G10 that is `…-product-20261007-02.png`, so the panel repeats
	 * no picture from the gallery or the blocks above it. A product whose
	 * gallery holds no eligible picture beyond the featured one gets no panel
	 * and the block stays one column.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_faq_side( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product = wc_get_product( (int) $view['id'] );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$ids = Materials::gallery_ids( $product, Materials::acf( (int) $view['id'] ) );
		if ( \count( $ids ) < 2 ) {
			return '';
		}
		$used = array( (int) $ids[0] );
		foreach ( \is_array( $view['features'] ?? null ) ? $view['features'] : array() as $feature ) {
			$feature_image = (int) ( $feature['image'] ?? 0 );
			if ( $feature_image > 0 ) {
				$used[] = $feature_image;
			}
		}
		foreach ( \is_array( $view['scenarios'] ?? null ) ? $view['scenarios'] : array() as $scenario ) {
			$scenario_image = (int) ( $scenario['image'] ?? 0 );
			if ( $scenario_image > 0 ) {
				$used[] = $scenario_image;
			}
		}
		$image_id = 0;
		foreach ( array_slice( $ids, 1 ) as $candidate ) {
			if ( ! in_array( (int) $candidate, $used, true ) ) {
				$image_id = (int) $candidate;
			}
		}
		if ( 0 === $image_id ) {
			return '';
		}
		$alt = trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );
		return '<div class="pdp-faq-side">' . self::image_tag(
			$image_id,
			'large',
			array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Shared Woo attachment descriptions have entries in the commerce catalog.
				'alt'     => '' !== $alt ? __( $alt, 'linker-commerce' ) : ProductImageAlt::main( (int) $view['id'], (string) $view['title'] ),
				'loading' => 'lazy',
			)
		) . '</div>';
	}

	/**
	 * The description's feature sections: the feature cards that carry an
	 * image, as the live page's `.pdp-feature` blocks (media beside the title
	 * and body). The cards without an image render as disclosure rows. The
	 * copy's kicker is the product's series (`ProductView::fields()`'s
	 * `series`; the prototype's band carries one, `.band-copy .kicker`), left
	 * out where the product states no series.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_features( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$series = (string) ( $view['series'] ?? '' );
		$html   = '';
		foreach ( \is_array( $view['features'] ) ? $view['features'] : array() as $feature ) {
			$image = (int) ( $feature['image'] ?? 0 );
			if ( $image <= 0 ) {
				continue;
			}
			$html .= '<section class="pdp-feature"><div class="pdp-feature-media">'
				. self::image_tag(
					$image,
					'large',
					array(
						'class'   => 'pdp-feature-image',
						'alt'     => (string) $feature['title'],
						'loading' => 'lazy',
					)
				)
				. '</div><div class="pdp-feature-copy">'
				. ( '' !== $series ? '<p class="pdp-kicker">' . esc_html( $series ) . '</p>' : '' )
				. '<h3 class="pdp-section-title">' . esc_html( (string) $feature['title'] ) . '</h3>'
				. '<div class="pdp-reading pdp-muted pdp-feature-body"><p>' . esc_html( (string) $feature['body'] ) . '</p></div></div></section>';
		}
		return $html;
	}

	/**
	 * An attachment image URL, '' when the id holds none.
	 *
	 * @param int $image_id The attachment.
	 */
	private static function image_url( int $image_id ): string {
		$url = wp_get_attachment_image_url( $image_id, 'full' );
		return \is_string( $url ) ? $url : '';
	}

	/**
	 * An image tag with the live renderer's attribute set: the attachment's
	 * width/height, src, the caller's attributes, then srcset and computed sizes
	 * only when the caller did not provide sizes. `srcset => null` suppresses
	 * the candidates and their sizes; an explicit caller sizes wins exactly once.
	 *
	 * @param int                        $image_id   The attachment.
	 * @param string                     $size       Registered size name.
	 * @param array<string, string|null> $attributes Extra attributes; `srcset => null`
	 *                                               suppresses the generated candidates.
	 */
	private static function image_tag( int $image_id, string $size, array $attributes ): string {
		$src    = wp_get_attachment_image_src( $image_id, $size );
		$srcset = wp_get_attachment_image_srcset( $image_id, $size );
		$sizes  = wp_get_attachment_image_sizes( $image_id, $size );
		if ( ! \is_array( $src ) ) {
			return '';
		}
		// A caller that names `srcset` replaces the generated candidates;
		// `null` suppresses the attribute entirely. The live main picture
		// carries no srcset, so the browser takes the full-size file (measured
		// 2026-10-12 at 390: live currentSrc = the 1000px original, t16's
		// generated candidates had it pick the 600×450).
		if ( \array_key_exists( 'srcset', $attributes ) ) {
			$srcset = $attributes['srcset'];
			unset( $attributes['srcset'] );
		}
		// WordPress's canonical attribute order (width, height, src, then the
		// rest, srcset last): measured 2026-10-11, the browser picks a
		// different srcset candidate when sizes/src sit in another order, so
		// the markup keeps the order the live page carries.
		$html = '<img';
		if ( ! isset( $attributes['width'] ) && (int) $src[1] > 0 ) {
			$html .= ' width="' . (int) $src[1] . '" height="' . (int) $src[2] . '"';
		}
		$html .= ' src="' . esc_url( (string) $src[0] ) . '"';
		foreach ( $attributes as $name => $value ) {
			if ( null === $value ) {
				continue;
			}
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		// An explicit srcset (the thumbnails carry the live page's candidate)
		// replaces the generated one; null left none to print. WordPress computes
		// sizes per size, but an explicit caller sizes wins and is never duplicated.
		// Omitting it makes the browser assume 100vw. That mismatch made the same
		// 350px-wide picture resolve to the 600w file on one host and the 1280w file
		// on another, whose ratios differ by 0.25px of painted height.
		if ( \is_string( $srcset ) && '' !== $srcset ) {
			$html .= ' srcset="' . esc_attr( $srcset ) . '"';
			if ( \is_string( $sizes ) && '' !== $sizes && ! \array_key_exists( 'sizes', $attributes ) ) {
				$html .= ' sizes="' . esc_attr( $sizes ) . '"';
			}
		}
		return $html . ' />';
	}
}
