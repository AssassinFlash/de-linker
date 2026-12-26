<?php
/**
 * Validated destinations carried through the native account forms.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Presentation\PageUrls;

/** Return to a known workspace or the saved list. Private records check ownership on arrival. */
final class AccountReturn {

	/**
	 * Read the requested destination without accepting a competing receipt.
	 *
	 * @param bool $from_form Preserve the list when switching from Woo's inline login form.
	 */
	public static function requested( bool $from_form = false ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation. The destination is checked before use.
		if ( isset( $_GET['linker_inquiry'] ) || isset( $_GET['linker_quotation'] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The guest login page itself can be the saved list endpoint.
		if ( ! isset( $_GET['redirect_to'] ) ) {
			return $from_form && is_wc_endpoint_url( 'saved-solutions' ) ? wc_get_account_endpoint_url( 'saved-solutions' ) : '';
		}
		return is_string( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
	}

	/**
	 * Keep the destination across account forms without copying other query fields.
	 *
	 * @param string $language Target language when switching.
	 * @return array{redirect_to?:string}
	 */
	public static function query( string $language = '' ): array {
		$requested = self::requested( '' === $language );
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

		// Restrict Woo destinations to each configured page and its published twin.
		$routes = array(
			'cart'      => 'cart',
			'checkout'  => 'proforma-request',
			'myaccount' => 'my-account',
		);
		foreach ( $routes as $page => $slug ) {
			$id     = wc_get_page_id( $page );
			$source = $id > 0 ? PageUrls::twin( $id, 'en' ) : 0;
			if ( $source > 0 && get_page_by_path( $slug )?->ID === $source ) {
				$url = self::workspace( $slug, $target, $language );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return '';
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
			if ( ! $page ) {
				continue;
			}
			// The account root and other private endpoints are never return targets.
			$url = 'my-account' === $slug ? wc_get_endpoint_url( 'saved-solutions', '', $page['url'] ) : $page['url'];
			if ( SelectionContext::same_origin( $url ) ) {
				$pages[ $locale ] = $url;
			}
		}
		if ( ! in_array( $target, $pages, true ) ) {
			return '';
		}
		return '' === $language ? $target : ( $pages[ $language ] ?? '' );
	}
}
