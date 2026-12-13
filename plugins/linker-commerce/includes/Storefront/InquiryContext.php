<?php
/**
 * Public object identity and localized prefill shared by quote and chat.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use WC_Product;
use WP_Post;
use WP_Post_Type;
use WP_Term;

/** Read the selected product or the public main query once for both actions. */
final class InquiryContext {
	/**
	 * Describe the selected product, or the public object from the main query.
	 *
	 * @param string          $surface Entry point used by the visitor.
	 * @param WC_Product|null $product Product shown on an archive card or single page.
	 * @return array{surface:string, product_id:int, sku:string, title:string, thumb_url:string, url:string}
	 */
	public static function for_surface( string $surface, ?WC_Product $product = null ): array {
		$object = null === $product ? get_queried_object() : null;
		if ( $object instanceof WP_Post_Type && 'product' === $object->name ) {
			$object = get_post( wc_get_page_id( 'shop' ) );
		}
		$public = $object instanceof WP_Post && 'publish' === $object->post_status && '' === $object->post_password;
		if ( null === $product && $public && 'product' === $object->post_type ) {
			$queried = wc_get_product( $object->ID );
			$product = $queried instanceof WC_Product ? $queried : null;
		}
		$title = '';
		$url   = '';
		$thumb = '';
		if ( null !== $product ) {
			$title    = $product->get_name();
			$url      = $product->get_permalink();
			$image_id = (int) $product->get_image_id();
			$thumb    = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '';
		} elseif ( $public && in_array( $object->post_type, array( 'page', 'post' ), true ) ) {
			$hub_title = 'page' === $object->post_type ? ComplianceContent::title_for_page( $object ) : '';
			$title     = '' !== $hub_title ? $hub_title : $object->post_title;
			$url       = (string) get_permalink( $object->ID );
		} elseif ( $object instanceof WP_Term && in_array( $object->taxonomy, get_object_taxonomies( 'product' ), true ) ) {
			$title = $object->name;
			$link  = get_term_link( $object );
			$url   = is_string( $link ) ? $link : '';
		}
		return array(
			'surface'    => $surface,
			'product_id' => $product ? $product->get_id() : 0,
			'sku'        => $product ? $product->get_sku() : '',
			'title'      => html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'thumb_url'  => $thumb,
			'url'        => $url,
		);
	}

	/**
	 * Localized chat prefill for the object the visitor is viewing.
	 *
	 * @param array<string,mixed> $context Public context.
	 */
	public static function message( array $context ): string {
		if ( '' !== $context['sku'] ) {
			/* translators: 1: product name, 2: item number. */
			return sprintf( __( 'Hello Linker team, I have a question about %1$s (Item %2$s).', 'linker-commerce' ), $context['title'], $context['sku'] );
		}
		if ( '' !== $context['title'] ) {
			/* translators: %s: page or product title. */
			return sprintf( __( 'Hello Linker team, I would like a project quote for %s.', 'linker-commerce' ), $context['title'] );
		}
		return self::greeting();
	}

	/** Localized, editable message shown by WhatsApp when the customer opens it. */
	public static function greeting(): string {
		return __( 'Hello Linker team, I would like to discuss a solar storage inquiry.', 'linker-commerce' );
	}
}
