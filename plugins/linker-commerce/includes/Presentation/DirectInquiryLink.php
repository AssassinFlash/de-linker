<?php
/**
 * Public page and product context for the project desk.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Storefront\InquiryContext;
use WC_Product;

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
		return InquiryContext::for_surface( $surface, $product );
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
		return InquiryContext::message( $context );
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
		$heading = 'product-sizing' === $surface && $product instanceof WC_Product && in_array( SelectionFacts::for_product( $product->get_id() )->device_class, array( 'inverters', 'battery-systems', 'home-storage' ), true )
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
