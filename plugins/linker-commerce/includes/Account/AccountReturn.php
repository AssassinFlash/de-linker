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

/** Return to a visible product, comparison or the published Genie workspace. */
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
		$product = ProductReturn::validated( $target, $language );
		if ( '' !== $product || str_contains( $target, '?' ) ) {
			return $product;
		}
		$pages = array();
		foreach ( array( 'en', 'de' ) as $locale ) {
			$page = PageUrls::published_page( 'genie', $locale );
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
