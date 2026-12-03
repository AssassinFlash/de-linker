<?php
/**
 * Public page and product context for the project desk.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\ComplianceHubs;
use WC_Product;
use WP_Post;
use WP_Post_Type;
use WP_Term;

/** Quote and WhatsApp entries shared by the storefront templates. */
final class DirectInquiryLink {
	/**
	 * Describe the selected product, or the public object from the main query.
	 *
	 * @param string          $surface Entry point used by the visitor.
	 * @param WC_Product|null $product Product shown on an archive card or single page.
	 * @return array{surface:string, product_id:int, sku:string, title:string, thumb_url:string, url:string}
	 */
	public static function context( string $surface, ?WC_Product $product = null ): array {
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
			$title = $product->get_name();
			$url   = $product->get_permalink();
			$thumb = $product->get_image_id() ? (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
		} elseif ( $public && in_array( $object->post_type, array( 'page', 'post' ), true ) ) {
			$hub_title = 'page' === $object->post_type ? ComplianceHubs::title_for_page( $object ) : '';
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
	 * Escaped attribute for a button or progressively enhanced contact link.
	 *
	 * @param array<string,mixed> $context Public context.
	 */
	public static function attribute( array $context ): string {
		return ' data-linker-direct-inquiry="' . esc_attr( (string) wp_json_encode( $context ) ) . '"';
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
		return ContactChannels::message();
	}

	/**
	 * Native fallback link carrying modal context.
	 *
	 * @param string              $label Quote button text.
	 * @param array<string,mixed> $context Public context.
	 * @param string              $url Contact destination.
	 * @param string              $classes Classes for the calling surface.
	 */
	public static function quote( string $label, array $context, string $url, string $classes ): string {
		return '<a class="' . esc_attr( $classes ) . '" rel="nofollow" href="' . esc_url( $url ) . '"' . self::attribute( $context ) . '>' . esc_html( $label ) . '</a>';
	}

	/**
	 * Related quote and chat links with their native destinations.
	 *
	 * @param string              $label Quote button text.
	 * @param array<string,mixed> $context Public context.
	 * @param string              $url Native contact destination.
	 * @param string              $quote_class Additional quote button classes.
	 * @param string              $chat_label WhatsApp label.
	 */
	public static function actions( string $label, array $context, string $url, string $quote_class = '', string $chat_label = '' ): string {
		$chat_label = '' !== $chat_label ? $chat_label : __( 'Chat on WhatsApp ↗', 'linker-commerce' );
		return self::quote( $label, $context, $url, trim( 'lk-quote-pill ' . $quote_class ) )
			. ContactChannels::link( $chat_label, self::message( $context ), 'lk-wa-pill' );
	}

	/**
	 * A product row's in-place quote and compact chat actions.
	 *
	 * @param array<string,mixed> $context Selected Woo product.
	 */
	public static function compact_actions( array $context ): string {
		$quote = __( 'Quick quote', 'linker-commerce' );
		return '<button type="button" class="lk-quote-pill lk-quote-pill--sm" aria-haspopup="dialog" aria-label="' . esc_attr( $quote . ' · ' . $context['title'] ) . '"' . self::attribute( $context ) . '>' . esc_html( $quote ) . '</button>'
			. ContactChannels::link( 'WhatsApp · ' . $context['title'], self::message( $context ), 'lk-wa-pill lk-wa-icon', 'screen-reader-text' );
	}

	/**
	 * Engineering handoff for the current page or selected product.
	 *
	 * @param string          $surface Engineering entry point.
	 * @param WC_Product|null $product Selected product on a sizing handoff.
	 */
	public static function handoff( string $surface, ?WC_Product $product = null ): string {
		$label = match ( $surface ) {
			'compliance'    => __( 'Request Grid-Compliant Quote', 'linker-commerce' ),
			'compatibility' => __( 'Verify Pairing & Request Quote', 'linker-commerce' ),
			default         => __( 'Request project quote', 'linker-commerce' ),
		};
		$heading = 'product-sizing' === $surface
			? __( 'Need a verified inverter, battery & meter BOM for this model?', 'linker-commerce' )
			: __( 'Verify grid certificates & pairing before locking your project scope', 'linker-commerce' );
		$url     = null !== $product ? PageUrls::product_contact( $product ) : PageUrls::page( 'contact' );
		/* translators: 1: Germany desk telephone number, 2: direct WhatsApp telephone number. */
		$reply = sprintf( __( 'One-business-day engineering reply · Germany %1$s · WhatsApp %2$s', 'linker-commerce' ), ContactChannels::GERMANY_PHONE, ContactChannels::DIRECT_PHONE );
		return '<div class="lk-inquiry-handoff"><div class="lk-handoff-copy"><small>' . esc_html__( 'Project desk', 'linker-commerce' ) . '</small><h2>'
			. esc_html( $heading ) . '</h2><p>' . esc_html( $reply )
			. '</p></div><div class="lk-inquiry-actions">' . self::actions( $label, self::context( $surface, $product ), $url ) . '</div></div>';
	}
}
