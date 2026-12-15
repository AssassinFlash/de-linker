<?php
/**
 * Product context for the public account forms and their language switch.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Contact\SelectionContext;

/** Only a visible catalogue item can be a return destination. */
final class ProductReturn {

	/** Read the requested product without accepting a competing receipt. */
	public static function requested(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation. The product is checked before use.
		if ( isset( $_GET['linker_inquiry'] ) || isset( $_GET['linker_quotation'] ) || ! isset( $_GET['redirect_to'] ) || ! is_string( $_GET['redirect_to'] ) ) {
			return '';
		}
		return esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
	}

	/**
	 * Keep a product across account forms without copying other query fields.
	 *
	 * @param string $language Target language when switching.
	 * @return array{redirect_to?:string}
	 */
	public static function query( string $language = '' ): array {
		$requested = self::requested();
		$product   = '' !== $requested ? self::validated( $requested, $language ) : '';
		return '' !== $product ? array( 'redirect_to' => rawurlencode( $product ) ) : array();
	}

	/**
	 * A price sign-in points to the actual public product in the chosen language.
	 *
	 * @param string $target Canonical product permalink on this site.
	 * @param string $language Optional requested language.
	 */
	public static function validated( string $target, string $language = '' ): string {
		$source = SelectionContext::normalize( array( 'source' => $target ) );
		if ( 'product' !== ( $source['type'] ?? '' ) || $source['source'] !== $target ) {
			return '';
		}
		$product = wc_get_product( (int) $source['id'] );
		if ( ! $product || ! $product->is_visible() ) {
			return '';
		}
		if ( '' === $language ) {
			return $target;
		}
		$twins = pll_get_post_translations( (int) $source['id'] );
		$twin  = isset( $twins[ $language ] ) ? get_post( $twins[ $language ] ) : null;
		if ( ! $twin instanceof \WP_Post || 'product' !== $twin->post_type || 'publish' !== $twin->post_status || '' !== $twin->post_password ) {
			return '';
		}
		$product = wc_get_product( $twin->ID );
		return $product && $product->is_visible() ? (string) get_permalink( $twin ) : '';
	}
}
