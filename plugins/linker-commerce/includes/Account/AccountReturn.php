<?php
/**
 * Public destinations carried through the native account forms.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Presentation\PageUrls;

/** Resume a public workspace, draft, product or comparison. Private records check ownership on arrival. */
final class AccountReturn {

	/** Read the requested destination without accepting a competing receipt. */
	public static function requested(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation. The destination is checked before use.
		if ( isset( $_GET['linker_inquiry'] ) || isset( $_GET['linker_quotation'] ) || ! isset( $_GET['redirect_to'] ) || ! is_string( $_GET['redirect_to'] ) ) {
			return '';
		}
		return esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
	}

	/**
	 * Keep the destination across account forms without copying other query fields.
	 *
	 * @param string $language Target language when switching.
	 * @return array{redirect_to?:string}
	 */
	public static function query( string $language = '' ): array {
		$requested = self::requested();
		$target    = '' !== $requested ? self::validated( $requested, $language ) : '';
		return '' !== $target ? array( 'redirect_to' => rawurlencode( $target ) ) : array();
	}

	/**
	 * The workspace URL never carries a conversation ID. Genie restores the signed-in session itself.
	 *
	 * @param string $target Requested destination.
	 * @param string $language Optional target language.
	 */
	public static function validated( string $target, string $language = '' ): string {
		if ( str_contains( $target, '?project=' ) ) {
			if ( ! preg_match( '/\A([^?#]+)(\?project=[a-f0-9]{32})\z/', $target, $parts ) ) {
				return '';
			}
			$planner = self::workspace( 'solution-configurator', $parts[1], $language );
			return '' === $planner ? '' : $planner . $parts[2];
		}
		$product = ProductReturn::validated( $target, $language );
		if ( '' !== $product || str_contains( $target, '?' ) ) {
			return $product;
		}
		$genie = self::workspace( 'genie', $target, $language );
		if ( '' !== $genie || str_contains( $target, '#' ) ) {
			return $genie;
		}

		// The public page pair must still be Woo's configured cart.
		$cart   = wc_get_page_id( 'cart' );
		$source = $cart > 0 ? PageUrls::twin( $cart, 'en' ) : 0;
		if ( $source < 1 || get_page_by_path( 'cart' )?->ID !== $source ) {
			return '';
		}
		return self::workspace( 'cart', $target, $language );
	}

	/**
	 * Match the canonical source before optionally switching language.
	 *
	 * @param string $slug     English workspace page.
	 * @param string $target   Requested base URL.
	 * @param string $language Destination language.
	 */
	private static function workspace( string $slug, string $target, string $language ): string {
		$pages = array();
		foreach ( array( 'en', 'de' ) as $locale ) {
			$page = PageUrls::published_page( $slug, $locale );
			if ( $page && SelectionContext::same_origin( $page['url'] ) ) {
				$pages[ $locale ] = $page['url'];
			}
		}
		if ( ! in_array( $target, $pages, true ) ) {
			return '';
		}
		return '' === $language ? $target : ( $pages[ $language ] ?? '' );
	}
}
